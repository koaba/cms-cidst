<?php

namespace App\Http\Requests\Admin;

use App\Models\Category;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valide la creation et la modification d'une categorie : les regles sont
 * identiques, une seule classe sert donc aux deux actions.
 */
class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Le filtrage par role est deja assure par le middleware de route.
        return true;
    }

    public function rules(): array
    {
        $category = $this->route('category');

        return [
            'name' => 'required|string|max:255',
            'pdfs' => 'nullable|array|max:'.config('media.max_pdfs'),
            'pdfs.*' => 'file|mimes:pdf|max:'.config('media.max_pdf_upload_kb'),
            'apply_watermark_pdfs' => 'nullable|boolean',
            'existing_media' => 'nullable|array',
            'existing_media.*' => 'integer|exists:media,id',
            'delete_pdfs' => 'nullable|array',
            'delete_pdfs.*' => [
                'integer',
                $category
                    ? Rule::exists('mediables', 'media_id')
                        ->where('mediable_type', Category::class)
                        ->where('mediable_id', $category->id)
                    : 'exists:media,id',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $category = $this->route('category');
            $max = config('media.max_pdfs');
            $current = $category ? $category->media()->count() : 0;
            $total = $current - count((array) $this->input('delete_pdfs'))
                + count($this->file('pdfs', [])) + count((array) $this->input('existing_media'));

            if ($total > $max) {
                $validator->errors()->add('pdfs', "Une catégorie ne peut pas avoir plus de {$max} documents PDF.");
            }
        });
    }
}
