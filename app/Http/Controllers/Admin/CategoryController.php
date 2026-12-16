<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\MediaSyncService;
use App\Traits\HasOrphanMediaCleanup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    use HasOrphanMediaCleanup;

    private const MAX_PDFS = 10;

    public function __construct(private MediaSyncService $mediaSync) {}

    public function index()
    {
        $categories = Category::withCount('articles')->latest()->paginate(10);

        return view('admin.categories.index', compact('categories'));
    }

    public function create()
    {
        return view('admin.categories.create');
    }

    public function store(Request $request)
    {
        $validated = $this->validateCategory($request);

        $category = Category::create(['name' => $validated['name']]);

        $this->syncPdfs($request, $category);

        return redirect()->route('admin.categories.index')->with('success', 'Catégorie créée avec succès.');
    }

    public function edit(Category $category)
    {
        $category->load('media');

        return view('admin.categories.edit', compact('category'));
    }

    public function update(Request $request, Category $category)
    {
        $validated = $this->validateCategory($request, $category);

        $category->update(['name' => $validated['name']]);

        $this->syncPdfs($request, $category, isUpdate: true);

        return redirect()->route('admin.categories.index')->with('success', 'Catégorie modifiée avec succès.');
    }

    public function destroy(Category $category)
    {
        $articlesCount = $category->articles()->count();

        if ($articlesCount > 0) {
            return back()->with('error', "Impossible de supprimer cette catégorie : elle est utilisée par {$articlesCount} article(s). Retirez-la de ces articles avant de la supprimer.");
        }

        $this->detachAndPruneOrphanMedia($category);

        $category->delete();

        return redirect()->route('admin.categories.index')->with('success', 'Catégorie supprimée avec succès.');
    }

    /* ------------------------------------------------------------------ */

    private function validateCategory(Request $request, ?Category $category = null): array
    {
        $validator = Validator::make($request->all(), [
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
        ]);

        $validator->after(function ($validator) use ($request, $category) {
            $currentCount = $category ? $category->media()->count() : 0;
            $toDelete = count((array) $request->input('delete_pdfs'));
            $incoming = count($request->file('pdfs', [])) + count((array) $request->input('existing_media'));
            if (($currentCount - $toDelete + $incoming) > config('media.max_pdfs')) {
                $validator->errors()->add('pdfs', 'Une catégorie ne peut pas avoir plus de '.config('media.max_pdfs').' documents PDF.');
            }
        });

        return $validator->validate();
    }

    private function syncPdfs(Request $request, Category $category, bool $isUpdate = false): void
    {
        if ($isUpdate && $request->filled('delete_pdfs')) {
            $category->detachOwnedMedia($request->input('delete_pdfs'));
        }

        if ($request->filled('existing_media')) {
            $category->attachExistingMedia($request->input('existing_media'));
        }

        if ($request->hasFile('pdfs')) {
            $category->attachUploadedFiles(
                $request->file('pdfs'),
                'categories/pdfs',
                $this->mediaSync->pdfCallback($request->boolean('apply_watermark_pdfs'))
            );
        }
    }
}
