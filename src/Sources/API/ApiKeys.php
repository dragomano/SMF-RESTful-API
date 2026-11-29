<?php declare(strict_types=1);

/**
 * @package SMF RESTful API
 * @author Bugo <bugo@dragomano.ru>
 * @copyright 2026 Bugo
 * @license https://opensource.org/licenses/MIT The MIT License
 */

namespace SMF\API;

if (! defined('SMF'))
	die('No direct access...');

/**
 * Stores API keys as irreversible hashes and resolves presented bearer tokens
 * against them.
 *
 * Only a SHA-256 digest is persisted, so a leaked copy of the forum settings
 * or the database no longer exposes usable keys. The raw token exists exactly
 * once, in the admin's browser right after it is generated. Tokens are 256-bit
 * random values, which is why an unkeyed digest is enough.
 */
class ApiKeys
{
	/** Marker for the stored format, so a future change can be detected. */
	private const FORMAT = 'smf-api-keys-v2';

	/** Entropy of a generated token in bytes (256 bits). */
	private const TOKEN_BYTES = 32;

	/**
	 * A fresh opaque token. The only moment it is available is the response
	 * that creates it, so it is never written to the database in this form.
	 */
	public static function generate(): string
	{
		return bin2hex(random_bytes(self::TOKEN_BYTES));
	}

	/**
	 * The one-way digest stored for a token.
	 */
	public static function hash(string $token): string
	{
		return hash('sha256', $token);
	}

	/**
	 * Whether a value is a digest produced by hash().
	 */
	public static function isHash(string $value): bool
	{
		return preg_match('/\A[0-9a-f]{64}\z/', $value) === 1;
	}

	/**
	 * Normalize a list of rows for storage. Invalid rows are dropped.
	 *
	 * @param array<int, array{hash?: string, member?: int}> $rows
	 */
	public static function encode(array $rows): string
	{
		$keys = [];

		foreach ($rows as $row) {
			$hash   = (string) ($row['hash'] ?? '');
			$member = (int) ($row['member'] ?? 0);

			if (self::isHash($hash) && $member > 0) {
				$keys[] = ['hash' => $hash, 'member' => $member];
			}
		}

		return (string) json_encode(['format' => self::FORMAT, 'keys' => $keys]);
	}

	/**
	 * The stored key rows.
	 *
	 * @return array<int, array{hash: string, member: int}>
	 */
	public function rows(): array
	{
		global $modSettings;

		return self::parse((string) ($modSettings['api_keys'] ?? ''));
	}

	/**
	 * Resolve a presented token to its member id, or null when it does not
	 * match any stored hash. Every comparison is timing-safe.
	 */
	public function resolve(string $token): ?int
	{
		if ($token === '') {
			return null;
		}

		$hash = self::hash($token);

		foreach ($this->rows() as $row) {
			if (hash_equals($row['hash'], $hash)) {
				return $row['member'];
			}
		}

		return null;
	}

	/**
	 * @return array<int, array{hash: string, member: int}>
	 */
	private static function parse(string $raw): array
	{
		$data = json_decode($raw, true);

		if (! is_array($data) || ($data['format'] ?? '') !== self::FORMAT) {
			return [];
		}

		return self::decodeRows((array) ($data['keys'] ?? []));
	}

	/**
	 * @param array<int, mixed> $rows
	 * @return array<int, array{hash: string, member: int}>
	 */
	private static function decodeRows(array $rows): array
	{
		$decoded = [];

		foreach ($rows as $row) {
			if (! is_array($row)) {
				continue;
			}

			$hash   = (string) ($row['hash'] ?? '');
			$member = (int) ($row['member'] ?? 0);

			if (self::isHash($hash) && $member > 0) {
				$decoded[] = ['hash' => $hash, 'member' => $member];
			}
		}

		return $decoded;
	}
}
