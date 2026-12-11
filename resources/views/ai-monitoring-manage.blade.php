<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Centro AI Monitoring</title>
<style>body{font:15px system-ui;background:#f1f6f7;color:#17303a;margin:0}header{background:#123740;color:white;padding:22px}main{max-width:1000px;margin:auto;padding:22px}section,details{background:white;border:1px solid #d3e0e4;border-radius:12px;padding:20px;margin-bottom:16px}label{display:block;margin:10px 0}input,select,button{font:inherit;padding:8px;border:1px solid #b6c8cc;border-radius:6px}select[multiple]{width:100%;min-height:110px}button{background:#126970;color:white;cursor:pointer}a{color:#126970}fieldset{border:1px solid #d3e0e4;margin:12px 0}summary{cursor:pointer;font-weight:bold}table{width:100%;border-collapse:collapse}th,td{padding:8px;text-align:left;border-bottom:1px solid #ddd}code{overflow-wrap:anywhere}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr))}</style></head><body>
<header><strong>Centro AI Monitoring</strong> · {{ $owner }}</header><main>
<section><h1>Connessioni AI</h1>
@if($errors->any())<ul role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
<p>Ogni connessione è privata, in sola lettura, revocabile e limitata ai tuoi permessi attuali.</p><p>Endpoint MCP: <code>{{ route('monitoring.ai.mcp') }}</code></p></section>
@php $rows=collect([null])->concat($connections); @endphp
@foreach($rows as $row)
<details @if(!$row) open @endif><summary>{{ $row ? $row->name : 'Crea connessione' }} @if($row) · {{ $row->revoked_at ? 'Revocata' : (\Carbon\Carbon::parse($row->expires_at)->lte(now()) ? 'Scaduta' : 'Attiva') }} @endif</summary>
@if($row)
<p>Proprietario: {{ $owner }} · Ultimo accesso: {{ $row->last_access_at ?? 'Mai' }} · Scadenza: {{ $row->expires_at }}</p>
<p>Ambiti: {{ implode(', ',json_decode($row->scopes,true)) }}</p>
<p>Clienti: {{ (json_decode($row->policy,true)['clients']['all']??false) ? 'Tutti autorizzati' : count(json_decode($row->policy,true)['clients']['ids']??[]) }} · Progetti: {{ (json_decode($row->policy,true)['projects']['all']??false) ? 'Tutti autorizzati' : count(json_decode($row->policy,true)['projects']['ids']??[]) }}</p>
<a href="{{ route('monitoring.ai.portal',$row->id) }}">Portale privato agente</a>
@endif
@if(!$row || !$row->revoked_at)
@php $policy=$row?json_decode($row->policy,true):[]; $selected=$row?json_decode($row->scopes,true):[]; @endphp
<form method="post" action="{{ $row?route('monitoring.ai.update',$row->id):route('monitoring.ai.create') }}">@csrf
<label>Nome agente <input name="name" required maxlength="120" value="{{ $row->name ?? '' }}"></label>
<label>Scadenza <input type="date" name="expires_at" required value="{{ $row ? substr($row->expires_at,0,10) : now()->addMonth()->toDateString() }}"></label>
<fieldset><legend>Moduli di lettura</legend><div class="grid">@foreach($modules as $module)<label><input type="checkbox" name="modules[]" value="{{ $module }}" @checked(in_array("monitoring:$module:read",$selected))> {{ $module }}</label>@endforeach</div></fieldset>
<fieldset><legend>Ambiti espliciti (nessuno se non selezionato)</legend>
<label><input type="checkbox" name="clients_all" value="1" @checked($policy['clients']['all']??false)> Tutti i clienti consentiti</label>
<label>Clienti<select multiple name="clients[]">@foreach($clients as $client)<option value="{{ $client->id }}" @selected(in_array($client->id,$policy['clients']['ids']??[]))>{{ $client->name }}</option>@endforeach</select></label>
<label><input type="checkbox" name="projects_all" value="1" @checked($policy['projects']['all']??false)> Tutti i progetti consentiti</label>
<label>Progetti<select multiple name="projects[]">@foreach($projects as $project)<option value="{{ $project->id }}" @selected(in_array($project->id,$policy['projects']['ids']??[]))>{{ $project->name }}</option>@endforeach</select></label>
@if($superadmin)<label><input type="checkbox" name="team_all" value="1" @checked($policy['users']['all']??false)> Metadati team autorizzati (altrimenti solo personali)</label>@endif
</fieldset>
<label>Password agente (20–72 byte{{ $row?', lascia vuoto per mantenere quella attuale':'' }}) <input name="password" type="password" autocomplete="new-password" @required(!$row)></label>
<label>Conferma password agente <input name="password_confirmation" type="password" autocomplete="new-password"></label>
<label>Password attuale Centro <input name="current_password" type="password" autocomplete="current-password" required></label><button type="submit">Salva e invalida sessioni precedenti</button>
</form>
@if($row)<form method="post" action="{{ route('monitoring.ai.revoke',$row->id) }}">@csrf<button type="submit">Revoca definitivamente</button></form>@endif
@endif
</details>
@endforeach
<section><h2>Registro accessi (ultimi 100)</h2><table><thead><tr><th>Agente</th><th>Data</th><th>Canale</th><th>Operazione</th><th>Esito</th></tr></thead><tbody>@foreach($logs as $log)<tr><td>{{ $connections->firstWhere('id',$log->connection_id)?->name }}</td><td>{{ $log->created_at }}</td><td>{{ $log->channel }}</td><td>{{ $log->operation }}</td><td>{{ $log->status }}</td></tr>@endforeach</tbody></table></section></main></body></html>
