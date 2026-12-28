<?php

use Symfony\Component\Finder\Finder;

/**
 * Nombre exact de balises <img brutes autorisees par vue publique.
 * Toute autre image doit passer par <x-media-img>.
 * Le test echoue si un compte augmente (nouvel <img brut) ou diminue
 * (une exception a ete migree : mettre cette liste a jour).
 */
function expectedRawImgCounts(): array
{
    return [
        // Le composant lui-meme.
        'components/media-img.blade.php' => 1,
        // Logos du menu, hors table media, loading="eager" voulu.
        'components/main-menu.blade.php' => 2,
        // Logo du pied de page, hors table media, loading="lazy" ; une seule balise pour le logo des reglages et le logo par defaut.
        'components/footer.blade.php' => 1,
        // Petite image du bandeau, hors table media, taille fixe.
        'components/news-ticker.blade.php' => 1,
        // Logo du filigrane, decoratif (alt vide, aria-hidden).
        'components/watermark-overlay.blade.php' => 1,
        // Repli des sliders sans media (teste dans PublicSlidersMediaImgTest).
        'welcome.blade.php' => 1,
        'public/sliders/index.blade.php' => 1,
        'pages/blocks/_sliders.blade.php' => 1,
        // show : miniature PDF, miniature YouTube externe, lightbox rempli en JavaScript.
        'public/articles/show.blade.php' => 3,
        // Miniatures de PDF deja reduites, taille fixe.
        'pages/blocks/_pdf.blade.php' => 1,
        'public/pdf-documents/index.blade.php' => 1,
        'public/pdf-documents/show.blade.php' => 1,
    ];
}

function actualRawImgCounts(): array
{
    $base = str_replace('\\', '/', resource_path('views')).'/';
    $counts = [];

    foreach ((new Finder)->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
        $relative = str_replace($base, '', str_replace('\\', '/', $file->getPathname()));

        if (str_starts_with($relative, 'admin/') || str_contains($relative, '/admin/')) {
            continue;
        }

        $count = preg_match_all('/<img\b/', $file->getContents());

        if ($count > 0) {
            $counts[$relative] = $count;
        }
    }

    ksort($counts);

    return $counts;
}

it('limite les img bruts des vues publiques aux exceptions documentees', function () {
    $expected = expectedRawImgCounts();
    ksort($expected);

    expect(actualRawImgCounts())->toBe($expected);
});
