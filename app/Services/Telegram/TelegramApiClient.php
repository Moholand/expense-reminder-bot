<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class TelegramApiClient
{
    public function getUpdates(int $offset): array
    {
        $response = Http::timeout($this->httpTimeout())->get($this->endpoint('getUpdates'), [
            'offset' => $offset,
            'timeout' => (int) config('telegram.poll_timeout', 60),
        ]);

        if (! $response->successful() || $response->json('ok') !== true) {
            throw new RuntimeException('Telegram getUpdates failed with status code '.$response->status());
        }

        return $response->json('result') ?? [];
    }

    public function sendMessage(int $chatId, string $text): void
    {
        $response = Http::timeout($this->httpTimeout())->post($this->endpoint('sendMessage'), [
            'chat_id' => $chatId,
            'text' => $text,
        ]);

        if (! $response->successful() || $response->json('ok') !== true) {
            throw new RuntimeException('Telegram sendMessage failed with status code '.$response->status());
        }
    }

    private function endpoint(string $method): string
    {
        $apiUrl = rtrim((string) config('telegram.api_url'), '/');

        return $apiUrl.config('telegram.bot_token').'/'.$method;
    }

    private function httpTimeout(): int
    {
        return (int) config('telegram.poll_timeout', 60) + 10;
    }
}
