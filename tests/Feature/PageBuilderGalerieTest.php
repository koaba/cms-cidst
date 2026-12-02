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

function pbgSave($test, array $blocks)
{
    return $test->actingAs($test->admin)->postJson(route('admin.pages.builder.save', $test->page), ['blocks' => $blocks]);
}

function pbgGalerie(array $items, array $data = []): array
{
    return ['type' => 'galerie', 'data' => $data + ['layout' => 'grid'], 'media_items' => $items];
}

it('decrit la galerie comme un bloc a medias multiples', function () {
    $this->actingAs($this->admin)->get(route('admin.pages.builder.show', $this->page))
        ->assertViewHas('builder', function (array $builder) {
            expect($builder['types']['galerie']['creatable'])->toBeTrue()
                ->and($builder['types']['galerie']['mediaMultiple'])->toBeTrue()
                ->and($builder['types']['galerie'])->not->toHaveKey('media');

            return true;
        });
});

it('cree une galerie avec des medias ordonnes, leur alt et leur legende', function () {
    [$a, $b] = [Media::factory()->create(), Media::factory()->create()];

    pbgSave($this, [pbgGalerie([
        ['id' => $b->id, 'alt' => 'Deuxieme', 'caption' => 'Legende B'],
        ['id' => $a->id, 'alt' => 'Premiere', 'caption' => null],
    ], ['layout' => 'carousel', 'autoplay' => true, 'autoplay_interval' => 6])])->assertOk();

    $block = $this->page->blocks()->firstOrFail();
    $media = $block->media()->get();

    expect($media->pluck('id')->all())->toEqual([$b->id, $a->id])
        ->and($media->pluck('pivot.alt')->all())->toEqual(['Deuxieme', 'Premiere'])
        ->and($media->first()->pivot->caption)->toBe('Legende B')
        ->and($block->data)->toMatchArray(['layout' => 'carousel', 'autoplay' => true, 'autoplay_interval' => 6]);
});

it('reordonne les medias et met a jour alt et legende', function () {
    [$a, $b] = [Media::factory()->create(), Media::factory()->create()];
    pbgSave($this, [pbgGalerie([['id' => $a->id, 'alt' => 'Ancien'], ['id' => $b->id]])])->assertOk();
    $block = $this->page->blocks()->first();

    pbgSave($this, [['id' => $block->id] + pbgGalerie([['id' => $b->id, 'caption' => 'Nouvelle'], ['id' => $a->id, 'alt' => 'Nouveau']])])->assertOk();

    $media = $block->media()->get();
    expect($media->pluck('id')->all())->toEqual([$b->id, $a->id])
        ->and($media->pluck('pivot.caption')->all())->toEqual(['Nouvelle', null])
        ->and($media->pluck('pivot.alt')->all())->toEqual([null, 'Nouveau']);
});

it('supprime une image retiree seulement si elle ne sert plus nulle part', function () {
    [$a, $unused, $shared] = Media::factory()->count(3)->create();
    pbgSave($this, [pbgGalerie([['id' => $a->id], ['id' => $unused->id], ['id' => $shared->id]])])->assertOk();
    $gallery = $this->page->blocks()->first();
    $image = $this->page->blocks()->create(['type' => 'image', 'order' => 1, 'data' => ['alt' => 'Photo']]);
    $image->media()->attach($shared->id, ['order' => 0]);

    pbgSave($this, [
        ['id' => $gallery->id] + pbgGalerie([['id' => $a->id]]),
        ['id' => $image->id, 'type' => 'image', 'data' => ['alt' => 'Photo']],
    ])->assertOk();

    expect($gallery->media()->pluck('media.id')->all())->toEqual([$a->id])
        ->and(Media::find($unused->id))->toBeNull()
        ->and(Media::find($shared->id))->not->toBeNull();
});

it('garde les medias quand media_items est absent', function () {
    $media = Media::factory()->create();
    pbgSave($this, [pbgGalerie([['id' => $media->id]])])->assertOk();
    $block = $this->page->blocks()->first();

    pbgSave($this, [['id' => $block->id, 'type' => 'galerie', 'data' => ['layout' => 'carousel']]])->assertOk();

    expect($block->fresh()->data['layout'])->toBe('carousel')
        ->and($block->media()->pluck('media.id')->all())->toEqual([$media->id]);
});

it('refuse une galerie vide, trop grande, avec doublon, ou avec un media qui n est pas une image', function (Closure $items) {
    pbgSave($this, [pbgGalerie($items())])
        ->assertStatus(422)->assertJsonValidationErrors('blocks.0.media_items');

    expect($this->page->blocks()->count())->toBe(0);
})->with([
    'vide' => [fn () => []],
    'plus de 20' => [fn () => Media::factory()->count(21)->create()->map(fn ($m) => ['id' => $m->id])->all()],
    'doublon' => [function () {
        $id = Media::factory()->create()->id;

        return [['id' => $id], ['id' => $id]];
    }],
    'inexistant' => [fn () => [['id' => 999999]]],
    'pdf' => [fn () => [['id' => Media::factory()->create(['mime_type' => 'application/pdf'])->id]]],
]);

it('refuse un alt ou une legende trop longs', function () {
    $media = Media::factory()->create();

    pbgSave($this, [pbgGalerie([['id' => $media->id, 'alt' => str_repeat('a', 256)]])])
        ->assertStatus(422)->assertJsonValidationErrors('blocks.0.media_items.0.alt');
});

it('expose les medias, alt et legendes d une galerie a l ouverture du builder', function () {
    $media = Media::factory()->create(['original_name' => 'photo.jpg']);
    pbgSave($this, [pbgGalerie([['id' => $media->id, 'alt' => 'Vue', 'caption' => 'Legende']])])->assertOk();

    $this->actingAs($this->admin)->get(route('admin.pages.builder.show', $this->page))
        ->assertViewHas('builder', function (array $builder) use ($media) {
            $block = $builder['blocks'][0];

            expect($block['locked'])->toBeFalse()
                ->and($block['mediaItems'])->toHaveCount(1)
                ->and($block['mediaItems'][0])->toMatchArray(['id' => $media->id, 'name' => 'photo.jpg', 'alt' => 'Vue', 'caption' => 'Legende'])
                ->and($block)->not->toHaveKey('media');

            return true;
        });
});

it('change la version de la page quand seul l alt d une image change', function () {
    $media = Media::factory()->create();
    pbgSave($this, [pbgGalerie([['id' => $media->id, 'alt' => 'Avant']])])->assertOk();
    $block = $this->page->blocks()->first();
    $before = app(\App\Services\PageBuilder\BlockSyncService::class)->version($this->page);

    $block->media()->updateExistingPivot($media->id, ['alt' => 'Apres']);

    expect(app(\App\Services\PageBuilder\BlockSyncService::class)->version($this->page->fresh()))->not->toBe($before);
});
