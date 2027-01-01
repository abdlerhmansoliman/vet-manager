<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\LandlordUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureLandlordSuperAdmin
{
    /**
     * Restrict central administrator management routes to active Super Administrators.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('landlord');

        if (! $user instanceof LandlordUser || ! $user->role->isSuperAdmin()) {
            abort(403, __('Only Super Administrators can manage central admin accounts.'));
        }

        return $next($request);
    }
}
