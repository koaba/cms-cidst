<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valide le titre et l'introduction de la page publique « Documents PDF » (menu « Documents PDF »).
 */
class UpdatePdfDocumentsPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Le filtrage par role (Super Admin) est assure par le middleware de route.
        return true;
    }

    /** @return array<string, string> */
    public function rules(): array
    {
        return [
            'pdf_documents_title' => 'nullable|string|max:255',
            'pdf_documents_content' => 'nullable|string|max:2000',
        ];
    }
}
