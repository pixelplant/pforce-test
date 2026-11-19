<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Ledger;
use App\Domain\Billing\Money;
use App\Models\LedgerEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CreditController extends Controller
{
    public function index(Request $request, Ledger $ledger): Response
    {
        $entries = $request->user()->ledgerEntries()->with('generation:id,uuid')->latest('id')->paginate(20)
            ->through(fn (LedgerEntry $entry) => [
                'id' => $entry->id,
                'type' => $entry->type,
                'description' => $entry->description,
                'amount' => Money::present($entry->amount_nano),
                'generation_id' => $entry->generation?->uuid,
                'created_at' => $entry->created_at->toIso8601String(),
            ]);

        return Inertia::render('credits/Index', [
            'entries' => $entries,
            'held' => Money::present($ledger->heldNano($request->user()), 'up'),
            'topUpOptions' => array_map(fn (string $usd) => Money::present(Money::fromUsd($usd)), config('billing.top_up_options_usd')),
        ]);
    }

    /** Fake purchase: no payment provider, credits are granted immediately. */
    public function store(Request $request, Ledger $ledger): RedirectResponse
    {
        $options = array_map(fn (string $usd) => Money::fromUsd($usd), config('billing.top_up_options_usd'));

        $data = $request->validate(['amount_nano' => ['required', 'integer', Rule::in($options)]]);

        $ledger->credit($request->user(), LedgerEntry::TOP_UP, (int) $data['amount_nano'], 'Credit purchase (simulated)');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Added '.Money::format((int) $data['amount_nano'], 2).' in credits.']);

        return back();
    }
}
