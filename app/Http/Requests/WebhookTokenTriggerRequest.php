<?php

namespace App\Http\Requests;

use App\Enums\SourceTrigger;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WebhookTokenTriggerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $allowedTriggers = array_values(array_filter(
            array_map(static fn (SourceTrigger $case): string => $case->value, SourceTrigger::cases()),
            static fn (string $value): bool => $value !== SourceTrigger::Manual->value,
        ));

        return [
            'source_trigger' => ['required', 'string', Rule::in($allowedTriggers)],
            'reference_id' => ['required', 'string', 'max:128'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:100'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'delivery_mode' => ['nullable', 'string', Rule::in(['sync', 'async'])],
            'metadata' => ['nullable', 'array'],
        ];
    }
}
