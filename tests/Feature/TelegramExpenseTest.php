<?php

namespace Tests\Feature;

use App\Console\Commands\TelegramPoll;
use App\Models\Expense;
use App\Models\User;
use App\Services\Telegram\TelegramExpenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TelegramExpenseTest extends TestCase
{
    use RefreshDatabase;

    private const UPDATE_ID = 222333444;

    private const CHAT_ID = 987654321;

    private const TELEGRAM_USER_ID = 111222333;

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

    public function test_valid_expense_message_creates_expense_for_telegram_user_and_sends_confirmation(): void
    {
        $this->fakeTelegramPollWithMessage(
            '  /expense   Monthly rent  |  12500000  |  2026-01-01 09:30  '
        );

        $this->artisan('telegram:poll')->run();

        $user = User::query()->where('telegram_id', self::TELEGRAM_USER_ID)->firstOrFail();

        $this->assertDatabaseHas('expenses', [
            'user_id' => $user->id,
            'title' => 'Monthly rent',
            'amount' => 12_500_000,
            'due_at' => '2026-01-01 09:30:00',
        ]);
        $this->assertSame(1, Expense::query()->count());
        $this->assertSentTelegramMessage(
            'هزینه «Monthly rent» به مبلغ 12500000 تومان با سررسید 2026-01-01 09:30 ثبت شد.'
        );
        $this->assertSame((string) (self::UPDATE_ID + 1), Redis::get(TelegramPoll::POLLING_OFFSET_KEY));
    }

    #[DataProvider('invalidExpenseMessages')]
    public function test_invalid_expense_message_sends_usage_without_creating_expense(string $messageText): void
    {
        $this->fakeTelegramPollWithMessage($messageText);

        $this->artisan('telegram:poll')->run();

        $this->assertSame(1, User::query()->where('telegram_id', self::TELEGRAM_USER_ID)->count());
        $this->assertSame(0, Expense::query()->count());
        $this->assertSentTelegramMessage(TelegramExpenseService::USAGE_MESSAGE);
        $this->assertSame((string) (self::UPDATE_ID + 1), Redis::get(TelegramPoll::POLLING_OFFSET_KEY));
    }

    public static function invalidExpenseMessages(): array
    {
        return [
            'missing all fields' => ['/expense'],
            'missing due date' => ['/expense Rent | 1000000'],
            'missing title' => ['/expense | 1000000 | 2026-01-01 09:30'],
            'missing amount' => ['/expense Rent |  | 2026-01-01 09:30'],
            'extra field' => ['/expense Rent | 1000000 | 2026-01-01 09:30 | extra'],
            'zero amount' => ['/expense Rent | 0 | 2026-01-01 09:30'],
            'negative amount' => ['/expense Rent | -1000000 | 2026-01-01 09:30'],
            'decimal amount' => ['/expense Rent | 1000.5 | 2026-01-01 09:30'],
            'non-numeric amount' => ['/expense Rent | many | 2026-01-01 09:30'],
            'overflowing amount' => ['/expense Rent | 999999999999999999999999 | 2026-01-01 09:30'],
            'impossible date' => ['/expense Rent | 1000000 | 2026-02-30 09:30'],
            'invalid time' => ['/expense Rent | 1000000 | 2026-01-01 25:00'],
            'wrong date format' => ['/expense Rent | 1000000 | 2026/01/01 09:30'],
            'missing time' => ['/expense Rent | 1000000 | 2026-01-01'],
        ];
    }

    private function fakeTelegramPollWithMessage(string $messageText): void
    {
        Http::fakeSequence('https://api.telegram.org/bot*')
            ->push(['ok' => true, 'result' => [$this->telegramUpdate($messageText)]])
            ->push(['ok' => true, 'result' => ['message_id' => 99]])
            ->push(['ok' => true, 'result' => []]);
    }

    private function telegramUpdate(string $messageText): array
    {
        return [
            'update_id' => self::UPDATE_ID,
            'message' => [
                'message_id' => 42,
                'text' => $messageText,
                'chat' => ['id' => self::CHAT_ID],
                'from' => [
                    'id' => self::TELEGRAM_USER_ID,
                    'is_bot' => false,
                    'first_name' => 'Jane',
                    'last_name' => 'Doe',
                    'username' => 'jane_doe',
                ],
            ],
        ];
    }

    private function assertSentTelegramMessage(string $text): void
    {
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/sendMessage')
            && (int) $request['chat_id'] === self::CHAT_ID
            && $request['text'] === $text);
    }
}
