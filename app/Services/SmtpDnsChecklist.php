<?php

namespace App\Services;

class SmtpDnsChecklist
{
    public function build(string $domain, ?string $selector, array $records, ?array $expected): array
    {
        $rows = [];
        $make = fn ($kind, $name, $state, $detail, $current, $proposal = null) => compact('kind', 'name', 'state', 'detail', 'current', 'proposal');
        $spf = array_values(array_filter($records['TXT']['values'], fn ($v) => preg_match('/^v=spf1(?:\s|$)/i', $v)));
        $proposal = null;
        if ($records['TXT']['state'] === 'error') { $state = 'error'; $detail = 'DNS non raggiungibile. Nessuna modifica proposta.'; }
        elseif (count($spf) > 1) { $state = 'conflict'; $detail = 'Piu record SPF: revisione manuale necessaria.'; }
        elseif (!$spf) { $state = 'missing'; $detail = 'SPF non visibile. Prima di pubblicare censire anche gli altri sistemi di invio.'; $proposal = 'v=spf1 include:_spf.lu3g.com ~all'; }
        else {
            $parts = preg_split('/\s+/', trim($spf[0]));
            $includeIndex = array_search('include:_spf.lu3g.com', array_map('strtolower', $parts), true);
            if ($includeIndex === false) $includeIndex = array_search('+include:_spf.lu3g.com', array_map('strtolower', $parts), true);
            $allIndexes = array_keys(array_filter($parts, fn ($v) => preg_match('/^[+?~-]?all$/i', $v)));
            $allIndex = $allIndexes[0] ?? count($parts);
            if ($includeIndex !== false && $includeIndex < $allIndex) {
                $state = 'present'; $detail = 'Include LU3G presente. Non e una validazione completa SPF: restano da verificare sintassi, lookup e invio reale.';
            } else {
                $state = 'review'; $detail = 'LU3G non autorizzato esplicitamente prima di all. Verificare anche gli eventuali IP gia autorizzati.';
                // Only suggest insertion for a simple record ending in a restrictive all.
                // Never rewrite redirect, exp, qualified includes, malformed or early all records.
                $simple = count($allIndexes) === 1 && $allIndex === count($parts) - 1 && preg_match('/^[~-]all$/i', end($parts));
                foreach (array_slice($parts, 1, -1) as $part) {
                    if (!preg_match('/^(?:ip[46]:[^\s]+|a(?::[^\s]+)?(?:\/\d+)?|mx(?::[^\s]+)?(?:\/\d+)?|include:[a-z0-9.-]+)$/i', $part)) $simple = false;
                }
                if ($simple && $includeIndex === false) {
                    array_splice($parts, 1, 0, ['include:_spf.lu3g.com']);
                    $proposal = implode(' ', $parts);
                    $detail = 'Proposta che conserva i meccanismi esistenti. Aggiornare l\'unico SPF, non aggiungerne un secondo; verificare il limite dei lookup.';
                }
            }
        }
        $rows[] = $make('SPF', '@', $state, $detail, $spf, $proposal);

        $dkim = $records['DKIM'];
        $name = $selector ? $selector.'._domainkey' : null;
        $proposal = $expected && ($expected['name'] ?? '') === $name ? ($expected['value'] ?? null) : null;
        if ($dkim['state'] === 'error') { $state = 'error'; $detail = 'Lettura DNS non riuscita.'; }
        elseif (!$selector) { $state = 'unknown'; $detail = 'Nessun selettore disponibile.'; }
        elseif (!$dkim['values']) { $state = 'missing'; $detail = 'TXT non ancora visibile: assente o in attesa di propagazione.'; }
        elseif (count($dkim['values']) !== 1) { $state = 'conflict'; $detail = 'Piu TXT sul selettore: verifica manuale necessaria.'; }
        elseif ($proposal) {
            $actual = $this->tags($dkim['values'][0]); $wanted = $this->tags($proposal);
            $state = $actual !== null && $wanted !== null && ($wanted['p'] ?? '') !== '' && $actual === $wanted ? 'match' : 'mismatch';
            $detail = $state === 'match' ? 'TXT corrispondente alla chiave pubblica generata. Firma effettiva da verificare sul messaggio ricevuto.' : 'TXT diverso da quello generato. Non sovrascrivere senza verifica.';
        } else { $state = 'present'; $detail = 'TXT presente. Chiave pubblica di confronto non disponibile per questo account.'; }
        $rows[] = $make('DKIM', $name, $state, $detail, $dkim['values'], $proposal);

        $dmarc = $records['DMARC'];
        $values = array_values(array_filter($dmarc['values'], fn ($v) => preg_match('/^v=DMARC1\s*;/i', $v)));
        $proposal = null;
        if ($dmarc['state'] === 'error') { $state = 'error'; $detail = 'Lettura DNS non riuscita.'; }
        elseif (!$dmarc['values']) { $state = 'missing'; $detail = 'DMARC non visibile. Policy iniziale senza richiesta di blocco; nessun report senza rua.'; $proposal = 'v=DMARC1; p=none;'; }
        elseif (count($values) !== 1) { $state = 'conflict'; $detail = 'Record DMARC assente, multiplo o non riconosciuto. Revisione manuale.'; }
        else {
            $tags = $this->tags($values[0]);
            $valid = $tags !== null && ($tags['v'] ?? '') === 'DMARC1' && in_array($tags['p'] ?? '', ['none', 'quarantine', 'reject'], true);
            $state = $valid ? 'present' : 'review';
            $detail = $valid ? 'Policy '.$tags['p'].' presente. Allineamento SPF/DKIM da verificare nelle intestazioni dell\'email.' : 'Tag o policy non validi: conservare il record e verificare manualmente.';
        }
        $rows[] = $make('DMARC', '_dmarc', $state, $detail, $dmarc['values'], $proposal);
        return $rows;
    }

    private function tags(string $value): ?array
    {
        $tags = [];
        foreach (explode(';', trim($value)) as $part) {
            if (trim($part) === '') continue;
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2 || isset($tags[trim($pair[0])])) return null;
            $tags[trim($pair[0])] = trim($pair[1]);
        }
        ksort($tags);
        return $tags;
    }
}
