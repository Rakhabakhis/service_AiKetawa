<?php

namespace App\Http\Requests;

use App\Enums\SourceTrigger;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VasTriggerRequest extends FormRequest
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
            'trigger_code' => ['required', 'string', 'max:64'],
            'reference_id' => ['required', 'string', 'max:128'],
            'event_type' => ['nullable', 'string', Rule::in(['reg', 'renewal', 'unreg', 'promo', 'content_only'])],
            'subscriber_id' => ['nullable', 'string', 'max:128'],
            'shdc_token' => ['nullable', 'string', 'max:128'],
            'msisdn' => ['nullable', 'string', 'max:32'],
            'source_trigger' => ['nullable', 'string', Rule::in($allowedTriggers)],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:100'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'renewal_policy' => ['nullable', 'string', Rule::in(['issue_new', 'extend_existing'])],
            'category' => ['nullable', 'string', 'max:64'],
            'content_prompt' => ['nullable', 'string', 'max:300'],
            'max_content_chars' => ['nullable', 'integer', 'min:60', 'max:600'],
            'delivery_mode' => ['nullable', 'string', Rule::in(['sync', 'async'])],
            'dry_run' => ['nullable', 'boolean'],
            'metadata' => ['nullable', 'array'],
        ];
    }
}
