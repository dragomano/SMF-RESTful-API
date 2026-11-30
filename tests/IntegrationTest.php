<?php

declare(strict_types=1);

use SMF\API\ApiKeys;
use SMF\API\Integration;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

require_once __DIR__ . '/Environment.php';

#[Test]
#[Covers(Integration::class)]
final class IntegrationTest
{
    public function dispatchReportsDisabledApiOrEntersTheRouter(): void
    {
        foreach ([false, true] as $enabled) {
            Environment::reset();

            $GLOBALS['modSettings']['api_enabled'] = $enabled;

            $sent = [];

            $GLOBALS['api_hook_handlers']['integrate_api_pre_send'] = static function ($payload, $status) use (&$sent): void {
                $sent[] = [$status, $payload];

                throw new RuntimeException('stop-before-output');
            };

            try {
                (new Integration())->dispatch();

                Assert::fail('Dispatch must send a response');
            } catch (RuntimeException $exception) {
                Assert::same($exception->getMessage(), 'stop-before-output');
            }

            Assert::same($sent[0][0], $enabled ? 401 : 503);
            Assert::same($sent[0][1]['error']['code'], $enabled ? 'unauthorized' : 'service_unavailable');

            if ($enabled) {
                Assert::true(defined('SMF_API_REQUEST'));
                Assert::contains($GLOBALS['api_hook_calls'], 'integrate_api_pre_dispatch');
            }
        }
    }

    public function hooksRegistersEveryIntegrationPoint(): void
    {
        Environment::reset();

        (new Integration())->hooks();

        Assert::same($GLOBALS['api_hooks'], [
            ['integrate_autoload', Integration::class . '::autoload#', false],
            ['integrate_actions', Integration::class . '::actions#', false],
            ['integrate_admin_areas', Integration::class . '::adminAreas#', false],
            ['integrate_admin_search', Integration::class . '::adminSearch#', false],
            ['integrate_modify_modifications', Integration::class . '::modifyModifications#', false],
            ['integrate_mdp_create_post', Integration::class . '::suppressPostMerge#', false],
            ['integrate_allowed_to_board', Integration::class . '::denyBannedBoardPermissions#', false],
        ]);
    }

    public function hooksDropsALegacyQueryStringKeyBeforeItIsLogged(): void
    {
        Environment::reset();

        $_GET = ['action' => 'api', 'api_key' => 'secret-key'];

        (new Integration())->hooks();

        Assert::false(isset($_GET['api_key']));
        Assert::same($_GET['action'], 'api');

        // Other actions are untouched.
        $_GET = ['action' => 'admin', 'api_key' => 'keep-me'];

        (new Integration())->hooks();

        Assert::same($_GET['api_key'], 'keep-me');
    }

    public function autoloadMapsTheNamespaceToItsDirectory(): void
    {
        Environment::reset();

        $classMap = [];

        (new Integration())->autoload($classMap);

        Assert::same($classMap['SMF\\API\\'], 'API/');
    }

    public function actionsRegistersTheApiAction(): void
    {
        Environment::reset();

        $actionArray = [];

        (new Integration())->actions($actionArray);

        Assert::same($actionArray['api'][0], false);
        Assert::instanceOf($actionArray['api'][1][0], Integration::class);
        Assert::same($actionArray['api'][1][1], 'dispatch');
    }

    public function adminAreasAddsTheApiSubsection(): void
    {
        Environment::reset();

        $admin_areas = ['config' => ['areas' => ['modsettings' => ['subsections' => []]]]];

        (new Integration())->adminAreas($admin_areas);

        Assert::same($admin_areas['config']['areas']['modsettings']['subsections']['api'], ['RESTful API']);
        Assert::contains($GLOBALS['api_languages_loaded'], 'API');
    }

