<?php

namespace Tests\Feature;

use App\Console\Commands\TelegramPoll;
use App\Models\User;
use App\Repositories\TelegramUserRepository;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Sleep;
use PDOException;
use RuntimeException;
use Tests\TestCase;

class TelegramPollTest extends TestCase
{
    use RefreshDatabase;

    private const UPDATE_ID = 123456789;

    private const CHAT_ID = 987654321;

    private const TELEGRAM_USER_ID = 111222333;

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

    public function test_telegram_poll_replies_to_start_command_with_welcome_message(): void
    {
        Http::fakeSequence('https://api.telegram.org/bot*')
            ->push(['ok' => true, 'result' => [$this->telegramUpdate('/start')]])
            ->push(['ok' => true, 'result' => ['message_id' => 99]])
            ->push(['ok' => true, 'result' => []]);

        $this->artisan('telegram:poll')->run();

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://api.telegram.org/bottest-telegram-bot-token/sendMessage'
            && (int) $request['chat_id'] === self::CHAT_ID
            && $request['text'] === TelegramPoll::WELCOME_MESSAGE);

        $this->assertSame((string) (self::UPDATE_ID + 1), Redis::get(TelegramPoll::POLLING_OFFSET_KEY));
    }

    public function test_telegram_poll_ignores_messages_that_are_not_start_command(): void
    {
        Http::fakeSequence('https://api.telegram.org/bot*')
            ->push(['ok' => true, 'result' => [$this->telegramUpdate()]])
            ->push(['ok' => true, 'result' => []]);

        $this->artisan('telegram:poll')->run();

        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/sendMessage'));

        $this->assertSame((string) (self::UPDATE_ID + 1), Redis::get(TelegramPoll::POLLING_OFFSET_KEY));
    }

    public function test_telegram_poll_creates_telegram_user_from_update(): void
    {
        Http::fakeSequence('https://api.telegram.org/bot*')
            ->push(['ok' => true, 'result' => [$this->telegramUpdate(self::MESSAGE_TEXT, $this->telegramUser())]])
            ->push(['ok' => true, 'result' => []]);

        $this->artisan('telegram:poll')->run();

        $this->assertDatabaseHas('users', [
            'telegram_id' => self::TELEGRAM_USER_ID,
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'username' => 'jane_doe',
        ]);
        $this->assertSame(1, User::query()->where('telegram_id', self::TELEGRAM_USER_ID)->count());
        $this->assertSame((string) (self::UPDATE_ID + 1), Redis::get(TelegramPoll::POLLING_OFFSET_KEY));
    }

    public function test_telegram_poll_updates_existing_telegram_user_without_creating_a_duplicate(): void
    {
        $user = User::factory()->create([
            'telegram_id' => self::TELEGRAM_USER_ID,
            'first_name' => 'Old',
            'last_name' => 'Name',
            'username' => 'old_username',
        ]);

        Http::fakeSequence('https://api.telegram.org/bot*')
            ->push(['ok' => true, 'result' => [$this->telegramUpdate(self::MESSAGE_TEXT, $this->telegramUser([
                'first_name' => 'Janet',
                'last_name' => 'Smith',
                'username' => 'janet_smith',
            ]))]])
            ->push(['ok' => true, 'result' => []]);

        $this->artisan('telegram:poll')->run();

        $user->refresh();

        $this->assertSame('Janet', $user->first_name);
        $this->assertSame('Smith', $user->last_name);
        $this->assertSame('janet_smith', $user->username);
        $this->assertSame(1, User::query()->where('telegram_id', self::TELEGRAM_USER_ID)->count());
        $this->assertSame((string) (self::UPDATE_ID + 1), Redis::get(TelegramPoll::POLLING_OFFSET_KEY));
    }

    public function test_telegram_poll_does_not_create_user_when_update_has_no_usable_telegram_user_id(): void
    {
        Http::fakeSequence('https://api.telegram.org/bot*')
            ->push(['ok' => true, 'result' => [$this->telegramUpdate()]])
            ->push(['ok' => true, 'result' => []]);

        $this->artisan('telegram:poll')->run();

        $this->assertSame(0, User::query()->count());
        $this->assertSame((string) (self::UPDATE_ID + 1), Redis::get(TelegramPoll::POLLING_OFFSET_KEY));
    }

    public function test_telegram_poll_does_not_advance_offset_when_user_persistence_fails(): void
    {
        $savedOffset = self::UPDATE_ID - 100;

        Redis::set(TelegramPoll::POLLING_OFFSET_KEY, (string) $savedOffset);

        $this->mock(TelegramUserRepository::class)
            ->shouldReceive('save')
            ->andThrow(new QueryException(
                'testing',
                'insert into users (telegram_id) values (?)',
                [self::TELEGRAM_USER_ID],
                new PDOException('Database is unavailable.'),
            ));

        Http::fakeSequence('https://api.telegram.org/bot*')
            ->push(['ok' => true, 'result' => [$this->telegramUpdate(self::MESSAGE_TEXT, $this->telegramUser())]]);

        $this->artisan('telegram:poll')->assertFailed();

        $this->assertSame((string) $savedOffset, Redis::get(TelegramPoll::POLLING_OFFSET_KEY));
        $this->assertDatabaseMissing('users', ['telegram_id' => self::TELEGRAM_USER_ID]);
        Sleep::assertSleptTimes(2);
    }

    public function test_telegram_poll_retries_transient_send_message_failure_then_advances_offset(): void
    {
        $savedOffset = self::UPDATE_ID - 100;

        Redis::set(TelegramPoll::POLLING_OFFSET_KEY, (string) $savedOffset);

        Http::fakeSequence('https://api.telegram.org/bot*')
            ->push(['ok' => true, 'result' => [$this->telegramUpdate('/start')]])
            ->push(['ok' => false, 'description' => 'Bad Request'], 400)
            ->push(['ok' => true, 'result' => ['message_id' => 99]])
            ->push(['ok' => true, 'result' => []]);

        $this->artisan('telegram:poll')->run();

        $requests = Http::recorded();
        $sendMessageRequests = $requests
            ->filter(fn (array $pair) => $pair[0]->method() === 'POST')
            ->values();

        $this->assertCount(2, $sendMessageRequests);
        $this->assertSame((string) (self::UPDATE_ID + 1), Redis::get(TelegramPoll::POLLING_OFFSET_KEY));
        Sleep::assertSleptTimes(3);
    }

    public function test_telegram_poll_exits_with_failure_without_advancing_offset_when_update_retries_are_exhausted(): void
    {
        $savedOffset = self::UPDATE_ID - 100;

        Redis::set(TelegramPoll::POLLING_OFFSET_KEY, (string) $savedOffset);

        Http::fakeSequence('https://api.telegram.org/bot*')
            ->push(['ok' => true, 'result' => [$this->telegramUpdate('/start')]])
            ->push(['ok' => false, 'description' => 'Bad Request'], 400)
            ->push(['ok' => false, 'description' => 'Bad Request'], 400)
            ->push(['ok' => false, 'description' => 'Bad Request'], 400);

        $this->artisan('telegram:poll')->assertFailed();

        $requests = Http::recorded();
        $sendMessageRequests = $requests
            ->filter(fn (array $pair) => $pair[0]->method() === 'POST')
            ->values();

        $this->assertCount(3, $sendMessageRequests);
        $this->assertSame((string) $savedOffset, Redis::get(TelegramPoll::POLLING_OFFSET_KEY));
        Sleep::assertSleptTimes(2);
    }

    public function test_telegram_poll_does_not_advance_saved_offset_when_update_processing_fails(): void
    {
        $savedOffset = self::UPDATE_ID - 100;

        Redis::set(TelegramPoll::POLLING_OFFSET_KEY, (string) $savedOffset);

        Log::spy();
        Log::shouldReceive('info')
            ->times(3)
            ->andThrow(new RuntimeException('Unable to process Telegram update.'));

        Http::fakeSequence('https://api.telegram.org/bot*')
            ->push(['ok' => true, 'result' => [$this->telegramUpdate()]]);

        $this->artisan('telegram:poll')->assertFailed();

        Log::shouldHaveReceived('info')->times(3);

        $this->assertSame((string) $savedOffset, Redis::get(TelegramPoll::POLLING_OFFSET_KEY));
        Sleep::assertSleptTimes(2);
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

    private function telegramUpdate(string $messageText = self::MESSAGE_TEXT, ?array $telegramUser = null): array
    {
        $message = [
            'message_id' => 42,
            'text' => $messageText,
            'chat' => ['id' => self::CHAT_ID],
        ];

        if ($telegramUser !== null) {
            $message['from'] = $telegramUser;
        }

        return [
            'update_id' => self::UPDATE_ID,
            'message' => $message,
        ];
    }

    private function telegramUser(array $overrides = []): array
    {
        return array_merge([
            'id' => self::TELEGRAM_USER_ID,
            'is_bot' => false,
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'username' => 'jane_doe',
        ], $overrides);
    }
}
