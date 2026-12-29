<?php

use App\Models\Media;
use App\Models\Slider;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Queue::fake();
    Storage::fake('public');
});

function rattacherLesSliders(): void
{
    (require database_path('migrations/2026_12_31_100000_attach_media_to_legacy_sliders.php'))->up();
}

it('rattache un ancien slider a la mediatheque, une seule fois', function () {
    UploadedFile::fake()->image('a.jpg', 800, 400)->storeAs('sliders', 'a.jpg', 'public');
    $slider = Slider::factory()->create(['image' => 'sliders/a.jpg']);

    rattacherLesSliders();
    rattacherLesSliders();

    $media = $slider->media()->get();
    expect($media)->toHaveCount(1)
        ->and($media->first()->path)->toBe('sliders/a.jpg')
        ->and($media->first()->width)->toBe(800);
});

it('reutilise le media qui porte deja ce chemin', function () {
    $media = Media::factory()->create(['path' => 'sliders/a.jpg']);
    $slider = Slider::factory()->create(['image' => 'sliders/a.jpg']);

    rattacherLesSliders();

    expect($slider->media()->pluck('media.id')->all())->toBe([$media->id])
        ->and(Media::count())->toBe(1);
});

it("n'ecrit rien s'il manque un fichier", function () {
    UploadedFile::fake()->image('a.jpg')->storeAs('sliders', 'a.jpg', 'public');
    Slider::factory()->create(['image' => 'sliders/a.jpg']);
    Slider::factory()->create(['image' => 'sliders/perdu.jpg']);

    expect(fn () => rattacherLesSliders())->toThrow(RuntimeException::class, 'sliders/perdu.jpg')
        ->and(Media::count())->toBe(0);
});
