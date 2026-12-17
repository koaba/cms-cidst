<?php

namespace App\Http\Middleware;

use App\Services\DeleteCodeVerifier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ConfirmDeleteCode
{
    public function __construct(private readonly DeleteCodeVerifier $verifier) {}

    /**
     * Le niveau vient de config/protection.php (d'apres le nom de la route) : suppression, toujours ou changement-code.
     * Les formes confirm.delete:always et confirm.delete:code-change restent acceptees et l'emportent sur la config.
     */
    public function handle(Request $request, Closure $next, ?string $frequency = null): Response
    {
        $level = match ($frequency) {
            'always' => 'toujours',
            'code-change' => 'changement-code',
            default => config('protection.routes')[(string) $request->route()?->getName()] ?? 'suppression',
        };
        $always = $level === 'toujours'
            || ($level === 'changement-code' && $request->filled('new_delete_code'));
        $error = $this->verifier->check($request, $always);

        if ($error !== null) {
            return back()
                ->withInput($request->except(['delete_code', 'new_delete_code', 'password', 'new_password']))
                ->withErrors(['delete_code' => $error]);
        }

        return $next($request);
    }
}
