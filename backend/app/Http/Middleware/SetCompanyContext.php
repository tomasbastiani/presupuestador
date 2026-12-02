<?php

namespace App\Http\Middleware;

use App\Support\CompanyContext;
use Closure;
use Illuminate\Http\Request;

class SetCompanyContext
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user || ! $user->is_active) {
            return response()->json(['message' => 'Usuario inactivo o no autenticado.'], 401);
        }

        CompanyContext::set((int) $user->company_id);

        return $next($request);
    }

    public function terminate(): void
    {
        CompanyContext::clear();
    }
}
