<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Shieldon\Core\Actions\ChallengeOutcome;
use Shieldon\Core\Actions\ResolveChallenge;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Http\ReturnPath;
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
 * JSON clients get {"passed": true, "redirect"} for a solved CAPTCHA, and
 * otherwise the responder's {"message", "action"}: "challenge" (422) for
 * a wrong answer, "deny" (403) for a permanently banned visitor.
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
        $returnTo = ReturnPath::from($request->input('return'));
        $outcome = ($this->resolve)($this->visitors->fromRequest($request), $this->captchas->captcha(), $request->post());

        if ($outcome === ChallengeOutcome::Failed) {
            return $this->responder->failedChallenge($request, $returnTo);
        }

        if ($request->expectsJson()) {
            return $outcome === ChallengeOutcome::Passed
                ? new JsonResponse(['passed' => true, 'redirect' => $returnTo])
                : $this->responder->denied($request);
        }

        return new RedirectResponse($returnTo, Response::HTTP_SEE_OTHER);
    }
}
