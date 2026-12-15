<?php

use App\Models\SiteSetting;

// Lot R2 : le titre et l'introduction de la page publique « Documents PDF » se reglent dans le menu
// « Documents PDF » (route PUT propre, Super Admin), et plus dans /admin/settings.

beforeEach(fn () => $this->travelTo('2026-03-10 12:00:00'));

function pdpsSave($test, array $data)
{
    return $test->actingAs(adminUser())->put(route('admin.pdf-documents.settings'), $data);
}

it('enregistre le titre et l introduction depuis le menu Documents PDF', function () {
    pdpsSave($this, ['pdf_documents_title' => 'Ressources', 'pdf_documents_content' => "Ligne un\nLigne deux"])
        ->assertRedirect(route('admin.pdf-documents.index'))
        ->assertSessionHas('success', 'Page Documents PDF enregistrée.');

    $settings = SiteSetting::current();

    expect($settings->pdf_documents_title)->toBe('Ressources')
        ->and($settings->pdf_documents_content)->toBe("Ligne un\nLigne deux");
});

it('affiche le formulaire sur l ecran Documents PDF avec les valeurs enregistrees', function () {
    SiteSetting::current()->update(['pdf_documents_title' => 'Titre actuel', 'pdf_documents_content' => 'Intro actuelle']);

    $this->actingAs(adminUser())->get(route('admin.pdf-documents.index'))
        ->assertOk()
        ->assertSee('action="'.route('admin.pdf-documents.settings').'"', false)
        ->assertSee('Titre de la page Documents PDF')
        ->assertSee('Contenu introductif de la page Documents PDF')
        ->assertSee('Titre actuel')
        ->assertSee('Intro actuelle')
        ->assertSee('Enregistrer la page');
});

it('efface le titre et l introduction quand les champs sont vides', function () {
    SiteSetting::current()->update(['pdf_documents_title' => 'A', 'pdf_documents_content' => 'B']);

    pdpsSave($this, ['pdf_documents_title' => '', 'pdf_documents_content' => ''])->assertSessionHasNoErrors();

    expect(SiteSetting::current()->pdf_documents_title)->toBeEmpty()
        ->and(SiteSetting::current()->pdf_documents_content)->toBeEmpty();
});

it('refuse un titre ou une introduction trop longs', function () {
    pdpsSave($this, ['pdf_documents_title' => str_repeat('a', 256), 'pdf_documents_content' => str_repeat('b', 2001)])
        ->assertSessionHasErrors(['pdf_documents_title', 'pdf_documents_content']);
});

it('refuse le role Publication et les visiteurs', function () {
    $this->actingAs(publicationUser())
        ->put(route('admin.pdf-documents.settings'), ['pdf_documents_title' => 'X'])
        ->assertForbidden();

    auth()->logout();

    $this->put(route('admin.pdf-documents.settings'), ['pdf_documents_title' => 'X'])->assertRedirect(route('login'));

    expect(SiteSetting::current()->pdf_documents_title)->not->toBe('X');
});

it('affiche le titre enregistre sur la page publique des documents', function () {
    pdpsSave($this, ['pdf_documents_title' => 'Titre public des documents']);

    $this->get(route('documents.index'))->assertOk()->assertSee('Titre public des documents');
});

it('ne met plus ces champs dans les Reglages et renvoie vers le menu Documents PDF', function () {
    $this->actingAs(adminUser())->get(route('admin.settings.edit'))
        ->assertOk()
        ->assertDontSee('name="pdf_documents_title"', false)
        ->assertDontSee('name="pdf_documents_content"', false)
        ->assertSee(route('admin.pdf-documents.index'), false);
});

it('garde le titre quand les Reglages sont enregistres', function () {
    SiteSetting::current()->update(['pdf_documents_title' => 'Ne pas toucher']);

    $this->actingAs(adminUser())->put(route('admin.settings.update'), ['hero_title' => 'Accueil'])->assertSessionHasNoErrors();

    expect(SiteSetting::current()->pdf_documents_title)->toBe('Ne pas toucher');
});

it('ne confond pas la route settings avec un document', function () {
    expect(route('admin.pdf-documents.settings', [], false))->toBe('/admin/pdf-documents/settings');

    $this->actingAs(adminUser())->get('/admin/pdf-documents')->assertOk();
});
