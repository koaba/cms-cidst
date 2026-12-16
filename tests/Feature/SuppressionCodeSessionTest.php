<?php

use App\Models\Article;
use Illuminate\Support\Facades\Route;

it('demande le code au Super Admin une seule fois par session', function () {
    setDeleteCode('4242');
    $admin = adminUser();
    [$first, $second] = Article::factory()->count(2)->create();

    $this->actingAs($admin)->delete(route('admin.articles.destroy', $first))->assertSessionHasErrors('delete_code');
    $this->actingAs($admin)->delete(route('admin.articles.destroy', $first), ['delete_code' => '4242'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->delete(route('admin.articles.destroy', $second))->assertSessionHasNoErrors();

    expect(Article::count())->toBe(0);
});

it('redemande le code au Super Admin quand le code change', function () {
    setDeleteCode('4242');
    $admin = adminUser();
    [$first, $second] = Article::factory()->count(2)->create();

    $this->actingAs($admin)->delete(route('admin.articles.destroy', $first), ['delete_code' => '4242']);
    setDeleteCode('9999');

    $this->actingAs($admin)->delete(route('admin.articles.destroy', $second))->assertSessionHasErrors('delete_code');
});

it('protege toutes les suppressions par le code', function (string $name) {
    expect(Route::getRoutes()->getByName($name)->gatherMiddleware())->toContain('confirm.delete');
})->with([
    'admin.articles.destroy', 'admin.pages.destroy', 'admin.sliders.destroy', 'admin.news-tickers.destroy',
    'admin.menus.destroy', 'admin.categories.destroy', 'admin.pdf-categories.destroy', 'admin.pdf-documents.destroy',
    'admin.messages.destroy', 'admin.users.destroy', 'admin.backups.destroy',
]);
