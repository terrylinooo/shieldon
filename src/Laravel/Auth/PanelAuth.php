<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Enums\AccessResource;
use Shieldon\Laravel\Enums\PanelAuthMode;
use Shieldon\Laravel\Support\Options;

/**
 * Who is signed in to the admin panel.
 *
 * In "shieldon" mode (the default) a session key of the panel's own,
 * apart from the app's guards, holds the account; it ends after
 * shieldon.panel.session_minutes without a request, when the password
 * changes and when the account is deleted, and the permissions are read
 * from the account on every request. Signing in regenerates the session
 * id.
 *
 * In "gate" mode the app's signed-in user is let in by the viewShieldon
 * gate. Each permission is then the gate "shieldon:<resource>:<action>"
 * when the app defines it, granted otherwise; users:* never apply, the
 * app keeps its own users.
 *
 * Nothing lets a visitor in without one or the other, in any
 * environment.
 */
final readonly class PanelAuth
{
    public const ABILITY = 'viewShieldon';

    /** Sensitive changes need the password or a code within this time. */
    public const CONFIRM_SECONDS = 900;

    /** How long a password stays good for its second step. */
    public const CHALLENGE_SECONDS = 300;

    private const SESSION = 'shieldon_panel';

    private const CHALLENGE = 'shieldon_panel_challenge';

    private const ATTRIBUTE = 'shieldon.panel.actor';

    public function __construct(
        private Config $config,
        private Gate $gate,
        private Accounts $accounts,
        private TwoFactorPolicy $policy,
        private Clock $clock,
    ) {}

    /**
     * @throws InvalidArgumentException when shieldon.panel.auth is neither "shieldon" nor "gate".
     */
    public function mode(): PanelAuthMode
    {
        return self::modeOf($this->config);
    }

    /**
     * @throws InvalidArgumentException when shieldon.panel.auth is neither "shieldon" nor "gate".
     */
    public static function modeOf(Config $config): PanelAuthMode
    {
        $mode = Options::from($config, 'panel')->string('auth', PanelAuthMode::Shieldon->value);

        return PanelAuthMode::tryFrom($mode)
            ?? throw new InvalidArgumentException(sprintf('shieldon.panel.auth must be "shieldon" or "gate", "%s" given.', $mode));
    }

    /**
     * Minutes without a request after which a sign-in ends.
     */
    public function sessionMinutes(): int
    {
        return self::sessionMinutesOf($this->config);
    }

    public static function sessionMinutesOf(Config $config): int
    {
        return max(1, Options::from($config, 'panel')->int('session_minutes', 30));
    }

    /**
     * Who is signed in, once per request; null for a guest.
     */
    public function actor(Request $request): ?PanelActor
    {
        if ($request->attributes->has(self::ATTRIBUTE)) {
            $actor = $request->attributes->get(self::ATTRIBUTE);

            return $actor instanceof PanelActor ? $actor : null;
        }

        $actor = $this->mode() === PanelAuthMode::Gate ? $this->gateActor($request) : $this->sessionActor($request);
        $request->attributes->set(self::ATTRIBUTE, $actor);

        return $actor;
    }

    /**
     * The actor of an API request, once its key is checked: from here on
     * actor() and authorize() answer for the key, as they do for a
     * session.
     */
    public function actAs(Request $request, PanelActor $actor): void
    {
        $request->attributes->set(self::ATTRIBUTE, $actor);
    }

    /**
     * The one place a permission is checked: every panel endpoint (through
     * RequirePermission, or inside a controller for a permission that
     * depends on the input), every REST API endpoint (the same
     * middleware, with the key's actor) and, later, every MCP tool calls
     * this before the Core Action it runs.
     *
     * @throws PermissionDenied when no one is signed in or the actor lacks $permission.
     */
    public function authorize(Request $request, string $permission): PanelActor
    {
        $actor = $this->actor($request) ?? throw new PermissionDenied($permission);
        $actor->authorize($permission);

        return $actor;
    }

    /**
     * Sign $account in: a new session id, the sign-in counted as a
     * confirmation of the password.
     */
    public function login(Request $request, Account $account): void
    {
        $this->renew($request, $account);
        $this->accounts->recordLogin($account, $request->ip());
    }

    /**
     * Keep $account signed in on a new session id, after its password
     * changed, without counting a new sign-in.
     */
    public function renew(Request $request, Account $account): void
    {
        $session = $request->session();
        $session->forget(self::CHALLENGE);
        $session->regenerate();
        $session->put(self::SESSION, [
            'id' => $account->id,
            'fingerprint' => $this->accounts->fingerprint($account),
            'seen' => $this->now(),
            'confirmed' => $this->now(),
        ]);
        $request->attributes->remove(self::ATTRIBUTE);
    }

    /**
     * Sign out of the panel only: the app's own sign-in, in the same
     * session, stays.
     */
    public function logout(Request $request): void
    {
        $session = $request->session();
        $session->forget([self::SESSION, self::CHALLENGE]);
        $session->regenerate();
        $session->regenerateToken();
        $request->attributes->remove(self::ATTRIBUTE);
    }

    /**
     * The password was right; a code comes next.
     */
    public function challenge(Request $request, Account $account): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::CHALLENGE, [
            'id' => $account->id,
            'fingerprint' => $this->accounts->fingerprint($account),
            'at' => $this->now(),
        ]);
    }

    /**
     * The account whose password was right a moment ago, waiting for its
     * code.
     */
    public function challenged(Request $request): ?Account
    {
        $state = $request->session()->get(self::CHALLENGE);

        if (! is_array($state) || ! is_int($state['id'] ?? null) || ! is_int($state['at'] ?? null)) {
            return null;
        }

        $account = $this->accounts->find($state['id']);

        if ($account === null || $this->now() - $state['at'] > self::CHALLENGE_SECONDS || ! hash_equals($this->accounts->fingerprint($account), (string) ($state['fingerprint'] ?? ''))) {
            $request->session()->forget(self::CHALLENGE);

            return null;
        }

        return $account;
    }

    /**
     * The password or a code was given again just now (sudo mode).
     */
    public function confirm(Request $request): void
    {
        $state = $request->session()->get(self::SESSION);

        if (is_array($state)) {
            $request->session()->put(self::SESSION, [...$state, 'confirmed' => $this->now()]);
        }
    }

    /**
     * Whether the password or a code was given within CONFIRM_SECONDS.
     * The app's users in gate mode are confirmed by the app.
     */
    public function confirmed(Request $request): bool
    {
        if ($this->mode() === PanelAuthMode::Gate) {
            return true;
        }

        $state = $request->session()->get(self::SESSION);
        $confirmed = is_array($state) ? ($state['confirmed'] ?? null) : null;

        return is_int($confirmed) && $this->now() - $confirmed <= self::CONFIRM_SECONDS;
    }

    private function sessionActor(Request $request): ?PanelActor
    {
        if (! $request->hasSession()) {
            return null;
        }

        $session = $request->session();
        $state = $session->get(self::SESSION);

        if (! is_array($state) || ! is_int($state['id'] ?? null) || ! is_int($state['seen'] ?? null)) {
            return null;
        }

        $account = $this->now() - $state['seen'] > $this->sessionMinutes() * 60 ? null : $this->accounts->find($state['id']);

        if ($account === null || ! hash_equals($this->accounts->fingerprint($account), (string) ($state['fingerprint'] ?? ''))) {
            $session->forget(self::SESSION);

            return null;
        }

        $session->put(self::SESSION, [...$state, 'seen' => $this->now()]);

        return new PanelActor(
            $account->permissions,
            $account,
            ! $account->twoFactor && $this->policy->requires($account),
        );
    }

    private function gateActor(Request $request): ?PanelActor
    {
        $gate = $this->gate->forUser($request->user());

        if (! $gate->allows(self::ABILITY)) {
            return null;
        }

        $granted = array_filter(
            Permissions::all()->without(AccessResource::Users)->toArray(),
            fn (string $permission): bool => ! $this->gate->has('shieldon:'.$permission) || $gate->allows('shieldon:'.$permission),
        );

        return new PanelActor(Permissions::of($granted));
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
