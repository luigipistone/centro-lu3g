@extends('layouts.monitoring', ['monitoringOwner' => true, 'monitoringTitle' => 'Autorizzazione Centro AI Monitoring'])
@section('subtitle', 'Consenso privato per un agente AI · accesso in sola lettura')
@section('content')
<section class="surface monitoring-card max-w-3xl">
    <div class="monitoring-row mb-4"><h2 class="text-xl font-bold text-gray-950">Richiesta di autorizzazione</h2><span class="monitoring-pill">Sola lettura</span></div>
    <p class="monitoring-muted text-sm mb-4">Il client <strong>{{ $client->name }}</strong> richiede accesso in sola lettura. Verifica client e dominio di ritorno prima di autorizzare. Nessun accesso di scrittura.</p>
    <div class="monitoring-panel mb-4"><div class="monitoring-muted text-xs">Indirizzo di ritorno</div><code class="monitoring-code">{{ $params['redirect_uri'] }}</code><div class="monitoring-muted text-xs mt-3">Scope richiesti</div><code class="monitoring-code">{{ implode(', ',$scopes) }}</code></div>
    <form method="post" action="{{ route('monitoring.ai.oauth.authorize') }}" class="monitoring-stack">@csrf
        @foreach($params as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <h3 class="font-semibold">Scegli la connessione da autorizzare</h3>
        @forelse($connections as $c)
        <label class="monitoring-panel flex gap-3 cursor-pointer"><input type="radio" name="connection_id" value="{{ $c->id }}" class="mt-1" required><span class="min-w-0"><strong>{{ $c->name }}</strong><span class="block monitoring-muted text-xs mt-1 break-words">Moduli: {{ implode(', ',json_decode($c->scopes,true)) }}</span><span class="block text-sm mt-2">Ambiti: {{ (json_decode($c->policy,true)['clients']['all']??false)?'Tutti i clienti consentiti':count(json_decode($c->policy,true)['clients']['ids']??[]).' clienti' }} · {{ (json_decode($c->policy,true)['projects']['all']??false)?'Tutti i progetti consentiti':count(json_decode($c->policy,true)['projects']['ids']??[]).' progetti' }}</span><span class="block monitoring-muted text-xs mt-1">{{ $c->expires_at ? 'Scade il '.$c->expires_at : 'Fino a revoca' }}</span></span></label>
        @empty <p class="monitoring-muted text-sm">Nessuna connessione compatibile. Creane una nella <a class="font-semibold underline" href="{{ route('monitoring.ai.manage') }}">gestione Monitoring</a>.</p> @endforelse
        @if($connections->isNotEmpty())
        <label class="monitoring-panel flex gap-3 cursor-pointer">
            <input type="checkbox" name="remember_agent" value="1" class="mt-1">
            <span><strong class="block">Ricorda agente fino a revoca</strong><span class="block monitoring-muted text-sm mt-1">Il consenso OAuth resta valido fino alla revoca o alla scadenza della connessione selezionata, senza ripeterlo ogni 30 giorni. I token di accesso restano validi al massimo 10 minuti, con rinnovo automatico sicuro. Qualsiasi modifica dei permessi richiede una nuova autorizzazione.</span></span>
        </label>
        @endif
        <div class="monitoring-actions"><button class="btn btn-primary" name="decision" value="allow" @disabled($connections->isEmpty())>Autorizza</button><button class="btn btn-outline" name="decision" value="deny" formnovalidate>Rifiuta</button></div>
    </form>
</section>
@endsection
