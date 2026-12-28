<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PdfDocumentRequest;
use App\Models\PdfCategory;
use App\Models\PdfDocument;
use App\Models\SiteSetting;
use App\Services\MediaSyncService;
use App\Traits\HasOrphanMediaCleanup;

class PdfDocumentController extends Controller
{
    use HasOrphanMediaCleanup;

    public function __construct(private MediaSyncService $mediaSync) {}

    public function index()
    {
        $documents = PdfDocument::with('category')->latest()->paginate(10);

        $settings = SiteSetting::current();

        return view('admin.pdf-documents.index', compact('documents', 'settings'));
    }

    public function create()
    {
        $categories = PdfCategory::orderBy('name')->get();

        return view('admin.pdf-documents.create', compact('categories'));
    }

    public function store(PdfDocumentRequest $request)
    {
        $validated = $request->validated();

        $document = PdfDocument::create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'pdf_category_id' => $validated['pdf_category_id'],
        ]);

        $this->mediaSync->syncPdfDocument($request, $document);

        return redirect()
            ->route('admin.pdf-documents.index')
            ->with('success', 'Document créé avec succès.');
    }

    public function edit(PdfDocument $pdfDocument)
    {
        $pdfDocument->load('media');
        $categories = PdfCategory::orderBy('name')->get();

        return view('admin.pdf-documents.edit', ['document' => $pdfDocument, 'categories' => $categories]);
    }

    public function update(PdfDocumentRequest $request, PdfDocument $pdfDocument)
    {
        $validated = $request->validated();

        $pdfDocument->update([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'pdf_category_id' => $validated['pdf_category_id'],
        ]);

        $this->mediaSync->syncPdfDocument($request, $pdfDocument, isUpdate: true);

        return redirect()
            ->route('admin.pdf-documents.index')
            ->with('success', 'Document modifié avec succès.');
    }

    public function destroy(PdfDocument $pdfDocument)
    {
        $this->detachAndPruneOrphanMedia($pdfDocument);

        $pdfDocument->delete();

        return redirect()
            ->route('admin.pdf-documents.index')
            ->with('success', 'Document supprimé avec succès.');
    }
}
