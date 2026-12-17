# Sauvegardes, copie miroir et restauration

Page : Administration > Sauvegardes (Super Admin seulement). Rien ne tourne dans une requete web :
l'administration ecrit une demande, le planificateur Laravel la traite (cron `schedule:run` chaque minute
en production ; sous Laragon : `php artisan schedule:work`).

## Les trois protections

| Protection | Contenu | Frequence | Ou |
|---|---|---|---|
| Sauvegarde (`backup:process`, `backup:auto`) | base (`base.sql.gz`) et/ou fichiers (`storage-app.tgz`) | a la demande, ou automatique (reglable) | `storage/backups/AAAAMMJJ-HHMMSS` |
| Copie miroir (`backup:sync-files`) | copie incrementale de `storage/app` | toutes les 5 minutes si l'option est activee | `storage/backups/miroir/app` |
| Sauvegarde root de l'installation | base + `storage/app`, avant chaque mise a jour | a chaque `install-serveur.sh` | `/var/backups/cidst` |

Le miroir et les archives sont sur le MEME serveur : une panne du serveur les emporte. Le bouton
« Tout telecharger » (page Sauvegardes) donne la derniere sauvegarde complete : conservez-la ailleurs.

## Copie miroir

- Activation : case « Copie miroir des fichiers » de la page Sauvegardes, puis Enregistrer.
- Elle DOUBLE l'espace utilise par `storage/app`. La premiere copie peut etre longue (tache de fond, sans
  limite de temps). Verifier l'espace libre du serveur avant de l'activer.
- Elle ne copie que les fichiers nouveaux ou modifies, et ne supprime JAMAIS rien : un fichier supprime du
  site reste dans le miroir.
- Garde d'espace : la copie est refusee si l'espace libre restant serait inferieur a `BACKUP_MIRROR_RESERVE_MB`
  (500 par defaut). L'erreur s'affiche sur la page.
- Dossier : `BACKUP_MIRROR_PATH` (defaut `storage/backups/miroir`). Il doit etre HORS de `storage/app`.
- Copie immediate : bouton « Copier maintenant » (demarre dans les 5 minutes), ou
  `php artisan backup:sync-files` apres avoir active l'option.

## Restauration des fichiers depuis le miroir

Bouton « Restaurer » (code de suppression demande a chaque fois ; « Copier maintenant » reste sans code ;
demarre dans les 5 minutes) ou, en ligne de commande :

    sudo -u www-data php artisan backup:restore-files

La restauration ne remplace JAMAIS un fichier deja present : elle ne recree que ce qui manque. Consequence :
un fichier supprime volontairement reapparait comme fichier orphelin, invisible sur le site (aucune ligne de
base ne le reference). Elle ne restaure pas la base de donnees.

## Restauration depuis l'administration (bouton Super Admin)

Administration > Sauvegardes > historique : « Restaurer cette sauvegarde », proposee seulement pour une sauvegarde
TERMINEE et de type « Tout » (une sauvegarde partielle desalignerait base et fichiers : utiliser alors la commande).
Confirmation par saisie du mot RESTAURER. Rien n'est restaure dans la requete web : l'administration n'ecrit qu'une
DEMANDE, `backup:restore-pending` (planificateur, chaque minute) l'execute avec le meme code que `backup:restore`.

- L'etat (demande, en cours, termine, echec, dossier de la sauvegarde de securite) est un fichier JSON,
  `<BACKUP_PATH>/restauration.json`, HORS de la base : la restauration remplace la base, une ligne de table serait
  perdue. Le resultat s'affiche donc sur la page des sauvegardes apres la remise en service.
- Ce fichier est aussi le VERROU : une seule restauration a la fois (reservation atomique), et tant qu'elle est en
  attente ou en cours, `backup:process`, `backup:auto` et « Sauvegarder maintenant » sont suspendus. A l'inverse, la
  demande est refusee si une sauvegarde est en attente ou en cours.
- Pendant l'operation le site est en maintenance (la page admin est indisponible) ; la restauration remplace aussi la
  table des sessions et des utilisateurs : se reconnecter peut etre necessaire.
- Une restauration restee « en cours » plus de 2 x BACKUP_TIMEOUT + 10 min est cloturee en echec. Si le processus est
  mort en pleine operation, le site peut rester en maintenance : `php artisan up`.
- Le controle `app:check-environment` verifie aussi le client mysql (`backup_mysql`, reglage BACKUP_MYSQL_BINARY).

## Restauration assistee de la base et des fichiers (ligne de commande)

    sudo -u www-data php artisan backup:restore <id ou AAAAMMJJ-HHMMSS>

Ordre : verification complete de la sauvegarde (dump lisible ET termine par « Dump completed », archive lisible)
AVANT toute modification ; mise en maintenance ; sauvegarde de securite de l'etat actuel (type « Tout », conservee
dans la liste, jamais purgee par cette operation) ; import de la base puis extraction des fichiers de la MEME
sauvegarde ; vidage du cache ; remise en service, y compris en cas d'echec. Si la verification ou la sauvegarde de
securite echoue, rien n'est modifie. Reglage du client mysql : BACKUP_MYSQL_BINARY (comme BACKUP_MYSQLDUMP_BINARY ;
chemin complet sous Laragon). Refusee tant qu'une sauvegarde est demandee ou en cours.

