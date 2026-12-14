<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * RAPPEL : CONTROLE VISUEL MANUEL (non automatisable ici), a faire avant la fin du projet.
 *
 * 1. Arriver sur une page du site public, appuyer UNE fois sur la touche Tab : le lien
 *    "Aller au contenu" doit apparaitre en haut a gauche. Meme controle dans l'administration.
 * 2. Activer "reduire les animations" dans le systeme : le bandeau d'actualites ne defile plus
 *    et affiche les actualites a plat, sans rien couper.
 * 3. Menu admin sur mobile : le bouton change d'etat (aria-expanded) a l'ouverture et a la fermeture.
 *
 * Liste complete du controle visuel : docs/passation.txt, section 8, point 3 (CONTROLE VISUEL).
 */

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

it('marque le bandeau pour la regle de mouvement reduit', function () {
    $view = file_get_contents(resource_path('views/components/news-ticker.blade.php'));

    expect($view)->toContain('news-ticker-box')->toContain('news-ticker-window');
});
