<?php

use App\Models\Media;
use App\Models\Slider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
});

function sliderWithMedia(string $title, int $order, ?array $mediaAttributes): Slider
{
    $path = 'sliders/'.strtolower($title).'.jpg';
    $slider = Slider::create(['title' => $title, 'image' => $path, 'order' => $order, 'is_active' => true]);

    if ($mediaAttributes !== null) {
        $slider->media()->attach(Media::factory()->create($mediaAttributes + ['path' => $path, 'type' => 'image']), ['order' => 0]);
    }

    return $slider;
}

function sliderImgTag(string $html, string $needle): string
{
    preg_match_all('/<img\b[^>]*>/s', $html, $matches);

    foreach ($matches[0] as $tag) {
        if (str_contains($tag, $needle)) {
            return $tag;
        }
    }

    return '';
}

it("affiche le carrousel de l'accueil via srcset, premier slide prioritaire", function () {
    sliderWithMedia('Alpha', 0, ['width' => 2000, 'height' => 1000, 'variants' => [480 => 'sliders/variants/alpha-480.webp']]);
    sliderWithMedia('Beta', 1, ['width' => 2000, 'height' => 1000, 'variants' => null]);

    $html = $this->get('/')->assertOk()->getContent();
    $first = sliderImgTag($html, 'sliders/alpha.jpg');
    $second = sliderImgTag($html, 'sliders/beta.jpg');

    expect($first)
        ->toContain('srcset="'.Storage::disk('public')->url('sliders/variants/alpha-480.webp').' 480w')
        ->toContain('alt="Alpha"')
        ->toContain('width="2000"')
        ->toContain('fetchpriority="high"')
        ->not->toContain('loading="lazy"')
        ->and($second)
        ->toContain('loading="lazy"')
        ->not->toContain('fetchpriority="high"');
});

it('lit les images par la mediatheque, jamais par la colonne', function (string $route) {
    $slider = sliderWithMedia('Alpha', 0, ['path' => 'sliders/mediatheque.jpg']);
    $slider->update(['image' => 'sliders/colonne.jpg']);

    $this->actingAs(adminUser())->get(route($route, $route === 'admin.sliders.edit' ? $slider : []))
        ->assertOk()
        ->assertSee('sliders/mediatheque.jpg', false)
        ->assertDontSee('sliders/colonne.jpg', false);
})->with(['home', 'sliders.index', 'admin.sliders.index', 'admin.sliders.edit']);

it("n'affiche aucune image pour un slider sans media", function (string $url) {
    sliderWithMedia('Alpha', 0, null);

    expect(sliderImgTag($this->get($url)->assertOk()->getContent(), 'sliders/alpha.jpg'))->toBe('');
})->with(['/', '/sliders']);

it('affiche la page publique des sliders via srcset, en lazy', function () {
    sliderWithMedia('Alpha', 0, ['width' => 2000, 'height' => 1000, 'variants' => [480 => 'sliders/variants/alpha-480.webp']]);

    $tag = sliderImgTag($this->get(route('sliders.index'))->assertOk()->getContent(), 'sliders/alpha.jpg');

    expect($tag)
        ->toContain('srcset="'.Storage::disk('public')->url('sliders/variants/alpha-480.webp').' 480w')
        ->toContain('alt="Alpha"')
        ->toContain('height="1000"')
        ->toContain('loading="lazy"');
});
