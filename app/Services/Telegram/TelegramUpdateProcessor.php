<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Log;

class TelegramUpdateProcessor
{
    public const WELCOME_MESSAGE = 'سلام! به ربات یادآوری هزینه‌ها خوش آمدید.';

    public function __construct(private readonly TelegramApiClient $telegram) {}

    public function process(array $update): void
    {
        $messageText = $update['message']['text'] ?? null;

        Log::info('Telegram update received.', [
            'update_id' => $update['update_id'],
            'message_text' => $messageText,
        ]);

        if ($messageText === '/start') {
            $this->telegram->sendMessage(
                (int) $update['message']['chat']['id'],
                self::WELCOME_MESSAGE,
            );
        }
    }
}
