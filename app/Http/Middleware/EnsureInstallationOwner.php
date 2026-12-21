<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class EnsureInstallationOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Recheck against the database rather than trusting cached session
        // identity or model attributes. Other slots have no application access.
        if ($user !== null && ! User::query()->whereKey($user->getAuthIdentifier())
            ->where('owner_slot', User::OWNER_SLOT)->exists()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            Inertia::clearHistory();

            return redirect()->route('login');
        }

        return $next($request);
    }
}
