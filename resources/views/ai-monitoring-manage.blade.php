@extends('layouts.monitoring', ['monitoringOwner' => true, 'monitoringTitle' => 'Centro AI Monitoring'])
@section('subtitle', 'Gestisci in sicurezza le connessioni dei tuoi agenti AI.')
@section('header-actions')
<a href="#access-logs" class="btn btn-outline">Registro accessi</a><span class="monitoring-pill">Sola lettura</span><a href="#create-agent" class="btn btn-primary">+ Nuova connessione</a>
@endsection
@section('content')
@php
    $moduleLabels = ['clients'=>'Clienti','projects'=>'Progetti','tasks'=>'Task','calendar'=>'Calendario','holidays'=>'Festività','availability'=>'Disponibilità','requests'=>'Richieste clienti','inventory'=>'Inventario','comments'=>'Commenti','notifications'=>'Notifiche','services'=>'Servizi','documents'=>'Documenti','airmail'=>'Airmail','video'=>'Conversioni video','smtp'=>'SMTP','smtp_tests'=>'Test SMTP','testing_sites'=>'Siti di test','ai_agency'=>'Agenzia AI','backups'=>'Backup','report_sync'=>'Sincronizzazione report','editorial'=>'Editoriale','licenses'=>'Licenze','password_summary'=>'Riepilogo password','wordpress'=>'WordPress','figma'=>'Figma','project_files'=>'Documenti di progetto','client_contacts'=>'Contatti clienti','project_sections'=>'Fasi di progetto','team_directory'=>'Rubrica aziendale','ongoing'=>'Continuative senza progetto','subtasks'=>'Sottoattività aggiuntive','unlinked_requests'=>'Richieste da associare','drive'=>'Allegati Drive'];
    $active = $connections->filter(fn($c)=>!$c->revoked_at && (!$c->expires_at || \Carbon\Carbon::parse($c->expires_at)->isFuture()))->count();
@endphp
@if($errors->any())<div class="surface monitoring-card text-sm text-red-600" role="alert"><strong>Controlla i dati inseriti</strong><ul class="mt-2 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="monitoring-grid mb-4">
    <div class="surface p-5"><div class="monitoring-muted text-sm">Connessioni attive</div><div class="mt-2 text-3xl font-bold">{{ $active }}</div></div>
    <div class="surface p-5"><div class="monitoring-muted text-sm">Connessioni totali</div><div class="mt-2 text-3xl font-bold">{{ $connections->count() }}</div></div>
    <div class="surface p-5"><div class="monitoring-muted text-sm">Acquisizione</div><div class="mt-2 text-3xl font-bold">5 min</div></div>
</div>
<section class="surface monitoring-card">
    <div class="monitoring-row"><div><h2 class="text-lg font-bold text-gray-950">Collegamento MCP</h2><p class="monitoring-muted mt-1 text-sm">Usa l'endpoint con un client compatibile OAuth. Ogni connessione è privata, revocabile e limitata ai tuoi permessi. Nel consenso puoi scegliere “Ricorda agente fino a revoca”, rispettando la scadenza configurata.</p></div><span class="monitoring-pill">OAuth</span></div>
    <div class="monitoring-panel monitoring-code mt-4">{{ route('monitoring.ai.mcp') }}</div>
</section>
<h2 class="mb-3 text-lg font-bold text-gray-950">Connessioni AI</h2>
@php $rows=collect([null])->concat($connections); @endphp
@foreach($rows as $row)
@php
    $policy=$row?json_decode($row->policy,true):[]; $selected=$row?json_decode($row->scopes,true):[];
    $status=$row?($row->revoked_at?'Revocata':($row->expires_at !== null && \Carbon\Carbon::parse($row->expires_at)->lte(now())?'Scaduta':'Attiva')):null;
