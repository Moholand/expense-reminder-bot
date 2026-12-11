<?php

namespace App\Console\Commands;

use App\Services\Telegram\TelegramApiClient;
use App\Services\Telegram\TelegramPollingOffset;
use App\Services\Telegram\TelegramUpdateProcessor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

#[Signature('telegram:poll')]
#[Description('Poll the Telegram Bot API for updates until polling is stopped')]
class TelegramPoll extends Command
{
    public const POLLING_OFFSET_KEY = TelegramPollingOffset::KEY;

    public const WELCOME_MESSAGE = TelegramUpdateProcessor::WELCOME_MESSAGE;

    private const MAX_CONSECUTIVE_FAILURES = 3;

    private const RETRY_DELAY_SECONDS = 5;

    public function __construct(
        private readonly TelegramApiClient $telegram,
        private readonly TelegramUpdateProcessor $processor,
        private readonly TelegramPollingOffset $offsetStore,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $offset = $this->offsetStore->get();
        $consecutiveFailures = 0;

        while (true) {
            try {
                $updates = $this->telegram->getUpdates($offset);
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
                $this->processor->process($update);

                $offset = (int) $update['update_id'] + 1;
                $this->offsetStore->save($offset);
            }
        }
    }
}
