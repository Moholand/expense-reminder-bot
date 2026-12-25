<?php

namespace Tests\Feature;

use App\Models\Expense;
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

    public function test_it_returns_only_due_unreminded_expenses(): void
    {
        $repository = new ExpenseRepository;
        $dueUnreminded = $this->createExpense($repository, 'Due unreminded', '2026-01-01 09:00:00');
        $dueReminded = $this->createExpense($repository, 'Due already reminded', '2026-01-01 09:30:00');
        $this->createExpense($repository, 'Future unreminded', '2026-01-01 11:00:00');

        $dueReminded->update(['reminded_at' => new DateTimeImmutable('2026-01-01 09:45:00')]);

        $expenses = $repository->dueUnreminded($this->cutoff());

        $this->assertCount(1, $expenses);
        $this->assertTrue($expenses->first()->is($dueUnreminded));
    }

    public function test_it_marks_an_expense_as_reminded_at_the_supplied_moment(): void
    {
        $repository = new ExpenseRepository;
        $expense = $this->createExpense($repository, 'Monthly rent', '2026-01-01 09:00:00');
        $remindedAt = new DateTimeImmutable('2026-01-01 09:05:00');

        $this->assertNull($expense->reminded_at);

        $marked = $repository->markReminded($expense, $remindedAt);

        $this->assertTrue($marked->is($expense));
        $this->assertSame('2026-01-01 09:05:00', $marked->reminded_at->toDateTimeString());
        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id,
            'reminded_at' => '2026-01-01 09:05:00',
        ]);
        $this->assertCount(0, $repository->dueUnreminded($this->cutoff()));
    }

    private function createExpense(ExpenseRepository $repository, string $title, string $dueAt): Expense
    {
        return $repository->create(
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
