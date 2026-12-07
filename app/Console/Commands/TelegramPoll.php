<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

#[Signature('telegram:poll')]
#[Description('Poll the Telegram Bot API for updates until polling is stopped')]
class TelegramPoll extends Command
{
    public const POLLING_OFFSET_KEY = 'telegram:poll:offset';

    public const WELCOME_MESSAGE = 'سلام! به ربات یادآوری هزینه‌ها خوش آمدید.';

    private const MAX_CONSECUTIVE_FAILURES = 3;

    private const RETRY_DELAY_SECONDS = 5;

    public function handle(): int
    {
        $offset = $this->getSavedOffset();
        $consecutiveFailures = 0;

        while (true) {
            try {
                $updates = $this->fetchUpdates($offset);
            } catch (Throwable $exception) {
                $consecutiveFailures++;

                Log::error('Telegram update polling failed.', [
                    'exception' => $exception::class,
                ]);

                if ($consecutiveFailures >= self::MAX_CONSECUTIVE_FAILURES) {
                    return self::FAILURE;
                }

                Sleep::sleep(self::RETRY_DELAY_SECONDS);

                continue;
            }

            $consecutiveFailures = 0;

            foreach ($updates as $update) {
                $this->processUpdate($update);

                $offset = (int) $update['update_id'] + 1;

                $this->saveOffset($offset);
            }
        }

        return self::SUCCESS;
    }

    /**
     * Fetch the next batch of pending Telegram updates using long polling.
     */
    protected function fetchUpdates(int $offset): array
    {
        $timeout = (int) config('telegram.poll_timeout', 60);

        $response = Http::timeout($this->httpTimeout())->get($this->getUpdatesUrl(), [
            'offset' => $offset,
            'timeout' => $timeout,
        ]);

        if (! $response->successful() || $response->json('ok') !== true) {
            throw new RuntimeException('Telegram getUpdates failed with status code ' . $response->status());
        }

        $updates = $response->json('result') ?? [];

        return $updates;
    }

    /**
     * Process a single Telegram update by logging it and replying to the start command.
     */
    protected function processUpdate(array $update): void
    {
        $messageText = $update['message']['text'] ?? null;

        Log::info('Telegram update received.', [
            'update_id' => $update['update_id'],
            'message_text' => $messageText,
        ]);

        if ($messageText === '/start') {
            $this->sendWelcomeMessage($update['message']['chat']['id']);
        }
    }

    protected function sendWelcomeMessage(int $chatId): void
    {
        $response = Http::timeout($this->httpTimeout())->post($this->getSendMessageUrl(), [
            'chat_id' => $chatId,
            'text' => self::WELCOME_MESSAGE,
        ]);

        if (! $response->successful() || $response->json('ok') !== true) {
            throw new RuntimeException('Telegram sendMessage failed with status code ' . $response->status());
        }
    }

    protected function getUpdatesUrl(): string
    {
        $apiUrl = rtrim((string) config('telegram.api_url'), '/');

        return $apiUrl . config('telegram.bot_token') . '/getUpdates';
    }

    protected function getSendMessageUrl(): string
    {
        $apiUrl = rtrim((string) config('telegram.api_url'), '/');

        return $apiUrl . config('telegram.bot_token') . '/sendMessage';
    }

    protected function httpTimeout(): int
    {
        return (int) config('telegram.poll_timeout', 60) + 10;
    }

    protected function getSavedOffset(): int
    {
        return (int) Redis::get(self::POLLING_OFFSET_KEY);
    }

    protected function saveOffset(int $offset): void
    {
        Redis::set(self::POLLING_OFFSET_KEY, (string) $offset);
    }
}
