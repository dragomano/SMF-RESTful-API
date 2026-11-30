<?php

declare(strict_types=1);

use SMF\API\BanChecker;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

require_once __DIR__ . '/Environment.php';

#[Test]
#[Covers(BanChecker::class)]
final class BanCheckerTest
{
    private const MEMBER = [
        'id_member'     => '5',
        'email_address' => 'alice@example.test',
    ];

    public function detectsTheWarningModerateThreshold(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['warning_moderate'] = 5;

        $GLOBALS['user_info']['warning'] = 5;
        Assert::true(BanChecker::isWarningModerated());

        $GLOBALS['user_info']['warning'] = 4;
        Assert::false(BanChecker::isWarningModerated());

        $GLOBALS['modSettings']['warning_moderate'] = 0;
        $GLOBALS['user_info']['warning'] = 10;
        Assert::false(BanChecker::isWarningModerated());
    }

    public function returnsNoRestrictionsWhenNoBanMatches(): void
    {
        Environment::reset();

        $bans = (new BanChecker())->restrictions(self::MEMBER, '127.0.0.1', '127.0.0.1');

        Assert::same($bans, [
            'cannot_access' => false,
            'cannot_login'  => false,
            'cannot_post'   => false,
            'reason'        => '',
            'ids'           => [],
        ]);
    }

    public function matchesAMemberBanAndCollectsTheReasonAndIds(): void
    {
        Environment::reset();

        $GLOBALS['api_rows'] = [
            $this->banRow(['id_ban' => '7', 'cannot_post' => '1', 'reason' => 'Spam']),
        ];

        $bans = (new BanChecker())->restrictions(['id_member' => '5', 'email_address' => ''], '', '');

        Assert::true($bans['cannot_post']);
        Assert::false($bans['cannot_access']);
        Assert::false($bans['cannot_login']);
        Assert::same($bans['reason'], 'Spam');
        Assert::same($bans['ids'], [7]);

        $query = $GLOBALS['api_queries'][0];

        Assert::true(str_contains($query['query'], 'WHERE (bi.id_member = {int:id_member})'));
        Assert::same($query['params']['id_member'], 5);
    }

    public function collectsOnlyPositiveBanIds(): void
    {
        Environment::reset();

        $GLOBALS['api_rows'] = [
            // A zero id and a missing id must not become fake ids.
            $this->banRow(['id_ban' => '0', 'cannot_post' => '1']),
            ['cannot_access' => '0', 'cannot_login' => '0', 'cannot_post' => '1', 'reason' => 'no id'],
            $this->banRow(['id_ban' => '3', 'cannot_post' => '1']),
        ];

        $bans = (new BanChecker())->restrictions(['id_member' => '5', 'email_address' => ''], '', '');

        Assert::true($bans['cannot_post']);
        Assert::same($bans['ids'], [3]);
    }

    public function castsTheReasonToAString(): void
    {
        Environment::reset();

        $GLOBALS['api_rows'] = [
            $this->banRow(['cannot_post' => '1', 'reason' => 123]),
        ];

        $bans = (new BanChecker())->restrictions(['id_member' => '5', 'email_address' => ''], '', '');

        Assert::same($bans['reason'], '123');
    }

    public function keepsCheckingTheSecondIpWhenTheFirstIsInvalid(): void
    {
        Environment::reset();

        (new BanChecker())->restrictions(
            ['id_member' => '0', 'email_address' => ''],
            'not-an-ip',
            '198.51.100.7'
        );

        $query = $GLOBALS['api_queries'][0];

        Assert::true(str_contains($query['query'], '{inet:ip2} BETWEEN bi.ip_low AND bi.ip_high'));
        Assert::same($query['params']['ip2'], '198.51.100.7');
    }

    public function doesNotLookUpHostnamesWhenDisabled(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['disableHostnameLookup'] = 1;
        $GLOBALS['api_host'] = 'banned.example';

        (new BanChecker())->restrictions(['id_member' => '0', 'email_address' => ''], '203.0.113.5', '');

        $query = $GLOBALS['api_queries'][0];

        Assert::false(str_contains($query['query'], 'hostname'));
    }

    public function trimsTheMemberEmail(): void
    {
        Environment::reset();

        (new BanChecker())->restrictions(
            ['id_member' => '0', 'email_address' => '  alice@example.test  '],
            '',
            ''
        );

        $query = $GLOBALS['api_queries'][0];

        Assert::same($query['params']['email'], 'alice@example.test');
    }

    public function doesNotInventAMemberId(): void
    {
        Environment::reset();

        // No id_member in the row: only the IP condition may be added.
        (new BanChecker())->restrictions(['email_address' => ''], '203.0.113.5', '');

        $query = $GLOBALS['api_queries'][0];

        Assert::false(str_contains($query['query'], 'id_member'));
        Assert::false(isset($query['params']['id_member']));
    }