    public function adminSearchRegistersTheLanguageFileAndSettingsPage(): void
    {
        Environment::reset();

        $language_files  = [];
        $include_files   = [];
        $settings_search = [];

        (new Integration())->adminSearch($language_files, $include_files, $settings_search);

        Assert::contains($language_files, 'API');
        Assert::instanceOf($settings_search[0][0][0], Integration::class);
        Assert::same($settings_search[0][0][1], 'settings');
        Assert::same($settings_search[0][1], 'area=modsettings;sa=api');
    }

    public function modifyModificationsRegistersTheSettingsSubAction(): void
    {
        Environment::reset();

        $subActions = [];

        (new Integration())->modifyModifications($subActions);

        Assert::instanceOf($subActions['api'][0], Integration::class);
        Assert::same($subActions['api'][1], 'settings');
    }

    public function settingsReturnsTheConfigVarsForTheSearchIndex(): void
    {
        Environment::reset();

        $config = (new Integration())->settings(true);

        Assert::same($config[0][0], 'check');
        Assert::same($config[0][1], 'api_enabled');
    }

    public function settingsIgnoresALegacyPlaintextMap(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = '{"token-a":"5","token-b":9}';

        (new Integration())->settings();

        // There is no compatibility path: the old map is neither read nor
        // rewritten.
        Assert::same($GLOBALS['context']['api_keys'], []);
        Assert::same($GLOBALS['context']['api_new_keys'], []);
        Assert::same($GLOBALS['modSettings']['api_keys'], '{"token-a":"5","token-b":9}');
        Assert::false(isset($GLOBALS['api_updated_settings']));
    }

    public function settingsBuildsTheEditorFromTheHashedFormat(): void
    {
        Environment::reset();

        $rows = [
            ['hash' => ApiKeys::hash('token-a'), 'member' => 5],
            ['hash' => ApiKeys::hash('token-b'), 'member' => 9],
        ];

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode($rows);

        (new Integration())->settings();

        Assert::same($GLOBALS['context']['page_title'], 'RESTful API');
        Assert::same($GLOBALS['context']['settings_title'], 'RESTful API');
        Assert::same($GLOBALS['context']['sub_template'], 'api_settings');
        Assert::same(
            $GLOBALS['context']['post_url'],
            'https://example.test/index.php?action=admin;area=modsettings;save;sa=api'
        );
        Assert::same($GLOBALS['context']['api_keys'], $rows);
        Assert::same($GLOBALS['context']['api_new_keys'], []);
        Assert::contains($GLOBALS['api_languages_loaded'], 'API');
        Assert::contains($GLOBALS['api_templates_loaded'], 'API');

        Assert::false(isset($GLOBALS['api_updated_settings']));
    }

    public function settingsReturnsAnEmptyKeyListForMalformedStorage(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = 'not-json';

        (new Integration())->settings();

        Assert::same($GLOBALS['context']['api_keys'], []);
        Assert::same($GLOBALS['modSettings']['api_keys'], 'not-json');
    }

    public function settingsRevealsTheKeysCreatedByThePreviousSaveOnlyOnce(): void
    {
        Environment::reset();

        $created = [['token' => ApiKeys::generate(), 'member' => 7]];
        $_SESSION['api_new_keys'] = $created;

        (new Integration())->settings();

        Assert::same($GLOBALS['context']['api_new_keys'], $created);
        Assert::false(isset($_SESSION['api_new_keys']));
    }

    public function settingsPreservesAnExistingHashedKeyAndRedirects(): void
    {
        Environment::reset();

        $_GET['save'] = '';

        $hash = ApiKeys::hash('token-a');

        // Surrounding whitespace on the hash must be trimmed before storage.
        $_POST['api_key_hash']   = ['  ' . $hash . '  '];
        $_POST['api_key_member'] = ['5'];

        $redirected = false;

        try {
            (new Integration())->settings();
        } catch (\RuntimeException $exception) {
            $redirected = true;
            Assert::same($exception->getMessage(), 'redirect:action=admin;area=modsettings;sa=api');
        }

        Assert::true($redirected);
        Assert::true($GLOBALS['api_check_session']);
        Assert::same($GLOBALS['api_updated_settings'], [
            'api_enabled' => 0,
            'api_keys'    => ApiKeys::encode([['hash' => $hash, 'member' => 5]]),
        ]);
        Assert::false(isset($_SESSION['api_new_keys']));
    }

