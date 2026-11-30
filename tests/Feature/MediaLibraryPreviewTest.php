<?php

use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
});

function mvPage(array $attributes)
{
    Media::factory()->create($attributes);

    return test()->actingAs(adminUser())->get(route('admin.media.index'))->assertOk();
}

function mvSrc(string $path): string
{
    return 'src="'.Storage::disk('public')->url($path).'"';
}

it('n affiche pas un PDF sans miniature comme une image', function () {
    mvPage(['path' => 'docs/rapport.pdf', 'mime_type' => 'application/pdf', 'type' => 'document'])
        ->assertDontSee(mvSrc('docs/rapport.pdf'), false)
        ->assertSee('data-media-placeholder', false);
});

it('affiche la miniature d un PDF', function () {
    mvPage(['path' => 'docs/rapport.pdf', 'thumbnail_path' => 'docs/thumbnails/rapport.png', 'mime_type' => 'application/pdf', 'type' => 'document'])
        ->assertSee(mvSrc('docs/thumbnails/rapport.png'), false);
});

it('affiche la miniature YouTube d une video externe', function () {
    mvPage(['path' => null, 'mime_type' => null, 'type' => 'video', 'source_type' => 'external', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'])
        ->assertSee('src="https://img.youtube.com/vi/dQw4w9WgXcQ/hqdefault.jpg"', false);
});

it('affiche un repere pour une video sans miniature', function () {
    mvPage(['path' => 'videos/film.mp4', 'mime_type' => 'video/mp4', 'type' => 'video'])
        ->assertDontSee(mvSrc('videos/film.mp4'), false)
        ->assertSee('data-media-placeholder', false);
});

it('affiche toujours une image sans miniature', function () {
    mvPage(['path' => 'media/photo.jpg', 'mime_type' => 'image/jpeg'])
        ->assertSee(mvSrc('media/photo.jpg'), false)
        ->assertDontSee('data-media-placeholder', false);
});
