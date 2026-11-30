<?php

declare(strict_types=1);

use SMF\API\ApiException;
use SMF\API\ApiKeys;
use SMF\API\Authenticator;
use SMF\API\Request;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

require_once __DIR__ . '/Environment.php';

#[Test]
#[Covers(Authenticator::class)]
final class AuthenticatorTest
{
    /** A fully activated member row as loadMember() would read it (DB returns strings). */
    private const MEMBER = [
        'id_member'         => '5',
        'member_name'       => 'alice',
        'real_name'         => 'Alice',
        'email_address'     => 'alice@example.test',
        'id_group'          => '2',
        'id_post_group'     => '4',
        'additional_groups' => '',
        'is_activated'      => '1',
        'warning'           => '0',
    ];

    public function rejectsARequestWithoutAkey(): void
    {
        Environment::reset();

        $exception = $this->authenticateFailure(Environment::request());

        Assert::same($exception->getStatusCode(), 401);
        Assert::same($exception->getMessage(), 'Missing API key');
    }

    public function rejectsAnUnknownKey(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([['hash' => ApiKeys::hash('good-token'), 'member' => 5]]);

        $exception = $this->authenticateFailure(
            Environment::request('GET', [], [], ['X-Api-Key' => 'wrong-token'])
        );

        Assert::same($exception->getStatusCode(), 401);
        Assert::same($exception->getMessage(), 'Invalid API key');
    }

    public function acceptsAvalidKeyAndRebuildsTheUserContext(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([['hash' => ApiKeys::hash('secret-token'), 'member' => 5]]);
        $GLOBALS['api_rows']                = [self::MEMBER];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token']));

        Assert::same($auth->id(), 5);
        Assert::same($auth->member()['member_name'], 'alice');
        Assert::false($auth->isAdmin());

        Assert::same($GLOBALS['user_info']['id'], 5);
        Assert::same($GLOBALS['user_info']['username'], 'alice');
        Assert::same($GLOBALS['user_info']['name'], 'Alice');
        Assert::same($GLOBALS['user_info']['email'], 'alice@example.test');
        Assert::same($GLOBALS['user_info']['groups'], [2, 4]);
        Assert::false($GLOBALS['user_info']['is_guest']);
        Assert::false($GLOBALS['user_info']['possibly_robot']);
        Assert::false($GLOBALS['user_info']['can_manage_boards']);
        Assert::same($GLOBALS['api_build_query_board'], 5);
        Assert::true($GLOBALS['api_load_permissions']);
    }

    public function buildsTheGroupListFromPrimaryPostAndAdditionalGroups(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([['hash' => ApiKeys::hash('secret-token'), 'member' => 5]]);

        // Duplicate primary group, an empty entry, and the admin group (1).
        $GLOBALS['api_rows'] = [['additional_groups' => '2,,3,1'] + self::MEMBER];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token']));

        // [2,4] + [2,3,1] → filtered, int-cast, de-duplicated, re-indexed.
        Assert::same($GLOBALS['user_info']['groups'], [2, 4, 3, 1]);
        Assert::true($auth->isAdmin());
    }

    public function grantsBoardManagementToConfiguredGroups(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys']             = ApiKeys::encode([['hash' => ApiKeys::hash('secret-token'), 'member' => 5]]);
        $GLOBALS['modSettings']['board_manager_groups'] = '2,7';
        $GLOBALS['api_rows']                            = [self::MEMBER];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token']));

        // Not an admin, but group 2 is a configured board manager group.
        Assert::false($GLOBALS['user_info']['is_admin']);
        Assert::true($GLOBALS['user_info']['can_manage_boards']);
    }

    public function deniesBoardManagementToUnlistedGroups(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys']             = ApiKeys::encode([['hash' => ApiKeys::hash('secret-token'), 'member' => 5]]);
        $GLOBALS['modSettings']['board_manager_groups'] = '7,8';
        $GLOBALS['api_rows']                            = [self::MEMBER];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token']));

        Assert::false($GLOBALS['user_info']['can_manage_boards']);
    }

