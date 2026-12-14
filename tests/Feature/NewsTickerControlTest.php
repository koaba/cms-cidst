<?php

// Lot B1 : le bandeau d'actualites peut etre masque, sa vitesse se regle et le visiteur peut le mettre en pause.

use App\Models\NewsTicker;
use App\Models\SiteSetting;
use App\Support\PublicLayout;
use App\View\Components\NewsTicker as NewsTickerComponent;

function bndMessage(string $content = 'Message du bandeau'): void
{
    NewsTicker::factory()->create(['content' => $content, 'link_url' => null, 'is_active' => true]);
}

function bndSave($test, array $data)
{
    return $test->actingAs(adminUser())->put(route('admin.settings.update'), ['hero_title' => 'Titre', ...$data]);
}

it('affiche le bandeau par defaut a vitesse normale', function () {
    bndMessage();

    $this->get('/contact')->assertOk()->assertSee('news-ticker-box', false)->assertSee('Message du bandeau');

    expect(SiteSetting::current()->news_ticker_speed ?? 'normal')->toBe('normal');
});

it('n affiche plus le bandeau quand il est desactive', function () {
    bndMessage();
    SiteSetting::current()->update(['news_ticker_enabled' => false]);

    $this->get('/contact')->assertOk()->assertDontSee('news-ticker-box', false);
});

it('propose au visiteur de mettre le defilement en pause', function (string $direction) {
    bndMessage();
    SiteSetting::current()->update(['news_ticker_direction' => $direction]);

    $this->get('/contact')
        ->assertOk()
        ->assertSee('id="news-ticker-pause"', false)
        ->assertSee('for="news-ticker-pause"', false)
        ->assertSee('aria-label="Mettre le défilement en pause"', false);
})->with(['horizontal', 'vertical']);

it('met en pause au survol, au bouton, et deplie les actualites au clavier', function () {
    $css = file_get_contents(resource_path('css/shared.css'));

    expect($css)->toContain('.news-ticker-window:hover .news-ticker-track')
        ->toContain('.news-ticker-toggle:checked ~ .news-ticker-window .news-ticker-track')
        ->toContain('animation-play-state: paused')
        ->toContain('.news-ticker-window:has(:focus-visible) .news-ticker-track');
});

it('allonge la duree avec la longueur du texte en horizontal', function () {
    bndMessage(str_repeat('a', 100));
    $short = (new NewsTickerComponent)->duration;

    bndMessage(str_repeat('b', 200));
    app()->forgetInstance(PublicLayout::class);

    expect((new NewsTickerComponent)->duration)->toBeGreaterThan($short);
});

it('defile plus vite ou moins vite selon le reglage', function (string $direction) {
    bndMessage(str_repeat('a', 120));

    $durations = [];
    foreach (['slow', 'normal', 'fast'] as $speed) {
        SiteSetting::current()->update(['news_ticker_direction' => $direction, 'news_ticker_speed' => $speed]);
        $durations[] = (new NewsTickerComponent)->duration;
    }

    expect($durations[0])->toBeGreaterThan($durations[1])
        ->and($durations[1])->toBeGreaterThan($durations[2]);
})->with(['horizontal', 'vertical']);

it('applique la duree calculee dans la page', function () {
    bndMessage();
    $duration = (new NewsTickerComponent)->duration;

    $this->get('/contact')->assertSee('style="animation-duration: '.$duration.'s"', false);
});

it('enregistre l affichage et la vitesse depuis les reglages', function () {
    bndSave($this, ['news_ticker_speed' => 'slow'])->assertRedirect(route('admin.settings.edit'));

    expect(SiteSetting::current()->news_ticker_enabled)->toBeFalse()
        ->and(SiteSetting::current()->news_ticker_speed)->toBe('slow');

    bndSave($this, ['news_ticker_enabled' => '1']);

    expect(SiteSetting::current()->news_ticker_enabled)->toBeTrue()
        ->and(SiteSetting::current()->news_ticker_speed)->toBe('slow');
});

it('rejette une vitesse inconnue', function () {
    bndSave($this, ['news_ticker_speed' => 'turbo'])->assertSessionHasErrors('news_ticker_speed');
});

it('regroupe les reglages du bandeau dans un bloc dedie', function () {
    $html = $this->actingAs(adminUser())->get(route('admin.settings.edit'))->assertOk()->getContent();
    $start = strpos($html, '<legend class="font-medium px-1">Bandeau d\'actualités</legend>');

    expect($start)->not->toBeFalse();

    $block = substr($html, $start, strpos($html, '</fieldset>', $start) - $start);

    expect($block)->toContain('name="news_ticker_enabled"')
        ->toContain('name="news_ticker_direction"')
        ->toContain('name="news_ticker_speed"')
        ->toMatch('/name="news_ticker_enabled" value="1"[^>]*checked/');
});
