<?php

namespace App\Console\Commands;

use App\Domain\Billing\Ledger;
use App\Domain\Billing\Money;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Sign-up is disabled, so accounts are created here.
 */
#[Signature('users:create {email} {--name=Reviewer} {--password= : Generated when omitted} {--credit=5.00 : Starting credit in USD} {--admin : Grant access to the admin report}')]
#[Description('Create a user account with starting credit')]
class CreateUser extends Command
{
    public function handle(Ledger $ledger): int
    {
        $email = (string) $this->argument('email');
        $password = (string) ($this->option('password') ?: Str::password(16, symbols: false));
        $credit = (string) $this->option('credit');

        $validator = Validator::make(
            ['email' => $email, 'credit' => $credit],
            ['email' => ['required', 'email', 'unique:users,email'], 'credit' => ['required', 'regex:/^\d+(\.\d{1,9})?$/']],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($email, $password, $credit, $ledger) {
            $user = User::create([
                'name' => (string) $this->option('name'),
                'email' => $email,
                'password' => $password,
            ]);

            $user->forceFill(['is_admin' => (bool) $this->option('admin'), 'email_verified_at' => now()])->save();

            $amount = Money::fromUsd($credit);

            if ($amount > 0) {
                $ledger->credit($user, LedgerEntry::GRANT, $amount, 'Starting credit');
            }

            return $user;
        });

        $this->info("Created {$user->email}".($user->is_admin ? ' (admin)' : '')." with \${$credit} credit.");

        if (! $this->option('password')) {
            $this->line("Password: {$password}");
        }

        return self::SUCCESS;
    }
}
