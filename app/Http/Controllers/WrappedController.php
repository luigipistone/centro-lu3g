<?php

namespace App\Http\Controllers;

use App\Services\Wrapped2026;
use Illuminate\Http\Request;

final class WrappedController extends Controller
{
    public function show(Request $request)
    {
        abort_unless(Wrapped2026::available(), 404);
        $user = $request->user()->id;
        return response()->view('wrapped2026', ['stats' => Wrapped2026::summary($user)])
            ->header('Cache-Control', 'private, no-store')->header('X-Frame-Options', 'SAMEORIGIN')
            ->header('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; font-src 'self'; media-src 'self'; frame-ancestors 'self'; base-uri 'none'");
    }

    public function seen(Request $request)
    {
        abort_unless(Wrapped2026::available(), 404);
        return response()->json(['first' => Wrapped2026::markSeen($request->user()->id)]);
    }
}
