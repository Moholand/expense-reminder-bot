<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\ExpenseRepository;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private const CUTOFF = '2026-01-01 10:00:00';

    public function test_it_returns_an_expense_due_before_the_given_moment(): void
    {
        $repository = new ExpenseRepository;
        $this->createExpense($repository, 'Due before', '2026-01-01 09:00:00');

        $expenses = $repository->dueAtOrBefore($this->cutoff());

        $this->assertCount(1, $expenses);
        $this->assertSame('Due before', $expenses->first()->title);
    }

    public function test_it_returns_an_expense_due_exactly_at_the_given_moment(): void
    {
        $repository = new ExpenseRepository;
        $this->createExpense($repository, 'Due exactly at', self::CUTOFF);

        $expenses = $repository->dueAtOrBefore($this->cutoff());

        $this->assertCount(1, $expenses);
        $this->assertSame('Due exactly at', $expenses->first()->title);
    }

    public function test_it_does_not_return_an_expense_due_after_the_given_moment(): void
    {
        $repository = new ExpenseRepository;
        $this->createExpense($repository, 'Due after', '2026-01-01 11:00:00');

        $expenses = $repository->dueAtOrBefore($this->cutoff());

        $this->assertCount(0, $expenses);
    }

    private function createExpense(ExpenseRepository $repository, string $title, string $dueAt): void
    {
        $repository->create(
            User::factory()->create(),
            $title,
            1_000,
            new DateTimeImmutable($dueAt),
        );
    }

    private function cutoff(): DateTimeInterface
    {
        return new DateTimeImmutable(self::CUTOFF);
    }
}
