<?php

// Lot B3 : le bandeau se gere sur un seul ecran (menu « Bandeau d'actualites ») : apparence, puis messages.

use App\Models\NewsTicker;
use App\Models\SiteSetting;

function bntMessage(string $content = 'Message visible'): void
{
    NewsTicker::factory()->create(['content' => $content, 'link_url' => null, 'is_active' => true]);
}

it('porte le nom Bandeau d actualites dans le menu admin', function () {
    $labels = collect(config('admin_menu'))->pluck('label');

    expect($labels)->toContain("Bandeau d'actualités")->not->toContain('News Ticker');
});

it('montre au Super Admin l apparence puis les messages sur le meme ecran', function () {
    bntMessage();

    $html = $this->actingAs(adminUser())->get(route('admin.news-tickers.index'))->assertOk()->getContent();

    expect($html)->toContain('action="'.route('admin.news-tickers.settings').'"')
        ->toContain("Enregistrer l'apparence")
        ->toContain('Message visible')
        ->and(strpos($html, 'name="news_ticker_speed"'))->toBeLessThan(strpos($html, 'Message visible'));
});

it('ne montre a Publication que les messages', function () {
    bntMessage();

    $this->actingAs(publicationUser())
        ->get(route('admin.news-tickers.index'))
        ->assertOk()
        ->assertSee('Message visible')
        ->assertDontSee('name="news_ticker_speed"', false)
        ->assertDontSee(route('admin.news-tickers.settings'), false);
});

it('refuse a Publication l enregistrement de l apparence', function () {
    SiteSetting::current()->update(['news_ticker_speed' => 'normal']);

    $this->actingAs(publicationUser())
        ->put(route('admin.news-tickers.settings'), ['news_ticker_speed' => 'fast'])
        ->assertForbidden();

    expect(SiteSetting::current()->fresh()->news_ticker_speed)->toBe('normal');
});

it('enregistre l apparence sur sa propre adresse, pas comme une actualite', function () {
    expect(route('admin.news-tickers.settings', [], false))->toBe('/admin/news-tickers/settings');

    $this->actingAs(adminUser())
        ->put('/admin/news-tickers/settings', ['news_ticker_enabled' => '1', 'news_ticker_speed' => 'fast'])
        ->assertRedirect(route('admin.news-tickers.index'))
        ->assertSessionHasNoErrors();

    expect(SiteSetting::current()->fresh()->news_ticker_speed)->toBe('fast');
});

it('garde la direction enregistree quand le champ est envoye vide', function () {
    SiteSetting::current()->update(['news_ticker_direction' => 'vertical']);

    $this->actingAs(adminUser())
        ->put(route('admin.news-tickers.settings'), ['news_ticker_direction' => ''])
        ->assertRedirect(route('admin.news-tickers.index'));

    expect(SiteSetting::current()->fresh()->news_ticker_direction)->toBe('vertical');
});

it('retire le bandeau des reglages et y renvoie par un lien', function () {
    $this->actingAs(adminUser())
        ->get(route('admin.settings.edit'))
        ->assertOk()
        ->assertDontSee('news_ticker_speed', false)
        ->assertDontSee('name="news_ticker_enabled"', false)
        ->assertSee(route('admin.news-tickers.index'), false);
});

it('n eteint plus le bandeau quand on enregistre les reglages du site', function () {
    SiteSetting::current()->update(['news_ticker_enabled' => true, 'news_ticker_speed' => 'slow']);

    $this->actingAs(adminUser())
        ->put(route('admin.settings.update'), ['hero_title' => 'Titre'])
        ->assertRedirect(route('admin.settings.edit'));

    expect(SiteSetting::current()->fresh()->news_ticker_enabled)->toBeTrue()
        ->and(SiteSetting::current()->fresh()->news_ticker_speed)->toBe('slow');
});
