<?php

use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Queue::fake();
    Storage::fake('public');
    Role::firstOrCreate(['name' => 'Super Admin']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');
    $this->page = Page::factory()->create();
});

function pbvSave($test, array $blocks)
{
    return $test->actingAs($test->admin)->postJson(route('admin.pages.builder.save', $test->page), ['blocks' => $blocks]);
}

function pbvVideo(): Media
{
    return Media::factory()->create(['type' => 'video', 'mime_type' => 'video/mp4', 'path' => 'pages/clip.mp4', 'original_name' => 'clip.mp4']);
}

it('decrit la video comme un bloc a media de type video, conditionnel a la source', function () {
    $this->actingAs($this->admin)->get(route('admin.pages.builder.show', $this->page))
        ->assertViewHas('builder', function (array $builder) {
            expect($builder['types']['video']['creatable'])->toBeTrue()
                ->and($builder['types']['video']['mediaKind'])->toBe('video')
                ->and($builder['types']['video']['mediaWhen'])->toBe(['source_type' => 'upload'])
                ->and($builder['types']['image'])->not->toHaveKey('mediaKind');

            return true;
        });
});

it('cree une video par lien YouTube sans media', function () {
    pbvSave($this, [['type' => 'video', 'data' => ['title' => 'Presentation', 'source_type' => 'url', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']]])
        ->assertOk();

    $block = $this->page->blocks()->firstOrFail();
    expect($block->data)->toMatchArray(['source_type' => 'url', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'])
        ->and($block->media()->count())->toBe(0);
});

it('refuse un lien video non pris en charge ou absent', function (array $data) {
    pbvSave($this, [['type' => 'video', 'data' => $data]])
        ->assertStatus(422)->assertJsonValidationErrors('blocks.0.data.url');

    expect($this->page->blocks()->count())->toBe(0);
})->with([
    'site inconnu' => [['source_type' => 'url', 'url' => 'https://exemple.org/video']],
    'lien absent' => [['source_type' => 'url', 'url' => '']],
]);

it('cree une video choisie dans la mediatheque', function () {
    $media = pbvVideo();

    pbvSave($this, [['type' => 'video', 'media_id' => $media->id, 'data' => ['title' => 'Clip', 'source_type' => 'upload']]])->assertOk();

    expect($this->page->blocks()->first()->media()->pluck('media.id')->all())->toEqual([$media->id]);
});

it('refuse une video sans media, ou avec un media qui n est pas une video', function (?Closure $mediaId) {
    pbvSave($this, [['type' => 'video', 'media_id' => $mediaId ? $mediaId() : null, 'data' => ['source_type' => 'upload']]])
        ->assertStatus(422)->assertJsonValidationErrors('blocks.0.media_id');

    expect($this->page->blocks()->count())->toBe(0);
})->with([
    'sans media' => [null],
    'image' => [fn () => Media::factory()->create()->id],
    'pdf' => [fn () => Media::factory()->create(['mime_type' => 'application/pdf'])->id],
]);

it('garde la video actuelle quand seul le titre change', function () {
    $media = pbvVideo();
    pbvSave($this, [['type' => 'video', 'media_id' => $media->id, 'data' => ['title' => 'Avant', 'source_type' => 'upload']]])->assertOk();
    $block = $this->page->blocks()->first();

    pbvSave($this, [['id' => $block->id, 'type' => 'video', 'data' => ['title' => 'Apres', 'source_type' => 'upload']]])->assertOk();

    expect($block->fresh()->data['title'])->toBe('Apres')
        ->and($block->media()->pluck('media.id')->all())->toEqual([$media->id]);
});

it('detache la video quand la source passe au lien externe', function () {
    $media = pbvVideo();
    pbvSave($this, [['type' => 'video', 'media_id' => $media->id, 'data' => ['source_type' => 'upload']]])->assertOk();
    $block = $this->page->blocks()->first();

    pbvSave($this, [['id' => $block->id, 'type' => 'video', 'data' => ['source_type' => 'url', 'url' => 'https://vimeo.com/123456']]])->assertOk();

    expect($block->media()->count())->toBe(0);
});

it('exige une video quand un bloc en lien externe repasse en fichier', function () {
    $block = $this->page->blocks()->create(['type' => 'video', 'order' => 0, 'data' => ['source_type' => 'url', 'url' => 'https://vimeo.com/123456']]);

    pbvSave($this, [['id' => $block->id, 'type' => 'video', 'data' => ['source_type' => 'upload']]])
        ->assertStatus(422)->assertJsonValidationErrors('blocks.0.media_id');

    expect($block->fresh()->data['source_type'])->toBe('url');
});

it('expose le media d un bloc video a l ouverture du builder', function () {
    $media = pbvVideo();
    pbvSave($this, [['type' => 'video', 'media_id' => $media->id, 'data' => ['source_type' => 'upload']]])->assertOk();

    $this->actingAs($this->admin)->get(route('admin.pages.builder.show', $this->page))
        ->assertViewHas('builder', fn (array $builder) => $builder['blocks'][0]['media']['id'] === $media->id
            && $builder['blocks'][0]['media']['name'] === 'clip.mp4');
});
