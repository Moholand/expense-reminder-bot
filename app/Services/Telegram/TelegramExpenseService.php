<?php

namespace App\Services\Telegram;

use App\Models\User;
use App\Repositories\ExpenseRepository;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

class TelegramExpenseService
{
    public const USAGE_MESSAGE = 'فرمت صحیح دستور: /expense عنوان | مبلغ (عدد صحیح مثبت به تومان) | تاریخ و ساعت (YYYY-MM-DD HH:MM)';

    private const DATE_FORMAT = 'Y-m-d H:i';

    public function __construct(
        private readonly ExpenseRepository $expenses,
    ) {}

    public function isExpenseCommand(string $messageText): bool
    {
        return preg_match('/^\/expense(?:\s|$)/u', trim($messageText)) === 1;
    }

    /**
     * Handle an expense command and return the reply to send back.
     */
    public function handle(User $user, string $messageText): string
    {
        $parsed = $this->parse($messageText);

        if ($parsed === null) {
            return self::USAGE_MESSAGE;
        }

        $expense = $this->expenses->create(
            $user,
            $parsed['title'],
            $parsed['amount'],
            $parsed['due_at'],
        );

        return sprintf(
            'هزینه «%s» به مبلغ %d تومان با سررسید %s ثبت شد.',
            $expense->title,
            $expense->amount,
            $expense->due_at->format(self::DATE_FORMAT),
        );
    }

    private function parse(string $messageText): ?array
    {
        if (preg_match('/^\/expense(?:\s+(.*))?$/us', trim($messageText), $matches) !== 1) {
            return null;
        }

        $parts = explode('|', $matches[1] ?? '');

        if (count($parts) !== 3) {
            return null;
        }

        [$title, $amount, $dueAt] = array_map('trim', $parts);

        if ($title === '' || $amount === '' || $dueAt === '') {
            return null;
        }

        $amountValue = $this->parseAmount($amount);

        if ($amountValue === null) {
            return null;
        }

        $dueAtValue = $this->parseDueAt($dueAt);

        if ($dueAtValue === null) {
            return null;
        }

        return [
            'title' => $title,
            'amount' => $amountValue,
            'due_at' => $dueAtValue,
        ];
    }

    private function parseAmount(string $amount): ?int
    {
        if (preg_match('/^\d+$/u', $amount) !== 1) {
            return null;
        }

        $normalized = ltrim($amount, '0');
        $max = (string) PHP_INT_MAX;

        if (
            $normalized === ''
            || strlen($normalized) > strlen($max)
            || (strlen($normalized) === strlen($max) && strcmp($normalized, $max) > 0)
        ) {
            return null;
        }

        return (int) $normalized;
    }

    private function parseDueAt(string $dueAt): ?DateTimeImmutable
    {
        $timezone = new DateTimeZone((string) config('app.timezone', 'UTC'));
        $date = DateTimeImmutable::createFromFormat('!'.self::DATE_FORMAT, $dueAt, $timezone);
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format(self::DATE_FORMAT) !== $dueAt
        ) {
            return null;
        }

        return $date;
    }
}
