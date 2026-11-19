<?php

namespace App\Http\Controllers;

use App\Domain\Billing\CostCalculator;
use App\Domain\Billing\Ledger;
use App\Domain\Billing\Money;
use App\Domain\Billing\Pricing;
use App\Domain\Generations\GenerationStatus;
use App\Http\Requests\StoreGenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    public function create(Pricing $pricing): Response
    {
        return Inertia::render('generations/Create', [
            'options' => [
                'sizes' => $pricing->sizes(),
                'qualities' => $pricing->qualities(),
                'max_prompt' => StoreGenerationRequest::MAX_PROMPT,
                'max_reference_images' => StoreGenerationRequest::MAX_REFERENCE_IMAGES,
            ],
        ]);
    }

    public function store(StoreGenerationRequest $request, CostCalculator $calculator, Ledger $ledger): RedirectResponse
    {
        $data = $request->validated();
        $estimate = $calculator->estimate(mb_strlen($data['prompt']), $data['size'], $data['quality'], count($data['reference_images']));

        $generation = DB::transaction(function () use ($request, $data, $estimate, $ledger) {
            // Lock the user so two concurrent submits can't both spend the same credit.
            $user = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();

            if ($ledger->availableNano($user) < $estimate->maxChargeNano) {
                throw ValidationException::withMessages([
                    'credits' => 'Not enough credits. This generation can cost up to '
                        .Money::format($estimate->maxChargeNano, 4, 'up').', and you have '
                        .Money::format($ledger->availableNano($user), 4, 'down').' available.',
                ]);
            }

            return $user->generations()->create([
                'uuid' => (string) Str::uuid7(),
                'status' => GenerationStatus::Pending,
                'prompt' => $data['prompt'],
                'size' => $data['size'],
                'quality' => $data['quality'],
                'reference_images' => $data['reference_images'],
                'estimated_min_cost_nano' => $estimate->minCostNano,
                'estimated_max_cost_nano' => $estimate->maxCostNano,
                'estimated_min_charge_nano' => $estimate->minChargeNano,
                'estimated_max_charge_nano' => $estimate->maxChargeNano,
                'hold_nano' => $estimate->maxChargeNano,
            ]);
        });

        SubmitGeneration::dispatch($generation->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Generation submitted. Credits are held until it finishes.']);

        return to_route('generations.show', $generation);
    }

    public function index(Request $request): Response
    {
        $generations = $request->user()->generations()->latest('id')->paginate(12);

        return Inertia::render('generations/Index', [
            'generations' => GenerationResource::collection($generations),
            'hasActive' => $request->user()->generations()->active()->exists(),
        ]);
    }

    public function show(Request $request, Generation $generation): Response
    {
        abort_unless($generation->user_id === $request->user()->id, 404);

        $resource = new GenerationResource($generation);

        return Inertia::render('generations/Show', [
            'generation' => $resource->resolve($request),
            'breakdown' => $resource->breakdown(),
        ]);
    }
}
