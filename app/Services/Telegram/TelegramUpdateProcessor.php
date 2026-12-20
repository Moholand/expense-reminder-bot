<?php

namespace App\Services\Telegram;

use App\Models\User;
use App\Repositories\TelegramUserRepository;
use Illuminate\Support\Facades\Log;

class TelegramUpdateProcessor
{
    public const WELCOME_MESSAGE = 'سلام! به ربات یادآوری هزینه‌ها خوش آمدید.';

    public function __construct(
        private readonly TelegramApiClient $telegram,
        private readonly TelegramUserRepository $users,
        private readonly TelegramExpenseService $expenses,
    ) {}

    public function process(array $update): void
    {
        $message = $update['message'] ?? [];
        $messageText = $message['text'] ?? null;

        Log::info('Telegram update received.', [
            'update_id' => $update['update_id'],
            'message_text' => $messageText,
        ]);

        $user = $this->persistTelegramUser($message['from'] ?? null);

        if ($messageText === '/start') {
            $this->telegram->sendMessage(
                (int) $message['chat']['id'],
                self::WELCOME_MESSAGE,
            );

            return;
        }

        if (
            $user !== null
            && is_string($messageText)
            && $this->expenses->isExpenseCommand($messageText)
        ) {
            $this->telegram->sendMessage(
                (int) $message['chat']['id'],
                $this->expenses->handle($user, $messageText),
            );
        }
    }

    private function persistTelegramUser(mixed $telegramUser): ?User
    {
        if (! is_array($telegramUser)) {
            return null;
        }

        $telegramId = $this->telegramUserId($telegramUser['id'] ?? null);

        if ($telegramId === null) {
            return null;
        }

        return $this->users->save($telegramId, [
            'first_name' => $this->profileField($telegramUser['first_name'] ?? null),
            'last_name' => $this->profileField($telegramUser['last_name'] ?? null),
            'username' => $this->profileField($telegramUser['username'] ?? null),
        ]);
    }

    private function telegramUserId(mixed $id): ?int
    {
        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            return null;
        }

        $id = (int) $id;

        return $id > 0 ? $id : null;
    }

    private function profileField(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
