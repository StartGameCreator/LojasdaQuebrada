<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Libera a rota apenas para o usuário Master (desenvolvedor). */
class EnsureMaster
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isMaster(), 403, 'Área exclusiva do usuário Master.');

        return $next($request);
    }
}
