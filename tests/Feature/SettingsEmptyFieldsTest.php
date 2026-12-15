<?php

// Un champ laisse vide dans /admin/settings ne doit jamais provoquer d'erreur 500 :
// les colonnes NOT NULL gardent leur valeur (ou prennent un texte vide), les autres passent a null.

use App\Models\SiteSetting;

function sefSave($test, array $data)
{
    return $test->actingAs(adminUser())->put(route('admin.settings.update'), ['hero_title' => 'Titre', ...$data]);
}

it('accepte un surtitre vide et l enregistre comme texte vide', function () {
    SiteSetting::current()->update(['hero_eyebrow' => 'Bienvenue']);

    sefSave($this, ['hero_eyebrow' => ''])->assertRedirect(route('admin.settings.edit'));

    expect(SiteSetting::current()->fresh()->hero_eyebrow)->toBe('');
});

it('garde la valeur actuelle quand le champ obligatoire en base est envoye vide : :dataset', function (string $field, string $kept) {
    SiteSetting::current()->update([$field => $kept]);

    sefSave($this, [$field => ''])->assertRedirect(route('admin.settings.edit'));

    expect((string) SiteSetting::current()->fresh()->getRawOriginal($field))->toBe($kept);
})->with([
    'taille du surtitre' => ['hero_eyebrow_size', 'lg'],
    'direction du bandeau' => ['news_ticker_direction', 'vertical'],
    'colonnes de la grille' => ['pages_grid_columns', '4'],
    'taille des images' => ['pages_image_size', 'large'],
    'couleur primaire' => ['primary_color', '#123ABC'],
    'couleur secondaire' => ['secondary_color', '#456DEF'],
]);

it('vide un champ facultatif quand il est envoye vide', function () {
    SiteSetting::current()->update(['hero_subtitle' => 'Sous-titre', 'footer_description' => 'Texte']);

    sefSave($this, ['hero_subtitle' => '', 'footer_description' => ''])->assertRedirect(route('admin.settings.edit'));

    expect(SiteSetting::current()->fresh()->hero_subtitle)->toBeNull()
        ->and(SiteSetting::current()->fresh()->footer_description)->toBeNull();
});
