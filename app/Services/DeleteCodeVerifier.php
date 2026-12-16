<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Verifie le code de suppression : a chaque fois pour les autres comptes, une fois par session
 * pour le Super Admin (qui reste libre tant qu'aucun code n'est defini, pour ne pas se bloquer).
 * Partage par le middleware confirm.delete et par le Page Builder.
 */
class DeleteCodeVerifier
{
    private const MAX_FAILURES = 5;

    private const DECAY_SECONDS = 900;

    /** Empreinte du code confirme : changer le code redemande la saisie. */
    private const SESSION_KEY = 'delete_code_confirmed';

    public function isRequiredFor(?User $user): bool
    {
        if (! $this->isSuperAdmin($user)) {
            return true;
        }

        $hash = SiteSetting::current()->delete_code_hash;

        return $hash !== null && session(self::SESSION_KEY) !== $hash;
    }

    /** Retourne null si la suppression est autorisee, sinon le message d'erreur a afficher. */
    public function check(Request $request): ?string
    {
        if (! $this->isRequiredFor($request->user())) {
            return null;
        }

        $key = 'confirm-delete:'.($request->user()?->getAuthIdentifier() ?? $request->ip());

        if (RateLimiter::tooManyAttempts($key, self::MAX_FAILURES)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            return "Trop de tentatives. Reessayez dans {$minutes} minute(s).";
        }

        $hash = SiteSetting::current()->delete_code_hash;
        $code = (string) $request->input('delete_code', '');

        if (! $hash || $code === '' || ! Hash::check($code, $hash)) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            return 'Code de suppression absent ou incorrect.';
        }

        RateLimiter::clear($key);

        if ($this->isSuperAdmin($request->user())) {
            session()->put(self::SESSION_KEY, $hash);
        }

        return null;
    }

    private function isSuperAdmin(?User $user): bool
    {
        return $user?->hasRole(UserRole::SuperAdmin) ?? false;
    }
}
