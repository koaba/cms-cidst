<?php

use App\Models\Media;
use App\Models\Slider;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Queue::fake();
    Storage::fake('public');
});

function sliderImageMedia(string $path, string $mime = 'image/jpeg'): Media
{
    Storage::disk('public')->put($path, 'contenu');

    return Media::factory()->create(['path' => $path, 'mime_type' => $mime]);
}

function sliderAvecImage(Media $media): Slider
{
    $slider = Slider::factory()->create(['image' => $media->path]);
    $slider->media()->attach($media->id, ['order' => 0]);

    return $slider;
}

function choisirImageSlider(Slider $slider, Media $media)
{
    return test()->actingAs(adminUser())->put(route('admin.sliders.update', $slider), [
        'title' => 'Titre',
        'existing_media_id' => $media->id,
        'order' => 0,
    ]);
}

it("garde le fichier quand on rechoisit l'image actuelle", function () {
    $media = sliderImageMedia('sliders/actuelle.jpg');
    $slider = sliderAvecImage($media);

    choisirImageSlider($slider, $media)->assertRedirect(route('admin.sliders.index'));

    expect($slider->media()->pluck('media.id')->all())->toBe([$media->id]);
    Storage::disk('public')->assertExists('sliders/actuelle.jpg');
});

it("supprime l'ancienne image devenue inutilisee", function () {
    $old = sliderImageMedia('sliders/ancienne.jpg');
    $new = sliderImageMedia('sliders/nouvelle.jpg');
    $slider = sliderAvecImage($old);

    choisirImageSlider($slider, $new)->assertRedirect(route('admin.sliders.index'));

    expect($slider->media()->pluck('media.id')->all())->toBe([$new->id])
        ->and($slider->fresh()->image)->toBe('sliders/nouvelle.jpg')
        ->and(Media::find($old->id))->toBeNull();
    Storage::disk('public')->assertMissing('sliders/ancienne.jpg');
});

it('refuse un PDF comme image de slider', function () {
    $media = sliderImageMedia('sliders/actuelle.jpg');
    $pdf = sliderImageMedia('documents/rapport.pdf', 'application/pdf');
    $slider = sliderAvecImage($media);

    choisirImageSlider($slider, $pdf)->assertSessionHasErrors('existing_media_id');

    expect($slider->media()->pluck('media.id')->all())->toBe([$media->id]);
});
