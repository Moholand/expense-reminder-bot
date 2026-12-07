<?php

namespace Tests\Feature;

use App\Console\Commands\TelegramPoll;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Sleep;
use RuntimeException;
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

        Redis::del(TelegramPoll::POLLING_OFFSET_KEY);
    }

    protected function tearDown(): void
    {
        Redis::del(TelegramPoll::POLLING_OFFSET_KEY);

        parent::tearDown();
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
        $this->assertSame((string) (self::UPDATE_ID + 1), Redis::get(TelegramPoll::POLLING_OFFSET_KEY));
    }

    public function test_telegram_poll_resumes_from_saved_offset_when_restarted(): void
    {
        $savedOffset = self::UPDATE_ID - 100;

        Redis::set(TelegramPoll::POLLING_OFFSET_KEY, (string) $savedOffset);

        Http::fakeSequence('https://api.telegram.org/bot*')
            ->push(['ok' => true, 'result' => [$this->telegramUpdate()]])
            ->push(['ok' => true, 'result' => []]);

        $this->artisan('telegram:poll')->run();

        $requests = Http::recorded();

        $this->assertCount(2, $requests);
        $this->assertSame($savedOffset, $requests[0][0]['offset']);
        $this->assertSame(self::UPDATE_ID + 1, $requests[1][0]['offset']);
        $this->assertSame((string) (self::UPDATE_ID + 1), Redis::get(TelegramPoll::POLLING_OFFSET_KEY));
    }

    public function test_telegram_poll_does_not_advance_saved_offset_when_update_processing_fails(): void
    {
        $savedOffset = self::UPDATE_ID - 100;

        Redis::set(TelegramPoll::POLLING_OFFSET_KEY, (string) $savedOffset);

        Log::shouldReceive('info')
            ->once()
            ->andThrow(new RuntimeException('Unable to process Telegram update.'));

        Http::fakeSequence('https://api.telegram.org/bot*')
            ->push(['ok' => true, 'result' => [$this->telegramUpdate()]]);

        try {
            $this->artisan('telegram:poll')->run();

            $this->fail('Expected processing the Telegram update to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Unable to process Telegram update.', $exception->getMessage());
        }

        $this->assertSame((string) $savedOffset, Redis::get(TelegramPoll::POLLING_OFFSET_KEY));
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
