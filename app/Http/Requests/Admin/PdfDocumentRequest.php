<?php

namespace App\Http\Requests\Admin;

use App\Models\PdfDocument;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valide la creation et la modification d'un document PDF : les regles sont
 * identiques, sauf l'exigence d'un fichier a la creation.
 */
class PdfDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Le filtrage par role est deja assure par le middleware de route.
        return true;
    }

    public function rules(): array
    {
        $document = $this->route('pdf_document');

        return [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'pdf_category_id' => 'required|exists:pdf_categories,id',
            'pdfs' => 'nullable|array|max:'.config('media.max_pdfs'),
            'pdfs.*' => 'file|mimes:pdf|max:'.config('media.max_pdf_upload_kb'),
            'existing_media' => 'nullable|array',
            'existing_media.*' => 'integer|exists:media,id',
            'delete_pdfs' => 'nullable|array',
            'delete_pdfs.*' => [
                'integer',
                $document
                    ? Rule::exists('mediables', 'media_id')
                        ->where('mediable_type', PdfDocument::class)
                        ->where('mediable_id', $document->id)
                    : 'exists:media,id',
            ],
            'apply_watermark' => 'nullable|boolean',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $document = $this->route('pdf_document');
            $max = config('media.max_pdfs');
            $incoming = count($this->file('pdfs', [])) + count((array) $this->input('existing_media'));
            $total = ($document ? $document->pdfs()->count() : 0)
                - count((array) $this->input('delete_pdfs')) + $incoming;

            if ($total > $max) {
                $validator->errors()->add('pdfs', "Un document ne peut pas avoir plus de {$max} fichiers PDF.");
            }

            if (! $document && $incoming === 0) {
                $validator->errors()->add('pdfs', 'Un document doit avoir au moins un fichier PDF (upload direct ou sélection depuis la médiathèque).');
            }
        });
    }
}
