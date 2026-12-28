<?php

use App\Models\Article;
use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Queue::fake();
    $this->makeMedia = function (string $name, bool $old = true): Media {
        UploadedFile::fake()->image($name)->storeAs('media', $name, 'public');

        return Media::factory()->create([
            'path' => 'media/'.$name,
            'created_at' => $old ? now()->subDay() : now(),
        ]);
    };
});

it('supprime un media inutilise avec son fichier', function () {
    $media = ($this->makeMedia)('orphelin.jpg');

    $this->actingAs(adminUser())->delete(route('admin.media.destroy', $media))
        ->assertRedirect()->assertSessionHas('success');

    expect(Media::find($media->id))->toBeNull();
    Storage::disk('public')->assertMissing('media/orphelin.jpg');
});

it('refuse de supprimer un media utilise', function () {
    $media = ($this->makeMedia)('utilise.jpg');
    Article::factory()->create()->media()->attach($media->id, ['order' => 0]);

    $this->actingAs(adminUser())->delete(route('admin.media.destroy', $media))
        ->assertSessionHasErrors('media');

    expect(Media::find($media->id))->not->toBeNull();
    Storage::disk('public')->assertExists('media/utilise.jpg');
});

it('purge les medias inutilises anciens et garde les utilises et les recents', function () {
    $used = ($this->makeMedia)('utilise.jpg');
    $recent = ($this->makeMedia)('recent.jpg', old: false);
    $orphan = ($this->makeMedia)('orphelin.jpg');
    Article::factory()->create()->media()->attach($used->id, ['order' => 0]);

    $this->actingAs(adminUser())->delete(route('admin.media.prune'))
        ->assertSessionHas('success');

    expect(Media::pluck('id')->sort()->values()->all())->toBe([$used->id, $recent->id])
        ->and(Media::find($orphan->id))->toBeNull();
});

it('interdit la suppression a un role Publication', function () {
    $media = ($this->makeMedia)('orphelin.jpg');

    $this->actingAs(publicationUser())->delete(route('admin.media.destroy', $media))->assertForbidden();
    $this->actingAs(publicationUser())->delete(route('admin.media.prune'))->assertForbidden();

    expect(Media::find($media->id))->not->toBeNull();
});
