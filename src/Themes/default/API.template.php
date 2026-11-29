<?php declare(strict_types=1);

/**
 * @package SMF RESTful API
 * @author Bugo <bugo@dragomano.ru>
 * @copyright 2026 Bugo
 * @license https://opensource.org/licenses/MIT The MIT License
 */

if (! defined('SMF'))
	die('No direct access...');

/**
 * The API settings page: the "enabled" switch, a one-time reveal of freshly
 * generated keys, and a table-based editor for the existing (hashed) keys.
 */
function template_api_settings(): void
{
	global $context, $txt, $modSettings;

	// A token exists in readable form only in the response that created it.
	if (! empty($context['api_new_keys'])) {
		echo '
	<div class="cat_bar">
		<h3 class="catbg">', $txt['api_keys_created_title'], '</h3>
	</div>
	<div class="windowbg noup">
		<p>', $txt['api_keys_created_info'], '</p>
		<ul class="api_new_keys">';

		foreach ($context['api_new_keys'] as $key) {
			echo '
			<li><code class="api_new_key">', $key['token'], '</code>
				<span class="smalltext">(', $txt['api_keys_created_member'], ': ', (int) $key['member'], ')</span></li>';
		}

		echo '
		</ul>
	</div>';
	}

	echo '
	<form action="', $context['post_url'], '" method="post" accept-charset="', $context['character_set'], '" id="api_settings">';

	if (! empty($context['error_message'])) {
		echo '
		<div class="errorbox">', $context['error_message'], '</div>';
	}

	echo '
		<div class="cat_bar">
			<h3 class="catbg">', $txt['api_title'], '</h3>
		</div>
		<div class="information">', $txt['api_keys_info'], '</div>
		<div class="windowbg noup">
			<dl class="settings">
				<dt>
					<strong><label for="api_enabled">', $txt['api_enabled'], '</label></strong>
					<div class="smalltext">', $txt['api_enabled_subtext'], '</div>
				</dt>
				<dd>
					<input type="checkbox" name="api_enabled" id="api_enabled" value="1"', empty($modSettings['api_enabled']) ? '' : ' checked', '>
				</dd>
			</dl>
		</div>
		<br>
		<div class="cat_bar">
			<h3 class="catbg">', $txt['api_keys_title'], '</h3>
		</div>
		<table class="table_grid" id="api_keys_table">
			<thead>
				<tr class="title_bar">
					<th class="lefttext">', $txt['api_keys_key'], '</th>
					<th class="lefttext" style="width: 16ex; white-space: nowrap">', $txt['api_keys_member'], '</th>
					<th class="centertext" style="width: 30ex; white-space: nowrap">', $txt['api_keys_actions'], '</th>
				</tr>
			</thead>
			<tbody id="api_keys_body">';

	foreach ($context['api_keys'] as $key) {
		$hash   = (string) ($key['hash'] ?? '');
		$member = (int) ($key['member'] ?? 0);

		echo '
				<tr class="windowbg">
					<td class="api_cell_token">';

		if ($hash === '') {
			echo '
						<span class="api_pending">', $txt['api_keys_pending'], '</span>
						<input type="hidden" name="api_key_hash[]" value="">';
		} else {
			echo '
						<code class="api_fingerprint">', substr($hash, 0, 12), '&hellip;</code>
						<input type="hidden" name="api_key_hash[]" value="', $hash, '">';
		}

		echo '
					</td>
					<td class="api_cell_member"><input type="number" min="1" name="api_key_member[]" value="', $member > 0 ? (string) $member : '', '" required></td>
					<td class="centertext api_cell_actions" style="white-space: nowrap">
						<button type="button" class="button api_del">', $txt['api_keys_remove'], '</button>
					</td>
				</tr>';
	}

	echo '
				<tr class="windowbg" id="api_keys_empty"', empty($context['api_keys']) ? '' : ' style="display: none"', '>
					<td colspan="3" class="centertext">', $txt['api_keys_none'], '</td>
				</tr>
			</tbody>
		</table>
		<div class="windowbg noup">
			<a href="javascript:void(0);" class="button" id="api_add_key">', $txt['api_keys_add'], '</a>
		</div>
		<div class="righttext padding">
			<input type="submit" class="button" value="', $txt['save'], '">
		</div>
		<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '">
	</form>';

	echo /** @lang text */ '
	<script>
	(function () {
		var pendingText = ', json_encode($txt['api_keys_pending'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ';
		var removeText  = ', json_encode($txt['api_keys_remove'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), ';

		const body  = document.getElementById("api_keys_body");
		const empty = document.getElementById("api_keys_empty");

		function refreshEmpty() {
			const rows = body.querySelectorAll("tr.windowbg:not(#api_keys_empty)");
			empty.style.display = rows.length ? "none" : "";
		}

		document.getElementById("api_add_key").addEventListener("click", function () {
			const tr = document.createElement("tr");
			tr.className = "windowbg";

			const tokenCell = document.createElement("td");
			tokenCell.className = "api_cell_token";
			const pending = document.createElement("span");
			pending.className = "api_pending";
			pending.textContent = pendingText;
			const hash = document.createElement("input");
			hash.type = "hidden";
			hash.name = "api_key_hash[]";
			hash.value = "";
			tokenCell.appendChild(pending);
			tokenCell.appendChild(hash);

			const memberCell = document.createElement("td");
			memberCell.className = "api_cell_member";
			const member = document.createElement("input");
			member.type = "number";
			member.min = "1";
			member.name = "api_key_member[]";
			member.required = true;
			memberCell.appendChild(member);

			const actionsCell = document.createElement("td");
			actionsCell.className = "centertext api_cell_actions";
			actionsCell.style.whiteSpace = "nowrap";
			const remove = document.createElement("button");
			remove.type = "button";
			remove.className = "button api_del";
			remove.textContent = removeText;
			actionsCell.appendChild(remove);

			tr.appendChild(tokenCell);
			tr.appendChild(memberCell);
			tr.appendChild(actionsCell);

			body.insertBefore(tr, empty);
			member.focus();
			refreshEmpty();
		});

		body.addEventListener("click", function (e) {
			if (e.target.classList.contains("api_del")) {
				e.target.closest("tr").remove();
				refreshEmpty();
			}
		});
	})();
	</script>';
}
