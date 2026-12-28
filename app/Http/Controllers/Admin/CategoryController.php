<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryRequest;
use App\Models\Category;
use App\Services\MediaSyncService;
use App\Traits\HasOrphanMediaCleanup;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    use HasOrphanMediaCleanup;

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

    public function store(CategoryRequest $request)
    {
        $category = Category::create(['name' => $request->validated('name')]);

        $this->syncPdfs($request, $category);

        return redirect()->route('admin.categories.index')->with('success', 'Catégorie créée avec succès.');
    }

    public function edit(Category $category)
    {
        $category->load('media');

        return view('admin.categories.edit', compact('category'));
    }

    public function update(CategoryRequest $request, Category $category)
    {
        $category->update(['name' => $request->validated('name')]);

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