    public function settingsGeneratesANewKeyAndRevealsItExactlyOnce(): void
    {
        Environment::reset();

        $_GET['save'] = '';

        // No hash means a new row; member 5 asks for a generated key.
        $_POST['api_key_hash']   = [''];
        $_POST['api_key_member'] = ['5'];

        $redirected = false;

        try {
            (new Integration())->settings();
        } catch (\RuntimeException $exception) {
            $redirected = str_starts_with($exception->getMessage(), 'redirect:');
        }

        Assert::true($redirected);

        $created = $_SESSION['api_new_keys'] ?? [];
        Assert::same(count($created), 1);
        Assert::same($created[0]['member'], 5);
        Assert::same(strlen($created[0]['token']), 64);
        Assert::true(ApiKeys::isHash($created[0]['token']));

        $expected = [['hash' => ApiKeys::hash($created[0]['token']), 'member' => 5]];

        // The database receives the digest only — never the token that was shown.
        Assert::same(json_decode($GLOBALS['modSettings']['api_keys'], true)['keys'], $expected);
        Assert::false(str_contains($GLOBALS['modSettings']['api_keys'], $created[0]['token']));
    }

    public function settingsGeneratesOnlyForNewRowsAndKeepsExistingHashes(): void
    {
        Environment::reset();

        $_GET['save'] = '';

        $existing = ApiKeys::hash('existing');

        $_POST['api_key_hash']   = [$existing, ''];
        $_POST['api_key_member'] = ['5', '9'];

        try {
            (new Integration())->settings();
        } catch (\RuntimeException) {
        }

        $created = $_SESSION['api_new_keys'] ?? [];
        Assert::same(count($created), 1);
        Assert::same($created[0]['member'], 9);

        Assert::same(json_decode($GLOBALS['modSettings']['api_keys'], true)['keys'], [
            ['hash' => $existing, 'member' => 5],
            ['hash' => ApiKeys::hash($created[0]['token']), 'member' => 9],
        ]);
    }

    public function settingsAcceptsAScalarHashFieldFromAMalformedRequest(): void
    {
        Environment::reset();

        $_GET['save'] = '';

        $hash = ApiKeys::hash('token-a');

        // A hand-crafted request can send a scalar instead of the array the
        // form produces; it is cast instead of crashing the settings page.
        $_POST['api_key_hash']   = $hash;
        $_POST['api_key_member'] = ['5'];

        try {
            (new Integration())->settings();
        } catch (\RuntimeException) {
        }

        Assert::same(
            json_decode($GLOBALS['api_updated_settings']['api_keys'], true)['keys'],
            [['hash' => $hash, 'member' => 5]]
        );
    }

    public function settingsStoresTheEnabledFlagWhenChecked(): void
    {
        Environment::reset();

        $_GET['save']            = '';
        $_POST['api_enabled']    = '1';
        $_POST['api_key_hash']   = [ApiKeys::hash('token-a')];
        $_POST['api_key_member'] = ['5'];

        try {
            (new Integration())->settings();
        } catch (\RuntimeException) {
        }

        Assert::same($GLOBALS['api_updated_settings']['api_enabled'], 1);
    }

