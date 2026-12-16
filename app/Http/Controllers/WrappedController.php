<?php

namespace App\Http\Controllers;

use App\Services\Wrapped2026;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class WrappedController extends Controller
{
    private function owner(Request $request): string
    {
        $user = $request->user()->id;
        abort_unless(Wrapped2026::allowed(DB::table('user_roles')->where('user_id', $user)->value('role')), 403);
        return $user;
    }

    public function show(Request $request)
    {
        $user = $this->owner($request);
        return response()->view('wrapped2026', ['stats' => Wrapped2026::summary($user)])
            ->header('Cache-Control', 'private, no-store')->header('X-Frame-Options', 'SAMEORIGIN')
            ->header('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; font-src 'self'; media-src 'self'; frame-ancestors 'self'; base-uri 'none'");
    }

    public function seen(Request $request)
    {
        return response()->json(['first' => Wrapped2026::markSeen($this->owner($request))]);
    }
}
