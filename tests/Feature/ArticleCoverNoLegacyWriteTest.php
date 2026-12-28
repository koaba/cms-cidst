<?php

use App\Models\Article;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Storage::fake('public');
});

it('ne remplit plus la colonne image a la creation d un article', function () {
    $this->actingAs(adminUser())->post(route('admin.articles.store'), [
        'title' => 'Nouvel article',
        'content' => 'Contenu',
        'image' => UploadedFile::fake()->image('cover.jpg', 800, 400),
    ])->assertSessionHasNoErrors();

    $article = Article::firstOrFail();

    expect($article->image)->toBeNull()
        ->and($article->coverMedia)->not->toBeNull();
    Storage::disk('public')->assertExists($article->coverMedia->path);
});

it('vide l ancienne colonne image quand la couverture est remplacee', function () {
    UploadedFile::fake()->image('old.jpg')->storeAs('articles', 'old.jpg', 'public');
    $article = Article::factory()->create(['image' => 'articles/old.jpg']);

    $this->actingAs(adminUser())->put(route('admin.articles.update', $article), [
        'title' => $article->title,
        'content' => $article->content,
        'image' => UploadedFile::fake()->image('new.jpg', 800, 400),
    ])->assertSessionHasNoErrors();

    $article->refresh();

    expect($article->image)->toBeNull()
        ->and($article->coverMedia)->not->toBeNull();
    Storage::disk('public')->assertMissing('articles/old.jpg');
});
