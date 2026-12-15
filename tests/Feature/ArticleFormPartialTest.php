<?php

use App\Models\Article;
use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Lot F1 : creation et edition d'un article partagent UN SEUL formulaire
 * (resources/views/admin/articles/_form.blade.php). Ces tests fixent ce que
 * les deux ecrans doivent continuer a montrer.
 */

function afpEdition(array $attributes = []): array
{
    $admin = adminUser();
    $article = Article::factory()->create(array_merge(['user_id' => $admin->id], $attributes));

    return [$admin, $article];
}

it('construit creation et edition avec le meme partiel articles._form', function () {
    expect(view()->exists('admin.articles._form'))->toBeTrue();

    foreach (['create', 'edit'] as $ecran) {
        $source = file_get_contents(resource_path("views/admin/articles/{$ecran}.blade.php"));

        expect($source)->toContain("@include('admin.articles._form'");
    }
});

it('montre chaque champ commun a la creation comme a l\'edition', function (string $champ) {
    [$admin, $article] = afpEdition();

    $creation = $this->actingAs($admin)->get(route('admin.articles.create'))->assertOk()->getContent();
    $edition = $this->actingAs($admin)->get(route('admin.articles.edit', $article))->assertOk()->getContent();

    expect($creation)->toContain('name="'.$champ.'"')
        ->and($edition)->toContain('name="'.$champ.'"');
})->with([
    'title', 'content', 'is_published', 'published_at', 'gallery_display', 'image',
    'apply_watermark_cover_image', 'images[]', 'apply_watermark_images',
    'pdfs[]', 'pdf_thumbnails', 'apply_watermark_pdfs', 'apply_watermark_diaporamas',
]);

it('branche le bouton de mediatheque de la galerie sur existing_media[] des deux cotes', function () {
    [$admin, $article] = afpEdition();

    foreach ([route('admin.articles.create'), route('admin.articles.edit', $article)] as $url) {
        $this->actingAs($admin)->get($url)
            ->assertOk()
            ->assertSee("ArticleForm.pickExistingMedia('gallery-selected', 'existing_media[]')", false);
    }
});

it('affiche a la creation le titre, l\'action store et le bouton Creer', function () {
    $html = $this->actingAs(adminUser())->get(route('admin.articles.create'))->assertOk()->getContent();

    expect($html)->toContain('Nouvel article')
        ->and($html)->toContain('action="'.route('admin.articles.store').'"')
        ->and($html)->toContain('Créer')
        ->and($html)->not->toContain('name="_method"');
});

it('affiche a l\'edition les valeurs de l\'article, la methode PUT et le bouton Mettre a jour', function () {
    [$admin, $article] = afpEdition(['title' => 'Titre afp unique']);

    $html = $this->actingAs($admin)->get(route('admin.articles.edit', $article))->assertOk()->getContent();

    expect($html)->toContain('value="Titre afp unique"')
        ->and($html)->toContain('action="'.route('admin.articles.update', $article).'"')
        ->and($html)->toContain('name="_method" value="PUT"')
        ->and($html)->toContain('Mettre à jour');
});

it('coche et ouvre les categories de l\'article a l\'edition, les cache a la creation', function () {
    [$admin, $article] = afpEdition();
    $categorie = Category::factory()->create(['name' => 'Categorie afp']);
    $article->categories()->attach($categorie->id);

    $creation = $this->actingAs($admin)->get(route('admin.articles.create'))->assertOk()->getContent();
    $edition = $this->actingAs($admin)->get(route('admin.articles.edit', $article))->assertOk()->getContent();

    expect($creation)->toContain('id="categories-field" class="hidden')
        ->and($edition)->not->toContain('id="categories-field" class="hidden')
        ->and($edition)->toMatch('/name="categories\[\]" value="'.$categorie->id.'"\s*checked/');
});

it('declare a la creation un conteneur de nouvelles videos et un compteur initial a zero', function () {
    $html = $this->actingAs(adminUser())->get(route('admin.articles.create'))->assertOk()->getContent();

    expect($html)->toContain('id="videos-new-container"')
        ->and($html)->toContain('data-new-container="videos-new-container"')
        ->and($html)->toContain('id="diaporamas-container"')
        ->and($html)->toContain('data-initial-count="0"');
});

it('compte les diaporamas existants a l\'edition', function () {
    [$admin, $article] = afpEdition();
    $article->diaporamas()->create(['title' => 'Diaporama afp', 'order' => 0]);

    $this->actingAs($admin)->get(route('admin.articles.edit', $article))
        ->assertOk()
        ->assertSee('data-initial-count="1"', false)
        ->assertSee('value="Diaporama afp"', false);
});

it('limite les PDF a 10 aussi a l\'edition', function () {
    [$admin, $article] = afpEdition();

    $creation = $this->actingAs($admin)->get(route('admin.articles.create'))->assertOk()->getContent();
    $edition = $this->actingAs($admin)->get(route('admin.articles.edit', $article))->assertOk()->getContent();

    expect($creation)->toContain('data-max="10"')
        ->and($edition)->toContain('data-max="10"');
});

it('charge les quatre scripts du formulaire une seule fois, dans le partiel', function () {
    $partiel = file_get_contents(resource_path('views/admin/articles/_form.blade.php'));

    foreach (['article-form', 'pdf-thumbnail', 'media-reorder', 'file-dropzone'] as $script) {
        expect($partiel)->toContain("resources/js/admin/{$script}.js");
    }

    foreach (['create', 'edit'] as $ecran) {
        $source = file_get_contents(resource_path("views/admin/articles/{$ecran}.blade.php"));

        expect($source)->not->toContain('@vite');
    }
});
