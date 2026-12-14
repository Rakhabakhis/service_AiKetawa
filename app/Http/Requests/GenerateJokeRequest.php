<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateJokeRequest extends FormRequest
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
        $maxLength = (int) config('aiketawa.ai.prompt_max_length', 300);

        return [
            'prompt' => ['required', 'string', 'min:2', "max:{$maxLength}"],
            'category' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxLength = (int) config('aiketawa.ai.prompt_max_length', 300);

        return [
            'prompt.required' => 'Tuliskan topik atau permintaan jokes terlebih dahulu.',
            'prompt.min' => 'Topik jokes minimal 2 karakter.',
            'prompt.max' => "Permintaan jokes maksimal {$maxLength} karakter.",
        ];
    }
}
