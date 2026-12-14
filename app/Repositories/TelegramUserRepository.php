<?php

namespace App\Repositories;

use App\Models\User;

class TelegramUserRepository
{
    /**
     * Persist the Telegram user's profile by their Telegram user ID.
     */
    public function save(int $telegramId, array $profile): User
    {
        return User::query()->updateOrCreate(
            ['telegram_id' => $telegramId],
            [
                'first_name' => $profile['first_name'] ?? null,
                'last_name' => $profile['last_name'] ?? null,
                'username' => $profile['username'] ?? null,
            ],
        );
    }
}
