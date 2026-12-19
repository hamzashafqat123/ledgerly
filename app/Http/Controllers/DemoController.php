<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * The demo dashboard. When LEDGERLY_DEMO=true the visitor is signed in (session) as the
 * seeded read-only viewer, so the page can call the real API with no token handling,
 * and cannot change anything.
 */
final class DemoController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = Auth::guard('web')->user();

        if ($user === null && config('ledgerly.demo')) {
            $user = User::query()
                ->where('email', config('ledgerly.demo_user'))
                ->where('role', Role::Viewer->value)
                ->first();
            if ($user !== null) {
                Auth::guard('web')->login($user);
                $request->session()->regenerate();
            }
        }

        return view('demo', ['user' => $user?->loadMissing('organisation')]);
    }
}
