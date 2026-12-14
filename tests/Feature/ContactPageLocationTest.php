<?php

use App\Models\SiteSetting;

// Lot 3h-1c puis H3i : encart « Coordonnees » de la page Contact ; la carte s'ouvre dans un NOUVEL ONGLET
// (lien « Voir sur la carte » vers OpenStreetMap, aucune iframe) avec le lien « Itineraire » vers Google Maps.

const CONTACT_LOCATION_MAP = 'https://www.openstreetmap.org/?mlat=-18.9137&mlon=47.5361#map=17/-18.9137/47.5361';
const CONTACT_LOCATION_DIRECTIONS = 'https://www.google.com/maps/dir/?api=1&destination=-18.9137%2C47.5361';

function contactLocationSet(array $attributes): void
{
    SiteSetting::current()->update($attributes);
}

function contactLocationPoint(): array
{
    return ['map_latitude' => -18.9137, 'map_longitude' => 47.5361];
}

function contactLocationPage($test): string
{
    return $test->get('/contact')->assertOk()->getContent();
}

/** Encart « Coordonnees » (de la balise ouvrante a la fermante), ou une chaine vide s'il est absent. */
function contactLocationSection(string $html): string
{
    preg_match('/<section id="coordonnees".*?<\/section>/s', $html, $match);

    return $match[0] ?? '';
}

// ---------------------------------------------------------------- encart

it('affiche l encart Coordonnees avec l adresse, les telephones et les horaires', function () {
    contactLocationSet([
        'contact_address' => "12 rue du Test\nAntananarivo",
        'contact_phone' => '0341234567',
        'contact_whatsapp' => '+261341234567',
        'contact_hours' => 'Lun-Ven 8h-17h',
    ]);

    expect(contactLocationSection(contactLocationPage($this)))
        ->toContain("Coordonn\u{e9}es")
        ->toContain('12 rue du Test')
        ->toContain('Antananarivo')
        ->toContain('href="tel:0341234567"')
        ->toContain('href="https://wa.me/261341234567"')
        ->toContain('Lun-Ven 8h-17h');
});

it('echappe l adresse dans l encart', function () {
    contactLocationSet(['contact_address' => '12 rue <b>A</b>']);

    $section = contactLocationSection(contactLocationPage($this));

    expect($section)->toContain('12 rue &lt;b&gt;A&lt;/b&gt;')->not->toContain('<b>A</b>');
});

it('n affiche pas l encart sans coordonnees', function () {
    expect(contactLocationPage($this))->not->toContain('id="coordonnees"');
});

it('n affiche pas l encart avec l interrupteur des coordonnees decoche', function () {
    contactLocationSet([
        'contact_address' => '12 rue du Test',
        'contact_phone' => '0341234567',
        ...contactLocationPoint(),
        'footer_show_contacts' => false,
    ]);

    $html = contactLocationPage($this);

    expect($html)->not->toContain('id="coordonnees"')
        ->not->toContain('12 rue du Test')
        ->not->toContain('openstreetmap.org')
        ->not->toContain('google.com/maps');
});

it('ne repete pas l e-mail public ni son identifiant dans l encart', function () {
    contactLocationSet(['contact_address' => '12 rue du Test', 'contact_public_email' => 'documents@cidst.mg']);

    $html = contactLocationPage($this);

    // Le pied de page affiche aussi l'e-mail : seul l'encart est contraint.
    expect(substr_count($html, 'id="contact_public_email"'))->toBe(1)
        ->and(contactLocationSection($html))->not->toBe('')
        ->and(contactLocationSection($html))->not->toContain('documents@cidst.mg')
        ->and(contactLocationSection($html))->not->toContain('contact_public_email');
});

it('garde une zone tactile de 44 px sur chaque lien de l encart', function () {
    contactLocationSet([
        'contact_phone' => '0341234567',
        'contact_whatsapp' => '+261341234567',
        ...contactLocationPoint(),
    ]);

    $section = contactLocationSection(contactLocationPage($this));

    expect($section)->not->toBe('');

    preg_match_all('/<a [^>]*>/', $section, $links);

    expect($links[0])->not->toBeEmpty();

    foreach ($links[0] as $link) {
        expect($link)->toContain('min-h-[44px]');
    }
});

// ---------------------------------------------------------------- carte dans un nouvel onglet

it('ouvre la carte dans un nouvel onglet, sans iframe ni script de carte', function () {
    contactLocationSet(contactLocationPoint());

    $html = contactLocationPage($this);
    $section = contactLocationSection($html);

    expect($section)
        ->toContain('id="nous-trouver"')
        ->toContain('href="'.e(CONTACT_LOCATION_MAP).'" target="_blank" rel="noopener noreferrer"')
        ->toContain('Voir sur la carte')
        ->toContain('(nouvel onglet)')
        ->not->toContain('<button')
        ->not->toContain('<script')
        ->and($html)->not->toContain('<iframe')
        ->and($html)->not->toContain('data-map-src')
        ->and($html)->not->toContain('Afficher la carte');
});

it('indique les services ouverts dans le nouvel onglet', function () {
    contactLocationSet(contactLocationPoint());

    expect(contactLocationSection(contactLocationPage($this)))->toContain('OpenStreetMap')->toContain('Google Maps');
});

it('affiche le lien Itineraire dans un nouvel onglet', function () {
    contactLocationSet(contactLocationPoint());

    expect(contactLocationSection(contactLocationPage($this)))
        ->toContain('href="'.e(CONTACT_LOCATION_DIRECTIONS).'" target="_blank" rel="noopener noreferrer"')
        ->toContain("Itin\u{e9}raire")
        ->toContain('(nouvel onglet)');
});

it('n affiche ni carte ni itineraire sans point GPS', function () {
    contactLocationSet(['contact_address' => '12 rue du Test']);

    $html = contactLocationPage($this);

    expect(contactLocationSection($html))->toContain('12 rue du Test')
        ->and($html)->not->toContain('id="nous-trouver"')
        ->and($html)->not->toContain('Voir sur la carte')
        ->and($html)->not->toContain("Itin\u{e9}raire");
});

it('affiche la carte sans autre coordonnee', function () {
    contactLocationSet(contactLocationPoint());

    expect(contactLocationPage($this))->toContain('id="coordonnees"')->toContain('id="nous-trouver"');
});

it('n affiche pas la carte quand un seul des deux champs GPS est rempli', function () {
    contactLocationSet(['contact_address' => '12 rue du Test', 'map_latitude' => -18.9137]);

    expect(contactLocationPage($this))->not->toContain('Voir sur la carte');
});

it('laisse le formulaire de contact intact', function () {
    contactLocationSet(['contact_address' => '12 rue du Test', ...contactLocationPoint()]);

    $html = contactLocationPage($this);

    expect($html)->toContain('action="'.route('contact.store').'"')
        ->toContain('name="website"')
        ->toContain('id="attachment_link"');
});
