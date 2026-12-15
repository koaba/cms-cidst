<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdatePdfDocumentsPageRequest;
use App\Models\SiteSetting;
use Illuminate\Http\RedirectResponse;

class PdfDocumentsPageController extends Controller
{
    public function __invoke(UpdatePdfDocumentsPageRequest $request): RedirectResponse
    {
        // Colonnes facultatives : un champ vide efface le texte.
        SiteSetting::current()->update($request->validated());

        return redirect()->route('admin.pdf-documents.index')->with('success', 'Page Documents PDF enregistrée.');
    }
}
