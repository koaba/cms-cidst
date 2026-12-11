<?php

namespace App\Support;

use App\Http\Controllers\SitemapController;
use App\Models\Page;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Page a blocs servie sur "/" (site_settings.home_page_id).
 * Sans page choisie, ou si elle n'est pas publique, l'accueil par defaut (vue welcome) reste servi.
 */
final class HomePage
{
    public static function id(): ?int
    {
        $id = SiteSetting::current()->home_page_id;

        return $id === null ? null : (int) $id;
    }

    public static function is(Page $page): bool
    {
        $id = self::id();

        return $id !== null && $id === (int) $page->getKey();
    }

    public static function page(): ?Page
    {
        $id = self::id();
        $page = $id === null ? null : Page::find($id);

        return $page?->isPubliclyVisible() ? $page : null;
    }

    /** Choisit (ou retire, avec null) la page d'accueil et vide le cache du sitemap, qui ne la liste pas. */
    public static function choose(?int $pageId): void
    {
        SiteSetting::current()->update(['home_page_id' => $pageId]);
        Cache::forget(SitemapController::CACHE_KEY);
    }
}
