<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class TelegramWebhookTest extends TestCase
{
    private const SECRET = 'test-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.webhook_secret' => self::SECRET]);
    }

    public function test_valid_request_is_accepted_and_logs_only_update_id_and_message_text(): void
    {
        Log::spy();

        $response = $this->postJson('/api/telegram/webhook', [
            'update_id' => 123456789,
            'message' => [
                'message_id' => 42,
                'text' => 'Hello bot',
                'chat' => ['id' => 987654321],
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => self::SECRET,
        ]);

        $response->assertOk();

        Log::shouldHaveReceived('info')
            ->once()
            ->with('Telegram update received.', [
                'update_id' => 123456789,
                'message_text' => 'Hello bot',
            ]);
    }

    public function test_request_with_invalid_secret_is_rejected(): void
    {
        Log::spy();

        $response = $this->postJson('/api/telegram/webhook', [
            'update_id' => 123456789,
            'message' => ['text' => 'Hello bot'],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'wrong-secret',
        ]);

        $response->assertForbidden();

        Log::shouldNotHaveReceived('info');
    }

    public function test_request_with_missing_secret_is_rejected(): void
    {
        Log::spy();

        $response = $this->postJson('/api/telegram/webhook', [
            'update_id' => 123456789,
            'message' => ['text' => 'Hello bot'],
        ]);

        $response->assertForbidden();

        Log::shouldNotHaveReceived('info');
    }

    public function test_request_is_rejected_when_configured_secret_is_empty(): void
    {
        config(['telegram.webhook_secret' => '']);

        Log::spy();

        $response = $this->postJson('/api/telegram/webhook', [
            'update_id' => 123456789,
            'message' => ['text' => 'Hello bot'],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => '',
        ]);

        $response->assertForbidden();

        Log::shouldNotHaveReceived('info');
    }
}
