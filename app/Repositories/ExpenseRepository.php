<?php

namespace App\Repositories;

use App\Models\Expense;
use App\Models\User;
use DateTimeInterface;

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
}
