@extends('layouts.monitoring', ['monitoringDates' => true, 'monitoringOwner' => true, 'monitoringTitle' => 'Centro AI'])
@section('subtitle', 'Gestisci in sicurezza le connessioni dei tuoi agenti AI.')
@section('header-actions')
<a href="#create-agent" data-open-agent class="btn btn-primary">+ Nuova connessione</a>
@endsection
@section('content')
@php
    $moduleLabels = ['clients'=>'Clienti','projects'=>'Progetti','tasks'=>'Task','calendar'=>'Calendario','closures'=>'Chiusure aziendali','attendance_reports'=>'Report presenze e ferie (ore)','holidays'=>'Festività','availability'=>'Disponibilità','requests'=>'Richieste clienti','inventory'=>'Inventario','comments'=>'Commenti','notifications'=>'Notifiche','services'=>'Servizi','documents'=>'Documenti','airmail'=>'Airmail','video'=>'Conversioni video','smtp'=>'SMTP','smtp_tests'=>'Test SMTP','testing_sites'=>'Siti di test','ai_agency'=>'Agenzia AI','backups'=>'Backup','report_sync'=>'Sincronizzazione report','editorial'=>'Editoriale','licenses'=>'Licenze','password_summary'=>'Riepilogo password','wordpress'=>'WordPress','figma'=>'Figma','project_files'=>'Documenti di progetto','client_contacts'=>'Contatti clienti','project_sections'=>'Fasi di progetto','team_directory'=>'Rubrica aziendale','ongoing'=>'Continuative senza progetto','subtasks'=>'Sottoattività aggiuntive','unlinked_requests'=>'Richieste da associare','drive'=>'Allegati Drive'];
    $active = $connections->filter(fn($c)=>!$c->revoked_at && (!$c->expires_at || \Carbon\Carbon::parse($c->expires_at)->isFuture()))->count();
@endphp
@if($errors->any())<div class="surface monitoring-card text-sm text-red-600" role="alert"><strong>Controlla i dati inseriti</strong><ul class="mt-2 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="surface monitoring-card">
    <div class="monitoring-row">
        <h2 class="text-lg font-bold text-gray-950">Collega un agente con OAuth</h2>
        <span class="monitoring-pill">{{ $active }} attive</span>
    </div>
    <p class="monitoring-muted mt-2 text-sm">Crea una connessione per ogni agente. Aggiungi questo server MCP nel tuo agente, scegli OAuth e autorizza la connessione nel Centro.</p>
    <div class="monitoring-row mt-4">
        <code id="mcp-url" class="monitoring-panel monitoring-code">{{ route('monitoring.ai.mcp') }}</code>
        <button type="button" class="btn btn-outline" id="copy-mcp">Copia URL</button>
    </div>
</section>
<h2 class="mb-3 text-lg font-bold text-gray-950">Connessioni AI</h2>
@php $rows=collect([null])->concat($connections); @endphp
@foreach($rows as $row)
@php
    $policy=$row?json_decode($row->policy,true):[]; $selected=$row?json_decode($row->scopes,true):[];
    $status=$row?($row->revoked_at?'Revocata':($row->expires_at !== null && \Carbon\Carbon::parse($row->expires_at)->lte(now())?'Scaduta':'Attiva')):null;
