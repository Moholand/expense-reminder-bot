<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    public function test_expense_can_be_created_for_a_user(): void
    {
        $user = User::factory()->create();

        $expense = $user->expenses()->create([
            'title' => 'Monthly rent',
            'amount' => 12_500_000,
            'due_at' => '2026-01-01 09:30:00',
        ]);

        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id,
            'user_id' => $user->id,
            'title' => 'Monthly rent',
            'amount' => 12_500_000,
            'due_at' => '2026-01-01 09:30:00',
        ]);

        $this->assertTrue($expense->user->is($user));
        $this->assertTrue($user->expenses()->first()->is($expense));
        $this->assertSame(12_500_000, $expense->amount);
        $this->assertSame('2026-01-01 09:30:00', $expense->due_at->toDateTimeString());
    }
}
