<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Shieldon\Core\Actions\ChallengeOutcome;
use Shieldon\Core\Actions\ResolveChallenge;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Http\VerdictResponder;
use Shieldon\Laravel\Http\VisitorFactory;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST shieldon.challenge: the challenge page's form.
 *
 * A solved CAPTCHA lifts the visitor's temporary ban (ResolveChallenge)
 * and sends them back to the page they asked for. A wrong answer shows
 * the challenge again with a new CAPTCHA. A permanently banned visitor is
 * sent back too, where the firewall shows them the rejection page.
 *
 * The route has its own path, not the page's URL, so the form works for
 * pages that only accept GET. It needs no session or CSRF token: it only
 * acts for the requesting IP and only after a solved CAPTCHA, which a
 * cross-site request cannot provide.
 */
final readonly class ChallengeController
{
    public function __construct(
        private ResolveChallenge $resolve,
        private CaptchaManager $captchas,
        private VisitorFactory $visitors,
        private VerdictResponder $responder,
    ) {}

    public function __invoke(Request $request): Response
    {
        $returnTo = self::returnPath($request->input('return'));
        $outcome = ($this->resolve)($this->visitors->fromRequest($request), $this->captchas->captcha(), $request->post());

        if ($outcome === ChallengeOutcome::Failed) {
            return $this->responder->challenge($request, $returnTo);
        }

        if ($request->expectsJson()) {
            return $outcome === ChallengeOutcome::Passed
                ? new JsonResponse(['passed' => true, 'redirect' => $returnTo])
                : new JsonResponse(['passed' => false], Response::HTTP_FORBIDDEN);
        }

        return new RedirectResponse($returnTo, Response::HTTP_SEE_OTHER);
    }

    /**
     * The path to send the visitor back to: a path on this host, as the
     * challenge page sent it, or "/". Anything that could leave the site
     * (a scheme, "//host", a backslash) is refused, so the route cannot
     * serve as an open redirect.
     */
    private static function returnPath(mixed $value): string
    {
        if (! is_string($value) || strlen($value) > 2048 || preg_match('#^/(?![/\\\\])[^\\\\\x00-\x20\x7f]*\z#', $value) !== 1) {
            return '/';
        }

        return $value;
    }
}