    public function matchesAnEmailBan(): void
    {
        Environment::reset();

        $GLOBALS['api_rows'] = [
            $this->banRow(['cannot_post' => '1']),
        ];

        (new BanChecker())->restrictions(['id_member' => '0', 'email_address' => 'alice@example.test'], '', '');

        $query = $GLOBALS['api_queries'][0];

        Assert::true(str_contains($query['query'], '({string:email} LIKE bi.email_address)'));
        Assert::same($query['params']['email'], 'alice@example.test');
    }

    public function matchesBothRequestIps(): void
    {
        Environment::reset();

        (new BanChecker())->restrictions(
            ['id_member' => '0', 'email_address' => ''],
            '203.0.113.5',
            '198.51.100.7'
        );

        $query = $GLOBALS['api_queries'][0];

        Assert::true(str_contains($query['query'], '{inet:ip} BETWEEN bi.ip_low AND bi.ip_high'));
        Assert::true(str_contains($query['query'], '{inet:ip2} BETWEEN bi.ip_low AND bi.ip_high'));
        Assert::same($query['params']['ip'], '203.0.113.5');
        Assert::same($query['params']['ip2'], '198.51.100.7');

        // Hostname lookup is disabled by the test environment.
        Assert::false(str_contains($query['query'], 'hostname'));
    }

    public function skipsADuplicateSecondIp(): void
    {
        Environment::reset();

        (new BanChecker())->restrictions(
            ['id_member' => '0', 'email_address' => ''],
            '203.0.113.5',
            '203.0.113.5'
        );

        $query = $GLOBALS['api_queries'][0];

        Assert::true(str_contains($query['query'], '{inet:ip} BETWEEN'));
        Assert::false(str_contains($query['query'], '{inet:ip2}'));
    }

    public function ignoresAnInvalidIp(): void
    {
        Environment::reset();

        (new BanChecker())->restrictions(
            ['id_member' => '5', 'email_address' => ''],
            'not-an-ip',
            ''
        );

        $query = $GLOBALS['api_queries'][0];

        Assert::false(str_contains($query['query'], '{inet:'));
        Assert::false(isset($query['params']['ip']));
    }

    public function doesNotQueryWithoutAnyTrigger(): void
    {
        Environment::reset();

        $bans = (new BanChecker())->restrictions(['id_member' => '0', 'email_address' => ''], '', '');

        Assert::same($bans['ids'], []);
        Assert::same($GLOBALS['api_queries'], []);
    }

    public function checksTheHostnameWhenLookupIsEnabled(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['disableHostnameLookup'] = 0;
        $GLOBALS['api_host'] = 'banned.example';

        (new BanChecker())->restrictions(
            ['id_member' => '0', 'email_address' => ''],
            '203.0.113.5',
            ''
        );

        $query = $GLOBALS['api_queries'][0];

        Assert::true(str_contains($query['query'], '({string:hostnameip} LIKE bi.hostname)'));
        Assert::same($query['params']['hostnameip'], 'banned.example');
    }

    public function onlyReadsUnexpiredBanGroups(): void
    {
        Environment::reset();

        (new BanChecker())->restrictions(['id_member' => '5', 'email_address' => ''], '', '');

        $query = $GLOBALS['api_queries'][0];

        Assert::true(str_contains(
            $query['query'],
            'bg.expire_time IS NULL OR bg.expire_time > {int:current_time}'
        ));
        Assert::true($query['params']['current_time'] > 0);
    }

    public function aggregatesMultipleBanGroups(): void
    {
        Environment::reset();

        $GLOBALS['api_rows'] = [
            $this->banRow(['id_ban' => '1', 'cannot_access' => '1', 'reason' => 'First']),
            $this->banRow(['id_ban' => '2', 'cannot_login' => '1', 'cannot_post' => '1', 'reason' => 'Second']),
        ];

        $bans = (new BanChecker())->restrictions(['id_member' => '5', 'email_address' => ''], '', '');

        Assert::true($bans['cannot_access']);
        Assert::true($bans['cannot_login']);
        Assert::true($bans['cannot_post']);
        Assert::same($bans['reason'], 'First');
        Assert::same($bans['ids'], [1, 2]);
    }

    public function ignoresRestrictionsTheApiDoesNotUse(): void
    {
        Environment::reset();

        $GLOBALS['api_rows'] = [
            $this->banRow(['cannot_register' => '1']),
        ];

        $bans = (new BanChecker())->restrictions(['id_member' => '5', 'email_address' => ''], '', '');

        Assert::same($bans, [
            'cannot_access' => false,
            'cannot_login'  => false,
            'cannot_post'   => false,
            'reason'        => '',
            'ids'           => [],
        ]);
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
}
