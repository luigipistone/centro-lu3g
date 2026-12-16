<?php

namespace App\Http\Controllers;

use App\Services\AiTrainingAccess as Access;
use App\Services\GoogleDriveStorage;
use App\Services\RolePermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

final class AiTrainingController extends Controller
{
    private function candidates()
    {
        return DB::table('users as u')->leftJoin('user_roles as r', 'r.user_id', '=', 'u.id')
            ->where('u.account_status', 'active')->whereNotIn('u.id', Access::MANAGERS);
    }

    public function index(Request $request, GoogleDriveStorage $drive, RolePermissionService $permissions)
    {
        abort_unless(Access::allowed($request->user()), 403);
        $people = null;
        if (Access::manages($request->user())) {
            $roles = collect(RolePermissionService::ROLES)->filter(fn ($role) => $permissions->allows($role, 'tools.view'));
            $people = $this->candidates()->leftJoin('ai_training_access as a', 'a.user_id', '=', 'u.id')
                ->orderBy('u.name')->get(['u.id', 'u.name', 'u.email', 'r.role', 'a.user_id'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'enabled' => $u->user_id !== null,
                    'eligible' => $roles->contains($u->role ?: 'guest')]);
        }

        return Inertia::render('Centro/AiTraining', [
            'people' => $people, 'configured' => $drive->configured(),
            'files' => DB::table('ai_training_files')->where('drive_id', $drive->root())
                ->orderByDesc('created_at')->orderByDesc('id')->simplePaginate(25, ['id', 'name', 'size', 'created_at']),
        ]);
    }

    public function access(Request $request, string $id, RolePermissionService $permissions)
    {
        abort_unless(Access::manages($request->user()), 403);
        $request->validate(['enabled' => ['required', 'boolean']]);
        abort_if(in_array($id, Access::MANAGERS, true), 403);
        if ($request->boolean('enabled')) {
            $person = $this->candidates()->where('u.id', $id)->first(['r.role']);
            abort_unless($person && $permissions->allows($person->role ?: 'guest', 'tools.view'), 403);
            DB::table('ai_training_access')->insertOrIgnore(['user_id' => $id, 'granted_by' => $request->user()->id, 'created_at' => now()]);
        } else {
            DB::table('ai_training_access')->where('user_id', $id)->delete();
        }

        return response()->noContent();
    }

    public function store(Request $request, GoogleDriveStorage $drive)
    {
        abort_unless(Access::allowed($request->user()), 403);
        $file = $request->validate(['file' => ['required', 'file', 'max:20480',
            'extensions:pdf,doc,docx,ppt,pptx,xls,xlsx,csv,txt,md,odt,odp,ods,rtf,png,jpg,jpeg,webp',
            'mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,csv,txt,md,odt,odp,ods,rtf,png,jpg,jpeg,webp']])['file'];
        $name = $file->getClientOriginalName();
        if (mb_strlen($name) > 255) {
            throw ValidationException::withMessages(['file' => 'Nome file troppo lungo.']);
        }
        abort_unless($drive->configured(), 503);
        try {
            $folder = $drive->trainingFolder();
            $result = $drive->upload($file, $folder);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            abort(502, 'Caricamento non confermato. Verifica Drive prima di riprovare.');
        }

        DB::table('ai_training_files')->insert(['id' => Str::uuid(), 'uploaded_by' => $request->user()->id,
            'drive_id' => $drive->root(), 'folder_id' => $folder, 'file_id' => $result['id'], 'name' => $name,
            'size' => $file->getSize(), 'created_at' => now()]);

        return response()->noContent();
    }

    public function download(Request $request, string $id, GoogleDriveStorage $drive)
    {
        abort_unless(Access::allowed($request->user()), 403);
        $file = DB::table('ai_training_files')->where('id', $id)->where('drive_id', $drive->root())->first();
        abort_unless($file, 404);
        try {
            $stream = $drive->download($file->file_id, $file->folder_id);
        } catch (Throwable) {
            abort(502, 'File non disponibile su Drive.');
        }

        return response()->streamDownload(function () use ($stream) {
            try {
                while (! $stream->eof()) {
                    echo $stream->read(65536);
                }
            } finally {
                $stream->close();
            }
        }, str_replace(["\r", "\n", '/', '\\'], '_', $file->name), ['Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