    public function settingsSkipsAcompletelyBlankKeyRow(): void
    {
        Environment::reset();

        $_GET['save'] = '';

        // A blank row followed by a valid one: the blank is skipped (continue),
        // the valid row still gets processed.
        $_POST['api_key_hash']   = ['', ApiKeys::hash('token-b')];
        $_POST['api_key_member'] = ['', '9'];

        $redirected = false;

        try {
            (new Integration())->settings();
        } catch (\RuntimeException $exception) {
            $redirected = str_starts_with($exception->getMessage(), 'redirect:');
        }

        Assert::true($redirected);
        Assert::same(
            $GLOBALS['api_updated_settings']['api_keys'],
            ApiKeys::encode([['hash' => ApiKeys::hash('token-b'), 'member' => 9]])
        );
    }

    public function settingsCanRemoveEveryKey(): void
    {
        Environment::reset();

        $_GET['save'] = '';

        $_POST['api_key_hash']   = [];
        $_POST['api_key_member'] = [];

        $redirected = false;

        try {
            (new Integration())->settings();
        } catch (\RuntimeException $exception) {
            $redirected = str_starts_with($exception->getMessage(), 'redirect:');
        }

        Assert::true($redirected);
        Assert::same(json_decode($GLOBALS['api_updated_settings']['api_keys'], true)['keys'], []);
    }

    public function settingsReportsAnExistingKeyRowMissingItsMemberWithoutRedirecting(): void
    {
        Environment::reset();

        $_GET['save'] = '';

        $hash = ApiKeys::hash('token-a');

        $_POST['api_key_hash']   = [$hash];
        // No member value at all → falls back to the default 0 → the row is flagged.
        $_POST['api_key_member'] = [];

        $threw = false;

        try {
            (new Integration())->settings();
        } catch (\RuntimeException) {
            $threw = true;
        }

        // Neither a redirect nor a fatal: the admin stays on the settings page.
        Assert::false($threw);
        // The malformed row is reported and the submitted input is preserved.
        Assert::same($GLOBALS['context']['error_message'], 'Invalid API keys');
        Assert::same($GLOBALS['context']['api_keys'], [
            ['hash' => $hash, 'member' => 0],
        ]);
        // No valid rows here, so the stored list ends up empty.
        Assert::same(json_decode($GLOBALS['api_updated_settings']['api_keys'], true)['keys'], []);
    }

    public function settingsRejectsAHashThatIsNotADigest(): void
    {
        Environment::reset();

        $_GET['save'] = '';

        $_POST['api_key_hash']   = ['not-a-hash'];
        $_POST['api_key_member'] = ['5'];

        $threw = false;

        try {
            (new Integration())->settings();
        } catch (\RuntimeException) {
            $threw = true;
        }

        Assert::false($threw);
        Assert::same($GLOBALS['context']['error_message'], 'Invalid API keys');
        Assert::same($GLOBALS['context']['api_keys'], [
            ['hash' => '', 'member' => 5],
        ]);
        Assert::same(json_decode($GLOBALS['api_updated_settings']['api_keys'], true)['keys'], []);
    }

    public function settingsStillSavesTheValidRowsWhenAnotherRowIsInvalid(): void
    {
        Environment::reset();

        $_GET['save'] = '';

        // First row is valid, second is missing its member: the valid one is
        // persisted, the bad one is reported without discarding everything.
        $_POST['api_key_hash']   = [ApiKeys::hash('token-a'), ApiKeys::hash('token-b')];
        $_POST['api_key_member'] = ['5', ''];

        $threw = false;

        try {
            (new Integration())->settings();
        } catch (\RuntimeException) {
            $threw = true;
        }

        Assert::false($threw);
        Assert::same(
            json_decode($GLOBALS['api_updated_settings']['api_keys'], true)['keys'],
            [['hash' => ApiKeys::hash('token-a'), 'member' => 5]]
        );
        Assert::same($GLOBALS['context']['error_message'], 'Invalid API keys');
        Assert::same($GLOBALS['context']['api_keys'], [
            ['hash' => ApiKeys::hash('token-a'), 'member' => 5],
            ['hash' => ApiKeys::hash('token-b'), 'member' => 0],
        ]);
    }

