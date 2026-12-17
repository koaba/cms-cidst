<?php

namespace App\Http\Middleware;

use App\Services\DeleteCodeVerifier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ConfirmDeleteCode
{
    public function __construct(private readonly DeleteCodeVerifier $verifier) {}

    /** Parametre « always » (confirm.delete:always) : code ressaisi a chaque fois. */
    public function handle(Request $request, Closure $next, ?string $frequency = null): Response
    {
        $error = $this->verifier->check($request, $frequency === 'always');

        if ($error !== null) {
            return back()
                ->withInput($request->except(['delete_code', 'password', 'new_password']))
                ->withErrors(['delete_code' => $error]);
        }

        return $next($request);
    }
}
