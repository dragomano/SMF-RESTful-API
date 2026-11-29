<?php

declare(strict_types=1);

use SMF\API\ApiKeys;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

require_once __DIR__ . '/Environment.php';

#[Test]
#[Covers(ApiKeys::class)]
final class ApiKeysTest
{
    public function generatesA256BitHexToken(): void
    {
        $first  = ApiKeys::generate();
        $second = ApiKeys::generate();

        Assert::same(strlen($first), 64);
        Assert::same(preg_match('/\A[0-9a-f]{64}\z/', $first), 1);
        Assert::false($first === $second);
    }

    public function hashesDeterministicallyToOneWayDigest(): void
    {
        $token = 'secret-token';
        $hash  = ApiKeys::hash($token);

        Assert::same($hash, ApiKeys::hash($token));
        Assert::same(strlen($hash), 64);
        Assert::false($hash === $token);
        Assert::true(ApiKeys::isHash($hash));
    }

    public function recognisesOnlyLowercaseSha256Digests(): void
    {
        Assert::true(ApiKeys::isHash(str_repeat('a', 64)));
        Assert::false(ApiKeys::isHash(str_repeat('A', 64)));
        Assert::false(ApiKeys::isHash(str_repeat('a', 63)));
        Assert::false(ApiKeys::isHash(str_repeat('a', 65)));
        Assert::false(ApiKeys::isHash(str_repeat('g', 64)));
        Assert::false(ApiKeys::isHash(''));
    }

    public function encodesAndParsesTheHashedFormat(): void
    {
        Environment::reset();

        $rows = [
            ['hash' => ApiKeys::hash('one'), 'member' => 1],
            ['hash' => ApiKeys::hash('two'), 'member' => 2],
        ];

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode($rows);

        Assert::same((new ApiKeys())->rows(), $rows);

        // Reading the current format has no side effects.
        Assert::false(isset($GLOBALS['api_updated_settings']));
    }

    public function encodesOnlyValidRows(): void
    {
        Environment::reset();

        $encoded = json_decode(ApiKeys::encode([
            ['hash' => ApiKeys::hash('one'), 'member' => 1],
            ['hash' => 'not-a-digest', 'member' => 2],
            ['hash' => ApiKeys::hash('zero'), 'member' => 0],
            ['hash' => ApiKeys::hash('missing')],
            ['hash' => 123, 'member' => 3],
            ['hash' => ApiKeys::hash('string-member'), 'member' => '4'],
        ]), true);

        Assert::same($encoded['keys'], [
            ['hash' => ApiKeys::hash('one'), 'member' => 1],
            ['hash' => ApiKeys::hash('string-member'), 'member' => 4],
        ]);
    }

    public function encodeDropsInvalidRowsWhenReadBack(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('one'), 'member' => 1],
            ['hash' => 'nope', 'member' => 2],
            ['hash' => ApiKeys::hash('zero'), 'member' => 0],
            ['member' => 1],
        ]);

        Assert::same((new ApiKeys())->rows(), [
            ['hash' => ApiKeys::hash('one'), 'member' => 1],
        ]);
    }

    public function parsesAStoredFormatAndSkipsBrokenEntries(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = json_encode([
            'format' => 'smf-api-keys-v2',
            'keys'   => [
                // A non-array first, then valid rows: decoding must skip it and
                // keep going instead of stopping at the first bad entry.
                'not-an-array',
                ['hash' => ApiKeys::hash('ok'), 'member' => '5'],
                ['hash' => ApiKeys::hash('missing')],
                ['hash' => 123, 'member' => 6],
                ['hash' => 'bad', 'member' => 7],
                ['hash' => ApiKeys::hash('zero'), 'member' => 0],
            ],
        ]);

        Assert::same((new ApiKeys())->rows(), [
            ['hash' => ApiKeys::hash('ok'), 'member' => 5],
        ]);

        Assert::false(isset($GLOBALS['api_updated_settings']));
    }

    public function ignoresTheLegacyPlaintextFormat(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = '{"real-token":5}';

        // There is no plaintext compatibility path: only the current format is read.
        Assert::same((new ApiKeys())->rows(), []);
        Assert::same($GLOBALS['modSettings']['api_keys'], '{"real-token":5}');
        Assert::false(isset($GLOBALS['api_updated_settings']));
    }

    public function returnsNoRowsForMalformedStorage(): void
    {
        Environment::reset();

        foreach (['', 'not-json', 'null', '"string"'] as $raw) {
            $GLOBALS['modSettings']['api_keys'] = $raw;

            Assert::same((new ApiKeys())->rows(), []);
            Assert::false(isset($GLOBALS['api_updated_settings']));
        }
    }

    public function ignoresAFormatThatIsNotCurrent(): void
    {
        Environment::reset();

        // The row is valid on its own; only the format marker makes it unreadable.
        $GLOBALS['modSettings']['api_keys'] = json_encode([
            'format' => 'smf-api-keys-v9',
            'keys'   => [['hash' => ApiKeys::hash('future-token'), 'member' => 5]],
        ]);

        Assert::same((new ApiKeys())->rows(), []);
        Assert::false(isset($GLOBALS['api_updated_settings']));
    }

    public function resolvesOnlyTheExactRawToken(): void
    {
        Environment::reset();

        $token = ApiKeys::generate();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash($token), 'member' => 5],
        ]);

        $keys = new ApiKeys();

        Assert::same($keys->resolve($token), 5);
        Assert::null($keys->resolve($token . 'x'));
        Assert::null($keys->resolve(ApiKeys::hash($token)));
        Assert::null($keys->resolve(''));
    }

    public function resolvesRegardlessOfTheRowOrder(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['api_keys'] = ApiKeys::encode([
            ['hash' => ApiKeys::hash('first'), 'member' => 1],
            ['hash' => ApiKeys::hash('second'), 'member' => 2],
        ]);

        Assert::same((new ApiKeys())->resolve('second'), 2);
    }
}
