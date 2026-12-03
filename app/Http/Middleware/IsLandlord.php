<?php

namespace App\Http\Middleware;

use App\Services\WorkspaceAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IsLandlord
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()->role !== 'landlord' && ! app(WorkspaceAccess::class)->activeAdmin($request)) {
            abort(403, 'Unauthorized. Landlords only.');
        }

        return $next($request);
    }
}
