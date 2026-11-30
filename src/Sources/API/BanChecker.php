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
 * Evaluates SMF's active ban triggers for the member behind an API key.
 *
 * The core is_not_banned() check runs during the regular bootstrap, for the
 * cookie/session identity and before the API key is resolved. It therefore
 * cannot see bans attached to the key's member, and its reaction (fatal_error,
 * logout, cookies) does not fit a JSON response. This class repeats the
 * matching part of that check against the API identity and returns the
 * restrictions; the caller turns them into a JSON error or into the
 * $_SESSION['ban'] state banPermissions() consumes.
 */
class BanChecker
{
	/** Ban group flags the API cares about. */
	private const RESTRICTIONS = ['cannot_access', 'cannot_login', 'cannot_post'];

	/**
	 * Permissions SMF removes for a cannot_post ban or a warning mute.
	 *
	 * This mirrors the list in banPermissions(). The mod has to repeat it
	 * because allowedTo($permission, $board) reads board permissions directly
	 * from the database and never consults the array banPermissions() trimmed.
	 */
	public const DENIED_PERMISSIONS = [
		'pm_send',
		'calendar_post', 'calendar_edit_own', 'calendar_edit_any',
		'poll_post',
		'poll_add_own', 'poll_add_any',
		'poll_edit_own', 'poll_edit_any',
		'poll_lock_own', 'poll_lock_any',
		'poll_remove_own', 'poll_remove_any',
		'manage_attachments', 'manage_smileys', 'manage_boards', 'admin_forum', 'manage_permissions',
		'moderate_forum', 'manage_membergroups', 'manage_bans', 'send_mail', 'edit_news',
		'profile_identity_any', 'profile_extra_any', 'profile_title_any',
		'profile_forum_any', 'profile_other_any', 'profile_signature_any',
		'post_new', 'post_reply_own', 'post_reply_any',
		'delete_own', 'delete_any', 'delete_replies',
		'make_sticky',
		'merge_any', 'split_any',
		'modify_own', 'modify_any', 'modify_replies',
		'move_any',
		'lock_own', 'lock_any',
		'remove_own', 'remove_any',
		'post_unapproved_topics', 'post_unapproved_replies_own', 'post_unapproved_replies_any',
	];

	/**
	 * Whether the member is currently muted by the warning system.
	 */
	public static function isWarningMuted(): bool
	{
		global $user_info, $modSettings;

		return ! empty($modSettings['warning_mute'])
			&& (int) $modSettings['warning_mute'] <= (int) ($user_info['warning'] ?? 0);
	}

	/**
	 * Whether the member is above the warning_moderate threshold.
	 */
	public static function isWarningModerated(): bool
	{
		global $user_info, $modSettings;

		return ! empty($modSettings['warning_moderate'])
			&& (int) $modSettings['warning_moderate'] <= (int) ($user_info['warning'] ?? 0);
	}

	/**
	 * @param array<string, mixed> $member Members row with id_member and email_address.
	 * @return array{
	 *     cannot_access: bool,
	 *     cannot_login: bool,
	 *     cannot_post: bool,
	 *     reason: string,
	 *     ids: array<int, int>
	 * }
	 */
	public function restrictions(array $member, string $ip = '', string $ip2 = ''): array
	{
		$restrictions = [
			'cannot_access' => false,
			'cannot_login'  => false,
			'cannot_post'   => false,
			'reason'        => '',
			'ids'           => [],
		];

		foreach ($this->banRows($member, $ip, $ip2) as $row) {
			foreach (self::RESTRICTIONS as $type) {
				if (empty($row[$type]))
					continue;

				$restrictions[$type] = true;

				$id = (int) ($row['id_ban'] ?? 0);

				if ($id > 0) {
					$restrictions['ids'][$id] = $id;
				}

				if ($restrictions['reason'] === '' && ! empty($row['reason'])) {
					$restrictions['reason'] = (string) $row['reason'];
				}
			}
		}

		$restrictions['ids'] = array_values($restrictions['ids']);

		return $restrictions;
	}

	/**
	 * The unexpired ban groups that match the member's id, email or either of
	 * the request IP addresses (and the reverse-DNS hostname when enabled).
	 *
	 * @param array<string, mixed> $member
	 * @return array<int, array<string, mixed>>
	 */
	private function banRows(array $member, string $ip, string $ip2): array
	{
		global $modSettings;

		$where  = [];
		$params = ['current_time' => time()];

		foreach (['ip' => $ip, 'ip2' => $ip2] as $name => $address) {
			if ($address === '' || ! filter_var($address, FILTER_VALIDATE_IP))
				continue;

			// BAN_CHECK_IP is normally the same address as REMOTE_ADDR.
			if ($name === 'ip2' && $address === $ip)
				continue;

			$where[] = '{inet:' . $name . '} BETWEEN bi.ip_low AND bi.ip_high';

			$params[$name] = $address;

			if (empty($modSettings['disableHostnameLookup']) && function_exists('host_from_ip')) {
				$hostname = (string) host_from_ip($address);

				if ($hostname !== '') {
					$where[] = '({string:hostname' . $name . '} LIKE bi.hostname)';

					$params['hostname' . $name] = $hostname;
				}
			}
		}

		$email = trim((string) ($member['email_address'] ?? ''));

		if ($email !== '') {
			$where[] = '({string:email} LIKE bi.email_address)';

			$params['email'] = $email;
		}

		$idMember = (int) ($member['id_member'] ?? 0);

		if ($idMember > 0) {
			$where[] = 'bi.id_member = {int:id_member}';

			$params['id_member'] = $idMember;
		}

		if ($where === []) {
			return [];
		}

		return (new Query())
			->from('{db_prefix}ban_items AS bi
				INNER JOIN {db_prefix}ban_groups AS bg ON (bg.id_ban_group = bi.id_ban_group
					AND (bg.expire_time IS NULL OR bg.expire_time > {int:current_time}))')
			->where('(' . implode(' OR ', $where) . ')')
			->columns('bi.id_ban, bg.cannot_access, bg.cannot_login, bg.cannot_post, bg.reason')
			->params($params)
			->fetchAll();
	}
}
