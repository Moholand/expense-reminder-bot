<?php

namespace App\Repositories;

use App\Models\Expense;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;

class ExpenseRepository
{
    public function create(User $user, string $title, int $amount, DateTimeInterface $dueAt): Expense
    {
        return $user->expenses()->create([
            'title' => $title,
            'amount' => $amount,
            'due_at' => $dueAt,
        ]);
    }

    public function dueAtOrBefore(DateTimeInterface $moment): Collection
    {
        return Expense::query()
            ->where('due_at', '<=', $moment)
            ->orderBy('due_at')
            ->get();
    }
}