Apres l'import, la table des sauvegardes est celle du moment du dump : la sauvegarde restauree y figure « en cours »
(le dump est pris pendant son execution). Elle est remise a son etat reel (terminee, dossier, tailles) et toute ligne
« demandee » ou « en cours » ramenee par le dump est cloturee en echec ; sinon la sauvegarde restauree bloquerait toute
nouvelle sauvegarde. Les sauvegardes faites APRES celle qu'on restaure ne figurent pas dans la table ramenee : leurs dossiers (motif
AAAAMMJJ-HHMMSS, avec base.sql.gz et/ou storage-app.tgz) sont reinscrits, le scope se deduisant des fichiers presents et
les tailles et dates se lisant sur le disque (essai reel du 08/12/2026 : sans cela la sauvegarde de securite de la
premiere restauration disparaissait de la liste a la restauration suivante).

Essai sur un dossier jetable : `BACKUP_STORAGE_PATH` remplace le dossier archive (defaut `storage/app`). L'archive
contient ce dossier sous son nom de base et s'extrait dans son PARENT : le dossier d'essai doit donc s'appeler `app`, a la
sauvegarde comme a la restauration (`.../essai/app`). Valeur reservee aux essais (ne jamais la renseigner en production),
a combiner avec une base de copie (`DB_DATABASE`) et un `BACKUP_PATH` separe pour ne toucher ni aux vraies sauvegardes ni
a `storage/app`.

Limites : les tables creees depuis la sauvegarde restent (le dump ne supprime que celles qu'il recree) ; les fichiers
crees depuis restent aussi (orphelins invisibles). Une sauvegarde « Base » ou « Fichiers » seule ne ramene qu'une
moitie : preferer « Tout ». Bouton Super Admin : prevu ensuite (demande ecrite, executee par le planificateur).
Import verifie le 07/12/2026 sur un vrai MySQL 8.4 (Laragon, base de copie, scope « Base » ; 200 s dont la sauvegarde de
securite de 320 Mo). L'extraction des fichiers n'a pas encore ete essayee pour de vrai.

## Restauration depuis un fichier telecharge (SSH)

Le navigateur ne peut pas envoyer une archive de plusieurs centaines de Mo (envoi limite a 40 Mo). Depuis
le poste, envoyer les fichiers sur le serveur (scp), puis dans la session ssh :

    cd /var/www/cidst
    sudo -u www-data php artisan down
    gunzip -c base.sql.gz | mysql cidst
    tar -xzf storage-app.tgz -C /var/www/cidst/storage
    chown -R www-data:www-data /var/www/cidst/storage/app
    sudo -u www-data php artisan cache:clear
    sudo -u www-data php artisan up

`base.sql.gz` remplace toute la base : faire d'abord une sauvegarde de l'etat actuel. L'archive contient
le dossier `app/` ; elle s'extrait donc dans `storage/`. Procedure non verifiee sur un vrai serveur.

## mysqldump introuvable (Windows / Laragon)

Symptome : la sauvegarde de la base echoue avec « mysqldump n'est pas reconnu en tant que commande ». Le binaire est
cherche dans le PATH ; sous Laragon il se trouve dans `C:\laragon\bin\mysql\<version>\bin` et n'est dans le PATH
que pour le terminal Laragon. Solution durable : renseigner le chemin complet dans le `.env` :

    BACKUP_MYSQLDUMP_BINARY="C:/laragon/bin/mysql/<version>/bin/mysqldump.exe"

Puis `php artisan config:clear` et `php artisan app:check-environment` (le controle `backup_mysqldump` doit etre OK).
Sur Ubuntu, `mysqldump` vient avec le client MySQL : aucun reglage necessaire.

## Limites connues

- Rien de ceci n'a ete execute sur un vrai MySQL ni un vrai serveur (tests : SQLite et dossiers temporaires).
- Pas de chiffrement des archives, pas de copie hors serveur (suites logiques : SFTP / S3 / Google Drive, age ou gpg).
- Les dumps contiennent les mots de passe hashes : acces Super Admin seulement.
- Le bouton « Restaurer » de la section miroir ne ramene que les fichiers manquants, jamais la base. La base se
  restaure par le bouton de l'historique (sauvegardes completes) ou par `php artisan backup:restore`.
- Le bouton de l'historique n'a jamais ete essaye en reel (tests : SQLite, mocks et faux binaires).
- Verifie en reel le 07/12/2026 (Windows, Laragon, MySQL 8.4) : sauvegarde complete reussie (base.sql.gz avec
  38 tables et fin de dump presente, storage-app.tgz de 1148 entrees). La RESTAURATION n'a pas ete essayee.
