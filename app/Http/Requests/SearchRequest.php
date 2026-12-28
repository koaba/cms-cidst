<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // recherche publique
    }

    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'max:255']];
    }

    /** Terme nettoye ; vide si absent. */
    public function term(): string
    {
        return trim((string) $this->validated('q'));
    }
}
