<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('propose un lien d evitement vers le contenu sur le site public', function () {
    $this->get('/contact')
        ->assertOk()
        ->assertSee('href="#contenu"', false)
        ->assertSee('Aller au contenu')
        ->assertSee('<main id="contenu" tabindex="-1"', false);
});

it('propose un lien d evitement vers le contenu dans l administration', function () {
    $this->actingAs(adminUser())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('href="#contenu"', false)
        ->assertSee('<main id="contenu" tabindex="-1"', false);
});

it('declare l etat du bouton du menu admin et la zone qu il commande', function () {
    $this->actingAs(adminUser())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('aria-controls="admin-sidebar" aria-expanded="false"', false)
        ->assertSee("toggle?.setAttribute('aria-expanded', 'true')", false)
        ->assertSee("toggle?.setAttribute('aria-expanded', 'false')", false);
});

it('coupe le defilement du bandeau d actualites si le visiteur reduit les animations', function () {
    $css = file_get_contents(resource_path('css/shared.css'));

    preg_match_all('/@media \(prefers-reduced-motion: reduce\)\s*\{(.*?)\n\}/s', $css, $blocks);
    $reduced = implode("\n", $blocks[1]);

    expect($reduced)->toContain('.animate-marquee {')
        ->and($reduced)->toContain('.animate-marquee-vertical {')
        ->and($reduced)->toContain('.news-ticker-box {')
        ->and($reduced)->toContain('animation: none');
});

it('marque les deux variantes du bandeau pour la regle de mouvement reduit', function () {
    $view = file_get_contents(resource_path('views/components/news-ticker.blade.php'));

    expect(substr_count($view, 'news-ticker-box'))->toBe(2);
});
