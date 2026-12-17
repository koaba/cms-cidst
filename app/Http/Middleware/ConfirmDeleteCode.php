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
     * confirm.delete:always : code ressaisi a chaque fois.
     * confirm.delete:code-change : a chaque fois seulement si un nouveau code est saisi.
     */
    public function handle(Request $request, Closure $next, ?string $frequency = null): Response
    {
        $always = $frequency === 'always'
            || ($frequency === 'code-change' && $request->filled('new_delete_code'));
        $error = $this->verifier->check($request, $always);

        if ($error !== null) {
            return back()
                ->withInput($request->except(['delete_code', 'new_delete_code', 'password', 'new_password']))
                ->withErrors(['delete_code' => $error]);
        }

        return $next($request);
    }
}
