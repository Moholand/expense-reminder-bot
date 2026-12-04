<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class TelegramPollTest extends TestCase
{
    private const UPDATE_ID = 123456789;

    private const MESSAGE_TEXT = 'Hello bot';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'telegram.bot_token' => 'test-telegram-bot-token',
            'telegram.api_url' => 'https://api.telegram.org/bot',
            'telegram.poll_timeout' => 60,
        ]);
    }

    public function test_telegram_poll_receives_and_logs_telegram_update(): void
    {
        Log::spy();

        Http::fakeSequence('https://api.telegram.org/bot*')
            ->push(['ok' => true, 'result' => [$this->telegramUpdate()]])
            ->push(['ok' => true, 'result' => []]);

        $this->artisan('telegram:poll')->run();

        Log::shouldHaveReceived('info')
            ->once()
            ->with('Telegram update received.', [
                'update_id' => self::UPDATE_ID,
                'message_text' => self::MESSAGE_TEXT,
            ]);
    }

    public function test_telegram_poll_advances_offset_after_processing_update(): void
    {
        Http::fakeSequence('https://api.telegram.org/bot*')
            ->push(['ok' => true, 'result' => [$this->telegramUpdate()]])
            ->push(['ok' => true, 'result' => []]);

        $this->artisan('telegram:poll')->run();

        $requests = Http::recorded();

        $this->assertCount(2, $requests);
        $this->assertSame(0, $requests[0][0]['offset']);
        $this->assertSame(self::UPDATE_ID + 1, $requests[1][0]['offset']);
    }

    public function test_telegram_poll_retries_with_a_delay_after_a_telegram_request_failure(): void
    {
        $attempts = 0;

        Http::fake([
            'https://api.telegram.org/bot*' => function ($request) use (&$attempts) {
                $attempts++;

                return Http::failedConnection()($request);
            },
        ]);

        $this->artisan('telegram:poll')->assertFailed();

        $this->assertSame(3, $attempts);
        Sleep::assertSleptTimes(2);
    }

    private function telegramUpdate(): array
    {
        return [
            'update_id' => self::UPDATE_ID,
            'message' => [
                'message_id' => 42,
                'text' => self::MESSAGE_TEXT,
                'chat' => ['id' => 987654321],
            ],
        ];
    }
}
