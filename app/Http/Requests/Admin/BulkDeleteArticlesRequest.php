<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class BulkDeleteArticlesRequest extends FormRequest
{
    public const MAX = 50;

    public function authorize(): bool
    {
        // Le filtrage par role et le code de suppression sont assures par les middlewares de route.
        return true;
    }

    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX],
            'ids.*' => ['integer', 'distinct', 'exists:articles,id'],
        ];
    }
}