@endphp
<details class="surface monitoring-card monitoring-disclosure" @if(!$row) id="create-agent" @if(!$active || $errors->any()) open @endif @endif>
    <summary class="flex flex-wrap items-center gap-3"><span class="font-bold text-gray-950">{{ $row ? $row->name : 'Crea connessione' }}</span>@if($row)<span class="monitoring-pill">{{ $status }}</span><span class="text-sm monitoring-muted">{{ $row->expires_at ? \Carbon\Carbon::parse($row->expires_at)->locale('it')->isoFormat('DD MMM YYYY') : 'Fino a revoca' }}</span>@endif</summary>
    @if($row)
    <div class="monitoring-grid mt-4 mb-4 text-sm">
        <div><div class="monitoring-muted text-xs">Proprietario</div><strong>{{ $owner }}</strong></div>
        <div><div class="monitoring-muted text-xs">Ultimo accesso</div><strong>{{ $row->last_access_at ? \Carbon\Carbon::parse($row->last_access_at)->locale('it')->isoFormat('DD MMM YYYY, HH:mm') : 'Mai' }}</strong></div>
        <div><div class="monitoring-muted text-xs">Scadenza</div><strong>{{ $row->expires_at ? \Carbon\Carbon::parse($row->expires_at)->locale('it')->isoFormat('DD MMM YYYY, HH:mm') : 'Fino a revoca' }}</strong></div>
    </div>
    <div class="monitoring-panel mb-4 text-sm"><div class="monitoring-muted mb-2 text-xs font-semibold">Moduli autorizzati</div><div class="flex flex-wrap gap-2">@foreach($selected as $scope)@php $key=explode(':',$scope)[1]??''; @endphp @if(isset($moduleLabels[$key]))<span class="monitoring-pill">{{ $moduleLabels[$key] }}</span>@endif @endforeach</div><p class="mt-3 monitoring-muted">Clienti: {{ ($policy['clients']['all']??false) ? 'Tutti autorizzati' : count($policy['clients']['ids']??[]) }} · Progetti: {{ ($policy['projects']['all']??false) ? 'Tutti autorizzati' : count($policy['projects']['ids']??[]) }}</p></div>
    @if($row->portal_enabled && !$row->revoked_at)
    <a class="btn btn-outline mb-4" href="{{ route('monitoring.ai.portal',$row->id) }}">Apri portale privato agente ↗</a>
    @elseif(!$row->revoked_at)
    <p class="monitoring-muted mb-4">Solo MCP · Portale disattivato</p>
    @endif
    @endif
    @if(!$row || !$row->revoked_at)
    <form method="post" action="{{ $row?route('monitoring.ai.update',$row->id):route('monitoring.ai.create') }}" class="monitoring-stack mt-4 agent-form">@csrf
        <div class="monitoring-grid">
            <label class="monitoring-label">Nome agente<input class="form-control" name="name" required maxlength="120" value="{{ $row->name ?? '' }}"></label>
            @if(config('monitoring.ai.allow_no_expiration') || ($row && $row->expires_at === null))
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
            @else
                <input type="hidden" name="expiration_mode" value="dated">
                <label class="monitoring-label">Data di scadenza<input class="form-control" type="date" required name="expires_at" min="{{ now()->toDateString() }}" max="{{ now()->addYear()->toDateString() }}" value="{{ $row ? substr($row->expires_at ?? '', 0, 10) : now()->addMonth()->toDateString() }}"></label>
            @endif
        </div>
        <fieldset class="monitoring-panel"><legend class="font-semibold text-sm px-2">Moduli di lettura</legend>
            <p class="monitoring-muted text-sm">L’agente può leggere solo i dati che puoi vedere e che selezioni qui.</p>
            <div class="monitoring-row my-3">
                <button type="button" class="btn btn-outline" data-select-modules>Seleziona tutti i moduli visibili</button>
                <span class="monitoring-muted text-sm" aria-live="polite" data-module-count></span>
            </div>
            <div class="agent-modules">
                @foreach($modules as $module)
                    <label class="monitoring-check">
                        <input type="checkbox" name="modules[]" value="{{ $module }}" @checked(in_array("monitoring:$module:read",$selected))>
                        {{ $moduleLabels[$module]??$module }}
                    </label>
                @endforeach
            </div>
        </fieldset>
        <fieldset class="monitoring-panel">
            <legend class="font-semibold text-sm px-2">Clienti e progetti</legend>
            <p class="monitoring-muted mb-3 text-sm">Se lasci vuoto un elenco, l’agente non avrà accesso alle voci di quell’elenco.</p>
            <div class="monitoring-grid">
                @foreach(['clients' => $clients, 'projects' => $projects] as $key => $items)
                    <div data-scope>
                        <label class="monitoring-check mb-2">
                            <input type="checkbox" name="{{ $key }}_all" value="1" @checked($policy[$key]['all']??false)>
                            {{ $key === 'clients' ? 'Tutti i clienti consentiti' : 'Tutti i progetti consentiti' }}
                        </label>
                        <div data-options>
                            <label class="monitoring-label" hidden>
                                {{ $key === 'clients' ? 'Clienti' : 'Progetti' }}
                                <input type="search" class="form-control" placeholder="{{ $key === 'clients' ? 'Cerca cliente…' : 'Cerca progetto…' }}" autocomplete="off">
                            </label>
                            <div class="agent-options mt-2">
                                @foreach($items as $item)
                                    <label class="monitoring-check">
                                        <input type="checkbox" name="{{ $key }}[]" value="{{ $item->id }}" @checked(in_array($item->id,$policy[$key]['ids']??[]))>
                                        {{ $item->name }}
                                    </label>
                                @endforeach
                                <p class="monitoring-muted p-2 text-sm" @if(count($items)) hidden @endif>Nessun risultato</p>
                            </div>
                            <div class="monitoring-muted mt-2 text-xs" aria-live="polite" data-count></div>
                        </div>
                    </div>
                @endforeach
            </div>
            @if($superadmin)<label class="monitoring-check mt-4"><input type="checkbox" name="team_all" value="1" @checked($policy['users']['all']??false)> Tutto il team per i moduli selezionati, inclusi eventuali report presenze (altrimenti solo dati personali)</label>@endif
        </fieldset>
        @unless($row)
        <label class="monitoring-check"><input type="checkbox" name="mcp_only" value="1" checked> Solo MCP con OAuth. Deseleziona per abilitare anche il portale privato.</label>
        @endunless
        <div class="monitoring-grid">
            <label class="monitoring-label">Password agente (20–72 byte{{ $row ? ($row->portal_enabled ? ', lascia vuoto per mantenerla' : ', imposta per abilitare il portale') : '' }})<input class="form-control" name="password" type="password" autocomplete="new-password"></label>
            <label class="monitoring-label">Conferma password agente<input class="form-control" name="password_confirmation" type="password" autocomplete="new-password"></label>
            <label class="monitoring-label">Password attuale Centro<input class="form-control" name="current_password" type="password" autocomplete="current-password" required></label>
        </div>
        <div><button class="btn btn-primary" type="submit">{{ $row ? 'Salva e invalida sessioni precedenti' : 'Crea connessione' }}</button></div>
    </form>
    @if($row)<form method="post" class="mt-3" action="{{ route('monitoring.ai.revoke',$row->id) }}">@csrf<button class="btn btn-outline text-red-600" type="submit">Revoca definitivamente</button></form>@endif
    @endif
