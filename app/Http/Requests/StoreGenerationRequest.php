<?php

namespace App\Http\Requests;

use App\Domain\Billing\Pricing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGenerationRequest extends FormRequest
{
    public const MAX_PROMPT = 4000;

    public const MAX_REFERENCE_IMAGES = 4;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        // Blank reference rows from the form are not images.
        $this->merge([
            'reference_images' => array_values(array_filter(
                array_map(fn ($url) => is_string($url) ? trim($url) : $url, (array) $this->input('reference_images', [])),
                fn ($url) => $url !== '' && $url !== null,
            )),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $pricing = app(Pricing::class);

        return [
            'prompt' => ['required', 'string', 'max:'.self::MAX_PROMPT],
            'size' => ['required', Rule::in($pricing->sizes())],
            'quality' => ['required', Rule::in($pricing->qualities())],
            'reference_images' => ['array', 'max:'.self::MAX_REFERENCE_IMAGES],
            'reference_images.*' => ['string', 'max:2048', 'url:http,https'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reference_images.*.url' => 'Each reference image must be an http(s) URL.',
            'reference_images.max' => 'You can add up to '.self::MAX_REFERENCE_IMAGES.' reference images.',
        ];
    }
}
