<?php

use App\Models\Page;
use App\Models\PageBlock;

// Rendu public du bloc accordeon (lot 2a) : accessible au clavier, sans script en ligne,
// contenu present dans le HTML meme ferme. La vue est rendue seule, sans le gabarit du site.

function accRender(array $items, ?string $title = 'Questions'): string
{
    $page = Page::factory()->create();
    $accordion = $page->blocks()->create(['type' => 'accordeon', 'data' => ['title' => $title], 'order' => 0]);

    foreach ($items as $i => [$itemTitle, $content]) {
        $item = PageBlock::create([
            'page_id' => $page->id, 'parent_id' => $accordion->id, 'slot_index' => $i,
            'type' => 'accordeon_item', 'data' => ['title' => $itemTitle], 'order' => $i,
        ]);
        PageBlock::create([
            'page_id' => $page->id, 'parent_id' => $item->id, 'slot_index' => 0,
            'type' => 'texte', 'data' => ['title' => null, 'content' => $content], 'order' => 0,
        ]);
    }

    $block = $accordion->fresh();

    return view('pages.blocks._accordeon', ['data' => $block->data, 'media' => $block->media, 'block' => $block])->render();
}

it('rend chaque item avec details et summary, sans bouton ni script en ligne', function () {
    $html = accRender([['Question un', 'Reponse un'], ['Question deux', 'Reponse deux']]);

    expect(substr_count($html, '<details'))->toBe(2)
        ->and(substr_count($html, '<summary'))->toBe(2)
        ->and($html)->not->toContain('onclick')
        ->and($html)->not->toContain('<script');
});

it('met le titre de l item dans le summary et garde le contenu dans le HTML', function () {
    $html = accRender([['Question un', 'Reponse un']]);

    expect($html)->toMatch('/<summary[^>]*>.*Question un.*<\/summary>/s')
        ->and($html)->toContain('Reponse un');
});

it('garde les items fermes par defaut', function () {
    $html = accRender([['Question un', 'Reponse un']]);

    expect($html)->not->toMatch('/<details[^>]*\sopen/');
});

it('echappe le titre d un item', function () {
    $html = accRender([['<b>gras</b>', 'Reponse']]);

    expect($html)->not->toContain('<b>gras</b>')
        ->and($html)->toContain('&lt;b&gt;gras&lt;/b&gt;');
});

it('cache l icone aux lecteurs d ecran et respecte la reduction des animations', function () {
    $html = accRender([['Question un', 'Reponse un']]);

    expect($html)->toMatch('/aria-hidden="true"[^>]*motion-reduce:transition-none|motion-reduce:transition-none[^>]*aria-hidden="true"/');
});

it('affiche les items dans l ordre enregistre', function () {
    $html = accRender([['Premier', 'a'], ['Second', 'b'], ['Troisieme', 'c']]);

    expect(strpos($html, 'Premier'))->toBeLessThan(strpos($html, 'Second'))
        ->and(strpos($html, 'Second'))->toBeLessThan(strpos($html, 'Troisieme'));
});

it('n affiche pas de titre de bloc quand il est vide', function () {
    $html = accRender([['Question un', 'Reponse un']], null);

    expect($html)->not->toContain('<h2');
});
