<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Sauvegardes demandees depuis l'administration
    |--------------------------------------------------------------------------
    | Dossier HORS de storage/app (sinon l'archive s'inclurait elle-meme) et hors de public.
    | Traitees par `backup:process` (planifiee chaque minute) : aucune sauvegarde ne tourne dans
    | une requete web. Distinct des sauvegardes root de scripts/install-serveur.sh (/var/backups/cidst).
    */

    'path' => env('BACKUP_PATH', storage_path('backups')),

    // Dossier archive (par defaut storage/app). BACKUP_STORAGE_PATH ne sert qu'aux ESSAIS (restauration sur un dossier jetable) :
    // l'archive contient le dossier sous son nom de base et s'extrait dans son parent, donc le dossier doit s'appeler "app"
    // a la sauvegarde comme a la restauration. Ne pas renseigner en production.
    'storage_path' => env('BACKUP_STORAGE_PATH', storage_path('app')),

    // Connexion a sauvegarder (null = connexion par defaut).
    'connection' => null,

    // Nombre de sauvegardes terminees conservees (les plus anciennes sont supprimees).
    'keep' => (int) env('BACKUP_KEEP', 7),

    // Duree maximale d'une sauvegarde, en secondes. Au-dela, elle est declaree en echec.
    'timeout' => (int) env('BACKUP_TIMEOUT', 3600),

    // Binaire mysqldump (base MySQL/MariaDB). Par defaut cherche dans le PATH ; sous Windows/Laragon, indiquer le chemin
    // complet (C:/laragon/bin/mysql/<version>/bin/mysqldump.exe), absent du PATH d'un PowerShell ordinaire.
    'mysqldump_binary' => env('BACKUP_MYSQLDUMP_BINARY', 'mysqldump'),

    // Client mysql (restauration de la base, commande backup:restore). Meme principe que mysqldump_binary.
    'mysql_binary' => env('BACKUP_MYSQL_BINARY', 'mysql'),

    /*
    |--------------------------------------------------------------------------
    | Copie miroir de storage/app
    |--------------------------------------------------------------------------
    | Copie incrementale (fichiers nouveaux ou modifies seulement) traitee par `backup:sync-files`.
    | Elle double l'espace occupe par storage/app. Le miroir ne supprime jamais rien : un fichier
    | supprime du site reste dans la copie. Dossier HORS de storage/app (sinon recursion).
    */

    'mirror' => [
        'path' => env('BACKUP_MIRROR_PATH', storage_path('backups/miroir')),

        // Espace a laisser libre sur le disque apres une copie, en octets (defaut 500 Mo).
        'reserve' => (int) env('BACKUP_MIRROR_RESERVE_MB', 500) * 1048576,
    ],

];
