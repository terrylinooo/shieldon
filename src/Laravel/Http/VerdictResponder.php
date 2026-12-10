<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Foundation\Vite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Laravel\Captcha\CaptchaManager;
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
 */
final readonly class VerdictResponder
{
    public function __construct(
        private ViewFactory $views,
        private Translator $translator,
        private Config $config,
        private CaptchaManager $captchas,
        private VisitorFactory $visitors,
        private UrlGenerator $urls,
        private Vite $vite,
    ) {}

    public function respond(Request $request, Verdict $verdict): Response
    {
        return match ($verdict->action) {
            Action::Challenge => $this->challenge($request, $request->getRequestUri(), $verdict),
            Action::Queue => $this->page($request, 'queue', Response::HTTP_SERVICE_UNAVAILABLE, $verdict),
            Action::Allow, Action::Deny => $this->page($request, 'rejection', Response::HTTP_FORBIDDEN, $verdict),
        };
    }

    /**
     * The challenge page, whose form posts to the shieldon.challenge route
     * and returns the visitor to $returnTo. Without a verdict it follows a
     * wrong answer: it says so, with status 422.
     */
    public function challenge(Request $request, string $returnTo, ?Verdict $verdict = null): Response
    {
        $status = $verdict === null ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_FORBIDDEN;

        if ($request->expectsJson()) {
            return $this->json(Action::Challenge, $verdict === null ? 'failed' : 'challenge', $status, $verdict);
        }

        $nonce = $this->vite->cspNonce();
        $form = $this->captchas->captcha()->form($this->visitors->fromRequest($request), new FormOptions(
            $this->translator->getLocale(),
            $nonce,
            [
                'image_label' => $this->text('challenge.image_label'),
                'image_alt' => $this->text('challenge.image_alt'),
                'noscript' => $this->text('challenge.noscript'),
            ],
        ));

        return $this->html('challenge', $status, $verdict, [
            'captcha' => new HtmlString($form),
            'formAction' => $this->urls->route('shieldon.challenge'),
            'returnTo' => $returnTo,
            'failed' => $verdict === null,
        ]);
    }

    private function page(Request $request, string $view, int $status, Verdict $verdict): Response
    {
        if ($request->expectsJson()) {
            return $this->json($verdict->action, $view === 'queue' ? 'queue' : 'deny', $status, $verdict);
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

        // Larastan only knows the app's views, not the shieldon:: namespace.
        // @phpstan-ignore argument.type
        $html = $this->views->make('shieldon::'.$view, $data + [
            'locale' => str_replace('_', '-', $this->translator->getLocale()),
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

        if (preg_match('#^(https?://|mailto:|/)#i', $url) !== 1) {
            throw new InvalidArgumentException('shieldon.pages.contact_url must be an http(s) or mailto URL, or a path.');
        }

        return $url;
    }

    private function options(): Options
    {
        return Options::from($this->config, 'pages');
    }
}
