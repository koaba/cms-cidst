<?php

namespace App\Http\Middleware;

use App\Services\DeleteCodeVerifier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ConfirmDeleteCode
{
    public function __construct(private readonly DeleteCodeVerifier $verifier) {}

    /** Le niveau (suppression, toujours, changement-code) vient de config/protection.php, d'apres le nom de la route. */
    public function handle(Request $request, Closure $next): Response
    {
        $level = $this->verifier->levelFor($request->route()?->getName());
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
