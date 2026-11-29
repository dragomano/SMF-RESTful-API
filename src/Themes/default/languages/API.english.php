<?php

// Admin settings page.
$txt['api_title'] = 'RESTful API';
$txt['api_desc'] = 'Expose forum data over a JSON HTTP API at index.php?action=api.';
$txt['api_enabled'] = 'Enable the API';
$txt['api_enabled_subtext'] = 'When off, every endpoint answers 503.';

// API keys manager.
$txt['api_keys_title'] = 'API keys';
$txt['api_keys_info'] = 'Each key is a secret token bound to a forum member. Only a hash of the token is stored: the token itself is shown once when it is created and cannot be recovered later. A request authenticates with its token (Authorization: Bearer header, X-API-Key header, or api_key query parameter) and then acts with that member&rsquo;s permissions.';
$txt['api_keys_key'] = 'Key';
$txt['api_keys_member'] = 'Member ID';
$txt['api_keys_actions'] = 'Actions';
$txt['api_keys_remove'] = 'Remove';
$txt['api_keys_add'] = 'Add key';
$txt['api_keys_none'] = 'No keys yet — add one below.';
$txt['api_keys_pending'] = 'Generated when you save';
$txt['api_keys_created_title'] = 'New API keys';
$txt['api_keys_created_info'] = 'Copy these keys now and store them safely. They are shown only once: only their hashes are saved, so they cannot be recovered later.';
$txt['api_keys_created_member'] = 'Member ID';
$txt['api_keys_invalid'] = 'Every API key needs a positive member ID.';
