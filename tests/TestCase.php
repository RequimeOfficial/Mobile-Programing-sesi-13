<?php

namespace Tests;

use App\Models\Item;
use App\Models\Transaction;
use App\Models\User;
use App\Services\LoanService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    protected function admin(): User
    {
        return User::factory()->admin()->create();
    }

    protected function member(): User
    {
        return User::factory()->create();
    }

    protected function actingAsUser(User $user): User
    {
        Sanctum::actingAs($user);

        return $user;
    }

    protected function loans(): LoanService
    {
        return app(LoanService::class);
    }

    /** Buat transaksi lewat service sampai status yang diinginkan. */
    protected function makeLoan(User $member, array $items, string $until = Transaction::PENDING, ?User $admin = null): Transaction
    {
        $admin ??= User::factory()->admin()->create();
        $loan = $this->loans()->submit($member, collect($items)->map(fn (Item $i) => $i->id)->all());
        if (in_array($until, [Transaction::APPROVED, Transaction::BORROWED, Transaction::RETURNED], true)) {
            $loan = $this->loans()->approve($loan, $admin);
        }
        if (in_array($until, [Transaction::BORROWED, Transaction::RETURNED], true)) {
            $loan = $this->loans()->pickup($loan);
        }
        if ($until === Transaction::RETURNED) {
            $loan = $this->loans()->returnBooks($loan);
        }

        return $loan->fresh(['details']);
    }
}
