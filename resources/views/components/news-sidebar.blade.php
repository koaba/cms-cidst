<aside class="bg-cidst-surface border border-cidst-border rounded-xl p-4 sticky top-6 self-start">
    <p class="font-semibold text-sm text-cidst-text mb-3">Actualités récentes</p>
    @if ($articles->isEmpty())
        <p class="text-xs text-cidst-muted">Aucune actualité pour le moment.</p>
    @else
        <div class="flex flex-col gap-3">
            @foreach ($articles as $article)
                <a href="{{ route('blog.show', $article) }}" class="flex gap-2 items-center group">
                @if ($article->image)
                    @if ($article->coverMedia)
<x-media-img :media="$article->coverMedia" :alt="$article->title" sizes="44px" class="w-11 h-11 object-cover rounded flex-shrink-0" />
@else
<img src="{{ Storage::url($article->image) }}"
                    alt="{{ $article->title }}"
                    loading="lazy" decoding="async" class="w-11 h-11 object-cover rounded flex-shrink-0">
@endif
                @else
    <div class="w-11 h-11 bg-cidst-bg rounded flex-shrink-0"></div>
@endif
                    <div>
                        <p class="text-xs text-cidst-text line-clamp-2 group-hover:underline">{{ $article->title }}</p>
                        <p class="text-[10px] text-cidst-muted mt-0.5">{{ $article->published_at?->format('d/m') }}</p>
                    </div>
                </a>
            @endforeach
        </div>
    @endif

    @if ($facebookUrl)
        <div class="border-t border-cidst-border mt-3 pt-3">
            <a href="{{ $facebookUrl }}" target="_blank" rel="noopener noreferrer"
               class="group flex items-center gap-3 rounded-lg border border-cidst-border bg-cidst-bg p-3 transition hover:border-cidst-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cidst-primary">
                <x-footer-icon name="facebook" />
                <span class="min-w-0">
                    <span class="block text-xs font-semibold text-cidst-text underline-offset-4 group-hover:underline">Suivez-nous sur Facebook</span>
                    <span class="block text-[11px] text-cidst-muted">Ouvrir notre page officielle<span class="sr-only"> (nouvel onglet)</span></span>
                </span>
            </a>
        </div>
    @endif
</aside>