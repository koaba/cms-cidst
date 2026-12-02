<?php

use App\Models\Media;
use App\Models\User;
use App\Services\WatermarkService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Queue::fake();
    Storage::fake('public');
    Role::firstOrCreate(['name' => 'Super Admin']);
    Role::firstOrCreate(['name' => 'Publication']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');
});

function muUpload($test, UploadedFile $file, array $extra = [], ?User $user = null)
{
    return $test->actingAs($user ?? $test->admin)->postJson(route('admin.media.store'), ['file' => $file] + $extra);
}

it('envoie une image et la renvoie au format du selecteur', function () {
    muUpload($this, UploadedFile::fake()->image('photo.jpg', 800, 600))
        ->assertCreated()
        ->assertJsonStructure(['id', 'url', 'name', 'mime'])
        ->assertJsonPath('name', 'photo.jpg');

    expect(Media::count())->toBe(1)
        ->and(Media::first()->type)->toBe('image');
    Storage::disk('public')->assertExists(Media::first()->path);
});

it('envoie une video mp4 sans miniature d image', function () {
    muUpload($this, UploadedFile::fake()->create('clip.mp4', 200, 'video/mp4'))
        ->assertCreated()
        ->assertJsonPath('name', 'clip.mp4');

    expect(Media::first()->type)->toBe('video');
});

it('laisse le role Publication envoyer un fichier', function () {
    $editor = User::factory()->create();
    $editor->assignRole('Publication');

    muUpload($this, UploadedFile::fake()->image('a.jpg'), [], $editor)->assertCreated();
});

it('refuse un fichier dangereux ou trop lourd sans rien enregistrer', function (Closure $file) {
    muUpload($this, $file())->assertStatus(422)->assertJsonValidationErrors('file');

    expect(Media::count())->toBe(0);
})->with([
    'pdf' => [fn () => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')],
    'svg' => [fn () => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')],
    'script php' => [fn () => UploadedFile::fake()->create('shell.php', 10, 'application/x-php')],
    'image de plus de 5 Mo' => [fn () => UploadedFile::fake()->image('grosse.jpg')->size(6000)],
    'video de plus de 15 Mo' => [fn () => UploadedFile::fake()->create('longue.mp4', 16000, 'video/mp4')],
]);

it('refuse une requete sans fichier', function () {
    $this->actingAs($this->admin)->postJson(route('admin.media.store'), [])
        ->assertStatus(422)->assertJsonValidationErrors('file');
});

it('refuse un utilisateur sans role', function () {
    muUpload($this, UploadedFile::fake()->image('a.jpg'), [], User::factory()->create())->assertForbidden();

    expect(Media::count())->toBe(0);
});

it('refuse un visiteur non connecte', function () {
    $this->postJson(route('admin.media.store'), ['file' => UploadedFile::fake()->image('a.jpg')])->assertUnauthorized();

    expect(Media::count())->toBe(0);
});

it('applique le filigrane quand la requete le demande', function () {
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkImage')->once()->andReturn(true));

    muUpload($this, UploadedFile::fake()->image('a.jpg'), ['apply_watermark' => true])->assertCreated();
});

it('n applique pas le filigrane quand la requete le refuse', function () {
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkImage')->never());

    muUpload($this, UploadedFile::fake()->image('a.jpg'), ['apply_watermark' => false])->assertCreated();
});
