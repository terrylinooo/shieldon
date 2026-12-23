<?php

declare(strict_types=1);

namespace Shieldon\Tests\Laravel\Fixtures;

use RuntimeException;
use Shieldon\Core\Auth\Totp;
use Shieldon\Tests\Core\Fakes\LogoFiles;
use stdClass;

/**
 * The panel's golden cases, as they are written to contracts/panel/cases:
 * who acts, and the requests, in order. What each answers ("expected")
 * is recorded from the PHP panel by PanelCasesTest, with the values that
 * legitimately vary replaced by placeholders: those of "normalize" here,
 * the fields the document marks x-shieldon-ecosystem, and the CSRF token.
 *
 * The seed's users: ada (Owner, two-factor on), alan (Admin, who must
 * set up two-factor first: the policy asks it of Admins), otto (Operator,
 * two-factor set up but not confirmed), vera (Viewer) and nora (a Viewer
 * with no permission at all).
 */
final class PanelCases
{
    /** A sample request of each operation that passes its checks, for the cases every operation gets. */
    private const SAMPLES = [
        'getLoginPage' => ['GET', '/login'],
        'getSession' => ['GET', '/api/auth/session'],
        'login' => ['POST', '/api/auth/login', ['username' => 'vera', 'password' => 'vera sample passphrase (fake)']],
        'verifyTwoFactor' => ['POST', '/api/auth/two-factor', ['code' => '000000']],
        'logout' => ['POST', '/api/auth/logout'],
        'confirmPassword' => ['POST', '/api/auth/confirm', ['password' => 'ada sample passphrase (fake)']],
        'getAccount' => ['GET', '/api/account'],
        'beginTwoFactor' => ['POST', '/api/account/two-factor'],
        'disableTwoFactor' => ['DELETE', '/api/account/two-factor'],
        'confirmTwoFactor' => ['POST', '/api/account/two-factor/confirm', ['code' => '000000']],
        'getDashboard' => ['GET', '/api/dashboard'],
        'listRules' => ['GET', '/api/rules'],
        'createRule' => ['POST', '/api/rules', ['ip' => '192.0.2.44', 'type' => 'deny']],
        'getRule' => ['GET', '/api/rules/203.0.113.9'],
        'updateRule' => ['PUT', '/api/rules/203.0.113.12', ['type' => 'allow']],
        'deleteRule' => ['DELETE', '/api/rules/203.0.113.9'],
        'listLogs' => ['GET', '/api/logs'],
        'listAudit' => ['GET', '/api/audit'],
        'getEdge' => ['GET', '/api/edge'],
        'testEdgeProvider' => ['POST', '/api/edge/test/cloudflare'],
        'syncEdge' => ['POST', '/api/edge/sync'],
        'getEdgeBlocklist' => ['GET', '/api/edge/blocklist/cloudflare'],
        'addToEdgeBlocklist' => ['POST', '/api/edge/blocklist', ['ip' => '1.0.0.80']],
        'removeFromEdgeBlocklist' => ['POST', '/api/edge/blocklist/remove', ['addresses' => ['1.0.0.50'], 'keep_ban' => false]],
        'listEdgeRanges' => ['GET', '/api/edge/ranges'],
        'getEdgeRanges' => ['GET', '/api/edge/ranges/aws', null, ['per_page' => '2']],
        'addEdgeRanges' => ['POST', '/api/edge/ranges/cloudflare', ['ranges' => ['1.0.0.0/24']]],
        'removeEdgeRanges' => ['DELETE', '/api/edge/ranges/cloudflare', ['ranges' => ['173.245.48.0/20']]],
        'checkEdgeRange' => ['GET', '/api/edge/ranges/cloudflare/check', null, ['ip' => '103.21.244.1']],
        'resetEdgeRanges' => ['POST', '/api/edge/ranges/cloudflare/reset'],
        'refreshEdgeRanges' => ['POST', '/api/edge/ranges/cloudflare/refresh'],
        'getPipeline' => ['GET', '/api/components'],
        'createComponent' => ['POST', '/api/components', ['name' => 'Block xmlrpc', 'description' => '', 'match' => 'all', 'action' => 'deny', 'conditions' => [['field' => 'path', 'operator' => 'equals', 'value' => '/xmlrpc.php', 'header' => null, 'negate' => false]]]],
        'arrangePipeline' => ['PUT', '/api/components/pipeline', ['order' => self::ORDER, 'disabled' => ['frequency']]],
        'resetPipeline' => ['DELETE', '/api/components/pipeline'],
        'checkPipeline' => ['POST', '/api/components/pipeline/check', ['order' => self::ORDER, 'disabled' => []]],
        'trialPipeline' => ['POST', '/api/components/trial', ['ip' => '203.0.113.77', 'method' => 'GET', 'path' => '/.env', 'user_agent' => 'curl/8.5.0', 'headers' => ['accept' => '*/*']]],
        'getProbes' => ['GET', '/api/components/probes'],
        'testProbe' => ['POST', '/api/components/probes/test', ['path' => '/.env', 'method' => 'GET']],
        'updateComponent' => ['PUT', '/api/components/2', self::COMPONENT_2],
        'deleteComponent' => ['DELETE', '/api/components/2'],
        'getSettings' => ['GET', '/api/settings'],
        'updateSettings' => ['PUT', '/api/settings', ['values' => ['captcha.driver' => 'image'], 'forget' => []]],
        'getSystem' => ['GET', '/api/system'],
        'runNetworkChecks' => ['POST', '/api/system/network-checks'],
        'uploadLogo' => ['POST', '/api/logo'],
        'deleteLogo' => ['DELETE', '/api/logo'],
        'changePassword' => ['PUT', '/api/account/password', ['current_password' => 'ada sample passphrase (fake)', 'password' => 'a new sample passphrase', 'password_confirmation' => 'a new sample passphrase']],
        'regenerateRecoveryCodes' => ['POST', '/api/account/two-factor/recovery-codes'],
        'listApiKeys' => ['GET', '/api/api-keys'],
        'createApiKey' => ['POST', '/api/api-keys', ['name' => 'nightly report', 'scopes' => ['dashboard:view', 'logs:view'], 'expires_in_days' => 30]],
        'revokeApiKey' => ['DELETE', '/api/api-keys/2'],
        'getApiDocs' => ['GET', '/api/docs'],
        'getRestOpenApi' => ['GET', '/api/docs/openapi.json'],
        'listApprovals' => ['GET', '/api/approvals'],
        'approveApproval' => ['POST', '/api/approvals/3/approve'],
        'rejectApproval' => ['POST', '/api/approvals/4/reject'],
        'listUsers' => ['GET', '/api/users'],
        'createUser' => ['POST', '/api/users', ['username' => 'carol', 'name' => 'Carol Operator', 'password' => 'carol sample passphrase', 'role' => 'operator', 'permissions' => null]],
        'updateTwoFactorPolicy' => ['PUT', '/api/users/two-factor-policy', ['roles' => ['owner', 'admin']]],
        'updateUser' => ['PUT', '/api/users/4', ['name' => 'Vera Viewer', 'role' => 'operator', 'permissions' => null]],
        'deleteUser' => ['DELETE', '/api/users/5'],
        'setUserPassword' => ['PUT', '/api/users/4/password', ['password' => 'vera new sample passphrase']],
        'resetUserTwoFactor' => ['DELETE', '/api/users/3/two-factor'],
        'getLogo' => ['GET', '/logo'],
        'getShellHome' => ['GET', '/'],
        'getShellPage' => ['GET', '/rules'],
    ];

    /** The seed's pipeline, as GET components lists it. */
    private const ORDER = ['component:1', 'ip', 'rule_list', 'trusted_bots', 'honeypot', 'probes', 'user_agent', 'header', 'rdns', 'component:2', 'frequency', 'cookie', 'referer', 'multi_session', 'session_limit'];

    private const COMPONENT_2 = [
        'name' => 'Challenge scripted logins',
        'description' => 'Sign-in posts without a language are scripts.',
        'match' => 'all',
        'action' => 'challenge',
        'conditions' => [
            ['field' => 'path', 'operator' => 'equals', 'value' => '/login', 'header' => null, 'negate' => false],
            ['field' => 'method', 'operator' => 'equals', 'value' => 'POST', 'header' => null, 'negate' => false],
            ['field' => 'header', 'operator' => 'present', 'value' => '', 'header' => 'Accept-Language', 'negate' => true],
        ],
    ];

    private const ADA = 'ada sample passphrase (fake)';

    /** The pipeline's version and a key's or a secret's random parts, as placeholders. */
    private const VERSION = ['version' => '<any:string>'];

    /**
     * What GET docs says of the REST API and the MCP server themselves:
     * their catalogues come in a later phase (README, "Not settled here").
     */
    private const DOCS = [
        'api.version' => '<any:string>',
        'mcp.instructions' => '<any:string>',
        'mcp.schemas' => '<any:boolean>',
        'mcp.tools' => '<any:array>',
        'mcp.hard_limits' => '<any:array>',
    ];

