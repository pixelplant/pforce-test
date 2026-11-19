<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\Money;
use App\Http\Controllers\Controller;
use App\Integrations\Pixelforge\PixelforgeClient;
use App\Integrations\Pixelforge\PixelforgeException;
use App\Models\Generation;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Spend, provider cost and profit per UTC day and per user.
 *
 * Days are bucketed by when a generation *completed*, which is how Pixelforge bills in
 * GET /v1/usage, so our provider-cost column should match theirs to the nano-dollar.
 */
class ReportController extends Controller
{
    public function __invoke(Request $request, PixelforgeClient $client): Response
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $to = CarbonImmutable::parse($data['to'] ?? now('UTC')->toDateString(), 'UTC');
        $from = CarbonImmutable::parse($data['from'] ?? $to->subDays(13)->toDateString(), 'UTC');

        if ($from->diffInDays($to) > 91) {
            $from = $to->subDays(91); // Pixelforge's usage endpoint caps ranges at 92 days.
        }

        // Aggregates go through the query builder: these rows are sums, not Generation models.
        $billed = DB::table('generations')
            ->whereNotNull('billed_at')
            ->whereBetween('completed_at', [$from->startOfDay(), $to->endOfDay()]);

        $daily = (clone $billed)
            ->selectRaw('DATE(completed_at) as day, COUNT(*) as generations, SUM(charge_nano) as charge, SUM(provider_cost_nano) as cost')
            ->groupBy('day')
            ->get()
            ->keyBy(fn ($row) => (string) $row->day);

        [$providerDaily, $providerError] = $this->providerUsage($client, $from, $to);

        $days = [];
        $totals = ['generations' => 0, 'charge' => 0, 'cost' => 0, 'provider' => 0];

        foreach (CarbonPeriod::create($from, $to) as $date) {
            $key = $date->toDateString();
            $row = $daily->get($key);
            $charge = (int) ($row->charge ?? 0);
            $cost = (int) ($row->cost ?? 0);
            $provider = $providerDaily[$key] ?? null;

            $days[] = [
                'date' => $key,
                'generations' => (int) ($row->generations ?? 0),
                'charge' => Money::present($charge),
                'cost' => Money::present($cost),
                'profit' => Money::present($charge - $cost),
                'provider_cost' => $provider === null ? null : Money::present($provider),
                'difference' => $provider === null ? null : Money::present($cost - $provider),
            ];

            $totals['generations'] += (int) ($row->generations ?? 0);
            $totals['charge'] += $charge;
            $totals['cost'] += $cost;
            $totals['provider'] += $provider ?? 0;
        }

        $users = DB::table('users')
            ->joinSub(
                (clone $billed)->selectRaw('user_id, COUNT(*) as generations, SUM(charge_nano) as charge, SUM(provider_cost_nano) as cost')->groupBy('user_id'),
                'spend',
                'spend.user_id',
                '=',
                'users.id',
            )
            ->orderByDesc('spend.charge')
            ->get(['users.id', 'users.name', 'users.email', 'users.balance_nano', 'spend.generations', 'spend.charge', 'spend.cost'])
            ->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'generations' => (int) $user->generations,
                'charge' => Money::present((int) $user->charge),
                'cost' => Money::present((int) $user->cost),
                'profit' => Money::present((int) $user->charge - (int) $user->cost),
                'balance' => Money::present((int) $user->balance_nano),
            ]);

        return Inertia::render('admin/Report', [
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'days' => array_reverse($days),
            'users' => $users,
            'totals' => [
                'generations' => $totals['generations'],
                'charge' => Money::present($totals['charge']),
                'cost' => Money::present($totals['cost']),
                'profit' => Money::present($totals['charge'] - $totals['cost']),
                'provider_cost' => $providerError ? null : Money::present($totals['provider']),
                'difference' => $providerError ? null : Money::present($totals['cost'] - $totals['provider']),
            ],
            'providerError' => $providerError,
            'inFlight' => [
                'count' => Generation::query()->active()->count(),
                'held' => Money::present((int) DB::table('generations')->sum('hold_nano'), 'up'),
            ],
        ]);
    }

    /** @return array{0: array<string, int>, 1: string|null} cost per day (nano-USD), error */
    private function providerUsage(PixelforgeClient $client, CarbonImmutable $from, CarbonImmutable $to): array
    {
        try {
            $usage = $client->usage($from->toDateString(), $to->toDateString());
        } catch (PixelforgeException $e) {
            return [[], "Couldn't load Pixelforge usage: {$e->getMessage()}"];
        }

        $perDay = [];

        foreach ($usage['data'] ?? [] as $day) {
            $perDay[$day['date']] = Money::fromUsd((string) $day['cost_usd']);
        }

        return [$perDay, null];
    }
}
