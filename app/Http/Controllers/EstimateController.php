<?php

namespace App\Http\Controllers;

use App\Domain\Billing\CostCalculator;
use App\Domain\Billing\Ledger;
use App\Domain\Billing\Pricing;
use App\Http\Requests\StoreGenerationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Live price estimate for the generate form. Only the prompt's length matters, so the prompt
 * itself is never sent. Computed server-side so there is one implementation of pricing.
 */
class EstimateController extends Controller
{
    public function __invoke(Request $request, Pricing $pricing, CostCalculator $calculator, Ledger $ledger): JsonResponse
    {
        $data = $request->validate([
            'characters' => ['required', 'integer', 'min:0', 'max:'.StoreGenerationRequest::MAX_PROMPT],
            'size' => ['required', Rule::in($pricing->sizes())],
            'quality' => ['required', Rule::in($pricing->qualities())],
            'reference_images' => ['required', 'integer', 'min:0', 'max:'.StoreGenerationRequest::MAX_REFERENCE_IMAGES],
        ]);

        $estimate = $calculator->estimate((int) $data['characters'], $data['size'], $data['quality'], (int) $data['reference_images']);

        return response()->json([
            ...$estimate->toArray(),
            'affordable' => $ledger->availableNano($request->user()) >= $estimate->maxChargeNano,
        ]);
    }
}
