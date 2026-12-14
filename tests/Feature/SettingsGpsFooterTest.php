<?php

// Lot H3h : le point GPS (latitude, longitude) se regle dans le bloc « Pied de page public »
// de /admin/settings, et non plus dans « Coordonnees de l'etablissement ».

function sgfFieldset(string $html, string $legend): string
{
    $start = strpos($html, '<legend class="font-medium px-1">'.$legend.'</legend>');

    expect($start)->not->toBeFalse();

    return substr($html, $start, strpos($html, '</fieldset>', $start) - $start);
}

function sgfSettingsHtml($test): string
{
    return $test->actingAs(adminUser())->get(route('admin.settings.edit'))->assertOk()->getContent();
}

it('place latitude et longitude dans le bloc Pied de page public', function () {
    $footer = sgfFieldset(sgfSettingsHtml($this), 'Pied de page public');

    expect($footer)->toContain('name="map_latitude"')->toContain('name="map_longitude"');
});

it('ne garde plus latitude et longitude dans le bloc des coordonnees de l etablissement', function () {
    $contact = sgfFieldset(sgfSettingsHtml($this), "Coordonnées de l'établissement");

    expect($contact)->not->toContain('name="map_latitude"')->not->toContain('name="map_longitude"');
});
