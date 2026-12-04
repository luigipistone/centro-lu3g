<?php

namespace App\Http\Controllers;

use App\Services\SmtpAnalysis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class SmtpAnalysisController extends Controller
{
    private function authorizeUser(Request $request): void
    {
        abort_unless(DB::table('user_roles')->where('user_id', $request->user()->id)->where('role', 'superadmin')->exists(), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeUser($request);
        return Inertia::render('Centro/SmtpAnalysis');
    }

    public function analyze(Request $request, SmtpAnalysis $analysis)
    {
        $this->authorizeUser($request);
        $request->merge(['domain' => is_string($request->input('domain')) ? strtolower(trim($request->input('domain'))) : $request->input('domain')]);
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'domain' => ['required', 'string', 'max:253', 'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/'],
            'selector' => ['nullable', 'string', 'max:63', 'regex:/^[a-zA-Z0-9](?:[a-zA-Z0-9_-]{0,61}[a-zA-Z0-9])?$/'],
            'localPart' => ['nullable', 'string', 'max:64', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9._+-]{0,63}$/D'],
        ]);
        if ($validator->fails()) return response()->json(['errors' => $validator->errors()], 422);
        $data = $validator->validated();
        return response()->json($analysis->analyze($data['domain'], $data['selector'] ?? null, $data['localPart'] ?? 'smtp'));
    }
}
