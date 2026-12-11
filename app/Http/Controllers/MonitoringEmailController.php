<?php

namespace App\Http\Controllers;

use App\Models\ApiConnection;
use App\Services\MonitoringAccess;
use App\Services\MonitoringEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MonitoringEmailController extends Controller
{
    private function connection(Request $request, string $id): ApiConnection
    {
        abort_unless(DB::table('user_roles')->where('user_id', $request->user()->id)->where('role', 'superadmin')->exists(), 403);
        $c = ApiConnection::findOrFail($id);
        abort_unless($c->kind === 'general' && in_array('monitoring:read', $c->scopes, true) && !array_diff($c->scopes, MonitoringAccess::SCOPES), 404);
        return $c;
    }

    public function show(Request $request, string $id)
    {
        $c = $this->connection($request, $id);
        return response()->json(['enabled' => (bool) DB::table('monitoring_email_settings')->where('connection_id', $c->id)->value('enabled'), 'transport_enabled' => (bool) config('monitoring.email.enabled'), 'recipient' => MonitoringAccess::EMAIL])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, string $id)
    {
        $c = $this->connection($request, $id);
        $data = $request->validate(['enabled' => 'required|boolean']);
        DB::table('monitoring_email_settings')->updateOrInsert(['connection_id' => $c->id], ['enabled' => $data['enabled'], 'updated_at' => now()]);
        return $this->show($request, $id);
    }

    public function preview(Request $request, string $id, MonitoringEmail $email)
    {
        $c = $this->connection($request, $id);
        $request->validate(['kind' => 'required|in:snapshot,events,health']);
        return response()->json($email->preview($c, $request->query('kind'))['data'])->header('Cache-Control', 'no-store');
    }
}
