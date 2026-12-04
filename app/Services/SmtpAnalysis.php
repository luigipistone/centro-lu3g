<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

class SmtpAnalysis
{
    private function dns(string $name, string $type): array
    {
        try {
            // Fixed destination: domain input is never used as a URL or shell argument.
            $data = Http::timeout(5)->connectTimeout(3)->withoutRedirecting()->get('https://dns.google/resolve', ['name' => $name, 'type' => $type])->throw()->json();
            if (!is_array($data) || !in_array($data['Status'] ?? null, [0, 3], true) || !empty($data['TC'])) throw new \RuntimeException('DNS unavailable');
            $code = ['A' => 1, 'NS' => 2, 'MX' => 15, 'TXT' => 16][$type];
            $values = [];
            foreach ($data['Answer'] ?? [] as $answer) {
                if (($answer['type'] ?? null) !== $code || !is_string($answer['data'] ?? null)) continue;
                $value = $answer['data'];
                if ($type === 'TXT' && str_starts_with($value, '"')) {
                    preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $value, $parts);
                    $value = implode('', array_map('stripcslashes', $parts[1]));
                }
                $values[] = $value;
            }
            return ['state' => $values ? 'present' : 'missing', 'values' => $values];
        } catch (Throwable) {
            return ['state' => 'error', 'values' => []];
        }
    }

    public function analyze(string $domain, ?string $selector, string $localPart = 'smtp', ?array $expectedDkim = null): array
    {
        $server = app(SmtpServerInventory::class)->inspect($domain, $localPart);
        $selector = $selector ?: ($server['dkim']['selector'] ?? null);
        $records = [];
        foreach (['NS', 'MX', 'A', 'TXT'] as $type) $records[$type] = $this->dns($domain, $type);
        $records['DMARC'] = $this->dns('_dmarc.'.$domain, 'TXT');
        $records['DKIM'] = $selector ? $this->dns($selector.'._domainkey.'.$domain, 'TXT') : ['state' => 'unknown', 'values' => []];
        $records['SPF LU3G'] = $this->dns('_spf.lu3g.com', 'TXT');
        $spf = array_values(array_filter($records['TXT']['values'], fn ($v) => preg_match('/^v=spf1(?:\s|$)/i', $v)));
        $plan = [];
        $add = function ($item, $state, $detail, $proposal = null) use (&$plan) { $plan[] = compact('item', 'state', 'detail', 'proposal'); };
        if ($records['TXT']['state'] === 'error') $add('SPF', 'Da verificare', 'Lettura DNS non riuscita. Nessuna proposta di modifica.');
        elseif (count($spf) > 1) $add('SPF', 'Conflitto', 'Piu record SPF: necessaria revisione manuale, senza fusione automatica.');
        elseif (!$spf) $add('SPF', 'Da pianificare', 'SPF assente: censire tutti i sistemi di invio prima di preparare il record.');
        elseif (preg_match('/(?:^|\s)\+?include:_spf\.lu3g\.com(?=\s|$)/i', $spf[0])) $add('SPF', 'Presente', 'Include LU3G presente. Sintassi completa e limite dei lookup non ancora validati.');
        else $add('SPF', 'Da pianificare', 'Include LU3G non presente. Revisione dei meccanismi e dei lookup necessaria prima di aggiungerlo.');
        $dmarc = array_filter($records['DMARC']['values'], fn ($v) => preg_match('/^v=DMARC1\s*;/i', $v));
        if ($records['DMARC']['state'] === 'missing') $add('DMARC', 'Proposta', 'Record assente. Proposta non applicata, da approvare dopo la verifica DNS.', 'v=DMARC1; p=none');
        else $add('DMARC', count($dmarc) === 1 ? 'Presente' : 'Da verificare', 'Nessuna modifica. Validazione completa della policy non effettuata.');
        $add('DKIM pubblico', $selector ? 'Da verificare' : 'Selettore richiesto', 'Un TXT pubblicato non dimostra una firma valida o la corrispondenza con la chiave del server.');
        if (($server['database']['state'] ?? '') === 'checked') {
            foreach (['domain' => 'Dominio sul server', 'mailbox' => 'Casella '.$localPart.'@'.$domain] as $key => $label) {
                $exists = $server['database'][$key.'Exists'];
                $add($label, $exists ? ($server['database'][$key.'Active'] ? 'Presente e attivo' : 'Presente, disattivato') : 'Assente', $exists ? 'Dati esistenti conservati. Nessuna modifica o reset password.' : 'Assenza rilevata in lettura. Nessuna creazione eseguita.');
            }
        } else $add('Dominio e casella SMTP', 'Non verificati', 'Inventario non disponibile. Esistenza sconosciuta: nessuna creazione proposta.');
        $dkimState = $server['dkim']['state'] ?? 'error';
        $add('DKIM sul server', ['present' => 'Presente', 'missing' => 'Assente', 'conflict' => 'Conflitto', 'error' => 'Non verificato'][$dkimState], $dkimState === 'present' ? 'Associazioni coerenti e file privato presente. Contenuto della chiave privata non letto; firma non testata.' : 'Nessuna generazione, modifica o attivazione di chiavi.');
        $add('TLS e consegna', 'Non verificati', 'Nessuna connessione SMTP, autenticazione o email di prova effettuata.');
        return ['domain' => $domain, 'selector' => $selector, 'server' => $server, 'checkedAt' => now()->toIso8601String(), 'records' => $records, 'plan' => $plan,
            'checks' => app(SmtpDnsChecklist::class)->build($domain, $selector, $records, $expectedDkim)];
    }
}
