<?php

namespace App\Http\Middleware;

use App\Models\Property;
use Closure;
use Illuminate\Http\Request;

/**
 * Route middleware "property:{ability}". Every admin route carries {property};
 * the signed-in user must hold a role at that property that allows the ability.
 */
class PropertyAccess
{
    public function handle(Request $request, Closure $next, string $ability = 'view')
    {
        $user = $request->user();
        $property = $request->route('property');
        $id = $property instanceof Property ? $property->id : (int) $property;

        if (! $user || $user->is_active === false || ! $user->canAt($ability, $id)) {
            $message = 'You do not have access to this for this property.';

            return $request->expectsJson() || $request->is('api/*')
                ? response()->json(['message' => $message], 403)
                : abort(403, $message);
        }

        return $next($request);
    }
}
