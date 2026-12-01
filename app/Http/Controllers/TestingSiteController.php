<?php

namespace App\Http\Controllers;

use App\Services\TestingSiteAccess;
use App\Services\TestingSiteInventory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class TestingSiteController extends Controller
{
    public function index(Request $request, TestingSiteAccess $access, TestingSiteInventory $inventory)
    {
        abort_unless($access->allowed($request->user()), 403);
        $rows = [];
        $error = null;
        try {
            $rows = $inventory->scan();
        } catch (\Throwable) {
            $error = 'Impossibile leggere la cartella testing sul server.';
        }
        return Inertia::render('Centro/TestingSites', ['sites' => $rows, 'error' => $error]);
    }

    public function settings(Request $request)
    {
        abort_unless(DB::table('user_roles')->where('user_id', $request->user()->id)->value('role') === 'superadmin', 403);
        $data = $request->validate(['managers_enabled' => ['required', 'boolean']]);
        DB::table('testing_site_settings')->updateOrInsert(['id' => 1], ['managers_enabled' => $data['managers_enabled'], 'updated_at' => now()]);
        return back()->with('status', 'Accesso ai siti di test aggiornato.');
    }
}