    /**
     * A request refused for its CSRF token changes nothing: what a few of
     * them would have changed, read back.
     */
    private const UNCHANGED = [
        'createRule' => ['getRule', 'GET', '/api/rules/192.0.2.44'],
        'deleteRule' => ['getRule', 'GET', '/api/rules/203.0.113.9'],
        'deleteUser' => ['listUsers', 'GET', '/api/users'],
        'revokeApiKey' => ['listApiKeys', 'GET', '/api/api-keys'],
    ];

    /** The System page's rows, storage entries and checks: each runtime has its own (README, "What depends on the runtime"). */
    private const SYSTEM = [
        'install' => '<ecosystem>',
        'features' => '<ecosystem>',
        'variables' => '<ecosystem>',
        'storage' => '<ecosystem>',
        'health.counts' => '<ecosystem>',
        'health.checks' => '<ecosystem>',
    ];

    /** @var array<string, array<string, mixed>> */
    private array $cases = [];

    /**
     * Every case, by file name (without ".json"), the way it is written:
     * plain arrays, with "normalize" on the steps that need it.
     *
     * @param  array<string, mixed>  $document  contracts/panel/openapi.json
     * @return array<string, array<string, mixed>>
     */
    public static function all(array $document): array
    {
        $cases = new self;
        $cases->everyOperation($document);
        $cases->auth();
        $cases->account();
        $cases->rules();
        $cases->logs();
        $cases->edge();
        $cases->components();
        $cases->settings();
        $cases->keys();
        $cases->approvals();
        $cases->users();
        $cases->pages();
        $cases->screens();
        ksort($cases->cases);

        return $cases->cases;
    }

    /**
     * The name a case is written under.
     */
    public static function name(string $operationId, string $variant): string
    {
        return $variant === 'default' ? $operationId : $operationId.'--'.$variant;
    }

