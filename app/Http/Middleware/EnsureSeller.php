<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Libera a rota apenas para lojistas que já cadastraram a loja. */
class EnsureSeller
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless(
            $user && $user->isSeller() && $user->store,
            403,
            'Área exclusiva para lojistas com loja cadastrada.'
        );

        return $next($request);
    }
}
