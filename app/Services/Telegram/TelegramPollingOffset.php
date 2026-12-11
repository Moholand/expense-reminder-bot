<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Redis;

class TelegramPollingOffset
{
    public const KEY = 'telegram:poll:offset';

    public function get(): int
    {
        return (int) Redis::get(self::KEY);
    }

    public function save(int $offset): void
    {
        Redis::set(self::KEY, (string) $offset);
    }
}
