<?php

namespace App\Services\Backup;

use App\Enums\BackupScope;
use App\Enums\BackupStatus;
use App\Models\Backup;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Demande de restauration faite depuis l'administration, et son resultat.
 *
 * L'etat vit dans un petit fichier JSON dans le dossier des sauvegardes (BACKUP_PATH), JAMAIS dans la base : la
 * restauration remplace la base, une ligne de table serait perdue ou ramenee a un etat ancien. Le fichier survit donc a
 * l'import et reste lisible apres la remise en service.
 *
 * Ce fichier est AUSSI le verrou : une seule restauration en attente ou en cours, reservee de facon atomique (flock).
 * Le verrou withoutOverlapping du planificateur ne suffit pas, il vit dans le cache que la restauration vide.
 */
final class RestoreRequest
{
    public const PENDING = 'pending';

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const FAILED = 'failed';

    private const STATUSES = [self::PENDING, self::RUNNING, self::DONE, self::FAILED];

    /** Mot a taper dans l'administration pour confirmer. */
    public const CONFIRMATION = 'RESTAURER';

    public function file(): string
    {
        return Backup::root().'/restauration.json';
    }

    /**
     * Enregistre la demande (traitee ensuite par backup:restore-pending, jamais dans la requete web).
     *
     * @throws RuntimeException sauvegarde non restaurable ou restauration deja en attente
     */
    public function request(Backup $backup, string $requester): void
    {
        $this->assertRequestable($backup);

        $accepted = $this->update(function (array $data) use ($backup, $requester): ?array {
            if ($this->isActiveIn($data)) {
                return null;
            }

            return [
                'status' => self::PENDING,
                'directory' => $backup->directory,
                'requested_by' => $requester,
                'requested_at' => now()->toIso8601String(),
                'started_at' => null,
                'finished_at' => null,
                'safety' => null,
                'error' => null,
            ];
        });

        if (! $accepted) {
            throw new RuntimeException("Une restauration est d\u{e9}j\u{e0} en attente ou en cours.");
        }
    }

    /** Reserve la demande en attente (pending -> running). Faux si une autre execution l'a deja prise. */
    public function start(): bool
    {
        if ($this->read() === []) {
            return false;
        }

        return $this->update(fn (array $data): ?array => ($data['status'] ?? null) === self::PENDING
            ? [...$data, 'status' => self::RUNNING, 'started_at' => now()->toIso8601String()]
            : null);
    }

    public function finish(string $safetyDirectory): void
    {
        $this->update(fn (array $data): array => [
            ...$data,
            'status' => self::DONE,
            'safety' => $safetyDirectory,
            'finished_at' => now()->toIso8601String(),
            'error' => null,
        ]);
    }

    public function fail(string $message): void
    {
        $this->update(fn (array $data): array => [
            ...$data,
            'status' => self::FAILED,
            'finished_at' => now()->toIso8601String(),
            'error' => $message,
        ]);
    }

    /** Cloture en echec une restauration restee "en cours" trop longtemps (processus mort, serveur redemarre). */
    public function expireStale(): void
    {
        if (! $this->isStaleIn($this->read())) {
            return;
        }

        $this->update(fn (array $data): ?array => $this->isStaleIn($data)
            ? [
                ...$data,
                'status' => self::FAILED,
                'finished_at' => now()->toIso8601String(),
                'error' => "Interrompue : d\u{e9}lai d\u{e9}pass\u{e9} ou serveur red\u{e9}marr\u{e9}.",
            ]
            : null);
    }

    /** Vrai tant qu'une restauration est en attente ou en cours : les sauvegardes sont alors suspendues. */
    public function isActive(): bool
    {
        return $this->isActiveIn($this->read());
    }

    /** @return array{status: ?string, directory: ?string, requested_by: ?string, requested_at: ?CarbonImmutable, started_at: ?CarbonImmutable, finished_at: ?CarbonImmutable, safety: ?string, error: ?string} */
    public function state(): array
    {
        $data = $this->read();
        $status = $data['status'] ?? null;

        return [
            'status' => in_array($status, self::STATUSES, true) ? (string) $status : null,
            'directory' => $this->text($data['directory'] ?? null),
            'requested_by' => $this->text($data['requested_by'] ?? null),
            'requested_at' => $this->date($data['requested_at'] ?? null),
            'started_at' => $this->date($data['started_at'] ?? null),
            'finished_at' => $this->date($data['finished_at'] ?? null),
            'safety' => $this->text($data['safety'] ?? null),
            'error' => $this->text($data['error'] ?? null),
        ];
    }

    private function assertRequestable(Backup $backup): void
    {
        if ($backup->status !== BackupStatus::Done) {
            throw new RuntimeException("Seule une sauvegarde termin\u{e9}e peut \u{ea}tre restaur\u{e9}e.");
        }

        // Base et fichiers d'un meme instant : une sauvegarde partielle les desalignerait (voir docs/sauvegardes.md).
        if ($backup->scope !== BackupScope::All) {
            throw new RuntimeException("Seule une sauvegarde compl\u{e8}te (base et fichiers) peut \u{ea}tre restaur\u{e9}e depuis l'administration. Pour une sauvegarde partielle, utilisez la commande backup:restore.");
        }

        if ($backup->directory === null || ! preg_match(Backup::DIRECTORY_PATTERN, $backup->directory) || ! is_dir(Backup::root().'/'.$backup->directory)) {
            throw new RuntimeException('Le dossier de cette sauvegarde est introuvable sur le serveur.');
        }
    }

    /** @param  array<string, mixed>  $data */
    private function isActiveIn(array $data): bool
    {
        $status = $data['status'] ?? null;

        return $status === self::PENDING || ($status === self::RUNNING && ! $this->isStaleIn($data));
    }

    /** @param  array<string, mixed>  $data */
    private function isStaleIn(array $data): bool
    {
        if (($data['status'] ?? null) !== self::RUNNING) {
            return false;
        }

        $started = $this->date($data['started_at'] ?? null);

        // Une sauvegarde de securite (jusqu'a BACKUP_TIMEOUT) puis l'import et l'extraction : marge large.
        return $started === null || now()->greaterThan($started->addSeconds(2 * (int) config('backup.timeout') + 600));
    }

    /**
     * Lecture, modification et ecriture sous un meme verrou exclusif. $change recoit l'etat actuel et retourne le
     * nouvel etat, ou null pour ne rien changer (retour : faux).
     *
     * @param  Closure(array<string, mixed>): ?array<string, mixed>  $change
     */
    private function update(Closure $change): bool
    {
        File::ensureDirectoryExists(Backup::root(), 0700);

        $handle = fopen($this->file(), 'c+');

        if ($handle === false) {
            throw new RuntimeException("Fichier d'\u{e9}tat de restauration inaccessible : ".$this->file());
        }

        try {
            flock($handle, LOCK_EX);

            $current = json_decode((string) stream_get_contents($handle), true);
            $next = $change(is_array($current) ? $current : []);

            if ($next === null) {
                return false;
            }

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($next, JSON_THROW_ON_ERROR));
            fflush($handle);

            return true;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** @return array<string, mixed> */
    private function read(): array
    {
        if (! is_file($this->file())) {
            return [];
        }

        $handle = @fopen($this->file(), 'r');

        if ($handle === false) {
            return [];
        }

        try {
            flock($handle, LOCK_SH);
            $data = json_decode((string) stream_get_contents($handle), true);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        return is_array($data) ? $data : [];
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->setTimezone((string) config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}
