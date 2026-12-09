<?php

namespace App\Http\Requests\Admin;

use App\Blocks\BlockRegistry;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Envoi d'un nouveau document PDF depuis le Page Builder. Les limites (nombre, poids, type)
 * viennent des règles du bloc pdf : une seule source avec l'éditeur classique.
 */
class UploadBuilderPdfRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Le filtrage par rôle est déjà assuré par le middleware de route.
        return true;
    }

    public function rules(): array
    {
        $pdf = BlockRegistry::rulesFor('pdf')->rules(true);

        return [
            'pdf_title' => ['required', 'string', 'max:255'],
            'pdfs' => ['required', 'array', 'min:1', 'max:'.config('media.max_pdfs', 10)],
            'pdfs.*' => 'file|'.$pdf['pdfs.*'],
            'apply_watermark' => $pdf['apply_watermark'],
        ];
    }

    public function messages(): array
    {
        return [
            'pdf_title.required' => 'Le titre du document est obligatoire.',
            'pdfs.required' => 'Choisissez au moins un fichier PDF.',
        ];
    }
}