@endphp
<details class="surface monitoring-card monitoring-disclosure" @if(!$row) id="create-agent" open @endif>
    <summary class="flex items-center gap-3"><span class="font-bold text-gray-950">{{ $row ? $row->name : 'Crea connessione' }}</span>@if($row)<span class="monitoring-pill">{{ $status }}</span><span class="text-sm monitoring-muted">{{ $row->expires_at ? substr($row->expires_at, 0, 10) : 'Fino a revoca' }}</span>@endif</summary>
    @if($row)
    <div class="monitoring-grid mt-4 mb-4 text-sm">
        <div><div class="monitoring-muted text-xs">Proprietario</div><strong>{{ $owner }}</strong></div>
        <div><div class="monitoring-muted text-xs">Ultimo accesso</div><strong>{{ $row->last_access_at ?? 'Mai' }}</strong></div>
        <div><div class="monitoring-muted text-xs">Scadenza</div><strong>{{ $row->expires_at ?? 'Fino a revoca' }}</strong></div>
    </div>
    <div class="monitoring-panel mb-4 text-sm"><div class="monitoring-muted mb-2 text-xs font-semibold">Moduli autorizzati</div><div class="flex flex-wrap gap-2">@foreach($selected as $scope)@php $key=explode(':',$scope)[1]??''; @endphp @if(isset($moduleLabels[$key]))<span class="monitoring-pill">{{ $moduleLabels[$key] }}</span>@endif @endforeach</div><p class="mt-3 monitoring-muted">Clienti: {{ ($policy['clients']['all']??false) ? 'Tutti autorizzati' : count($policy['clients']['ids']??[]) }} · Progetti: {{ ($policy['projects']['all']??false) ? 'Tutti autorizzati' : count($policy['projects']['ids']??[]) }}</p></div>
    <a class="btn btn-outline mb-4" href="{{ route('monitoring.ai.portal',$row->id) }}">Apri portale privato agente ↗</a>
    @endif
    @if(!$row || !$row->revoked_at)
    <form method="post" action="{{ $row?route('monitoring.ai.update',$row->id):route('monitoring.ai.create') }}" class="monitoring-stack mt-4">@csrf
        <div class="monitoring-grid">
            <label class="monitoring-label">Nome agente<input class="form-control" name="name" required maxlength="120" value="{{ $row->name ?? '' }}"></label>
            <fieldset class="monitoring-panel" data-monitoring-expiration>
                <legend class="text-sm font-semibold">Scadenza connessione</legend>
                @php $withoutExpiry = $row !== null && $row->expires_at === null; @endphp
                <label class="monitoring-check"><input type="radio" name="expiration_mode" value="dated" @checked(!$withoutExpiry)> Scade il…</label>
                @if(config('monitoring.ai.allow_no_expiration'))
                <label class="monitoring-check mt-2"><input type="radio" name="expiration_mode" value="never" @checked($withoutExpiry)> Nessuna scadenza (fino a revoca)</label>
                @elseif($withoutExpiry)
                <label class="monitoring-check mt-2"><input type="radio" name="expiration_mode" value="never" checked> Mantieni la scadenza attuale (fino a revoca)</label>
                @endif
                <label class="monitoring-label mt-2">Data di scadenza<input class="form-control" type="date" name="expires_at" min="{{ now()->toDateString() }}" max="{{ now()->addYear()->toDateString() }}" value="{{ $row ? substr($row->expires_at ?? '', 0, 10) : now()->addMonth()->toDateString() }}"></label>
            </fieldset>
        </div>
        <fieldset class="monitoring-panel"><legend class="font-semibold text-sm px-2">Moduli di lettura</legend><div class="monitoring-grid">@foreach($modules as $module)<label class="monitoring-check"><input type="checkbox" name="modules[]" value="{{ $module }}" @checked(in_array("monitoring:$module:read",$selected))> {{ $moduleLabels[$module]??$module }}</label>@endforeach</div></fieldset>
        <fieldset class="monitoring-panel"><legend class="font-semibold text-sm px-2">Ambiti espliciti</legend><p class="monitoring-muted mb-3 text-xs">Nessun cliente o progetto è concesso se non selezionato.</p>
            <div class="monitoring-grid">
                <div><label class="monitoring-check mb-2"><input type="checkbox" name="clients_all" value="1" @checked($policy['clients']['all']??false)> Tutti i clienti consentiti</label><label class="monitoring-label">Clienti<select class="form-control min-h-32" multiple name="clients[]">@foreach($clients as $client)<option value="{{ $client->id }}" @selected(in_array($client->id,$policy['clients']['ids']??[]))>{{ $client->name }}</option>@endforeach</select></label></div>
                <div><label class="monitoring-check mb-2"><input type="checkbox" name="projects_all" value="1" @checked($policy['projects']['all']??false)> Tutti i progetti consentiti</label><label class="monitoring-label">Progetti<select class="form-control min-h-32" multiple name="projects[]">@foreach($projects as $project)<option value="{{ $project->id }}" @selected(in_array($project->id,$policy['projects']['ids']??[]))>{{ $project->name }}</option>@endforeach</select></label></div>
            </div>
            @if($superadmin)<label class="monitoring-check mt-4"><input type="checkbox" name="team_all" value="1" @checked($policy['users']['all']??false)> Metadati team autorizzati (altrimenti solo personali)</label>@endif
        </fieldset>
        <div class="monitoring-grid">
            <label class="monitoring-label">Password agente (20–72 byte{{ $row?', lascia vuoto per mantenerla':'' }})<input class="form-control" name="password" type="password" autocomplete="new-password" @required(!$row)></label>
            <label class="monitoring-label">Conferma password agente<input class="form-control" name="password_confirmation" type="password" autocomplete="new-password"></label>
            <label class="monitoring-label">Password attuale Centro<input class="form-control" name="current_password" type="password" autocomplete="current-password" required></label>
        </div>
        <div><button class="btn btn-primary" type="submit">Salva e invalida sessioni precedenti</button></div>
    </form>
    @if($row)<form method="post" class="mt-3" action="{{ route('monitoring.ai.revoke',$row->id) }}">@csrf<button class="btn btn-outline text-red-600" type="submit">Revoca definitivamente</button></form>@endif
    @endif
</details>
@endforeach
<section id="access-logs" class="surface monitoring-card"><div class="monitoring-row mb-4"><h2 class="text-lg font-bold text-gray-950">Registro accessi</h2><span class="monitoring-muted text-xs">Ultimi 100</span></div><div class="monitoring-table-wrap"><table class="monitoring-table"><thead><tr><th>Agente</th><th>Data</th><th>Canale</th><th>Operazione</th><th>Esito</th></tr></thead><tbody>@forelse($logs as $log)<tr><td>{{ $connections->firstWhere('id',$log->connection_id)?->name }}</td><td>{{ $log->created_at }}</td><td>{{ $log->channel }}</td><td>{{ $log->operation }}</td><td><span class="monitoring-pill">{{ $log->status }}</span></td></tr>@empty<tr><td colspan="5" class="monitoring-muted">Nessun accesso registrato.</td></tr>@endforelse</tbody></table></div></section>
@endsection

@section('scripts')
<script nonce="{{ $nonce }}">
    document.querySelectorAll('[data-monitoring-expiration]').forEach(fieldset => {
        const date = fieldset.querySelector('input[type=date]');
        const update = () => {
            const dated = fieldset.querySelector('input:checked').value === 'dated';
            date.disabled = !dated;
            date.required = dated;
        };
        fieldset.addEventListener('change', update);
        update();
    });
</script>
@endsection
