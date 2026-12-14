<?php

namespace App\Services;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\SafeUrl;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Cree, en brouillon, la page a blocs equivalente a l'accueil actuel (vue welcome) :
 * banniere a fond uni (hero_title, hero_subtitle, surtitre = hero_eyebrow), boutons (cta_*), colonnes « Notre mission »
 * (petit titre), bloc sliders (petit titre « Actualités en images »).
 * Ne choisit PAS la page comme accueil : le Super Admin la controle puis la choisit dans Administration > Accueil.
 */
class HomePageDraftBuilder
{
    /** Repris de la section « Notre mission » ecrite en dur dans welcome. */
    private const MISSION = [
        ['Fiable', 'Une information vérifiée, issue de sources scientifiques reconnues.'],
        ['Structurée', 'Une documentation organisée, facile à explorer et à retrouver.'],
        ['Accessible', 'Écrite pour être comprise, au-delà du seul cercle des spécialistes.'],
    ];

    /** Longueur maximale du surtitre de la banniere_hero (BanniereHeroRules). */
    private const SURTITRE_MAX = 100;

    /** Elements de l'accueil actuel qui n'ont pas de bloc equivalent ou qui ont ete ecartes. @var list<string> */
    private array $notes = [];

    /** @return list<string> */
    public function notes(): array
    {
        return $this->notes;
    }

    public function build(SiteSetting $settings, User $author, string $title = 'Accueil'): Page
    {
        $this->notes = [];

        $surtitre = trim((string) $settings->hero_eyebrow);

        if (mb_strlen($surtitre) > self::SURTITRE_MAX) {
            $this->notes[] = 'Le texte d\'accroche (hero_eyebrow) dépasse '.self::SURTITRE_MAX.' caractères : tronqué.';
            $surtitre = mb_substr($surtitre, 0, self::SURTITRE_MAX);
        }

        return DB::transaction(function () use ($settings, $author, $title, $surtitre) {
            $page = Page::create(['title' => $title, 'content' => '', 'user_id' => $author->id, 'is_published' => false]);

            $order = 0;

            $this->block($page, 'banniere_hero', [
                'titre' => mb_substr((string) ($settings->hero_title ?: $title), 0, 255),
                'sous_titre' => mb_substr((string) $settings->hero_subtitle, 0, 500),
                'bouton_texte' => '',
                'bouton_url' => '',
                'overlay_opacity' => 40,
                'alt' => '',
                'fond' => 'uni',
                'surtitre' => $surtitre,
            ], $order++);

            foreach ([['primaire', 'cta_primary'], ['secondaire', 'cta_secondary']] as [$style, $prefix]) {
                $label = trim((string) $settings->{$prefix.'_label'});
                $url = $this->url((string) $settings->{$prefix.'_target'});

                if ($label === '' || $url === null) {
                    continue;
                }

                $this->block($page, 'bouton', ['label' => mb_substr($label, 0, 100), 'url' => $url, 'style' => $style, 'new_tab' => false], $order++);
            }

            $mission = $this->block($page, 'colonnes', ['title' => '', 'etiquette' => 'Notre mission', 'column_count' => count(self::MISSION)], $order++);

            foreach (self::MISSION as $slot => [$heading, $text]) {
                $this->block($page, 'texte', ['title' => $heading, 'content' => $text], 0, $mission, $slot);
            }

            $this->block($page, 'sliders', ['etiquette' => 'Actualités en images', 'max_slides' => 5, 'autoplay' => true, 'autoplay_interval' => 5], $order);

            return $page;
        });
    }

    /** Chemin du site pour un nom de route, lien tel quel sinon ; null (et une note) si le lien est inutilisable. */
    private function url(string $target): ?string
    {
        $target = trim($target);

        if ($target === '') {
            return null;
        }

        if (Route::has($target)) {
            try {
                return route($target, [], false);
            } catch (UrlGenerationException) {
                $this->notes[] = "Bouton ignoré : la route « {$target} » exige des paramètres.";

                return null;
            }
        }

        if (! SafeUrl::isSafe($target) || mb_strlen($target) > 255) {
            $this->notes[] = "Bouton ignoré : le lien « {$target} » n'est pas utilisable.";

            return null;
        }

        return $target;
    }

    /** @param array<string, mixed> $data */
    private function block(Page $page, string $type, array $data, int $order, ?PageBlock $parent = null, ?int $slot = null): PageBlock
    {
        return PageBlock::create([
            'page_id' => $page->id,
            'parent_id' => $parent?->id,
            'slot_index' => $slot,
            'type' => $type,
            'data' => $data,
            'order' => $order,
        ]);
    }
}
