<?php

// Lot A7b, suite d'A7 : formulaires restants de l'admin (categories, categories PDF, documents PDF, page Documents PDF,
// fetes, options de sauvegarde, utilisateurs) et champs TABLEAU des articles. Un champ vide a la fois, jamais d'erreur 500.
// Defaut corrige : un champ tableau envoye vide devient null ; count(null) ou foreach (null) donnait une erreur 500
// (categories, documents PDF, articles). Les autres tests gardent un comportement deja correct et verifient qu'un champ
// OBLIGATOIRE vide renvoie une erreur de validation. Fonctions globales : prefixe efm.

use App\Models\Article;
use App\Models\Category;
use App\Models\PdfDocument;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->travelTo('2026-03-10 12:00:00');
    Queue::fake();
    Storage::fake('public');
});

// ---------------------------------------------------------------- Categories (articles)

dataset('efmCategorieVides', [
    'pdfs' => [['pdfs' => '']],
    'case filigrane' => [['apply_watermark_pdfs' => '']],
    'pdfs de la mediatheque' => [['existing_media' => '']],
    'pdfs a supprimer' => [['delete_pdfs' => '']],
]);

it('cree une categorie quand le champ facultatif est vide : :dataset', function (array $vide) {
    $this->actingAs(adminUser())
        ->post(route('admin.categories.store'), ['name' => 'Actualites'] + $vide)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.categories.index'));

    expect(Category::count())->toBe(1);
})->with('efmCategorieVides');

it('modifie une categorie quand le champ facultatif est vide : :dataset', function (array $vide) {
    $category = Category::factory()->create();

    $this->actingAs(adminUser())
        ->put(route('admin.categories.update', $category), ['name' => 'Nouveau nom'] + $vide)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.categories.index'));

    expect($category->fresh()->name)->toBe('Nouveau nom');
})->with('efmCategorieVides');

// ---------------------------------------------------------------- Articles (champs tableau)

dataset('efmArticleTableaux', [
    'galerie - images' => [['images' => '']],
    'galerie - images de la mediatheque' => [['existing_media' => '']],
    'galerie - images a supprimer' => [['delete_images' => '']],
    'pdfs' => [['pdfs' => '']],
    'pdfs a supprimer' => [['delete_pdfs' => '']],
    'diaporamas' => [['diaporamas' => '']],
    'diaporamas a supprimer' => [['delete_diaporamas' => '']],
    'videos' => [['videos' => '']],
    'videos a supprimer' => [['delete_videos' => '']],
]);

it('cree un article quand le champ tableau est vide : :dataset', function (array $vide) {
    $this->actingAs(adminUser())
        ->post(route('admin.articles.store'), ['title' => 'Titre', 'content' => 'Contenu'] + $vide)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.articles.index'));

    expect(Article::count())->toBe(1);
})->with('efmArticleTableaux');

it('modifie un article quand le champ tableau est vide : :dataset', function (array $vide) {
    $article = Article::factory()->create();

    $this->actingAs(adminUser())
        ->put(route('admin.articles.update', $article), ['title' => 'Nouveau titre', 'content' => 'Contenu'] + $vide)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.articles.index'));

    expect($article->fresh()->title)->toBe('Nouveau titre');
})->with('efmArticleTableaux');

// ---------------------------------------------------------------- Documents PDF (edition)

dataset('efmDocumentVides', [
    'description' => [['description' => '']],
    'case filigrane' => [['apply_watermark' => '']],
    'pdfs' => [['pdfs' => '']],
    'pdfs de la mediatheque' => [['existing_media' => '']],
    'pdfs a supprimer' => [['delete_pdfs' => '']],
]);

it('modifie un document PDF quand le champ facultatif est vide : :dataset', function (array $vide) {
    $document = PdfDocument::factory()->create();

    $this->actingAs(adminUser())
        ->put(route('admin.pdf-documents.update', $document), [
            'title' => 'Nouveau titre',
            'pdf_category_id' => $document->pdf_category_id,
        ] + $vide)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.pdf-documents.index'));

    expect($document->fresh()->title)->toBe('Nouveau titre');
})->with('efmDocumentVides');

it('efface la description d un document PDF quand le champ est vide', function () {
    $document = PdfDocument::factory()->create(['description' => 'Texte a effacer']);

    $this->actingAs(adminUser())
        ->put(route('admin.pdf-documents.update', $document), [
            'title' => $document->title,
            'pdf_category_id' => $document->pdf_category_id,
            'description' => '',
        ])
        ->assertRedirect(route('admin.pdf-documents.index'));

    expect($document->fresh()->description)->toBeNull();
});

// ---------------------------------------------------------------- Page Documents PDF

dataset('efmPageDocumentsVides', [
    'titre' => ['pdf_documents_title', 'pdf_documents_content'],
    'introduction' => ['pdf_documents_content', 'pdf_documents_title'],
]);