    /**
     * The TOTP code of a seed secret at the seed's "now", plus $seconds.
     */
    public static function totp(string $username, int $seconds = 0): string
    {
        foreach (PanelSeed::data()['users'] as $user) {
            if ($user['username'] === $username) {
                return Totp::code($user['two_factor']['secret'], PanelSeed::now()->getTimestamp() + $seconds);
            }
        }

        throw new RuntimeException(sprintf('The seed has no user "%s".', $username));
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     */
    private function add(string $operationId, string $variant, string $description, ?string $user, array $steps, bool $sudo = true): void
    {
        $name = self::name($operationId, $variant);

        if (isset($this->cases[$name])) {
            throw new RuntimeException(sprintf('Two cases are named %s.', $name));
        }

        $this->cases[$name] = [
            'operationId' => $operationId,
            'variant' => $variant,
            'description' => $description,
            'actor' => $user === null ? ['user' => null] : ['user' => $user, 'sudo' => $sudo],
            'steps' => $steps,
        ];
    }

    /**
     * A step. $body null sends none; an empty object is (object) [].
     *
     * @param  array<string, string>  $query
     * @param  array<string, string>  $normalize  Path ("data.*.id") => placeholder.
     * @param  array<string, string>  $capture  Name => path of the answer.
     * @param  array<string, mixed>  $options  headers, csrf, multipart, repeat, advance
     * @return array<string, mixed>
     */
    private static function step(string $operationId, string $method, string $path, mixed $body = null, array $query = [], array $normalize = [], array $capture = [], array $options = []): array
    {
        $request = ['method' => $method, 'path' => $path];

        if ($query !== []) {
            $request['query'] = $query;
        }

        if (isset($options['headers'])) {
            $request['headers'] = $options['headers'];
        }

        if ($body !== null) {
            $request['body'] = $body;
        }

        if (isset($options['multipart'])) {
            $request['multipart'] = $options['multipart'];
        }

        if (($options['csrf'] ?? true) === false) {
            $request['csrf'] = false;
        }

        $step = ['operationId' => $operationId];

        if (isset($options['advance'])) {
            $step['advance'] = $options['advance'];
        }

        $step['request'] = $request;

        if (isset($options['repeat'])) {
            $step['repeat'] = $options['repeat'];
        }

        if ($capture !== []) {
            $step['capture'] = $capture;
        }

        if ($normalize !== []) {
            $step['normalize'] = $normalize;
        }

        return $step;
    }

    /**
     * The sample request of an operation, as a step.
     *
     * @param  array<string, string>  $normalize
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private static function sample(string $operationId, array $normalize = [], array $options = []): array
    {
        $sample = self::SAMPLES[$operationId] ?? throw new RuntimeException(sprintf('No sample request for %s.', $operationId));

        return self::step($operationId, $sample[0], $sample[1], $sample[2] ?? null, $sample[3] ?? [], $normalize, options: $options);
    }

    /**
     * The upload of the test PNG, as a multipart part.
     *
     * @return array<string, array<string, string>>
     */
    private static function logo(string $filename = 'logo.png', ?string $bytes = null): array
    {
        return ['logo' => ['filename' => $filename, 'base64' => base64_encode($bytes ?? LogoFiles::png())]];
    }

    /**
     * What every operation answers alike: a guest, a missing CSRF token,
     * a missing permission, two-factor setup first and sudo mode.
     *
     * @param  array<string, mixed>  $document
     */
    private function everyOperation(array $document): void
    {
        foreach ($document['paths'] as $item) {
            foreach ($item as $method => $operation) {
                $id = $operation['operationId'];
                $auth = $operation['x-shieldon-auth'];
                $shell = in_array($id, ['getShellHome', 'getShellPage', 'getLogo'], true);

                if ($auth !== 'guest') {
                    $this->add($id, 'guest', $shell
                        ? 'A guest is sent to the login page.'
                        : 'A guest gets 401, reason "unauthenticated".', null, [self::sample($id)]);
                }

                if ($method !== 'get') {
                    $read = self::UNCHANGED[$id] ?? null;

                    $this->add($id, 'no-csrf', $read === null
                        ? 'Without the session\'s CSRF token the request is refused with 419.'
                        : 'Without the session\'s CSRF token the request is refused with 419, and nothing changes.', $auth === 'guest' ? null : 'ada', [
                            self::sample($id, options: ['csrf' => false]),
                            ...($read === null ? [] : [self::step(...$read)]),
                        ]);
                }

                if ($operation['x-shieldon-permission'] !== null) {
                    $this->add($id, 'forbidden', 'An account without the permission gets 403, reason "forbidden", naming the permission missing.', 'nora', [self::sample($id)]);
                }

                if ($auth === 'signed_in' && ($operation['x-shieldon-permission'] === null || $id === 'getDashboard') && $id !== 'getLogo') {
                    $this->add($id, 'two-factor-setup', $shell
                        ? 'An account that must set up two-factor authentication first gets the shell: the frontend shows the setup.'
                        : 'An account that must set up two-factor authentication first gets 403, reason "two_factor_setup".', 'alan', [self::sample($id)]);
                }

                if ($operation['x-shieldon-sudo'] === true) {
                    $this->add($id, 'sudo', 'Out of sudo mode (signed in 20 minutes ago, not confirmed since) the change answers 423, reason "confirm".', 'ada', [self::sample($id)], sudo: false);
                }
            }
        }

        $this->add('getLogo', 'guest-json', 'A guest asking for JSON gets 401 rather than a redirect.', null, [
            self::step('getLogo', 'GET', '/logo', options: ['headers' => ['Accept' => 'application/json']]),
        ]);
    }

    private function auth(): void
    {
        $this->add('getLoginPage', 'default', 'The login page: the shell, with a guest\'s bootstrap.', null, [self::sample('getLoginPage')]);
        $this->add('getSession', 'default', 'A guest\'s session.', null, [self::sample('getSession')]);
        $this->add('getSession', 'signed-in', 'A signed-in Owner\'s session: the account and every permission.', 'ada', [self::sample('getSession')]);
        $this->add('getSession', 'setup-required', 'Signed in, but two-factor setup comes first: state "two_factor_setup".', 'alan', [self::sample('getSession')]);
        $this->add('getSession', 'viewer', 'A Viewer\'s session: the preset\'s permissions.', 'vera', [self::sample('getSession')]);

        $this->add('login', 'default', 'A password for an account without two-factor authentication signs in; the session follows.', null, [
            self::sample('login'),
            self::sample('getSession'),
        ]);
        $this->add('login', 'two-factor', 'With two-factor authentication on, the password leads to state "two_factor".', null, [
            self::step('login', 'POST', '/api/auth/login', ['username' => 'ada', 'password' => self::ADA]),
            self::sample('getSession'),
        ]);
        $this->add('login', 'setup-required', 'An account its role requires two-factor of, without it, signs in to state "two_factor_setup".', null, [
            self::step('login', 'POST', '/api/auth/login', ['username' => 'alan', 'password' => 'alan sample passphrase (fake)']),
        ]);
        $this->add('login', 'username-case', 'Usernames are matched trimmed and in lower case.', null, [
            self::step('login', 'POST', '/api/auth/login', ['username' => '  VERA ', 'password' => 'vera sample passphrase (fake)']),
        ]);
        $this->add('login', 'wrong-password', 'A wrong password is refused under "username", and recorded in the audit log.', null, [
            self::step('login', 'POST', '/api/auth/login', ['username' => 'vera', 'password' => 'not the password at all']),
        ]);
        $this->add('login', 'unknown-user', 'A username that does not exist is refused the same way.', null, [
            self::step('login', 'POST', '/api/auth/login', ['username' => 'mallory', 'password' => 'not the password at all']),
        ]);
        $this->add('login', 'invalid', 'A missing password is a validation error.', null, [
            self::step('login', 'POST', '/api/auth/login', ['username' => 'vera']),
        ]);
        $this->add('login', 'throttled', 'Five wrong passwords for one username from one address in a minute, and the sixth try is refused with 429.', null, [
            self::step('login', 'POST', '/api/auth/login', ['username' => 'vera', 'password' => 'not the password at all'], options: ['repeat' => 5]),
            self::step('login', 'POST', '/api/auth/login', ['username' => 'vera', 'password' => 'vera sample passphrase (fake)']),
        ]);

        $ada = self::step('login', 'POST', '/api/auth/login', ['username' => 'ada', 'password' => self::ADA]);
        $this->add('verifyTwoFactor', 'default', 'The TOTP code after the password signs in.', null, [
            $ada,
            self::step('verifyTwoFactor', 'POST', '/api/auth/two-factor', ['code' => self::totp('ada')]),
            self::sample('getSession'),
        ]);
        $this->add('verifyTwoFactor', 'recovery-code', 'A recovery code signs in too, and is used up: nine are left.', null, [
            $ada,
            self::step('verifyTwoFactor', 'POST', '/api/auth/two-factor', ['code' => 'aaaaa-bbbb2']),
            self::sample('listAudit'),
        ]);
        $this->add('verifyTwoFactor', 'wrong-code', 'A wrong code is refused under "code".', null, [
            $ada,
            self::step('verifyTwoFactor', 'POST', '/api/auth/two-factor', ['code' => '000000']),
        ]);
        $this->add('verifyTwoFactor', 'invalid', 'A missing code is a validation error.', null, [
            $ada,
            self::step('verifyTwoFactor', 'POST', '/api/auth/two-factor', (object) []),
        ]);
        $this->add('verifyTwoFactor', 'no-password', 'A code without the password first: 401, reason "expired".', null, [
            self::step('verifyTwoFactor', 'POST', '/api/auth/two-factor', ['code' => self::totp('ada')]),
        ]);
        $this->add('verifyTwoFactor', 'expired', 'The code more than five minutes after the password: 401, reason "expired".', null, [
            $ada,
            self::step('verifyTwoFactor', 'POST', '/api/auth/two-factor', ['code' => self::totp('ada', 301)], options: ['advance' => 301]),
        ]);
        $this->add('verifyTwoFactor', 'throttled', 'Five wrong codes in a minute, and the sixth try is refused with 429.', null, [
            $ada,
            self::step('verifyTwoFactor', 'POST', '/api/auth/two-factor', ['code' => '000000'], options: ['repeat' => 5]),
            self::step('verifyTwoFactor', 'POST', '/api/auth/two-factor', ['code' => self::totp('ada')]),
        ]);

        $this->add('logout', 'default', 'Signing out ends the session and gives a new CSRF token.', 'ada', [
            self::sample('logout'),
            self::sample('getDashboard'),
        ]);
        $this->add('logout', 'guest', 'A guest may sign out too: nothing to end.', null, [self::sample('logout')]);

        $this->add('confirmPassword', 'default', 'The password confirmed, sudo mode is on again: a change that needs it goes through.', 'ada', [
            self::sample('confirmPassword'),
            self::sample('createUser'),
        ], sudo: false);
        $this->add('confirmPassword', 'code', 'A TOTP code confirms too.', 'ada', [
            self::step('confirmPassword', 'POST', '/api/auth/confirm', ['code' => self::totp('ada')]),
        ], sudo: false);
        $this->add('confirmPassword', 'wrong-password', 'A wrong password is refused under "password".', 'ada', [
            self::step('confirmPassword', 'POST', '/api/auth/confirm', ['password' => 'not the password at all']),
        ], sudo: false);
        $this->add('confirmPassword', 'invalid', 'Neither a password nor a code: a validation error.', 'ada', [
            self::step('confirmPassword', 'POST', '/api/auth/confirm', (object) []),
        ], sudo: false);
        $this->add('confirmPassword', 'setup-required', 'An account that must set up two-factor may still confirm its password.', 'alan', [
            self::step('confirmPassword', 'POST', '/api/auth/confirm', ['password' => 'alan sample passphrase (fake)']),
        ]);
        $this->add('confirmPassword', 'throttled', 'Five wrong passwords in a minute, and the sixth try is refused with 429.', 'ada', [
            self::step('confirmPassword', 'POST', '/api/auth/confirm', ['password' => 'not the password at all'], options: ['repeat' => 5]),
            self::sample('confirmPassword'),
        ], sudo: false);
    }

    private function account(): void
    {
        $this->add('getAccount', 'default', 'The signed-in account, with its recovery codes left.', 'ada', [self::sample('getAccount')]);
        $this->add('getAccount', 'setup-required', 'An account that must set up two-factor reads its account.', 'alan', [self::sample('getAccount')]);
        $this->add('getAccount', 'pending-two-factor', 'An account with two-factor set up but not confirmed.', 'otto', [self::sample('getAccount')]);

        $secret = ['secret' => '<any:string>', 'uri' => '<any:string>'];
        $this->add('beginTwoFactor', 'default', 'A new TOTP secret, then the first code from it switches two-factor on and gives the recovery codes.', 'vera', [
            self::step('beginTwoFactor', 'POST', '/api/account/two-factor', normalize: $secret, capture: ['secret' => 'secret']),
            self::step('confirmTwoFactor', 'POST', '/api/account/two-factor/confirm', ['code' => '<totp:secret>'], normalize: ['recovery_codes.*' => '<any:string>']),
            self::sample('getAccount'),
        ]);
        $this->add('beginTwoFactor', 'already-on', 'Two-factor authentication is on already: turn it off first.', 'ada', [self::sample('beginTwoFactor')]);
        $this->add('beginTwoFactor', 'setup-required', 'An account that must set up two-factor does so, and is signed in fully then.', 'alan', [
            self::step('beginTwoFactor', 'POST', '/api/account/two-factor', normalize: $secret, capture: ['secret' => 'secret']),
            self::step('confirmTwoFactor', 'POST', '/api/account/two-factor/confirm', ['code' => '<totp:secret>'], normalize: ['recovery_codes.*' => '<any:string>']),
            self::sample('getSession'),
        ]);

        $this->add('confirmTwoFactor', 'default', 'The pending secret\'s current code confirms it.', 'otto', [
            self::step('confirmTwoFactor', 'POST', '/api/account/two-factor/confirm', ['code' => self::totp('otto')], normalize: ['recovery_codes.*' => '<any:string>']),
            self::sample('getAccount'),
        ]);
        $this->add('confirmTwoFactor', 'wrong-code', 'A wrong code is refused under "code".', 'otto', [self::sample('confirmTwoFactor')]);
        $this->add('confirmTwoFactor', 'invalid', 'A missing code is a validation error.', 'otto', [
            self::step('confirmTwoFactor', 'POST', '/api/account/two-factor/confirm', (object) []),
        ]);
        $this->add('confirmTwoFactor', 'throttled', 'Five wrong codes in a minute, and the sixth try is refused with 429.', 'otto', [
            self::sample('confirmTwoFactor', options: ['repeat' => 5]),
            self::step('confirmTwoFactor', 'POST', '/api/account/two-factor/confirm', ['code' => self::totp('otto')]),
        ]);

        $this->add('disableTwoFactor', 'default', 'Two-factor authentication off.', 'ada', [
            self::sample('disableTwoFactor'),
            self::sample('getAccount'),
        ]);
        $this->add('disableTwoFactor', 'required', 'The role requires two-factor authentication: it stays on.', 'ada', [
            self::step('updateTwoFactorPolicy', 'PUT', '/api/users/two-factor-policy', ['roles' => ['owner']]),
            self::sample('disableTwoFactor'),
        ]);

        $this->add('regenerateRecoveryCodes', 'default', 'Ten new recovery codes in place of the old ones.', 'ada', [
            self::sample('regenerateRecoveryCodes', ['recovery_codes.*' => '<any:string>']),
            self::sample('getAccount'),
        ]);
        $this->add('regenerateRecoveryCodes', 'off', 'Two-factor authentication is off: no codes to renew.', 'vera', [self::sample('regenerateRecoveryCodes')]);

        $this->add('changePassword', 'default', 'A new password: the session stays, with a new CSRF token, and the new password signs in.', 'ada', [
            self::sample('changePassword'),
            self::sample('getSession'),
            self::sample('logout'),
            self::step('login', 'POST', '/api/auth/login', ['username' => 'ada', 'password' => 'a new sample passphrase']),
        ]);
        $this->add('changePassword', 'wrong-password', 'A wrong current password is refused under "current_password".', 'ada', [
            self::step('changePassword', 'PUT', '/api/account/password', ['current_password' => 'not the password at all', 'password' => 'a new sample passphrase', 'password_confirmation' => 'a new sample passphrase']),
        ]);
        $this->add('changePassword', 'invalid', 'A new password too short, and not repeated the same.', 'ada', [
            self::step('changePassword', 'PUT', '/api/account/password', ['current_password' => self::ADA, 'password' => 'short', 'password_confirmation' => 'shorter']),
        ]);
        $this->add('changePassword', 'throttled', 'Five wrong current passwords in a minute, and the sixth try is refused with 429.', 'ada', [
            self::step('changePassword', 'PUT', '/api/account/password', ['current_password' => 'not the password at all', 'password' => 'a new sample passphrase', 'password_confirmation' => 'a new sample passphrase'], options: ['repeat' => 5]),
            self::sample('changePassword'),
        ]);
    }

    private function rules(): void
    {
        $this->add('listRules', 'default', 'Every rule, newest first.', 'ada', [self::sample('listRules')]);
        $this->add('listRules', 'viewer', 'A Viewer reads the rules too.', 'vera', [self::sample('listRules')]);
        $this->add('listRules', 'type', 'The temporary bans only.', 'ada', [self::step('listRules', 'GET', '/api/rules', query: ['type' => 'temporary_deny'])]);
        $this->add('listRules', 'ip', 'One address\'s rule, IPv6 written any way.', 'ada', [self::step('listRules', 'GET', '/api/rules', query: ['ip' => '2001:DB8:0::BAD'])]);
        $this->add('listRules', 'page', 'The second page of five.', 'ada', [self::step('listRules', 'GET', '/api/rules', query: ['page' => '2', 'per_page' => '5'])]);
        $this->add('listRules', 'invalid', 'An address that is not one, and a page too large.', 'ada', [
            self::step('listRules', 'GET', '/api/rules', query: ['ip' => 'nope']),
            self::step('listRules', 'GET', '/api/rules', query: ['per_page' => '500']),
        ]);

        $this->add('createRule', 'default', 'A ban for good; it is there afterwards.', 'ada', [
            self::sample('createRule'),
            self::step('getRule', 'GET', '/api/rules/192.0.2.44'),
        ]);
        $this->add('createRule', 'temporary-ipv6', 'A ban of an IPv6 address for an hour, the address written in full.', 'otto', [
            self::step('createRule', 'POST', '/api/rules', ['ip' => '2001:0db8:0000:0000:0000:0000:0000:0044', 'type' => 'deny', 'seconds' => 3600]),
            self::step('listRules', 'GET', '/api/rules', query: ['ip' => '2001:db8::44']),
        ]);
        $this->add('createRule', 'allow', 'An address let through.', 'ada', [
            self::step('createRule', 'POST', '/api/rules', ['ip' => '198.51.100.99', 'type' => 'allow']),
            self::sample('getDashboard'),
        ]);
        $this->add('createRule', 'exists', 'An address that has a rule already: 409.', 'ada', [
            self::step('createRule', 'POST', '/api/rules', ['ip' => '203.0.113.9', 'type' => 'deny']),
        ]);
        $this->add('createRule', 'invalid', 'An address that is not one, a type not offered, seconds out of range.', 'ada', [
            self::step('createRule', 'POST', '/api/rules', ['ip' => '999.0.0.1', 'type' => 'deny']),
            self::step('createRule', 'POST', '/api/rules', ['ip' => '192.0.2.44', 'type' => 'temporary_deny']),
            self::step('createRule', 'POST', '/api/rules', ['ip' => '192.0.2.44', 'type' => 'deny', 'seconds' => 0]),
        ]);

        $this->add('getRule', 'default', 'One rule.', 'ada', [self::sample('getRule')]);
        $this->add('getRule', 'temporary', 'A temporary ban, with the seconds left.', 'ada', [self::step('getRule', 'GET', '/api/rules/203.0.113.11')]);
        $this->add('getRule', 'ipv6', 'An IPv6 rule, the address written in full.', 'ada', [self::step('getRule', 'GET', '/api/rules/2001:db8:0:0:0:0:0:bad')]);
        $this->add('getRule', 'none', 'An address without a rule: 404.', 'ada', [self::step('getRule', 'GET', '/api/rules/192.0.2.99')]);

        $this->add('updateRule', 'default', 'A temporary ban turned into an allow; the rule reads so afterwards.', 'ada', [
            self::sample('updateRule'),
            self::step('getRule', 'GET', '/api/rules/203.0.113.12'),
        ]);
        $this->add('updateRule', 'new', 'An address without a rule gets one.', 'ada', [
            self::step('updateRule', 'PUT', '/api/rules/192.0.2.88', ['type' => 'deny', 'seconds' => 600]),
        ]);
        $this->add('updateRule', 'invalid-address', 'An address that is not one: 404.', 'ada', [
            self::step('updateRule', 'PUT', '/api/rules/999.0.0.1', ['type' => 'deny']),
        ]);
        $this->add('updateRule', 'invalid', 'A type not offered.', 'ada', [
            self::step('updateRule', 'PUT', '/api/rules/203.0.113.12', ['type' => 'maybe']),
        ]);

        $this->add('deleteRule', 'default', 'A ban lifted; the address has no rule afterwards.', 'ada', [
            self::sample('deleteRule'),
            self::step('getRule', 'GET', '/api/rules/203.0.113.9'),
            self::step('listAudit', 'GET', '/api/audit', query: ['resource' => 'rules', 'per_page' => '1']),
        ]);
        $this->add('deleteRule', 'keep-counters', 'A ban lifted without resetting the address\'s counters.', 'ada', [
            self::step('deleteRule', 'DELETE', '/api/rules/203.0.113.11', query: ['reset_counters' => '0']),
        ]);
        $this->add('deleteRule', 'none', 'An address without a rule: 404.', 'ada', [self::step('deleteRule', 'DELETE', '/api/rules/192.0.2.99')]);
    }

    private function logs(): void
    {
        $this->add('listLogs', 'default', 'The newest entries of the log.', 'ada', [self::sample('listLogs')]);
        $this->add('listLogs', 'filtered', 'Denials for scanner probes from one address.', 'ada', [
            self::step('listLogs', 'GET', '/api/logs', query: ['ip' => '1.0.0.50', 'action' => 'deny', 'reason' => 'scan_probe']),
        ]);
        $this->add('listLogs', 'period', 'One day, the second page of twenty.', 'vera', [
            self::step('listLogs', 'GET', '/api/logs', query: ['since' => '2026-11-28', 'until' => '2026-11-29T00:00:00+00:00', 'page' => '2', 'per_page' => '20']),
        ]);
        $this->add('listLogs', 'invalid', 'A date that is not one, and a reason not known.', 'ada', [
            self::step('listLogs', 'GET', '/api/logs', query: ['since' => 'tomorrow']),
            self::step('listLogs', 'GET', '/api/logs', query: ['reason' => 'nope']),
        ]);

        $this->add('listAudit', 'default', 'The newest entries of the audit log.', 'ada', [self::sample('listAudit')]);
        $this->add('listAudit', 'filtered', 'One actor\'s changes to the rules.', 'ada', [
            self::step('listAudit', 'GET', '/api/audit', query: ['actor' => 'OTT', 'resource' => 'rules']),
        ]);
        $this->add('listAudit', 'event', 'One event, in a period.', 'ada', [
            self::step('listAudit', 'GET', '/api/audit', query: ['event' => 'approvals.request', 'since' => '2026-11-30', 'until' => '2026-12-01T12:00:00+00:00']),
        ]);
        $this->add('listAudit', 'invalid', 'A resource not known, and a date that is not one.', 'ada', [
            self::step('listAudit', 'GET', '/api/audit', query: ['resource' => 'nope']),
            self::step('listAudit', 'GET', '/api/audit', query: ['until' => 'yesterday']),
        ]);

        $this->add('getDashboard', 'default', 'The week\'s figures and the setup.', 'ada', [self::sample('getDashboard')]);
        $this->add('getDashboard', 'viewer', 'A Viewer reads the dashboard too.', 'vera', [self::sample('getDashboard')]);
    }

    private function edge(): void
    {
        $this->add('getEdge', 'default', 'The edge firewall: Cloudflare on, its last sync.', 'ada', [self::sample('getEdge')]);
        $this->add('testEdgeProvider', 'default', 'The fake Cloudflare answers: the list holds three entries.', 'ada', [self::sample('testEdgeProvider')]);
        $this->add('testEdgeProvider', 'off', 'A provider that is not switched on.', 'ada', [self::step('testEdgeProvider', 'POST', '/api/edge/test/aws')]);
        $this->add('testEdgeProvider', 'throttled', 'Ten tests a minute, then 429.', 'ada', [
            self::sample('testEdgeProvider', options: ['repeat' => 10]),
            self::sample('testEdgeProvider'),
        ]);

        $this->add('syncEdge', 'default', 'A sync: the stray entry, which no ban asks for, is taken off; the bans there already stay.', 'ada', [
            self::sample('syncEdge'),
            self::sample('getEdge'),
            self::sample('getEdgeBlocklist'),
        ]);
        $this->add('syncEdge', 'off', 'No provider switched on: 422.', 'ada', [
            self::step('updateSettings', 'PUT', '/api/settings', ['values' => ['edge.drivers' => []], 'forget' => []]),
            self::sample('syncEdge'),
        ]);
        $this->add('syncEdge', 'throttled', 'Six syncs a minute, then 429.', 'ada', [
            self::sample('syncEdge', options: ['repeat' => 6]),
            self::sample('syncEdge'),
        ]);

        $this->add('getEdgeBlocklist', 'default', 'What Cloudflare should hold, and how it stands.', 'ada', [self::sample('getEdgeBlocklist')]);
        $this->add('getEdgeBlocklist', 'excluded', 'The bans kept off the edge, and why.', 'ada', [
            self::step('getEdgeBlocklist', 'GET', '/api/edge/blocklist/cloudflare', query: ['view' => 'excluded']),
        ]);
        $this->add('getEdgeBlocklist', 'search', 'A search, two to a page.', 'vera', [
            self::step('getEdgeBlocklist', 'GET', '/api/edge/blocklist/cloudflare', query: ['search' => '1.0.0', 'per_page' => '2']),
        ]);
        $this->add('getEdgeBlocklist', 'off', 'A provider that is not switched on: 404.', 'ada', [self::step('getEdgeBlocklist', 'GET', '/api/edge/blocklist/aws')]);
        $this->add('getEdgeBlocklist', 'invalid', 'A view not offered.', 'ada', [
            self::step('getEdgeBlocklist', 'GET', '/api/edge/blocklist/cloudflare', query: ['view' => 'nope']),
        ]);

        $this->add('addToEdgeBlocklist', 'default', 'An address banned, for the edge; it is a rule afterwards.', 'ada', [
            self::sample('addToEdgeBlocklist'),
            self::step('getRule', 'GET', '/api/rules/1.0.0.80'),
        ]);
        $this->add('addToEdgeBlocklist', 'exists', 'An address with a rule already: 409.', 'ada', [
            self::step('addToEdgeBlocklist', 'POST', '/api/edge/blocklist', ['ip' => '1.0.0.50']),
        ]);
        $this->add('addToEdgeBlocklist', 'invalid', 'A range, and an address that is not one.', 'ada', [
            self::step('addToEdgeBlocklist', 'POST', '/api/edge/blocklist', ['ip' => '1.0.0.0/24']),
            self::step('addToEdgeBlocklist', 'POST', '/api/edge/blocklist', ['ip' => 'nope']),
        ]);
        $this->add('addToEdgeBlocklist', 'throttled', 'Adding and removing share 30 a minute: after 30 adds, both are refused with 429.', 'ada', [
            self::step('addToEdgeBlocklist', 'POST', '/api/edge/blocklist', ['ip' => '1.0.0.50'], options: ['repeat' => 30]),
            self::sample('addToEdgeBlocklist'),
            self::sample('removeFromEdgeBlocklist'),
        ]);

        $this->add('removeFromEdgeBlocklist', 'default', 'A ban lifted and taken off the edge.', 'ada', [
            self::sample('removeFromEdgeBlocklist'),
            self::step('getRule', 'GET', '/api/rules/1.0.0.50'),
        ]);
        $this->add('removeFromEdgeBlocklist', 'keep-ban', 'Kept off the edge, the ban kept: the address joins never_block.', 'ada', [
            self::step('removeFromEdgeBlocklist', 'POST', '/api/edge/blocklist/remove', ['addresses' => ['1.0.0.51', '1.0.0.99'], 'keep_ban' => true]),
            self::step('getEdgeBlocklist', 'GET', '/api/edge/blocklist/cloudflare', query: ['view' => 'excluded']),
        ]);
        $this->add('removeFromEdgeBlocklist', 'invalid', 'An address that is not one, named by its index.', 'ada', [
            self::step('removeFromEdgeBlocklist', 'POST', '/api/edge/blocklist/remove', ['addresses' => ['1.0.0.50', 'nope'], 'keep_ban' => false]),
        ]);

        $this->add('listEdgeRanges', 'default', 'The ranges each edge network connects from.', 'ada', [self::sample('listEdgeRanges')]);
        $this->add('getEdgeRanges', 'default', 'One edge network\'s ranges, two to a page.', 'ada', [self::sample('getEdgeRanges')]);
        $this->add('getEdgeRanges', 'search', 'A search among Cloudflare\'s ranges.', 'ada', [
            self::step('getEdgeRanges', 'GET', '/api/edge/ranges/cloudflare', query: ['search' => '2606']),
        ]);
        $this->add('getEdgeRanges', 'invalid', 'A page size out of range.', 'ada', [
            self::step('getEdgeRanges', 'GET', '/api/edge/ranges/cloudflare', query: ['per_page' => '0']),
        ]);
        $this->add('checkEdgeRange', 'default', 'An address inside Cloudflare\'s ranges.', 'ada', [self::sample('checkEdgeRange')]);
        $this->add('checkEdgeRange', 'outside', 'An address outside them.', 'ada', [
            self::step('checkEdgeRange', 'GET', '/api/edge/ranges/cloudflare/check', query: ['ip' => '192.0.2.1']),
        ]);
        $this->add('checkEdgeRange', 'invalid', 'An address that is not one.', 'ada', [
            self::step('checkEdgeRange', 'GET', '/api/edge/ranges/cloudflare/check', query: ['ip' => 'nope']),
        ]);

        $this->add('addEdgeRanges', 'default', 'A range added by hand; the list says so.', 'ada', [
            self::sample('addEdgeRanges'),
            self::step('checkEdgeRange', 'GET', '/api/edge/ranges/cloudflare/check', query: ['ip' => '1.0.0.1']),
        ]);
        $this->add('addEdgeRanges', 'invalid', 'A range that is not one.', 'ada', [
            self::step('addEdgeRanges', 'POST', '/api/edge/ranges/cloudflare', ['ranges' => ['nope']]),
        ]);
        $this->add('addEdgeRanges', 'throttled', 'Adding, removing and resetting share 30 a minute: after 30 adds, all three are refused with 429.', 'ada', [
            self::sample('addEdgeRanges'),
            self::sample('addEdgeRanges', options: ['repeat' => 29]),
            self::sample('addEdgeRanges'),
            self::sample('removeEdgeRanges'),
            self::sample('resetEdgeRanges'),
        ]);
        $this->add('removeEdgeRanges', 'default', 'A range taken out.', 'ada', [
            self::sample('removeEdgeRanges'),
            self::step('getEdgeRanges', 'GET', '/api/edge/ranges/cloudflare', query: ['search' => '173.245']),
        ]);
        $this->add('removeEdgeRanges', 'invalid', 'A range that is not one.', 'ada', [
            self::step('removeEdgeRanges', 'DELETE', '/api/edge/ranges/cloudflare', ['ranges' => ['nope']]),
        ]);
        $this->add('resetEdgeRanges', 'default', 'A range added, then back to the ranges Shieldon ships.', 'ada', [
            self::sample('addEdgeRanges'),
            self::sample('resetEdgeRanges'),
        ]);
        $this->add('refreshEdgeRanges', 'default', 'Cloudflare\'s published list (the fake one) in place of the copy.', 'ada', [
            self::sample('refreshEdgeRanges'),
            self::step('getEdgeRanges', 'GET', '/api/edge/ranges/cloudflare'),
        ]);
        $this->add('refreshEdgeRanges', 'unpublished', 'Google publishes no list: 422.', 'ada', [
            self::step('refreshEdgeRanges', 'POST', '/api/edge/ranges/google/refresh'),
        ]);
        $this->add('refreshEdgeRanges', 'unavailable', 'AWS\'s published list cannot be fetched (the fake answers 503): 502, the copy kept.', 'ada', [
            self::step('refreshEdgeRanges', 'POST', '/api/edge/ranges/aws/refresh'),
            self::step('getEdgeRanges', 'GET', '/api/edge/ranges/aws', query: ['per_page' => '1']),
        ]);
        $this->add('refreshEdgeRanges', 'throttled', 'Six refreshes a minute, then 429.', 'ada', [
            self::step('refreshEdgeRanges', 'POST', '/api/edge/ranges/google/refresh', options: ['repeat' => 6]),
            self::step('refreshEdgeRanges', 'POST', '/api/edge/ranges/google/refresh'),
        ]);
    }

    private function components(): void
    {
        $version = ['version' => 'version'];
        $read = self::step('getPipeline', 'GET', '/api/components', normalize: self::VERSION, capture: $version);

        $this->add('getPipeline', 'default', 'The pipeline: the stages in order, two components, the findings.', 'ada', [self::sample('getPipeline', self::VERSION)]);
        $this->add('getPipeline', 'viewer', 'A Viewer reads the pipeline too.', 'vera', [self::sample('getPipeline', self::VERSION)]);

        $this->add('createComponent', 'default', 'A new component, switched off; the pipeline lists it.', 'ada', [
            self::sample('createComponent'),
            self::sample('getPipeline', self::VERSION),
        ]);
        $this->add('createComponent', 'invalid', 'A condition that does not fit, named by its index.', 'ada', [
            self::step('createComponent', 'POST', '/api/components', ['name' => 'Broken', 'match' => 'all', 'action' => 'deny', 'conditions' => [['field' => 'path', 'operator' => 'prefix', 'value' => 'no-slash']]]),
            self::step('createComponent', 'POST', '/api/components', ['name' => '', 'match' => 'some', 'action' => 'deny', 'conditions' => []]),
        ]);

        $this->add('arrangePipeline', 'default', 'A new order against the version read: stored, and the pipeline reads so.', 'ada', [
            $read,
            self::step('arrangePipeline', 'PUT', '/api/components/pipeline', ['order' => ['ip', 'rule_list', 'component:1', 'trusted_bots', 'honeypot', 'probes', 'user_agent', 'header', 'rdns', 'component:2', 'frequency', 'cookie', 'referer', 'multi_session', 'session_limit'], 'disabled' => [], 'version' => '<capture:version>'], normalize: self::VERSION),
            self::sample('getPipeline', self::VERSION),
        ]);
        $this->add('arrangePipeline', 'stale', 'Against a version that is not the pipeline\'s any more: 409, stale.', 'ada', [
            self::step('arrangePipeline', 'PUT', '/api/components/pipeline', ['order' => self::ORDER, 'disabled' => [], 'version' => 'stale']),
        ]);
        $this->add('arrangePipeline', 'invalid', 'A stage that does not exist.', 'ada', [
            self::step('arrangePipeline', 'PUT', '/api/components/pipeline', ['order' => ['ip', 'nope'], 'disabled' => []]),
        ]);
        $this->add('arrangePipeline', 'all-off', 'Every stage off: stored in sudo mode, with the findings that say what it loosens.', 'ada', [
            self::step('arrangePipeline', 'PUT', '/api/components/pipeline', ['order' => self::ORDER, 'disabled' => self::ORDER], normalize: self::VERSION),
        ]);
        $this->add('arrangePipeline', 'loosens', 'The stored rules switched off while bans are on loosens the firewall: 423 out of sudo mode.', 'ada', [
            self::step('arrangePipeline', 'PUT', '/api/components/pipeline', ['order' => self::ORDER, 'disabled' => ['rule_list', 'frequency']]),
        ], sudo: false);

        $this->add('resetPipeline', 'default', 'Back to the configuration\'s pipeline.', 'ada', [
            $read,
            self::step('resetPipeline', 'DELETE', '/api/components/pipeline', ['version' => '<capture:version>'], normalize: self::VERSION),
        ]);
        $this->add('resetPipeline', 'stale', 'Against a version that is not the pipeline\'s any more: 409, stale.', 'ada', [
            self::step('resetPipeline', 'DELETE', '/api/components/pipeline', ['version' => 'stale']),
        ]);
        $this->add('resetPipeline', 'invalid', 'A version that is not a string.', 'ada', [
            self::step('resetPipeline', 'DELETE', '/api/components/pipeline', ['version' => 42]),
        ]);
        $this->add('resetPipeline', 'tightens', 'A reset that loosens nothing needs no sudo mode.', 'ada', [self::sample('resetPipeline', self::VERSION)], sudo: false);

        $this->add('checkPipeline', 'default', 'The findings for an order, nothing stored.', 'vera', [self::sample('checkPipeline')]);
        $this->add('checkPipeline', 'findings', 'An allow component before the bans, and the stored rules off.', 'ada', [
            self::step('checkPipeline', 'POST', '/api/components/pipeline/check', ['order' => self::ORDER, 'disabled' => ['rule_list']]),
        ]);
        $this->add('checkPipeline', 'invalid', 'No order at all.', 'ada', [
            self::step('checkPipeline', 'POST', '/api/components/pipeline/check', ['order' => 'ip']),
        ]);
        $this->add('checkPipeline', 'throttled', '120 checks a minute, then 429.', 'ada', [
            self::sample('checkPipeline', options: ['repeat' => 120]),
            self::sample('checkPipeline'),
        ]);

        $this->add('trialPipeline', 'default', 'A probe for /.env: the stage that decides, and the ban it would ask for.', 'ada', [self::sample('trialPipeline')]);
        $this->add('trialPipeline', 'component', 'A request a component denies.', 'ada', [
            self::step('trialPipeline', 'POST', '/api/components/trial', ['ip' => '203.0.113.77', 'method' => 'GET', 'path' => '/old-admin/index.php', 'user_agent' => 'Mozilla/5.0', 'headers' => ['accept-language' => 'en']]),
        ]);
        $this->add('trialPipeline', 'allowed', 'An address the rules let through.', 'ada', [
            self::step('trialPipeline', 'POST', '/api/components/trial', ['ip' => '198.51.100.7', 'method' => 'GET', 'path' => '/', 'user_agent' => 'Mozilla/5.0', 'headers' => (object) []]),
        ]);
        $this->add('trialPipeline', 'invalid', 'An address that is not one, and a header name that cannot be one.', 'ada', [
            self::step('trialPipeline', 'POST', '/api/components/trial', ['ip' => 'nope', 'path' => '/']),
            self::step('trialPipeline', 'POST', '/api/components/trial', ['ip' => '203.0.113.77', 'path' => '/', 'headers' => ['bad header' => 'x']]),
        ]);
        $this->add('trialPipeline', 'throttled', '60 trials a minute, then 429.', 'ada', [
            self::sample('trialPipeline', options: ['repeat' => 60]),
            self::sample('trialPipeline'),
        ]);

        $this->add('getProbes', 'default', 'The scanner probes\' groups and what they catch.', 'ada', [self::sample('getProbes')]);
        $this->add('testProbe', 'default', 'A path the probes catch.', 'ada', [self::sample('testProbe')]);
        $this->add('testProbe', 'missed', 'A path they let through.', 'ada', [
            self::step('testProbe', 'POST', '/api/components/probes/test', ['path' => '/products/42', 'method' => 'GET']),
        ]);
        $this->add('testProbe', 'invalid', 'A path without the leading slash.', 'ada', [
            self::step('testProbe', 'POST', '/api/components/probes/test', ['path' => 'no-slash']),
        ]);
        $this->add('testProbe', 'throttled', '60 tests a minute, then 429.', 'ada', [
            self::sample('testProbe', options: ['repeat' => 60]),
            self::sample('testProbe'),
        ]);

        $this->add('updateComponent', 'default', 'A component changed; the pipeline reads so.', 'ada', [
            self::sample('updateComponent'),
            self::sample('getPipeline', self::VERSION),
        ]);
        $this->add('updateComponent', 'none', 'A component that does not exist: 404.', 'ada', [
            self::step('updateComponent', 'PUT', '/api/components/999', self::COMPONENT_2),
        ]);
        $this->add('updateComponent', 'stale', 'Against a version that is not the pipeline\'s any more: 409, stale.', 'ada', [
            self::step('updateComponent', 'PUT', '/api/components/2', [...self::COMPONENT_2, 'version' => 'stale']),
        ]);
        $this->add('updateComponent', 'invalid', 'A condition that does not fit, named by its index.', 'ada', [
            self::step('updateComponent', 'PUT', '/api/components/2', [...self::COMPONENT_2, 'conditions' => [['field' => 'method', 'operator' => 'equals', 'value' => 'FETCH']]]),
        ]);
        $this->add('updateComponent', 'loosens', 'The first stage, switched on, made to allow: it skips the bans, 423 out of sudo mode.', 'ada', [
            self::step('updateComponent', 'PUT', '/api/components/1', ['name' => 'Old admin paths', 'description' => '', 'match' => 'any', 'action' => 'allow', 'conditions' => [['field' => 'path', 'operator' => 'prefix', 'value' => '/old-admin', 'header' => null, 'negate' => false]]]),
        ], sudo: false);

        $this->add('deleteComponent', 'default', 'A component deleted; the pipeline lists it no more.', 'ada', [
            self::sample('deleteComponent'),
            self::sample('getPipeline', self::VERSION),
        ]);
        $this->add('deleteComponent', 'none', 'A component that does not exist: 404.', 'ada', [self::step('deleteComponent', 'DELETE', '/api/components/999')]);
        $this->add('deleteComponent', 'stale', 'Against a version that is not the pipeline\'s any more: 409, stale.', 'ada', [
            self::step('deleteComponent', 'DELETE', '/api/components/2', ['version' => 'stale']),
        ]);
        $this->add('deleteComponent', 'invalid', 'A version too long.', 'ada', [
            self::step('deleteComponent', 'DELETE', '/api/components/2', ['version' => str_repeat('0', 65)]),
        ]);
    }

    private function settings(): void
    {
        $this->add('getSettings', 'default', 'Every setting, with its value, default and constraints.', 'ada', [self::sample('getSettings')]);
        $this->add('getSettings', 'viewer', 'A Viewer reads them too.', 'vera', [self::sample('getSettings')]);
        $this->add('updateSettings', 'default', 'A setting changed, another back to its default; the settings read so.', 'ada', [
            self::step('updateSettings', 'PUT', '/api/settings', ['values' => ['captcha.driver' => 'image', 'logs.retention_days' => 30], 'forget' => ['pages.contact_url']]),
            self::sample('getDashboard'),
        ]);
        $this->add('updateSettings', 'credential', 'A credential changed in sudo mode.', 'ada', [
            self::step('updateSettings', 'PUT', '/api/settings', ['values' => ['edge.providers.cloudflare.api_token' => 'cf-token-another-fake-value-0000000000'], 'forget' => []]),
        ]);
        $this->add('updateSettings', 'credential-sudo', 'A credential changed out of sudo mode: 423.', 'ada', [
            self::step('updateSettings', 'PUT', '/api/settings', ['values' => ['edge.providers.cloudflare.api_token' => 'cf-token-another-fake-value-0000000000'], 'forget' => []]),
        ], sudo: false);
        $this->add('updateSettings', 'invalid', 'A value not offered, a key not known, a key the pipeline page changes.', 'ada', [
            self::step('updateSettings', 'PUT', '/api/settings', ['values' => ['captcha.driver' => 'nope'], 'forget' => []]),
            self::step('updateSettings', 'PUT', '/api/settings', ['values' => ['nope.nope' => 1], 'forget' => []]),
            self::step('updateSettings', 'PUT', '/api/settings', ['values' => ['pipeline.order' => ['ip']], 'forget' => []]),
        ]);

        $this->add('getSystem', 'default', 'The System page: its rows, storage and health checks are the runtime\'s; whether the network checks ran is not.', 'ada', [self::sample('getSystem', self::SYSTEM)]);
        $this->add('runNetworkChecks', 'default', 'The health checks with the network calls, the fake Cloudflare answering.', 'ada', [self::sample('runNetworkChecks', self::SYSTEM)]);
        $this->add('runNetworkChecks', 'throttled', 'Three runs a minute, then 429.', 'ada', [
            self::sample('runNetworkChecks', self::SYSTEM, ['repeat' => 3]),
            self::sample('runNetworkChecks'),
        ]);

        $upload = self::step('uploadLogo', 'POST', '/api/logo', options: ['multipart' => self::logo()]);
        $this->add('uploadLogo', 'default', 'A PNG logo; the shell and the logo route serve it, cached for good at the URL that names its version.', 'ada', [
            $upload,
            self::sample('getShellHome'),
            self::sample('getLogo'),
            self::step('getLogo', 'GET', '/logo', query: ['v' => substr(hash('sha256', LogoFiles::png()), 0, 16)]),
        ]);
        $this->add('uploadLogo', 'invalid', 'A file that is not an image.', 'ada', [
            self::step('uploadLogo', 'POST', '/api/logo', options: ['multipart' => self::logo('logo.txt', 'not an image')]),
        ]);
        $this->add('deleteLogo', 'default', 'The logo taken away: Shieldon\'s own again.', 'ada', [
            $upload,
            self::sample('deleteLogo'),
            self::sample('getLogo'),
        ]);
        $this->add('deleteLogo', 'none', 'No logo to take away: the same answer.', 'ada', [self::sample('deleteLogo')]);
        $this->add('getLogo', 'default', 'No logo uploaded: 404.', 'ada', [self::sample('getLogo')]);
    }

    private function keys(): void
    {
        $this->add('listApiKeys', 'default', 'Every key, newest first, with the scopes a key may hold.', 'ada', [self::sample('listApiKeys')]);
        $this->add('listApiKeys', 'operator', 'An Operator sees the same keys, and may grant less.', 'otto', [self::sample('listApiKeys')]);

        $this->add('createApiKey', 'default', 'A new key: its token is shown once.', 'ada', [
            self::sample('createApiKey', ['data.prefix' => '<any:string>', 'token' => '<any:string>']),
            self::sample('listApiKeys', ['data.0.prefix' => '<any:string>']),
        ]);
        $this->add('createApiKey', 'agent', 'A key whose writes wait for a person, limited to some addresses.', 'ada', [
            self::step('createApiKey', 'POST', '/api/api-keys', ['name' => 'agent', 'scopes' => ['rules:view', 'rules:create'], 'expires_in_days' => 7, 'allowed_ips' => ['198.51.100.0/24', '2001:db8:1::10'], 'rate_limit' => 20, 'requires_approval' => true, 'bans_per_hour' => 3], normalize: ['data.prefix' => '<any:string>', 'token' => '<any:string>']),
        ]);
        $this->add('createApiKey', 'invalid', 'A scope the API does not serve, and a key that never expires made by an Operator.', 'otto', [
            self::step('createApiKey', 'POST', '/api/api-keys', ['name' => 'too much', 'scopes' => ['users:view']]),
            self::step('createApiKey', 'POST', '/api/api-keys', ['name' => 'forever', 'scopes' => ['rules:view'], 'never_expires' => true]),
        ]);
        $this->add('createApiKey', 'throttled', 'Ten tries a minute, then 429.', 'ada', [
            self::step('createApiKey', 'POST', '/api/api-keys', ['name' => '', 'scopes' => []], options: ['repeat' => 10]),
            self::sample('createApiKey'),
        ]);

        $this->add('revokeApiKey', 'default', 'A key revoked; the list holds it no more.', 'ada', [
            self::sample('revokeApiKey'),
            self::sample('listApiKeys'),
        ]);
        $this->add('revokeApiKey', 'none', 'A key that does not exist: 404.', 'ada', [self::step('revokeApiKey', 'DELETE', '/api/api-keys/999')]);

        $this->add('getApiDocs', 'default', 'What the REST API and the MCP server offer, and how to reach them.', 'ada', [self::sample('getApiDocs', self::DOCS)]);
        $this->add('getApiDocs', 'locale', 'The same, in Traditional Chinese.', 'ada', [self::step('getApiDocs', 'GET', '/api/docs', query: ['locale' => 'zh_TW'], normalize: self::DOCS)]);
        $this->add('getRestOpenApi', 'default', 'The REST API\'s OpenAPI document (a later phase: any object).', 'ada', [self::sample('getRestOpenApi', ['' => '<any:object>'])]);
    }

    private function approvals(): void
    {
        $this->add('listApprovals', 'default', 'The requests waiting for a person.', 'ada', [self::sample('listApprovals')]);
        $this->add('listApprovals', 'all', 'Every request, decided ones too.', 'vera', [self::step('listApprovals', 'GET', '/api/approvals', query: ['status' => 'all'])]);
        $this->add('listApprovals', 'invalid', 'A status not offered.', 'ada', [self::step('listApprovals', 'GET', '/api/approvals', query: ['status' => 'nope'])]);

        $this->add('approveApproval', 'default', 'A ban approved: done at once, as the key asked.', 'ada', [
            self::sample('approveApproval'),
            self::step('getRule', 'GET', '/api/rules/1.0.0.70'),
        ]);
        $this->add('approveApproval', 'decided', 'A request decided already: 409.', 'ada', [self::step('approveApproval', 'POST', '/api/approvals/1/approve')]);
        $this->add('approveApproval', 'none', 'A request that does not exist: 404.', 'ada', [self::step('approveApproval', 'POST', '/api/approvals/999/approve')]);
        $this->add('approveApproval', 'revoked', 'The key that asked has been revoked since: 422, and the request failed.', 'ada', [
            self::step('revokeApiKey', 'DELETE', '/api/api-keys/1'),
            self::sample('approveApproval'),
        ]);
        $this->add('approveApproval', 'throttled', 'Approving and rejecting share 60 a minute: after 60, both are refused with 429.', 'ada', [
            self::step('rejectApproval', 'POST', '/api/approvals/999/reject', options: ['repeat' => 60]),
            self::sample('approveApproval'),
            self::sample('rejectApproval'),
        ]);

        $this->add('rejectApproval', 'default', 'A request rejected: nothing done.', 'otto', [
            self::sample('rejectApproval'),
            self::step('listApprovals', 'GET', '/api/approvals', query: ['status' => 'all']),
        ]);
        $this->add('rejectApproval', 'decided', 'A request decided already: 409.', 'ada', [self::step('rejectApproval', 'POST', '/api/approvals/2/reject')]);
        $this->add('rejectApproval', 'none', 'A request that does not exist: 404.', 'ada', [self::step('rejectApproval', 'POST', '/api/approvals/999/reject')]);
    }

    private function users(): void
    {
        $this->add('listUsers', 'default', 'Every account, the roles\' presets and the two-factor policy.', 'ada', [self::sample('listUsers')]);

        $this->add('createUser', 'default', 'A new account; it signs in with its password.', 'ada', [
            self::sample('createUser'),
            self::sample('listUsers'),
            self::sample('logout'),
            self::step('login', 'POST', '/api/auth/login', ['username' => 'carol', 'password' => 'carol sample passphrase']),
        ]);
        $this->add('createUser', 'custom', 'A Viewer with permissions of its own.', 'ada', [
            self::step('createUser', 'POST', '/api/users', ['username' => 'dave', 'name' => '', 'password' => 'dave sample passphrase', 'role' => 'viewer', 'permissions' => ['dashboard:view', 'logs:view']]),
        ]);
        $this->add('createUser', 'invalid', 'A username taken, a password too short, a permission not known.', 'ada', [
            self::step('createUser', 'POST', '/api/users', ['username' => 'vera', 'password' => 'vera sample passphrase 2', 'role' => 'viewer']),
            self::step('createUser', 'POST', '/api/users', ['username' => 'erin', 'password' => 'short', 'role' => 'viewer']),
            self::step('createUser', 'POST', '/api/users', ['username' => 'erin', 'password' => 'erin sample passphrase', 'role' => 'viewer', 'permissions' => ['nope:view']]),
        ]);

        $this->add('updateTwoFactorPolicy', 'default', 'Owners and Admins must use two-factor authentication.', 'ada', [
            self::sample('updateTwoFactorPolicy'),
            self::sample('listUsers'),
        ]);
        $this->add('updateTwoFactorPolicy', 'invalid', 'A role that does not exist.', 'ada', [
            self::step('updateTwoFactorPolicy', 'PUT', '/api/users/two-factor-policy', ['roles' => ['nope']]),
        ]);

        $this->add('updateUser', 'default', 'A Viewer made an Operator.', 'ada', [self::sample('updateUser')]);
        $this->add('updateUser', 'custom', 'A Viewer given permissions of its own.', 'ada', [
            self::step('updateUser', 'PUT', '/api/users/5', ['name' => 'Nora Logs', 'role' => 'viewer', 'permissions' => ['logs:view']]),
        ]);
        $this->add('updateUser', 'none', 'An account that does not exist: 404.', 'ada', [
            self::step('updateUser', 'PUT', '/api/users/999', ['name' => 'Nobody', 'role' => 'viewer']),
        ]);
        $this->add('updateUser', 'last-owner', 'The last Owner cannot be given another role.', 'ada', [
            self::step('updateUser', 'PUT', '/api/users/1', ['name' => 'Ada Admin', 'role' => 'admin']),
        ]);

        $this->add('deleteUser', 'default', 'An account deleted; the list holds it no more.', 'ada', [
            self::sample('deleteUser'),
            self::sample('listUsers'),
        ]);
        $this->add('deleteUser', 'keys', 'An account deleted with its API keys.', 'ada', [
            self::step('deleteUser', 'DELETE', '/api/users/3'),
            self::sample('listApiKeys'),
        ]);
        $this->add('deleteUser', 'none', 'An account that does not exist: 404.', 'ada', [self::step('deleteUser', 'DELETE', '/api/users/999')]);
        $this->add('deleteUser', 'last-owner', 'The last Owner cannot be deleted.', 'ada', [self::step('deleteUser', 'DELETE', '/api/users/1')]);

        $this->add('setUserPassword', 'default', 'A new password for an account; it signs in with it.', 'ada', [
            self::sample('setUserPassword'),
            self::sample('logout'),
            self::step('login', 'POST', '/api/auth/login', ['username' => 'vera', 'password' => 'vera new sample passphrase']),
        ]);
        $this->add('setUserPassword', 'invalid', 'A password too short.', 'ada', [
            self::step('setUserPassword', 'PUT', '/api/users/4/password', ['password' => 'short']),
        ]);
        $this->add('setUserPassword', 'none', 'An account that does not exist: 404.', 'ada', [
            self::step('setUserPassword', 'PUT', '/api/users/999/password', ['password' => 'nobody sample passphrase']),
        ]);

        $this->add('resetUserTwoFactor', 'default', 'An account\'s two-factor setup cleared.', 'ada', [
            self::sample('resetUserTwoFactor'),
            self::sample('listUsers'),
        ]);
        $this->add('resetUserTwoFactor', 'none', 'An account that does not exist: 404.', 'ada', [self::step('resetUserTwoFactor', 'DELETE', '/api/users/999/two-factor')]);
    }

    private function pages(): void
    {
        $this->add('getShellHome', 'default', 'The dashboard\'s page: the shell, with the bootstrap.', 'ada', [self::sample('getShellHome')]);
        $this->add('getShellPage', 'default', 'A page of the panel: the same shell.', 'ada', [self::sample('getShellPage')]);
        $this->add('getShellPage', 'nested', 'A page whose path holds slashes.', 'vera', [self::step('getShellPage', 'GET', '/edge/blocklist/cloudflare')]);
    }

    /**
     * What each page of contracts/panel/screenshots/pages.json asks for as
     * it loads, exactly as the frontend asks (its queries included), on the
     * fresh seed: the screenshot harness's mock server answers from these,
     * and a port's server answers them alike, so both screenshots match.
     * The session and then the page's own data, as ada (a guest for the
     * login page).
     */
    private function screens(): void
    {
        $session = self::sample('getSession');
        $page = static fn (string $path): array => self::step('getShellPage', 'GET', $path);
        $get = static fn (string $operationId, string $path, array $query = [], array $normalize = []): array => self::step($operationId, 'GET', $path, query: $query, normalize: $normalize);
        $list = ['page' => '1', 'per_page' => '25'];
        $what = 'What the %s page asks for as it loads, as the frontend asks it: the screenshots\' data.';

        $this->add('getLoginPage', 'screen-login', sprintf($what, 'login'), null, [self::sample('getLoginPage'), $session]);
        $this->add('getShellHome', 'screen-dashboard', sprintf($what, 'dashboard'), 'ada', [
            self::sample('getShellHome'), $session, $get('getDashboard', '/api/dashboard'), $get('getEdge', '/api/edge'),
        ]);

        $screens = [
            'rules' => ['/rules', [$get('listRules', '/api/rules', $list)]],
            'logs' => ['/logs', [$get('listLogs', '/api/logs', $list)]],
            'audit' => ['/audit', [$get('listAudit', '/api/audit', $list)]],
            'components' => ['/components', [
                $get('getPipeline', '/api/components', normalize: self::VERSION),
                $get('getProbes', '/api/components/probes'),
                $get('getSettings', '/api/settings'),
            ]],
            'settings' => ['/settings', [$get('getSettings', '/api/settings')]],
            'system' => ['/system', [$get('getSystem', '/api/system', normalize: self::SYSTEM)]],
            'edge' => ['/edge', [$get('getEdge', '/api/edge'), $get('listEdgeRanges', '/api/edge/ranges'), $get('getSettings', '/api/settings')]],
            'edge-blocklist' => ['/edge/blocklist/cloudflare', [$get('getEdgeBlocklist', '/api/edge/blocklist/cloudflare', [...$list, 'view' => 'held'])]],
            'edge-ranges' => ['/edge/ranges/cloudflare', [$get('getEdgeRanges', '/api/edge/ranges/cloudflare', ['page' => '1', 'per_page' => '50'])]],
            'account' => ['/account', [$get('getAccount', '/api/account')]],
            'users' => ['/users', [$get('listUsers', '/api/users')]],
            'api-keys' => ['/api-keys', [$get('listApiKeys', '/api/api-keys')]],
            'api-docs' => ['/api-docs', [
                $get('getApiDocs', '/api/docs', ['locale' => 'en'], self::DOCS),
                $get('getRestOpenApi', '/api/docs/openapi.json', ['locale' => 'en'], ['' => '<any:object>']),
            ]],
            'approvals' => ['/approvals', [$get('listApprovals', '/api/approvals', [...$list, 'status' => 'pending'])]],
        ];

        foreach ($screens as $name => [$path, $steps]) {
            $this->add('getShellPage', 'screen-'.$name, sprintf($what, str_replace('-', ' ', $name)), 'ada', [$page($path), $session, ...$steps]);
        }
    }

    /**
     * A case in the form a case file has, read back: objects as stdClass.
     *
     * @param  array<string, mixed>  $case
     */
    public static function decoded(array $case): stdClass
    {
        $steps = [];

        foreach ($case['steps'] as $step) {
            unset($step['normalize']);
            $steps[] = $step;
        }

        $object = json_decode((string) json_encode([...$case, 'steps' => $steps], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), false, 512, JSON_THROW_ON_ERROR);

        return $object instanceof stdClass ? $object : throw new RuntimeException('A case is an object.');
    }
}
