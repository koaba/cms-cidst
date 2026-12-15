<?php

// Lot B2 : libelle, petite image, bouton d'action, couleurs, taille et police du bandeau.

use App\Models\NewsTicker;
use App\Models\SiteSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function bndsMessage(): void
{
    NewsTicker::factory()->create(['content' => 'Info du jour', 'link_url' => null, 'is_active' => true]);
}

function bndsOptions(array $options): void
{
    SiteSetting::current()->update(['news_ticker_options' => $options]);
}

function bndsSave($test, array $ticker = [], array $extra = [])
{
    return $test->actingAs(adminUser())->put(route('admin.settings.update'), [
        'hero_title' => 'Titre',
        'news_ticker' => $ticker,
        ...$extra,
    ]);
}

function bndsPage($test): string
{
    return $test->get('/contact')->assertOk()->getContent();
}

it('garde l apparence actuelle par defaut, sans libelle ni image ni bouton', function () {
    bndsMessage();
    $html = bndsPage($this);

    expect($html)->toContain('bg-cidst-primary text-cidst-primary-content')
        ->toContain('news-ticker-size-normal')
        ->not->toContain('news-ticker-label')
        ->not->toContain('news-ticker-image')
        ->not->toContain('news-ticker-cta');
});

it('affiche le libelle, l image et le bouton quand ils sont coches', function () {
    bndsMessage();
    bndsOptions([
        'label_show' => true, 'label_text' => 'À la une',
        'image_show' => true, 'image_path' => 'news-ticker/logo.webp',
        'button_show' => true, 'button_text' => 'S\'inscrire', 'button_url' => '/contact', 'button_style' => 'outline',
    ]);

    expect(bndsPage($this))
        ->toContain('news-ticker-label')->toContain('À la une')
        ->toContain('news-ticker-image')->toContain('storage/news-ticker/logo.webp')
        ->toContain('news-ticker-cta news-ticker-cta-outline')->toContain('href="/contact"')->toContain('S&#039;inscrire');
});

it('masque chaque element decoche meme s il est rempli', function () {
    bndsMessage();
    bndsOptions([
        'label_show' => false, 'label_text' => 'À la une',
        'image_show' => false, 'image_path' => 'news-ticker/logo.webp',
        'button_show' => false, 'button_text' => 'En savoir plus', 'button_url' => '/contact',
    ]);

    expect(bndsPage($this))->not->toContain('À la une')->not->toContain('logo.webp')->not->toContain('En savoir plus');
});

it('affiche le bouton seul quand aucune actualite n est en ligne', function () {
    bndsOptions(['button_show' => true, 'button_text' => 'S\'inscrire', 'button_url' => '/contact']);

    expect(bndsPage($this))->toContain('news-ticker-cta')->not->toContain('news-ticker-pause');
});

it('neutralise un lien de bouton dangereux deja enregistre', function () {
    bndsMessage();
    bndsOptions(['button_show' => true, 'button_text' => 'Go', 'button_url' => 'javascript:alert(1)']);

    expect(bndsPage($this))->not->toContain('javascript:alert');
});

it('applique les couleurs personnalisees seulement quand elles sont choisies', function () {
    bndsMessage();
    bndsOptions(['colors' => 'theme', 'background' => '#003366', 'text' => '#FFFFFF']);
    expect(bndsPage($this))->not->toContain('#003366');

    bndsOptions(['colors' => 'custom', 'background' => '#003366', 'text' => '#FFFFFF']);
    expect(bndsPage($this))->toContain('--ticker-bg:#003366')->toContain('--ticker-fg:#FFFFFF');
});

it('applique la taille et la police choisies', function () {
    bndsMessage();
    bndsOptions(['size' => 'large', 'font' => 'mono']);

    expect(bndsPage($this))->toContain('news-ticker-size-large')->toContain('font-mono');
});

it('enregistre les options et remet a zero les cases decochees', function () {
    bndsSave($this, [
        'label_show' => '1', 'label_text' => 'À la une', 'colors' => 'custom', 'background' => '#003366', 'text' => '#ffffff',
        'button_show' => '1', 'button_text' => 'En savoir plus', 'button_url' => '/contact', 'size' => 'compact',
    ])->assertSessionHasNoErrors();

    expect(SiteSetting::current()->news_ticker_options)
        ->toMatchArray(['label_show' => true, 'button_show' => true, 'image_show' => false, 'text' => '#FFFFFF', 'size' => 'compact']);

    bndsSave($this, ['label_text' => 'À la une']);

    expect(SiteSetting::current()->news_ticker_options)->toMatchArray(['label_show' => false, 'button_show' => false]);
});

it('ne touche pas aux options quand le bloc n est pas envoye', function () {
    bndsOptions(['label_show' => true, 'label_text' => 'À la une']);
    $this->actingAs(adminUser())->put(route('admin.settings.update'), ['hero_title' => 'Titre']);

    expect(SiteSetting::current()->news_ticker_options)->toMatchArray(['label_show' => true]);
});

it('envoie l image, remplace l ancienne et la conserve quand on enregistre sans fichier', function () {
    Storage::fake('public');

    bndsSave($this, ['image_show' => '1'], ['news_ticker_image' => UploadedFile::fake()->image('a.png', 120, 80)]);
    $first = SiteSetting::current()->news_ticker_options['image_path'];
    Storage::disk('public')->assertExists($first);

    bndsSave($this, ['image_show' => '1']);
    expect(SiteSetting::current()->news_ticker_options['image_path'])->toBe($first);

    bndsSave($this, ['image_show' => '1'], ['news_ticker_image' => UploadedFile::fake()->image('b.png', 120, 80)]);
    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists(SiteSetting::current()->news_ticker_options['image_path']);
});

it('refuse :dataset', function (array $ticker, string $field) {
    bndsSave($this, $ticker)->assertSessionHasErrors($field);
})->with([
    'un bouton sans texte' => [['button_show' => '1', 'button_url' => '/contact'], 'news_ticker.button_text'],
    'un bouton sans lien' => [['button_show' => '1', 'button_text' => 'Go'], 'news_ticker.button_url'],
    'un lien dangereux' => [['button_url' => 'javascript:alert(1)'], 'news_ticker.button_url'],
    'un libelle trop long' => [['label_text' => str_repeat('a', 31)], 'news_ticker.label_text'],
    'des couleurs illisibles' => [['colors' => 'custom', 'background' => '#FFFFFF', 'text' => '#DDDDDD'], 'news_ticker.text'],
    'des couleurs manquantes' => [['colors' => 'custom'], 'news_ticker.background'],
    'une taille inconnue' => [['size' => 'huge'], 'news_ticker.size'],
]);

it('presente les options dans le bloc du bandeau', function () {
    $html = $this->actingAs(adminUser())->get(route('admin.settings.edit'))->assertOk()->getContent();
    $start = strpos($html, '<legend class="font-medium px-1">Bandeau d\'actualités</legend>');
    $block = substr($html, $start, strpos($html, '</fieldset>', $start) - $start);

    foreach (['label_show', 'label_text', 'image_show', 'button_show', 'button_text', 'button_url', 'button_style', 'colors', 'background', 'text', 'size', 'font'] as $field) {
        expect($block)->toContain('name="news_ticker['.$field.']"');
    }

    expect($block)->toContain('name="news_ticker_image"');
});