it('efface le champ de la page Documents PDF envoye vide et garde l autre : :dataset', function (string $vide, string $garde) {
    SiteSetting::current()->update(['pdf_documents_title' => 'Titre actuel', 'pdf_documents_content' => 'Intro actuelle']);

    $this->actingAs(adminUser())
        ->put(route('admin.pdf-documents.settings'), [$vide => '', $garde => 'Valeur gardee'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.pdf-documents.index'));

    $settings = SiteSetting::current();

    expect($settings->{$vide})->toBeNull()
        ->and($settings->{$garde})->toBe('Valeur gardee');
})->with('efmPageDocumentsVides');

// ---------------------------------------------------------------- Fetes

function efmFete(array $noel = [], array $top = []): array
{
    return array_replace([
        'festivals_enabled' => '1',
        'festivals_simulated_on' => null,
        'festivals' => ['noel' => array_replace([
            'enabled' => '1', 'placement' => 'both', 'logo' => 'hat', 'strip' => ['hat', 'gift'], 'animated' => '1',
        ], $noel)],
    ], $top);
}

dataset('efmFeteVides', [
    'date de simulation' => [[], ['festivals_simulated_on' => '']],
    'liste des fetes' => [[], ['festivals' => '']],
    'emplacement' => [['placement' => ''], []],
    'icone du logo' => [['logo' => ''], []],
    'icones du bandeau' => [['strip' => ''], []],
    'une icone du bandeau' => [['strip' => ['hat', '']], []],
    'case animation' => [['animated' => ''], []],
    'case activation de la fete' => [['enabled' => ''], []],
]);

it('enregistre les reglages des fetes quand le champ facultatif est vide : :dataset', function (array $noel, array $top) {
    $this->actingAs(adminUser())
        ->put(route('admin.festivals.update'), efmFete($noel, $top))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.festivals.edit'));
})->with('efmFeteVides');

it('efface la date de simulation des fetes quand le champ est vide', function () {
    SiteSetting::current()->update(['festivals_simulated_on' => '2026-12-20']);

    $this->actingAs(adminUser())
        ->put(route('admin.festivals.update'), efmFete([], ['festivals_simulated_on' => '']))
        ->assertRedirect(route('admin.festivals.edit'));

    expect(SiteSetting::current()->festivals_simulated_on)->toBeNull();
});

it('refuse l interrupteur general des fetes envoye vide sans erreur 500', function () {
    $this->actingAs(adminUser())
        ->put(route('admin.festivals.update'), efmFete([], ['festivals_enabled' => '']))
        ->assertSessionHasErrors('festivals_enabled');
});

// ---------------------------------------------------------------- Options de sauvegarde

function efmSauvegarde(array $extra = []): array
{
    return array_replace(
        ['auto' => 1, 'frequency' => 'daily', 'weekday' => 1, 'hour' => 2, 'scope' => 'all', 'keep' => 7, 'mirror' => 0],
        $extra,
    );
}

dataset('efmSauvegardeObligatoires', [
    'case automatique' => ['auto'],
    'frequence' => ['frequency'],
    'jour' => ['weekday'],
    'heure' => ['hour'],
    'contenu' => ['scope'],
    'nombre conserve' => ['keep'],
]);

it('refuse un champ des options de sauvegarde envoye vide sans erreur 500 : :dataset', function (string $champ) {
    $this->actingAs(adminUser())
        ->put(route('admin.backups.settings'), efmSauvegarde([$champ => '']))
        ->assertSessionHasErrors($champ);
})->with('efmSauvegardeObligatoires');

it('ne plante pas quand la case copie miroir est envoyee vide', function () {
    $reponse = $this->actingAs(adminUser())
        ->put(route('admin.backups.settings'), efmSauvegarde(['mirror' => '']));

    expect($reponse->getStatusCode())->toBeLessThan(500);
});

// ---------------------------------------------------------------- Champs obligatoires vides (erreur de validation, pas de 500)

dataset('efmObligatoires', [
    'categorie - nom' => ['admin.categories.store', ['name' => ''], 'name'],
    'categorie PDF - nom' => ['admin.pdf-categories.store', ['name' => ''], 'name'],
    'document PDF - titre' => ['admin.pdf-documents.store', ['title' => '', 'pdf_category_id' => '1'], 'title'],
    'document PDF - categorie' => ['admin.pdf-documents.store', ['title' => 'Titre', 'pdf_category_id' => ''], 'pdf_category_id'],
    'utilisateur - nom' => ['admin.users.store', ['name' => '', 'email' => 'a@example.org', 'password' => 'motdepasse', 'role' => 'Publication'], 'name'],
    'utilisateur - e-mail' => ['admin.users.store', ['name' => 'Nom', 'email' => '', 'password' => 'motdepasse', 'role' => 'Publication'], 'email'],
    'utilisateur - mot de passe' => ['admin.users.store', ['name' => 'Nom', 'email' => 'a@example.org', 'password' => '', 'role' => 'Publication'], 'password'],
    'utilisateur - role' => ['admin.users.store', ['name' => 'Nom', 'email' => 'a@example.org', 'password' => 'motdepasse', 'role' => ''], 'role'],
]);

it('renvoie une erreur de validation quand le champ obligatoire est vide : :dataset', function (string $route, array $data, string $champ) {
    $this->actingAs(adminUser())
        ->post(route($route), $data)
        ->assertSessionHasErrors($champ);
})->with('efmObligatoires');
