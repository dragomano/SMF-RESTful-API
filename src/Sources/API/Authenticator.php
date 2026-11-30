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
 * Turns an API key into an authenticated SMF member and rebuilds the global
 * user context ($user_info) for that member using SMF's own routines, so that
 * isAllowedTo(), allowedTo() and {query_see_board} behave exactly as they would
 * for a logged-in browser session.
 *
 * Only a hash of each key is kept; see ApiKeys for the storage format.
 */
class Authenticator
{
	/** @var array The authenticated member row (id_member, member_name, ...). */
	private array $member = [];

	/**
	 * Authenticate the request or throw. On success the SMF globals are set up
	 * for the resolved member.
	 */
	public function authenticate(Request $request): void
	{
		$idMember = null;

		// Let mods provide a custom authentication scheme (OAuth, JWT, HMAC,
		// ...) by resolving a member id from the request themselves.
		call_integration_hook('integrate_api_authenticate', [$request, &$idMember]);

		if ($idMember === null) {
			$key = $this->extractKey($request);

			if ($key === '') {
				throw ApiException::unauthorized('Missing API key');
			}

			$idMember = $this->resolveKey($key);

			if ($idMember === null) {
				throw ApiException::unauthorized('Invalid API key');
			}
		}

		$this->member = $this->loadMember((int) $idMember);

		if ($this->member === []) {
			throw ApiException::unauthorized('The member tied to this key no longer exists');
		}

		$this->enforceBans();
		$this->applyUserContext();
	}

	public function id(): int
	{
		return (int) ($this->member['id_member'] ?? 0);
	}

	public function member(): array
	{
		return $this->member;
	}

	public function isAdmin(): bool
	{
		global $user_info;

		return ! empty($user_info['is_admin']);
	}

	/**
	 * Guard a permission the SMF way; throws 403 when the member lacks it.
	 */
	public function require(string $permission, $boards = null): void
	{
		if (! allowedTo($permission, $boards)) {
			throw ApiException::forbidden('You lack the "' . $permission . '" permission');
		}
	}

	/**
	 * Pull the token from the Authorization header or the X-API-Key header.
	 *
	 * A query-string token is deliberately unsupported: URLs end up in access
	 * logs and in SMF's log_online table, which would expose the raw key.
	 */
	private function extractKey(Request $request): string
	{
		$auth = (string) $request->header('authorization', '');

		if (stripos($auth, 'bearer ') === 0) {
			return trim(substr($auth, 7));
		}

		$header = $request->header('x-api-key');

		if (! empty($header)) {
			return trim($header);
		}

		return '';
	}

	/**
	 * Match the token against the stored hashes without leaking timing.
	 */
	private function resolveKey(string $key): ?int
	{
		return (new ApiKeys())->resolve($key);
	}

	private function loadMember(int $idMember): array
	{
		$row = (new Query())
			->from('{db_prefix}members')
			->where('id_member = {int:id}')
			->columns('id_member, member_name, real_name, email_address, id_group, id_post_group,
				additional_groups, is_activated, warning')
			->params(['id' => $idMember])
			->first();

		if ($row === null) {
			return [];
		}

		// 11 is an activated member marked as banned with cannot_access. The ban
		// checker below decides whether that ban is still in force: the flag can
		// remain set after the ban expires.
		if (! in_array((int) $row['is_activated'], [1, 11], true)) {
			return [];
		}

		return $row;
	}

	/**
	 * Rebuild $user_info for the resolved member and load their permissions and
	 * board-visibility queries via the core helpers.
	 */
	private function applyUserContext(): void
	{
		global $user_info, $modSettings;

		$groups = $this->groups();

		$user_info['id']             = (int) $this->member['id_member'];
		$user_info['username']       = $this->member['member_name'];
		$user_info['name']           = $this->member['real_name'];
		$user_info['email']          = $this->member['email_address'];
		$user_info['is_guest']       = false;
		$user_info['groups']         = $groups;
		$user_info['is_admin']       = in_array(1, $groups, true);
		$user_info['warning']        = (int) ($this->member['warning'] ?? 0);
		$user_info['possibly_robot'] = false;
		$user_info['ignoreboards']   = [];
		$user_info['permissions']    = [];

		$user_info['can_manage_boards'] = $user_info['is_admin']
			|| (! empty($modSettings['board_manager_groups'])
				&& count(array_intersect($groups, explode(',', (string) $modSettings['board_manager_groups']))) > 0);

		// Board-visibility clauses ({query_see_board} etc.) for this member.
		$user_info = array_merge($user_info, build_query_board($user_info['id']));

		// Populate $user_info['permissions'] from the member's groups.
		loadPermissions();
	}

	/**
	 * @return array<int, int>
	 */
	private function groups(): array
	{
		return array_values(array_unique(array_merge(
			[(int) $this->member['id_group'], (int) $this->member['id_post_group']],
			array_map(intval(...), array_filter(explode(',', (string) $this->member['additional_groups'])))
		)));
	}

	/**
	 * Apply SMF's ban rules to the API member.
	 *
	 * The bootstrap check only saw the cookie/guest identity. Clear its result,
	 * evaluate the member's own triggers, and either reject the request or leave
	 * $_SESSION['ban'] in the shape banPermissions() expects.
	 */
	private function enforceBans(): void
	{
		global $user_info;

		unset(
			$_SESSION['ban']['cannot_access'],
			$_SESSION['ban']['cannot_login'],
			$_SESSION['ban']['cannot_post'],
			$_SESSION['ban']['expire_time']
		);

		// SMF never bans administrators; the boot check uses the same rule.
		if (in_array(1, $this->groups(), true))
			return;

		$ip   = (string) ($user_info['ip'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
		$ip2  = (string) ($user_info['ip2'] ?? $_SERVER['BAN_CHECK_IP'] ?? $ip);
		$bans = (new BanChecker())->restrictions($this->member, $ip, $ip2);

		// Keep the cached ban metadata in sync: a later is_not_banned() call in
		// this request must re-check this member, not the boot user.
		$_SESSION['ban']['last_checked'] = time();
		$_SESSION['ban']['id_member']    = (int) $this->member['id_member'];
		$_SESSION['ban']['ip']           = $ip;
		$_SESSION['ban']['ip2']          = $ip2;
		$_SESSION['ban']['email']        = (string) $this->member['email_address'];

		if ($bans['cannot_access'] || $bans['cannot_login']) {
			throw ApiException::forbidden($this->banMessage($bans));
		}

		if ($bans['cannot_post']) {
			$_SESSION['ban']['cannot_post'] = [
				'reason' => $bans['reason'],
				'ids'    => $bans['ids'],
			];
		}
	}

	/**
	 * @param array{
	 *     cannot_access: bool,
	 *     cannot_login: bool,
	 *     cannot_post: bool,
	 *     reason: string,
	 *     ids: array<int, int>
	 * } $bans
	 */
	private function banMessage(array $bans): string
	{
		$message = 'You are banned from using the API';

		if (($bans['reason'] ?? '') !== '') {
			$message .= ': ' . $bans['reason'];
		}

		return $message;
	}
}
