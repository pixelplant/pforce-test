<?php

use App\Domain\Billing\Money;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

it('renders the homepage with live pricing settings', function () {
    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page
        ->component('Welcome')
        ->where('markupPercent', 25));
});

it('renders the generate, history, detail and credits pages', function () {
    $user = User::factory()->create(['balance_nano' => Money::fromUsd('2.00')]);
    $generation = Generation::factory()->for($user)->create();

    $this->actingAs($user);

    $this->get(route('generations.create'))->assertInertia(fn (Assert $page) => $page
        ->component('generations/Create')
        ->where('options.sizes', ['1024x1024', '1536x1024', '1024x1536'])
        ->where('credits.available.nano', 2_000_000_000 - $generation->hold_nano));

    $this->get(route('generations.index'))->assertInertia(fn (Assert $page) => $page
        ->component('generations/Index')
        ->has('generations.data', 1)
        ->where('hasActive', true));

    $this->get(route('generations.show', $generation))->assertInertia(fn (Assert $page) => $page
        ->component('generations/Show')
        ->where('generation.id', $generation->uuid)
        ->where('breakdown', null));

    $this->get(route('credits.index'))->assertInertia(fn (Assert $page) => $page->component('credits/Index'));
});

it("hides other users' generations", function () {
    $generation = Generation::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('generations.show', $generation))
        ->assertNotFound();
});

it('has no public sign-up', function () {
    expect(Route::has('register'))->toBeFalse();
    $this->post('/register', ['email' => 'someone@example.com'])->assertNotFound();
});

it('creates accounts with starting credit from the console', function () {
    $this->artisan('users:create', ['email' => 'reviewer@example.com', '--password' => 'secret-pass', '--credit' => '3.50'])
        ->assertSuccessful();

    $user = User::where('email', 'reviewer@example.com')->sole();

    expect($user->is_admin)->toBeFalse()
        ->and($user->balance_nano)->toBe(Money::fromUsd('3.50'))
        ->and(LedgerEntry::where('type', LedgerEntry::GRANT)->count())->toBe(1);

    $this->post('/login', ['email' => 'reviewer@example.com', 'password' => 'secret-pass']);
    $this->assertAuthenticatedAs($user);

    $this->artisan('users:create', ['email' => 'reviewer@example.com'])->assertFailed();
    $this->artisan('users:create', ['email' => 'admin@example.com', '--admin' => true])->assertSuccessful();
    expect(User::where('email', 'admin@example.com')->sole()->is_admin)->toBeTrue();
});

it('lets users buy credits', function () {
    $user = User::factory()->create(['balance_nano' => 0]);

    $this->actingAs($user)->post(route('credits.store'), ['amount_nano' => Money::fromUsd('5.00')])->assertRedirect();
    $this->actingAs($user)->post(route('credits.store'), ['amount_nano' => 123])->assertSessionHasErrors('amount_nano');

    expect($user->fresh()->balance_nano)->toBe((int) $user->ledgerEntries()->sum('amount_nano'))
        ->and(LedgerEntry::where('type', LedgerEntry::TOP_UP)->count())->toBe(1);
});

it('restricts the admin report and reconciles against Pixelforge usage', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.report'))->assertForbidden();

    $admin = User::factory()->create(['is_admin' => true]);
    Generation::factory()->for($admin)->submitted('succeeded')->create([
        'provider_cost_nano' => 53_167_500,
        'charge_nano' => 66_459_375,
        'hold_nano' => 0,
        'billed_at' => now(),
        'completed_at' => now(),
    ]);

    Http::fake(['*/v1/usage*' => Http::response([
        'object' => 'usage',
        'data' => [['date' => now('UTC')->toDateString(), 'generations' => 1, 'cost_usd' => '0.053167500']],
        'total' => ['generations' => 1, 'cost_usd' => '0.053167500'],
    ])]);

    $this->actingAs($admin)->get(route('admin.report'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/Report')
        ->where('totals.charge.nano', 66_459_375)
        ->where('totals.profit.nano', 66_459_375 - 53_167_500)
        ->where('totals.difference.nano', 0)
        ->where('days.0.difference.nano', 0)
        ->has('users', 1));
});
