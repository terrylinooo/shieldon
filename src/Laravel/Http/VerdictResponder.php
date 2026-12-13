<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http;

use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Foundation\Vite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Psr\Log\LoggerInterface;
use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Captcha\HasStyles;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Settings\Settings;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Enums\TextDirection;
use Shieldon\Laravel\Support\Options;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns a blocking verdict into an HTTP response: the challenge, rejection
 * or queue page (publishable Blade views, shieldon::*), or JSON for clients
 * that expect it.
 *
 * Visitors see only Verdict::visibleContext() (retry_after, position);
 * `retry_after` also becomes a Retry-After header. The reason code is
 * shown only with shieldon.pages.show_reason, and the verdict's detail
 * never. Pages are never cached.
 *
 * Retry-After is sent with 403 too, not only with 503 and 429: it is the
 * one header a client already knows to read for "come back later", and
 * a temporary ban does end.
 *
 * It needs the view, translation, URL and CAPTCHA services, so the
 * firewall middleware resolves it only for a request it blocks.
 */
final readonly class VerdictResponder
{
    public function __construct(
        private ViewFactory $views,
        private Translator $translator,
        private Settings $settings,
        private CaptchaManager $captchas,
        private VisitorFactory $visitors,
        private UrlGenerator $urls,
        private Vite $vite,
        private LoggerInterface $logger,
    ) {}

    public function respond(Request $request, Verdict $verdict): Response
    {
        return match ($verdict->action) {
            Action::Challenge => $this->challenge($request, $verdict),
            Action::Queue => $this->page($request, 'queue', Response::HTTP_SERVICE_UNAVAILABLE, $verdict),
            Action::Allow, Action::Deny => $this->page($request, 'rejection', Response::HTTP_FORBIDDEN, $verdict),
        };
    }

    /**
     * The challenge page (403), whose form posts to the shieldon.challenge
     * route and returns the visitor to the page they asked for.
     */
    public function challenge(Request $request, Verdict $verdict): Response
    {
        return $this->challengePage($request, ReturnPath::from($request->getRequestUri()), $verdict);
    }

    /**
     * The challenge page again after a wrong answer (422): it says so,
     * shows a new CAPTCHA and still returns the visitor to $returnTo.
     */
    public function failedChallenge(Request $request, string $returnTo): Response
    {
        return $this->challengePage($request, ReturnPath::from($returnTo), null);
    }

    /**
     * The rejection page (403) without a verdict, for a visitor the
     * challenge route finds permanently banned.
     */
    public function denied(Request $request): Response
    {
        return $this->page($request, 'rejection', Response::HTTP_FORBIDDEN, null);
    }

    private function challengePage(Request $request, string $returnTo, ?Verdict $verdict): Response
    {
        $failed = $verdict === null;
        $status = $failed ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_FORBIDDEN;

        if ($request->expectsJson()) {
            return $this->json(Action::Challenge, $failed ? 'failed' : 'challenge', $status, $verdict);
        }

        $nonce = $this->vite->cspNonce();
        $captcha = $this->captchas->captcha();
        $form = $captcha->form($this->visitors->fromRequest($request), new FormOptions(
            $this->translator->getLocale(),
            $nonce,
            $this->captchaTexts(),
            retry: $failed,
        ));

        return $this->html('challenge', $status, $verdict, [
            'captcha' => new HtmlString($form),
            // For the layout's nonce'd <style>; "</" escaped so a driver's
            // CSS cannot end the element.
            'captchaStyles' => $captcha instanceof HasStyles ? new HtmlString(str_ireplace('</style', '<\/style', $captcha->styles())) : null,
            'formAction' => $this->urls->route('shieldon.challenge'),
            'returnTo' => $returnTo,
            'failed' => $failed,
        ]);
    }

    private function page(Request $request, string $view, int $status, ?Verdict $verdict): Response
    {
        if ($request->expectsJson()) {
            return $view === 'queue'
                ? $this->json(Action::Queue, 'queue', $status, $verdict)
                : $this->json(Action::Deny, 'deny', $status, $verdict);
        }

        return $this->html($view, $status, $verdict, []);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function html(string $view, int $status, ?Verdict $verdict, array $data): Response
    {
        $visible = $verdict?->visibleContext() ?? [];
        $retryAfter = $visible['retry_after'] ?? null;
        $position = $visible['position'] ?? null;

        $locale = $this->translator->getLocale();

        // Larastan only knows the app's views, not the shieldon:: namespace.
        // @phpstan-ignore argument.type
        $html = $this->views->make('shieldon::'.$view, $data + [
            'locale' => str_replace('_', '-', $locale),
            'dir' => TextDirection::of($locale)->value,
            'nonce' => $this->vite->cspNonce(),
            'contactUrl' => $this->contactUrl(),
            'reason' => $this->showReason() ? $verdict?->reason?->value : null,
            'wait' => is_int($retryAfter) ? $this->duration($retryAfter) : null,
            'position' => is_int($position) ? $position : null,
        ])->render();

        return new Response($html, $status, $this->headers($visible) + ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    private function json(Action $action, string $message, int $status, ?Verdict $verdict): JsonResponse
    {
        $visible = $verdict?->visibleContext() ?? [];
        $reason = $this->showReason() ? $verdict?->reason?->value : null;

        return new JsonResponse(
            ['message' => $this->text('json.'.$message), 'action' => $action->value]
                + $visible
                + ($reason === null ? [] : ['reason' => $reason]),
            $status,
            $this->headers($visible),
        );
    }

    /**
     * @param  array<string, int|string>  $visible
     * @return array<string, string>
     */
    private function headers(array $visible): array
    {
        $headers = ['Cache-Control' => 'no-store, private'];

        if (isset($visible['retry_after'])) {
            $headers['Retry-After'] = (string) $visible['retry_after'];
        }

        return $headers;
    }

    /**
     * "45 seconds", "12 minutes", "3 hours": rounded up to the unit.
     */
    private function duration(int $seconds): string
    {
        [$key, $count] = match (true) {
            $seconds < 120 => ['seconds', $seconds],
            $seconds < 7200 => ['minutes', (int) ceil($seconds / 60)],
            default => ['hours', (int) ceil($seconds / 3600)],
        };

        return $this->translator->choice('shieldon::pages.'.$key, $count, ['count' => $count]);
    }

    private function text(string $key): string
    {
        $text = $this->translator->get('shieldon::pages.'.$key);

        return is_string($text) ? $text : $key;
    }

    /**
     * Every string under shieldon::pages.challenge.captcha by dot key
     * ("noscript", "image.label", "pow.working"), so a driver's texts,
     * an app's own driver's included, need only language-file entries.
     *
     * @return array<string, string>
     */
    private function captchaTexts(): array
    {
        $texts = $this->translator->get('shieldon::pages.challenge.captcha');
        $flat = [];

        foreach (is_array($texts) ? Arr::dot($texts) : [] as $key => $value) {
            if (is_string($value)) {
                $flat[(string) $key] = $value;
            }
        }

        return $flat;
    }

    private function showReason(): bool
    {
        return $this->options()->bool('show_reason', false);
    }

    private function contactUrl(): ?string
    {
        $url = $this->options()->nullableString('contact_url');

        if ($url === null || $url === '') {
            return null;
        }

        // A typo here must not turn every blocked visitor's page into an
        // error: the link is left out and the mistake logged instead.
        if (preg_match('#^(https?://|mailto:|/)#i', $url) !== 1) {
            $this->logger->warning('shieldon.pages.contact_url must be an http(s) or mailto URL, or a path; the contact link is left out.', ['contact_url' => $url]);

            return null;
        }

        return $url;
    }

    private function options(): Options
    {
        return Options::of($this->settings, 'pages');
    }
}
