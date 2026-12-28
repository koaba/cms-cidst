<?php

/*
 * Politique de protection par code (source unique). Le middleware confirm.delete lit ce fichier d'apres le nom de la route.
 * tests/Feature/ProtectionPolicyTest.php echoue si une route admin qui modifie des donnees n'est ni protegee ni libre ici.
 *
 * Niveaux de 'routes' :
 *   suppression     Publication : code a chaque fois. Super Admin : une fois par session.
 *   toujours        Code a chaque fois, pour tous.
 *   changement-code A chaque fois seulement si un nouveau code est saisi, sinon comme "suppression".
 * Rien pour le Super Admin tant qu'aucun code n'est defini (delete_code_hash nul).
 */

$editorial = 'Contenu editorial : le code vise les suppressions, pas la creation ni la modification (decision B5.1).';

return [
    'routes' => [
        'admin.articles.destroy' => 'suppression',
        'admin.media.destroy' => 'suppression',
        'admin.media.prune' => 'suppression',
        'admin.articles.bulk-destroy' => 'suppression',
        'admin.pages.destroy' => 'suppression',
        'admin.sliders.destroy' => 'suppression',
        'admin.news-tickers.destroy' => 'suppression',
        'admin.menus.destroy' => 'suppression',
        'admin.categories.destroy' => 'suppression',
        'admin.pdf-categories.destroy' => 'suppression',
        'admin.pdf-documents.destroy' => 'suppression',
        'admin.messages.destroy' => 'suppression',
        'admin.users.destroy' => 'suppression',
        'admin.backups.destroy' => 'suppression',
        'admin.backups.settings' => 'suppression',
        'admin.settings.colors.reset' => 'suppression',
        'admin.settings.update' => 'changement-code',
        'admin.users.store' => 'toujours',
        'admin.users.update' => 'toujours',
        'admin.users.reset-password' => 'toujours',
        'admin.backups.restore' => 'toujours',
        'admin.backups.download' => 'toujours',
        'admin.backups.mirror.restore' => 'toujours',
    ],

    // Routes volontairement sans code, avec la raison.
    'libres' => [
        'admin.articles.store' => $editorial,
        'admin.articles.update' => $editorial,
        'admin.pages.store' => $editorial,
        'admin.pages.update' => $editorial,
        'admin.pages.builder.save' => $editorial.' La suppression de blocs a son propre champ code.',
        'admin.pages.builder.pdf.store' => $editorial,
        'admin.sliders.store' => $editorial,
        'admin.sliders.update' => $editorial,
        'admin.news-tickers.store' => $editorial,
        'admin.news-tickers.update' => $editorial,
        'admin.news-tickers.settings' => 'Apparence du bandeau : reglage reversible.',
        'admin.media.store' => $editorial,
        'admin.media.reorder' => $editorial,
        'admin.menus.store' => $editorial,
        'admin.menus.update' => $editorial,
        'admin.categories.store' => $editorial,
        'admin.categories.update' => $editorial,
        'admin.pdf-categories.store' => $editorial,
        'admin.pdf-categories.update' => $editorial,
        'admin.pdf-documents.store' => $editorial,
        'admin.pdf-documents.update' => $editorial,
        'admin.pdf-documents.settings' => 'Page Documents PDF : reglage reversible.',
        'admin.home.store' => 'Accueil : reglage reversible.',
        'admin.festivals.update' => 'Fetes : reglage reversible.',
        'admin.backups.store' => 'Sauvegarde manuelle : ne supprime ni ne remplace rien.',
        'admin.backups.mirror.copy' => 'Copie miroir : ne supprime rien et ne touche pas aux fichiers du site.',
    ],

    // Routes dont la verification est faite dans le controleur (pas de middleware) ; niveau null = pas de code.
    'manuelles' => [
        'profile.update' => [
            'niveau' => 'toujours',
            'raison' => 'Code verifie dans ProfileController quand un Super Admin change son e-mail.',
        ],
        'profile.destroy' => [
            'niveau' => null,
            'raison' => 'Mot de passe du compte (current_password), pas le code de suppression.',
        ],
    ],
];
