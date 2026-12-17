<?php

use App\Support\SettingsTabs;

// Lot R1 : /admin/settings est range en onglets par zone, dans le MEME formulaire.
// Tous les champs restent dans la page (une case decochee absente ferait passer BOOLEAN_FIELDS a false).

beforeEach(fn () => $this->travelTo('2026-03-10 12:00:00'));

function stbsHtml($test): string
{
    return $test->actingAs(adminUser())->get(route('admin.settings.edit'))->assertOk()->getContent();
}

/** HTML du panneau d'un onglet : de son debut jusqu'au panneau suivant (ou la barre d'enregistrement). */
function stbsPanel(string $html, string $tab): string
{
    $start = strpos($html, 'id="panel-'.$tab.'"');

    expect($start)->not->toBeFalse();

    $next = strpos($html, 'role="tabpanel"', $start + 1);
    $end = $next !== false ? $next : strpos($html, 'data-settings-save', $start);

    return substr($html, $start, $end - $start);
}

function stbsSelected(string $html, string $tab): bool
{
    return preg_match('/id="tab-'.$tab.'"[^>]*aria-selected="true"/', $html) === 1;
}

it('liste les huit onglets dans l ordre', function () {
    expect(array_keys(SettingsTabs::labels()))
        ->toBe(['identite', 'theme', 'pied', 'contact', 'filigranes', 'pages', 'securite', 'ancien']);
});

it('ne met aucun champ dans deux onglets', function () {
    $all = array_merge(...array_values(SettingsTabs::fields()));

    expect($all)->toBe(array_values(array_unique($all)));
});

it('retrouve l onglet d un champ, y compris une cle imbriquee', function () {
    expect(SettingsTabs::tabFor('map_latitude'))->toBe('pied')
        ->and(SettingsTabs::tabFor('theme_colors.primary'))->toBe('theme')
        ->and(SettingsTabs::tabFor('inconnu'))->toBeNull();
});

it('ouvre l onglet de la premiere erreur connue', function () {
    expect(SettingsTabs::initial([]))->toBe('identite')
        ->and(SettingsTabs::initial(['inconnu', 'hero_title']))->toBe('ancien')
        ->and(SettingsTabs::initial(['logo_height', 'hero_title']))->toBe('identite')
        ->and(SettingsTabs::initial([], true))->toBe('theme')
        ->and(SettingsTabs::initial(['new_delete_code'], true))->toBe('securite');
});

it('affiche une liste d onglets accessible avec un panneau par onglet', function () {
    $html = stbsHtml($this);

    expect($html)->toContain('role="tablist"')->toContain('x-on:keydown.arrow-right');

    foreach (SettingsTabs::labels() as $key => $label) {
        expect($html)
            ->toContain('id="tab-'.$key.'"')
            ->toContain('aria-controls="panel-'.$key.'"')
            ->toContain('id="panel-'.$key.'"')
            ->toContain('aria-labelledby="tab-'.$key.'"')
            ->toContain('>'.$label.'<');
    }

    expect(substr_count($html, 'role="tabpanel"'))->toBe(count(SettingsTabs::labels()));
});

it('garde tous les champs dans le formulaire, chacun dans le panneau de son onglet', function () {
    $html = stbsHtml($this);

    foreach (SettingsTabs::fields() as $tab => $fields) {
        $panel = stbsPanel($html, $tab);

        foreach ($fields as $field) {
            expect(str_contains($panel, 'name="'.$field.'"') || str_contains($panel, 'name="'.$field.'['))
                ->toBeTrue("champ {$field} absent du panneau {$tab}");
        }
    }
});

it('reste un seul formulaire d enregistrement', function () {
    expect(substr_count(stbsHtml($this), 'action="'.route('admin.settings.update').'"'))->toBe(1);
});

it('ouvre le premier onglet par defaut', function () {
    $html = stbsHtml($this);

    expect(stbsSelected($html, 'identite'))->toBeTrue()
        ->and(stbsSelected($html, 'pied'))->toBeFalse();
});

it('ouvre l onglet Pied de page quand le point GPS est refuse', function () {
    $html = $this->actingAs(adminUser())
        ->from(route('admin.settings.edit'))
        ->followingRedirects()
        ->put(route('admin.settings.update'), ['hero_title' => 'Titre', 'map_latitude' => 'abc'])
        ->getContent();

    expect(stbsSelected($html, 'pied'))->toBeTrue()
        ->and(stbsSelected($html, 'identite'))->toBeFalse();
});

it('ouvre l onglet Ancien accueil quand le titre d accroche est vide', function () {
    $html = $this->actingAs(adminUser())
        ->from(route('admin.settings.edit'))
        ->followingRedirects()
        ->put(route('admin.settings.update'), ['hero_title' => ''])
        ->getContent();

    expect(stbsSelected($html, 'ancien'))->toBeTrue();
});

it('ouvre l onglet Theme apres un enregistrement qui signale des couleurs a surveiller', function () {
    $html = $this->actingAs(adminUser())
        ->withSession(['warnings' => ['Contraste a surveiller'], 'success' => 'Reglages mis a jour.'])
        ->get(route('admin.settings.edit'))
        ->assertOk()
        ->getContent();

    expect(stbsSelected($html, 'theme'))->toBeTrue();
});

it('ouvre le panneau d un champ refuse par le navigateur (required, pattern)', function () {
    expect(stbsHtml($this))->toContain('x-on:invalid.capture');
});

it('garde le bouton Enregistrer hors des panneaux, apres le dernier', function () {
    $html = stbsHtml($this);
    $save = strpos($html, 'data-settings-save');

    expect($save)->not->toBeFalse()
        ->and($save)->toBeGreaterThan(strpos($html, 'id="panel-ancien"'))
        ->and(substr($html, $save, 1200))->toContain('Enregistrer');
});
