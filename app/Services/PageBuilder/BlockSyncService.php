<?php

namespace App\Services\PageBuilder;

use App\Models\Page;
use App\Support\PublicPageCache;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Synchronise les blocs racine d'une page avec la liste envoyee par le
 * Page Builder : creation, modification, reordonnancement, suppression.
 *
 * Ce service orchestre : BlockPlanner valide tout et prepare le plan (rien n'est ecrit),
 * BlockApplier ecrit le plan, relit l'arbre et calcule l'empreinte. Il garde aussi
 * l'API publique du Builder : constantes et listes de types derivees du catalogue.
 *
 * Regle de securite : liste blanche. Un type absent du catalogue de champs
 * (accordeon et tout type futur) n'est jamais
 * modifie ni supprime ici : seul son ordre change. Rien n'est ecrit
 * tant que tous les blocs du payload ne sont pas valides.
 *
 * Un bloc conteneur porte aussi ses enfants : la cle `children` du payload est alors la
 * liste complete et ordonnee de ses blocs (absente = enfants intacts). Deux formes :
 *  - colonnes : des feuilles, chacune dans sa colonne (slot_index) ;
 *  - accordeon : des items (type accordeon_item, titre), chacun portant `children`, la liste
 *    de ses feuilles. La position d'un item donne son slot_index et son ordre.
 * Profondeur maximale : racine > item > feuille. Les feuilles sont limitees aux types de
 * config('page_blocks.nestable_in_columns') presents au catalogue : jamais un conteneur.
 */
class BlockSyncService
{
    /** Type interne des items d'un accordeon (absent du catalogue : jamais cree seul). */
    public const ITEM_TYPE = 'accordeon_item';

    /** Nombre maximal d'images d'une galerie (limite de la galerie du Builder). */
    public const MAX_GALLERY_ITEMS = 20;

    public function __construct(private BlockPlanner $planner, private BlockApplier $applier) {}

    /**
     * @param  list<array{id?: int|null, type: string, data?: array|null}>  $items  blocs dans l'ordre voulu
     * @param  (Closure(int): void)|null  $beforeDeleting  appelee dans la transaction avec le nombre de blocs a supprimer ; peut lever pour tout annuler
     * @return list<array<string, mixed>> blocs racine apres sauvegarde (id, type, order ; + children pour un conteneur)
     */
    public function sync(Page $page, array $items, ?string $expectedVersion = null, ?Closure $beforeDeleting = null): array
    {
        $blocks = DB::transaction(function () use ($page, $items, $expectedVersion, $beforeDeleting) {
            Page::query()->whereKey($page->getKey())->lockForUpdate()->first();

            if ($expectedVersion !== null && ! hash_equals($this->version($page), $expectedVersion)) {
                throw new StaleBuilderException;
            }

            $roots = $page->blocks()->whereNull('parent_id')->orderBy('order')->get()->keyBy('id');

            $this->planner->assertIdsAreRootBlocksOfPage($items, $roots);
            $plan = $this->planner->plan($items, $roots);

            $deletions = $this->planner->countDeletions($plan, $roots);

            if ($deletions > 0 && $beforeDeleting !== null) {
                $beforeDeleting($deletions);
            }

            $this->applier->apply($page, $plan, $roots);

            return $this->applier->savedTree($page);
        });

        // Apres le commit (les observers de PageBlock tournent avant) : evite qu'une requete
        // concurrente remette en cache l'ancien contenu entre l'invalidation et le commit.
        PublicPageCache::forgetAll();

        return $blocks;
    }

    /** Empreinte de l'etat des blocs racine editables (detecte une sauvegarde depuis un builder perime). */
    public function version(Page $page): string
    {
        return $this->applier->version($page);
    }

    /** Types editables : cles du catalogue (source unique). */
    public static function editableTypes(): array
    {
        return array_keys(BlockFieldCatalog::all());
    }

    /** Types a image unique : entrees du catalogue marquees media. */
    public static function mediaTypes(): array
    {
        return array_keys(array_filter(BlockFieldCatalog::all(), fn (array $definition) => $definition['media'] ?? false));
    }

    /** Types a liste d'images : entrees du catalogue marquees mediaMultiple. */
    public static function galleryTypes(): array
    {
        return array_keys(array_filter(BlockFieldCatalog::all(), fn (array $definition) => $definition['mediaMultiple'] ?? false));
    }

    /** Types conteneurs : entrees du catalogue marquees container (colonnes, accordeon). */
    public static function containerTypes(): array
    {
        return array_keys(array_filter(BlockFieldCatalog::all(), fn (array $definition) => isset($definition['container'])));
    }

    /** Types autorisables dans une colonne : liste de la config, limitee aux types editables. */
    public static function nestableTypes(): array
    {
        return array_values(array_intersect((array) config('page_blocks.nestable_in_columns'), self::editableTypes()));
    }

    public static function isContainer(string $type): bool
    {
        return in_array($type, self::containerTypes(), true);
    }

    /** Forme des enfants d'un conteneur : « columns » (blocs par colonne) ou « accordion » (items). */
    public static function containerKind(string $type): ?string
    {
        return BlockFieldCatalog::all()[$type]['container'] ?? null;
    }

    /** Nature du media d'un type a media unique : « image » (defaut) ou « video ». */
    public static function mediaKind(string $type): string
    {
        return BlockFieldCatalog::for($type)['mediaKind'] ?? 'image';
    }

    /** Le type figure-t-il au catalogue de champs (liste blanche du Page Builder) ? */
    public static function isEditable(string $type): bool
    {
        return in_array($type, self::editableTypes(), true);
    }
}