    public function marksMembersOfTheAdminGroupAsAdministrators(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([['hash' => ApiKeys::hash('secret-token'), 'member' => 5]]);
        $GLOBALS['api_rows']                = [['id_group' => 1] + self::MEMBER];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token']));

        Assert::true($auth->isAdmin());
        Assert::true($GLOBALS['user_info']['is_admin']);
        Assert::true($GLOBALS['user_info']['can_manage_boards']);
    }

    public function letsAmodResolveTheMemberThroughTheHook(): void
    {
        Environment::reset();

        $GLOBALS['api_auth_hook_id'] = 5;
        $GLOBALS['api_rows']         = [self::MEMBER];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request());

        Assert::same($auth->id(), 5);
    }

    public function rejectsAkeyWhoseMemberIsGoneOrInactive(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([['hash' => ApiKeys::hash('secret-token'), 'member' => 5]]);
        $GLOBALS['api_rows']                = [['is_activated' => 0] + self::MEMBER];

        $exception = $this->authenticateFailure(
            Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token'])
        );

        Assert::same($exception->getStatusCode(), 401);
        Assert::same($exception->getMessage(), 'The member tied to this key no longer exists');
    }

    public function requireGuardsAgainstMissingPermissions(): void
    {
        Environment::reset();

        $GLOBALS['api_permissions'] = ['moderate_forum'];

        $auth = new Authenticator();
        $auth->require('moderate_forum');

        $exception = null;

        try {
            $auth->require('admin_forum');
        } catch (ApiException $thrown) {
            $exception = $thrown;
        }

        Assert::instanceOf($exception, ApiException::class);
        Assert::same($exception->getStatusCode(), 403);
        Assert::same($exception->getMessage(), 'You lack the "admin_forum" permission');
    }

    public function extractsTheKeyInOrderOfPreference(): void
    {
        Environment::reset();

        Assert::same(
            $this->extractKey(Environment::request('GET', [], [], ['Authorization' => 'Bearer header-token'])),
            'header-token'
        );
        // The token is trimmed after the "Bearer " prefix is stripped.
        Assert::same(
            $this->extractKey(Environment::request('GET', [], [], ['Authorization' => 'Bearer   spaced-token  '])),
            'spaced-token'
        );
        Assert::same(
            $this->extractKey(Environment::request('GET', [], [], ['X-Api-Key' => '  api-key-header  '])),
            'api-key-header'
        );
        // A query-string token is deliberately ignored.
        Assert::same(
            $this->extractKey(Environment::request('GET', [], ['api_key' => '  query-token  '])),
            ''
        );
        Assert::same($this->extractKey(Environment::request()), '');
    }

    public function ignoresAQueryStringKey(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('secret-token'), 'member' => 5],
        ]);

        $GLOBALS['api_rows'] = [self::MEMBER];

        $exception = $this->authenticateFailure(
            Environment::request('GET', [], ['api_key' => 'secret-token'])
        );

        Assert::same($exception->getStatusCode(), 401);
        Assert::same($exception->getMessage(), 'Missing API key');
    }

    public function resolvesKeysAgainstTheStoredHashes(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('abc'), 'member' => 7],
            ['hash' => ApiKeys::hash('str'), 'member' => 9],
        ]);

        Assert::same($this->resolveKey('abc'), 7);
        Assert::same($this->resolveKey('str'), 9);
        Assert::null($this->resolveKey('nope'));
        Assert::null($this->resolveKey(''));

        // The stored digest must never work as a bearer token on its own.
        Assert::null($this->resolveKey(ApiKeys::hash('abc')));

        $GLOBALS['modSettings']['api_keys'] = 'not-json';
        Assert::null($this->resolveKey('abc'));
    }

    public function authenticatesAgainstTheHashedFormat(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('secret-token'), 'member' => 5],
        ]);
        $GLOBALS['api_rows'] = [self::MEMBER];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token']));

        Assert::same($auth->id(), 5);
    }

    public function doesNotAcceptTheStoredDigestAsAToken(): void
    {
        Environment::reset();

        $hash = ApiKeys::hash('secret-token');

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => $hash, 'member' => 5],
        ]);
        $GLOBALS['api_rows'] = [self::MEMBER];

        $exception = $this->authenticateFailure(
            Environment::request('GET', [], [], ['X-Api-Key' => $hash])
        );

        Assert::same($exception->getStatusCode(), 401);
        Assert::same($exception->getMessage(), 'Invalid API key');
    }

    public function rejectsLegacyPlaintextKeys(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = json_encode(['legacy-token' => 5]);
        $GLOBALS['api_rows']                = [self::MEMBER];

        $exception = $this->authenticateFailure(
            Environment::request('GET', [], [], ['X-Api-Key' => 'legacy-token'])
        );

        Assert::same($exception->getStatusCode(), 401);
        Assert::same($exception->getMessage(), 'Invalid API key');
        // The legacy storage is not read or rewritten.
        Assert::same($GLOBALS['modSettings']['api_keys'], json_encode(['legacy-token' => 5]));
    }

    public function marksCannotPostBansInTheSession(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('secret-token'), 'member' => 5],
        ]);

        $GLOBALS['api_rows'] = [
            self::MEMBER,
            $this->banRow(['cannot_post' => '1', 'reason' => 'Spam']),
        ];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token']));

        Assert::same($auth->id(), 5);
        Assert::true(isset($_SESSION['ban']['cannot_post']));
        Assert::same($_SESSION['ban']['cannot_post']['reason'], 'Spam');
        Assert::same($_SESSION['ban']['cannot_post']['ids'], [1]);
        Assert::same($_SESSION['ban']['id_member'], 5);
    }

    public function rejectsACannotAccessBanWithAJsonFriendly403(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('secret-token'), 'member' => 5],
        ]);

        // 11 is an activated member marked as banned; the active ban decides.
        $GLOBALS['api_rows'] = [
            ['is_activated' => '11'] + self::MEMBER,
            $this->banRow(['cannot_access' => '1', 'reason' => 'Cheating']),
        ];

        $exception = $this->authenticateFailure(
            Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token'])
        );

        Assert::same($exception->getStatusCode(), 403);
        Assert::same($exception->getMessage(), 'You are banned from using the API: Cheating');
        Assert::false(isset($_SESSION['ban']['cannot_access']));
        Assert::false(isset($GLOBALS['api_load_permissions']));
        Assert::same($GLOBALS['user_info']['id'], 0);
    }

    public function rejectsACannotLoginBan(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('secret-token'), 'member' => 5],
        ]);

        $GLOBALS['api_rows'] = [
            self::MEMBER,
            $this->banRow(['cannot_login' => '1', 'reason' => 'Suspended']),
        ];

        $exception = $this->authenticateFailure(
            Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token'])
        );

        Assert::same($exception->getStatusCode(), 403);
        Assert::same($exception->getMessage(), 'You are banned from using the API: Suspended');
    }

    public function letsAnAdminBypassBans(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('secret-token'), 'member' => 5],
        ]);

        $GLOBALS['api_rows'] = [
            ['id_group' => '1'] + self::MEMBER,
            $this->banRow(['cannot_access' => '1', 'cannot_post' => '1']),
        ];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token']));

        Assert::same($auth->id(), 5);
        Assert::true($GLOBALS['user_info']['is_admin']);
        Assert::false(isset($_SESSION['ban']['cannot_access']));
        Assert::false(isset($_SESSION['ban']['cannot_post']));
    }

    public function clearsTheBootBanStateForTheApiMember(): void
    {
        Environment::reset();

        $_SESSION['ban']['cannot_post'] = ['reason' => 'stale boot ban'];

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('secret-token'), 'member' => 5],
        ]);

        $GLOBALS['api_rows'] = [self::MEMBER];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token']));

        Assert::false(isset($_SESSION['ban']['cannot_post']));
        Assert::same($_SESSION['ban']['id_member'], 5);
    }

    public function loadsTheWarningBeforePermissionsAreApplied(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('secret-token'), 'member' => 5],
        ]);

        $GLOBALS['api_rows'] = [['warning' => '7'] + self::MEMBER];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token']));

        Assert::same($GLOBALS['user_info']['warning'], 7);
        Assert::same($GLOBALS['api_permissions_warning'], 7);
    }

    public function acceptsAnActivatedBannedMemberWhenNoBanIsActive(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('secret-token'), 'member' => 5],
        ]);

        // The stale is_activated flag (e.g. after the ban expired) is not
        // enough on its own: the active ban rows decide.
        $GLOBALS['api_rows'] = [['is_activated' => '11'] + self::MEMBER];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token']));

        Assert::same($auth->id(), 5);
    }

    public function defaultsTheWarningToZero(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('secret-token'), 'member' => 5],
        ]);

        $GLOBALS['api_rows'] = [array_diff_key(self::MEMBER, ['warning' => true])];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token']));

        Assert::same($GLOBALS['user_info']['warning'], 0);
        Assert::same($GLOBALS['api_permissions_warning'], 0);
    }

    public function fallsBackToTheServerAddressForIpBanChecks(): void
    {
        Environment::reset();

        // No $user_info['ip'] was set by the test bootstrap yet.
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('secret-token'), 'member' => 5],
        ]);

        $GLOBALS['api_rows'] = [self::MEMBER];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token']));

        $banQueries = $this->banQueries();

        Assert::same($banQueries[0]['params']['ip'], '203.0.113.9');
    }

    public function fallsBackToTheBanCheckIpForTheSecondAddress(): void
    {
        Environment::reset();

        $GLOBALS['user_info']['ip'] = '203.0.113.5';
        $_SERVER['BAN_CHECK_IP']    = '198.51.100.7';

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('secret-token'), 'member' => 5],
        ]);

        $GLOBALS['api_rows'] = [self::MEMBER];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token']));

        $banQueries = $this->banQueries();

        Assert::same($banQueries[0]['params']['ip'], '203.0.113.5');
        Assert::same($banQueries[0]['params']['ip2'], '198.51.100.7');
    }

    public function checksBansAgainstTheRequestIp(): void
    {
        Environment::reset();

        $GLOBALS['user_info']['ip']  = '203.0.113.5';
        $GLOBALS['user_info']['ip2'] = '198.51.100.7';
        $_SERVER['BAN_CHECK_IP']     = '192.0.2.2';

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('secret-token'), 'member' => 5],
        ]);

        $GLOBALS['api_rows'] = [
            self::MEMBER,
            $this->banRow(['cannot_post' => '1']),
        ];

        $auth = new Authenticator();
        $auth->authenticate(Environment::request('GET', [], [], ['X-Api-Key' => 'secret-token']));

        $banQueries = $this->banQueries();

        Assert::same(count($banQueries), 1);
        Assert::same($banQueries[0]['params']['ip'], '203.0.113.5');
        // The user context value (BAN_CHECK_IP) wins over the server fallback.
        Assert::same($banQueries[0]['params']['ip2'], '198.51.100.7');
        Assert::true(isset($_SESSION['ban']['cannot_post']));
    }

    /**
     * @return array<int, array{query: string, params: array<string, mixed>}>
     */
    private function banQueries(): array
    {
        return array_values(array_filter(
            $GLOBALS['api_queries'],
            static fn (array $query): bool => str_contains($query['query'], '{db_prefix}ban_items')
        ));
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function banRow(array $overrides = []): array
    {
        return $overrides + [
            'id_ban'        => '1',
            'cannot_access' => '0',
            'cannot_login'  => '0',
            'cannot_post'   => '0',
            'reason'        => '',
        ];
    }

    private function authenticateFailure(Request $request): ApiException
    {
        try {
            (new Authenticator())->authenticate($request);
        } catch (ApiException $exception) {
            return $exception;
        }

        Assert::fail('Expected authentication to fail');
    }

    private function extractKey(Request $request): string
    {
        $reflection = new ReflectionMethod(Authenticator::class, 'extractKey');
        $reflection->setAccessible(true);

        return $reflection->invoke(new Authenticator(), $request);
    }

    private function resolveKey(string $key): ?int
    {
        $reflection = new ReflectionMethod(Authenticator::class, 'resolveKey');
        $reflection->setAccessible(true);

        return $reflection->invoke(new Authenticator(), $key);
    }
}
