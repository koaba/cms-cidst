<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.seo-meta', ['model' => $seo ?? null, 'seoPage' => $seoPage ?? null, 'seoReplace' => $seoReplace ?? []])
    @include('partials.favicon')
    @vite('resources/css/public.css')
    <x-theme-style :festive="true" />
</head>
<body class="min-h-screen flex flex-col">
    <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-[100] focus:rounded focus:bg-cidst-primary focus:px-4 focus:py-2 focus:text-cidst-primary-content">Aller au contenu</a>
    <x-news-ticker />
    <x-festival-decor />
    <x-main-menu />
    <main id="contenu" tabindex="-1" class="w-full flex-1 max-w-6xl mx-auto px-4 sm:px-6 py-10 focus:outline-none">
        @if($sidebar ?? true)
            <div class="flex flex-col lg:flex-row gap-8">
                <div class="flex-1 min-w-0">
                    {{ $slot }}
                </div>
                <div class="w-full lg:w-72 flex-shrink-0">
                    <x-news-sidebar />
                </div>
            </div>
        @else
            {{ $slot }}
        @endif
    </main>
    <x-footer />
</body>
</html>