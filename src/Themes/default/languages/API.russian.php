<?php

// Admin settings page.
$txt['api_title'] = 'RESTful API';
$txt['api_desc'] = 'Предоставляет доступ к данным форума через JSON HTTP API по адресу index.php?action=api.';
$txt['api_enabled'] = 'Включить API';
$txt['api_enabled_subtext'] = 'Когда выключено, любой запрос возвращает ошибку 503.';

// API keys manager.
$txt['api_keys_title'] = 'Ключи API';
$txt['api_keys_info'] = 'Каждый ключ — это секретный токен, привязанный к участнику форума. Хранится только хеш токена: сам токен показывается один раз при создании и восстановить его позже нельзя. Запрос авторизуется токеном (заголовок Authorization: Bearer, заголовок X-API-Key или параметр запроса api_key) и выполняется с правами этого участника.';
$txt['api_keys_key'] = 'Ключ';
$txt['api_keys_member'] = 'ID участника';
$txt['api_keys_actions'] = 'Действия';
$txt['api_keys_remove'] = 'Удалить';
$txt['api_keys_add'] = 'Добавить ключ';
$txt['api_keys_none'] = 'Пока нет ни одного ключа — добавьте его ниже.';
$txt['api_keys_pending'] = 'Будет сгенерирован при сохранении';
$txt['api_keys_created_title'] = 'Новые ключи API';
$txt['api_keys_created_info'] = 'Скопируйте эти ключи сейчас и сохраните в надёжном месте. Они показываются только один раз: в базе хранятся лишь их хеши, поэтому восстановить ключи позже невозможно.';
$txt['api_keys_created_member'] = 'ID участника';
$txt['api_keys_invalid'] = 'Для каждого ключа нужен положительный ID участника.';
