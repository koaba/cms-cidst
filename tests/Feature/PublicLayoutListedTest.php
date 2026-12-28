<?php

use App\Models\Article;
use App\Support\PublicLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

it('n affiche dans le ticker et la sidebar que les articles publies et dates du passe', function () {
    $visible = Article::factory()->create(['published_at' => now()->subDay()]);
    Article::factory()->create(['published_at' => null]);
    Article::factory()->create(['published_at' => now()->addDay()]);
    Article::factory()->create(['is_published' => false, 'published_at' => now()->subDay()]);
    Cache::flush();

    $layout = new PublicLayout;

    expect($layout->tickerArticles()->modelKeys())->toBe([$visible->id])
        ->and($layout->sidebarArticles()->modelKeys())->toBe([$visible->id]);
});
