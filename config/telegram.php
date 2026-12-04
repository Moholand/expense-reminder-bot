<?php

return [
    'bot_token' => env('TELEGRAM_BOT_TOKEN'),
    'bot_username' => env('TELEGRAM_BOT_USERNAME'),
    'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    'api_url' => 'https://api.telegram.org/bot',
    'poll_timeout' => env('TELEGRAM_POLL_TIMEOUT', 60),
];
