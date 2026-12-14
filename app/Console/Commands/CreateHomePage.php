<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\Page;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\HomePageDraftBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateHomePage extends Command
{
    protected $signature = 'home:create-page {--titre=Accueil : Titre de la page} {--force : Crée la page même si une page de ce titre existe déjà}';

    protected $description = 'Crée en brouillon la page Accueil (bannière, boutons, mission, sliders) à partir de l\'accueil actuel ; ne la choisit pas comme accueil';

    public function handle(HomePageDraftBuilder $builder): int
    {
        $title = trim((string) $this->option('titre')) ?: 'Accueil';

        if (! $this->option('force') && Page::where('slug', Str::slug($title))->exists()) {
            $this->error("Une page « {$title} » existe déjà. Relancez avec --force pour en créer une autre.");

            return self::FAILURE;
        }

        $author = User::whereHas('roles', fn ($query) => $query->where('name', UserRole::SuperAdmin->value))->orderBy('id')->first() ?? User::orderBy('id')->first();

        if ($author === null) {
            $this->error('Aucun utilisateur : créez d\'abord un compte administrateur.');

            return self::FAILURE;
        }

        $page = $builder->build(SiteSetting::current(), $author, $title);

        $this->info("Page « {$page->title} » créée en brouillon (id {$page->id}, adresse /pages/{$page->slug}).");

        foreach ($builder->notes() as $note) {
            $this->warn($note);
        }

        $this->line('Étapes suivantes : ouvrez-la dans le Builder (la bannière est à fond uni : pour une image, choisissez « Image de fond » dans « Fond de la bannière », puis une image), publiez-la, puis dans Administration > Accueil, cliquez sur « Utiliser la page Accueil » si aucun accueil n\'est choisi.');

        return self::SUCCESS;
    }
}