    public function settingsDoesNotGenerateKeysWhileAnotherRowIsInvalid(): void
    {
        Environment::reset();

        $_GET['save'] = '';

        // An existing row with a broken member plus a perfectly valid new row:
        // the new key must not be generated, because the form did not save.
        $_POST['api_key_hash']   = [ApiKeys::hash('token-a'), ''];
        $_POST['api_key_member'] = ['0', '5'];

        $threw = false;

        try {
            (new Integration())->settings();
        } catch (\RuntimeException) {
            $threw = true;
        }

        Assert::false($threw);
        Assert::false(isset($_SESSION['api_new_keys']));
        Assert::same($GLOBALS['context']['error_message'], 'Invalid API keys');
        Assert::same($GLOBALS['context']['api_keys'], [
            ['hash' => ApiKeys::hash('token-a'), 'member' => 0],
            ['hash' => '', 'member' => 5],
        ]);
        Assert::same(json_decode($GLOBALS['api_updated_settings']['api_keys'], true)['keys'], []);
    }

    public function denyBannedBoardPermissionsBlocksPostingForACannotPostBan(): void
    {
        Environment::reset();

        if (! defined('SMF_API_REQUEST')) {
            define('SMF_API_REQUEST', true);
        }

        $_SESSION['ban']['cannot_post'] = ['reason' => 'Spam'];

        $allowed = true;

        (new Integration())->denyBannedBoardPermissions($allowed, ['post_reply_any'], [1], false);

        Assert::false($allowed);
    }

    public function denyBannedBoardPermissionsKeepsReadPermissions(): void
    {
        Environment::reset();

        if (! defined('SMF_API_REQUEST')) {
            define('SMF_API_REQUEST', true);
        }

        $_SESSION['ban']['cannot_post'] = ['reason' => 'Spam'];

        $allowed = true;

        (new Integration())->denyBannedBoardPermissions($allowed, ['view_boards'], [1], false);

        Assert::true($allowed);
    }

    public function denyBannedBoardPermissionsHonoursWarningMute(): void
    {
        Environment::reset();

        if (! defined('SMF_API_REQUEST')) {
            define('SMF_API_REQUEST', true);
        }

        $GLOBALS['modSettings']['warning_mute'] = 5;
        $GLOBALS['user_info']['warning']        = 5;

        $allowed = true;

        (new Integration())->denyBannedBoardPermissions($allowed, ['post_new'], [1], false);

        Assert::false($allowed);
    }

    public function denyBannedBoardPermissionsKeepsPostingBelowTheWarningThreshold(): void
    {
        Environment::reset();

        if (! defined('SMF_API_REQUEST')) {
            define('SMF_API_REQUEST', true);
        }

        $GLOBALS['modSettings']['warning_mute'] = 5;
        $GLOBALS['user_info']['warning']        = 4;

        $allowed = true;

        (new Integration())->denyBannedBoardPermissions($allowed, ['post_new'], [1], false);

        Assert::true($allowed);
    }

    public function denyBannedBoardPermissionsLetsModsExtendTheDeniedList(): void
    {
        Environment::reset();

        if (! defined('SMF_API_REQUEST')) {
            define('SMF_API_REQUEST', true);
        }

        $_SESSION['ban']['cannot_post'] = ['reason' => 'Spam'];

        $GLOBALS['api_hook_handlers']['integrate_post_ban_permissions'] = static function (array &$denied): void {
            $denied[] = 'custom_write';
        };

        $allowed = true;

        (new Integration())->denyBannedBoardPermissions($allowed, ['custom_write'], [1], false);

        Assert::false($allowed);
    }

    public function suppressPostMergeZeroesTheLastMessageForApiRequests(): void
    {
        Environment::reset();

        if (! defined('SMF_API_REQUEST')) {
            define('SMF_API_REQUEST', true);
        }

        $idLastMsg = 4321;

        (new Integration())->suppressPostMerge($idLastMsg);

        Assert::same($idLastMsg, 0);
    }
}
