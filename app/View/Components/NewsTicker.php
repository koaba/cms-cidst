<?php

namespace App\View\Components;

use App\Models\Article;
use App\Models\NewsTicker as NewsTickerModel;
use App\Models\SiteSetting;
use App\Services\NewsTicker\TickerOptions;
use App\Support\PublicLayout;
use Illuminate\Support\Collection;
use Illuminate\View\Component;

class NewsTicker extends Component
{
    /** Vitesses : pixels par seconde en horizontal, secondes par actualite en vertical. */
    public const SPEEDS = [
        'slow' => ['label' => 'Lente', 'pixels' => 60, 'seconds' => 5],
        'normal' => ['label' => 'Normale', 'pixels' => 100, 'seconds' => 3],
        'fast' => ['label' => 'Rapide', 'pixels' => 150, 'seconds' => 2],
    ];

    public Collection $items;

    public string $direction;

    /** @var array<string, mixed> */
    public array $options;

    /** Duree d'un passage complet, en secondes. */
    public int $duration;

    private bool $enabled;

    public function __construct()
    {
        $layout = app(PublicLayout::class);

        $recentArticles = $layout->tickerArticles()
            ->map(fn (Article $article) => (object) [
                'content' => $article->title,
                'link_url' => route('blog.show', $article),
            ]);

        $manualTickers = $layout->tickers()
            ->map(fn (NewsTickerModel $ticker) => (object) [
                'content' => $ticker->content,
                'link_url' => $ticker->link_url,
            ]);

        // Articles recents d'abord, tickers manuels ensuite (choix demande)
        $this->items = $recentArticles->concat($manualTickers);
        $settings = SiteSetting::current();
        // ?? : un modele en cache anterieur a la migration n'a pas encore ces colonnes.
        $this->enabled = $settings->news_ticker_enabled ?? true;
        $this->direction = $settings->news_ticker_direction ?? 'horizontal';
        $this->options = TickerOptions::resolve($settings);
        $this->duration = $this->durationFor(self::SPEEDS[$settings->news_ticker_speed] ?? self::SPEEDS['normal']);
    }

    public function shouldRender(): bool
    {
        $hasButton = $this->options['button_show'] && $this->options['button_url'] && $this->options['button_text'];

        return $this->enabled && ($this->items->isNotEmpty() || $hasButton);
    }

    /**
     * Sans JavaScript, la largeur reelle est inconnue : elle est estimee (8 px par caractere,
     * 64 px entre deux actualites, ecran de 1000 px) pour garder une vitesse reguliere.
     *
     * @param  array{label: string, pixels: int, seconds: int}  $speed
     */
    private function durationFor(array $speed): int
    {
        if ($this->direction === 'vertical') {
            return ($this->items->count() + 1) * $speed['seconds'];
        }

        $width = 1000 + $this->items->sum(fn (object $item): int => mb_strlen($item->content) * 8 + 64);

        return (int) ceil($width / $speed['pixels']);
    }

    public function render()
    {
        return view('components.news-ticker');
    }
}
