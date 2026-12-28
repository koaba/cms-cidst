<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SliderRequest;
use App\Models\Media;
use App\Models\Slider;
use App\Services\MediaUploader;
use App\Traits\HasOrphanMediaCleanup;
use Illuminate\Http\Request;

class SliderController extends Controller
{
    use HasOrphanMediaCleanup;

    public function __construct(private readonly MediaUploader $uploader) {}

    public function index()
    {
        $sliders = Slider::orderBy('order')->get();

        return view('admin.sliders.index', compact('sliders'));
    }

    public function create()
    {
        $remainingSlots = config('display.max_sliders') - Slider::count();

        return view('admin.sliders.create', compact('remainingSlots'));
    }

    public function store(SliderRequest $request)
    {
        $validated = $request->validated();

        if (Slider::count() >= config('display.max_sliders')) {
            return back()
                ->withInput()
                ->withErrors(['image' => 'Le nombre maximum de sliders ('.config('display.max_sliders').') est déjà atteint. Supprimez-en un avant d\'en créer un nouveau.']);
        }

        [$path, $media] = $this->resolveImage($request);

        $validated['image'] = $path;
        $validated['is_active'] = $request->boolean('is_active');
        $validated['order'] = $validated['order'] ?? 0;
        unset($validated['existing_media_id']);

        $slider = Slider::create($validated);
        $slider->media()->attach($media->id, ['order' => 0]);

        return redirect()->route('admin.sliders.index')->with('success', 'Slider créé.');
    }

    public function edit(Slider $slider)
    {
        return view('admin.sliders.edit', compact('slider'));
    }

    public function update(SliderRequest $request, Slider $slider)
    {
        $validated = $request->validated();

        $validated['is_active'] = $request->boolean('is_active');
        $validated['order'] = $validated['order'] ?? 0;

        if ($request->hasFile('image') || $request->filled('existing_media_id')) {
            $this->detachAndPruneOrphanMedia($slider);

            [$path, $media] = $this->resolveImage($request);

            $validated['image'] = $path;
            $slider->media()->attach($media->id, ['order' => 0]);
        }

        unset($validated['existing_media_id']);
        $slider->update($validated);

        return redirect()->route('admin.sliders.index')->with('success', 'Slider mis à jour.');
    }

    public function destroy(Slider $slider)
    {
        $this->detachAndPruneOrphanMedia($slider);
        $slider->delete();

        return redirect()->route('admin.sliders.index')->with('success', 'Slider supprimé.');
    }

    public function show(Slider $slider)
    {
        abort(404);
    }

    /* ------------------------------------------------------------------ */

    /**
     * Retourne [path, Media] selon que l'image vient d'un upload direct
     * ou d'une sélection existante dans la médiathèque.
     */
    private function resolveImage(Request $request): array
    {
        if ($request->hasFile('image')) {
            $media = $this->uploader->fromUpload($request->file('image'), 'sliders');

            return [$media->path, $media];
        }

        $media = Media::findOrFail($request->input('existing_media_id'));

        return [$media->path, $media];
    }
}
