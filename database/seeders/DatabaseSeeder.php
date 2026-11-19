<?php

namespace Database\Seeders;

use App\Domain\Billing\Ledger;
use App\Domain\Billing\Money;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Local development only: admin@example.com / password, with $5 of credit.
        $admin = User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'is_admin' => true,
        ]);

        app(Ledger::class)->credit($admin, LedgerEntry::SIGNUP_BONUS, Money::fromUsd('5.00'), 'Seeded credit');
    }
}