</details>
@endforeach
<section id="access-logs" class="surface monitoring-card"><div class="monitoring-row mb-4"><h2 class="text-lg font-bold text-gray-950">Registro accessi</h2></div><div class="monitoring-table-wrap"><table class="monitoring-table"><thead><tr><th>Agente</th><th>Data</th><th>Canale</th><th>Operazione</th><th>Esito</th></tr></thead><tbody>@forelse($logs as $log)<tr><td>{{ $log->agent }}</td><td>{{ $log->created_at }}</td><td>{{ $log->channel }}</td><td>{{ $log->operation }}</td><td><span class="monitoring-pill">{{ $log->status }}</span></td></tr>@empty<tr><td colspan="5" class="monitoring-muted">Nessun accesso registrato.</td></tr>@endforelse</tbody></table></div>
    @if($nextLog)
        <div class="mt-4 text-center">
            <button type="button" class="btn btn-outline" data-more-logs="{{ $nextLog }}">Carica di più</button>
            <p class="monitoring-muted text-sm" role="status" id="log-status"></p>
        </div>
    @endif
</section>
@endsection

@section('scripts')
<script nonce="{{ $nonce }}">
    document.querySelector('[data-more-logs]')?.addEventListener('click', async event => {
        const button = event.currentTarget;
        const status = document.getElementById('log-status');
        button.disabled = true;
        status.textContent = 'Caricamento…';
        try {
            const response = await fetch('?logs_before=' + encodeURIComponent(button.dataset.moreLogs), {
                headers: { Accept: 'application/json' }
            });
            if (!response.ok) throw new Error();
            const { logs, next } = await response.json();
            const rows = document.createDocumentFragment();
            for (const log of logs) {
                const row = document.createElement('tr');
                for (const value of [log.agent, log.created_at, log.channel, log.operation]) {
                    row.insertCell().textContent = value;
                }
                const badge = document.createElement('span');
                badge.className = 'monitoring-pill';
                badge.textContent = log.status;
                row.insertCell().append(badge);
                rows.append(row);
            }
            document.querySelector('#access-logs tbody').append(rows);
            button.hidden = !next;
            button.dataset.moreLogs = next || '';
            status.textContent = next ? '' : 'Fine del registro';
        } catch {
            status.textContent = 'Caricamento non riuscito. Riprova.';
        } finally {
            button.disabled = false;
        }
    });
    document.getElementById('copy-mcp').addEventListener('click', async event => {
        const button = event.currentTarget;
        try {
            await navigator.clipboard.writeText(document.getElementById('mcp-url').textContent.trim());
            button.textContent = 'URL copiato';
        } catch { button.textContent = 'Copia manualmente l’URL'; }
    });
    const create = document.getElementById('create-agent');
    const openCreate = () => { create.open = true; };
    document.querySelector('[data-open-agent]').addEventListener('click', openCreate);
    if (location.hash === '#create-agent') openCreate();

    document.querySelectorAll('[data-scope]').forEach(scope => {
        const all = scope.querySelector('input');
        const options = scope.querySelector('[data-options]');
        const search = options.querySelector('input[type=search]');
        const labels = Array.from(options.querySelectorAll('.agent-options label'));
        const count = options.querySelector('[data-count]');
        const update = () => {
            options.hidden = all.checked;
            count.textContent = options.querySelectorAll('input:checked').length + ' selezionati su ' + labels.length;
        };
        search.closest('label').hidden = false;
        search.addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
        });
        search.addEventListener('input', () => {
            const query = search.value.trim().toLocaleLowerCase();
            labels.forEach(label => label.hidden = !label.textContent.toLocaleLowerCase().includes(query));
            options.querySelector('p').hidden = labels.some(label => !label.hidden);
        });
        scope.addEventListener('change', update);
        update();
    });
    document.querySelectorAll('[data-select-modules]').forEach(button => {
        const boxes = Array.from(button.closest('fieldset').querySelectorAll('input[name="modules[]"]'));
        const allSelected = () => boxes.every(box => box.checked);
        const update = () => {
            button.closest('fieldset').querySelector('[data-module-count]').textContent =
                boxes.filter(box => box.checked).length + ' di ' + boxes.length + ' moduli selezionati';
            button.textContent = allSelected() ? 'Deseleziona tutti' : 'Seleziona tutti i moduli visibili';
        };
        button.addEventListener('click', () => {
            const select = !allSelected();
            boxes.forEach(box => box.checked = select);
            update();
        });
        boxes.forEach(box => box.addEventListener('change', update));
        update();
    });
    document.querySelectorAll('[name=mcp_only]').forEach(toggle => {
        const update = () => {
            for (const field of ['password', 'password_confirmation']) {
                const input = toggle.form.elements.namedItem(field);
                input.disabled = toggle.checked;
                input.required = !toggle.checked;
                input.closest('label').hidden = toggle.checked;
            }
        };
        toggle.addEventListener('change', update);
        update();
    });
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
