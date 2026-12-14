<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VerifyTokenRequest extends FormRequest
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
        return [
            'token_code' => ['required', 'string', 'min:4', 'max:32'],
            'cf_turnstile_response' => ['nullable', 'string', 'max:2048'],
        ];
    }
}
