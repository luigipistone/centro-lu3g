# Monitoraggio Dotta (1.0) — locale, non pubblicato

Centro resta la fonte dei dati. Il monitoraggio legge proiezioni esplicite:
nessuna azione operativa, scansione, rivelazione di credenziali, modifica
di record di business o invio automatico abilitato per default.

## Connessione

Dopo autorizzazione al rilascio, in Impostazioni > Connessioni API creare una
nuova connessione general, scegliere «Configura monitoraggio Dotta (sola
lettura)», abilitare solo i moduli e definire clienti, progetti e persone
autorizzati. Nessuno scope di altre API è associabile. Selezionare una
scadenza; custodire il token mostrato una sola volta e inviarlo esclusivamente
nell'header Authorization: Bearer TOKEN, via HTTPS. Revocare dalla schermata.
L'utente di riferimento è l'account attivo luigi.pistone@lu3g.it.
La connessione è amministrata tramite i controlli preesistenti (creatore
superadmin); Luigi non deve essere superadmin per consultare il monitoraggio.
Per ogni modulo valgono contemporaneamente scope, ambiti e permessi del ruolo
effettivo. I moduli riservati ai manager o ai superadmin mantengono i vincoli
del Centro. Per i non-superadmin si applicano restrizioni conservative:
clienti dei progetti seguiti e autorizzati, task radice assegnate/seguite
personalmente in quei progetti, persone solo proprie, job/documenti personali.
Non vengono allargati ruoli, gruppi o diritti preesistenti. Per i guest
l'elenco dei moduli è ulteriormente ristretto. Modifiche dei permessi
invalidano la generazione eventi e i cursori precedenti.

## API

[OpenAPI dedicato](/developers/monitoring-openapi.json). Il contratto e gli
endpoint delle API comuni rimangono invariati.

- GET /api/v1/monitoring/snapshot — elenco paginato per ID, limit 1–100,
  modules separati da virgola, cursor opaco. Filtri: status, priority,
  client_id, project_id, updated_since, assigned_to_me e followed_by_me
  (0/1), from e to (YYYY-MM-DD). I filtri sono applicati ai moduli con
  colonne pertinenti; gli arretrati aperti e le task senza data restano
  visibili. Indisponibilità e festività filtrate per sovrapposizione.
- GET /api/v1/monitoring/items/{type}/{id} — dettaglio autorizzato (404 se
  assente o fuori ambito).
- GET /api/v1/monitoring/health — stato acquisizione, scadenza connessione
  e salute fonti. Google Calendar, Teamleader, Gmail Requests: ultimo
  successo, stato, errore generico; stale oltre 24 ore. Backup e Report
  Sync: ultimi tentativi ed esiti registrati. I campi non disponibili sono
  null/unknown; nessun test esterno automatico.
- GET /api/v1/monitoring/events — feed incrementale persistente, limit
  1–100 e modules, cursor opaco. Il campo events_cursor dello snapshot è
  il watermark del registro; conservarlo e passarlo a events con gli
  stessi moduli. Conservare next_cursor anche con has_more false.

Esempio: GET /api/v1/monitoring/snapshot?modules=tasks&from=2026-12-11&to=2026-12-18&limit=50

Risposta: {"schema_version":"1.0","generated_at":"2026-12-11T09:00:00Z","timezone":"Europe/Rome","next_cursor":null,"has_more":false,"data":[]}.

Ogni record comune contiene entity_type, entity_id, title, client_id,
project_id, status, priority, due_at, assigned_to_me, followed_by_me,
blocked, blocker_reason, last_activity_at, url e details. Una data senza
orario resta una data. Le date originali nelle proiezioni DB conservano
la precisione disponibile; gli istanti comuni sono ISO 8601. I record
rimossi possono contenere solo ID e tipo. Eventi: created, updated,
removed_from_view; changed_fields descrive le proprietà variate.

401 token non valido; 403 scope o permessi insufficienti; 404 record
inesistente/fuori ambito; 410 cursore non valido o generazione superata;
422 filtro non valido; 429 limite richieste con Retry-After; 503 registro
non inizializzato. L'audit/last_used_at del middleware comune resta attivo
per gli accessi; non registra token o query string.

## Adattatori e proiezioni

| Scope (monitoring:{modulo}:read) | Dati realmente esposti |
|---|---|
| clients | ID, nome, attivo/archiviato, origine sito senza credenziali/query |
| projects | ID, nome, cliente, stato, contatori task autorizzate se scope tasks presente |
| tasks | titolo, progetto/cliente, tipo e parent, stato, priorità, date, ricorrenza, assegnatari/follower autorizzati, dipendenze visibili |
| calendar | meeting come task, ID evento Google/Teamleader, inizio/fine, cancellazione |
| holidays | date, nome, ricorrenza annuale |
| availability | intervallo indisponibilità e ID persona autorizzata, senza motivo |
| requests | oggetto, ID thread Gmail, stato, task collegata e contesto autorizzato; solo casella Luigi |
| inventory | unità assegnate, condizione, garanzia, nome/categoria articolo |
| comments | ID, task, autore autorizzato, timestamp; senza testo |
| notifications | notifiche task personali, tipo, data, lettura |
| services | catalogo associato ai clienti autorizzati, senza ADV/Ads identificati |
| documents | metadati categorie ordinarie/attestati destinati a Luigi, stato lettura; titolo generico per sicurezza |
| airmail | trasferimenti propri, stato, scadenza, data invio; non destinatario/link/file |
| video | job propri, stato e scadenza; non file o errori grezzi |
| smtp / smtp_tests | ID e stato dei job/test propri; niente dominio, casella, password o log |
| testing_sites | ID, stato, date delle richieste proprie; niente cartelle, DB o backup secret |
| wordpress | provisioning su cliente/progetto autorizzati, stato, progresso, date |
| figma | stato dell'analisi del design system su progetti autorizzati |
| ai_agency | stato, approvazione e date del job su progetto autorizzato |
| backups | ID, frequenza, stato, inizio/fine; senza percorsi |
| report_sync | ID, stato, dry-run, error_count, date |
| editorial | associazioni Social/Newsletter/SEO, cadenza e data modifica; nessun ADV |
| licenses | licenze digitali inventario, categoria e rinnovo registrato |
| password_summary | conteggio totale e rotazioni dichiarate delle credenziali create da Luigi nei propri vault autorizzati; nessun dato o ID di singola credenziale |

### Fonti e campi ancora non disponibili o parziali

- Le vecchie tabelle di fatture/abbonamenti sono state rimosse nella
  migrazione 2026_10_23_000000_remove_billing_tables. Nessuna nuova fonte
  contabile, nessuna chiamata Teamleader per fatture.
- Non c'è un registro locale verificato di scadenze DNS/SSL/hosting o
  manutenzioni, né uno storico job GitHub repository. Nessuna scansione,
  accesso remoto o test SMTP/Figma/GitHub introdotti. Sono consultabili
  i risultati dei job WordPress/testing/SMTP già registrati e le licenze.
- Non esporre il contenuto dei documenti, delle richieste, dei messaggi
  di progetto o delle credenziali. Nessun job riservato o file allegato.
- Calendario limitato agli eventi associati a progetti autorizzati;
  no URL privati meeting, organizzatori non verificati, deduplicazione
  cross-provider o filtro generale sugli indirizzi dei partecipanti.
  Richieste Gmail limitate a quelle associate a cliente/progetto
  autorizzati. Nessuna inventiva su prossime azioni, risposte o scadenze
  assenti. Calendario, task, progetti, rinnovi e pubblicazioni non hanno
  tutte le proprietà della specifica iniziale.
- L'editoria registra cadenze/associazioni; non esistono date di
  pubblicazione per ogni riga. I servizi ADV/Ads identificati dal nome, i relativi progetti e task
  sono esclusi; non si può garantire classificazione di nomi liberi
  ambigui. Per non-superadmin si limita ai propri incarichi editoriali.
- Le regole conservative escludono sottotask per non-superadmin quando
  non è possibile verificare l'intera catena di autorizzazioni; non
  inferiscono accesso a persone o record collegati.

## Acquisizione automatica

Lo scheduler registra il comando monitoring:capture in background, ma
l'esecuzione automatica è disabilitata per default. Solo dopo approvazione,
impostare MONITORING_CAPTURE_ENABLED=true. L'intervallo si configura con
MONITORING_CAPTURE_INTERVAL_MINUTES (default 5; valori ammessi 1, 2, 3,
4, 5, 6, 10, 12, 15, 20, 30, 60; valori invalidi ricadono su 5).
Per 60 minuti l'esecuzione avviene allo scoccare dell'ora. L'health
considera stale l'acquisizione oltre due intervalli, con soglia minima
di 5 minuti. Ricaricare la cache di configurazione dopo una modifica.
Senza una connessione dedicata attiva non acquisisce nulla.
Non modifica operazioni di scrittura esistenti, non blocca righe delle
tabelle di business, non lancia altri job, non effettua richieste esterne.
Lock di cache dedicato, withoutOverlapping, budget di circa 45 secondi
per acquisizione, transazione limitata alle tabelle monitoring. In caso
di fallimento il precedente stato valido rimane e health registra un
codice generico. L'esecuzione manuale esplicita del comando php artisan monitoring:capture
resta disponibile per una verifica autorizzata; il flag controlla lo
scheduler, non il comando manuale. Non eseguirla in produzione prima
dell'approvazione. Consultare docs/monitoring-predeploy.md per i risultati
e la procedura di rilascio/rollback.

Registro con ID crescenti, fingerprint dei permessi, hash HMAC dei campi
e tombstone senza contenuti precedenti. Gli eventi restituiscono la
versione corrente autorizzata, non il contenuto storico. Polling: si
possono perdere modifiche intermedie tra due acquisizioni. Lo snapshot
live paginato non è atomico: possibili replay e cambiamenti di membership
durante la paginazione; dopo invalidazione del cursore richiedere nuovo
snapshot. Il budget viene verificato tra record, non interrompe un
singolo SQL lento. Il percorso capture carica relazioni/contatori a blocchi da 200 record
e raggruppa le scritture. Il benchmark aggiornato SQLite/MySQL è in
docs/monitoring-predeploy.md; misurare volume/carico reale prima dell'attivazione. Il registro
cresce nel tempo: non è impostata una cancellazione automatica.
Il lock usa la cache configurata: su più worker serve cache condivisa.

## Feed email (disabilitato)

Nella scheda della connessione dedicata, Report email Dotta contiene
anteprima JSON (senza invio), stato trasporto e preferenza di abilitazione.
Destinatario fisso luigi.pistone@lu3g.it. L'anteprima e la modifica della
preferenza richiedono un amministratore superadmin, non il token di Dotta.
Per attivare in futuro sono necessarie due autorizzazioni esplicite:
preferenza della connessione e MONITORING_EMAIL_ENABLED=true nel
configurato ambiente autorizzato. Configurare MONITORING_EMAIL_FROM
(indirizzo aziendale @lu3g.it), MONITORING_SMTP_HOST, PORT, USERNAME,
PASSWORD tramite secret/config protetta (nomi completi MONITORING_SMTP_PORT,
MONITORING_SMTP_USERNAME, MONITORING_SMTP_PASSWORD). Il mailer dedicato non modifica quello esistente; richiede TLS.
Per usare un account aziendale già autorizzato nel Centro senza duplicare
la sua password, impostare MONITORING_SMTP_SOURCE=centro e il mittente
esatto in MONITORING_EMAIL_FROM. Il resolver legge in sola lettura
solo il mittente SMTP attivo corrispondente all'account autenticato,
con TLS obbligatorio (465 SMTPS o 587 STARTTLS). Con source=dedicated
è disponibile il trasporto separato via variabili dedicate.
Il comando monitoring:email-test richiede l'ID della connessione e
--preview-hash con l'hash SHA-256 di data e has_more dell'anteprima
JSON verificata. Accetta un solo tentativo per connessione, anche
quando entrambi i flag automatici restano false. Non viene schedulato.

Snapshot mattutino 08:00 Europe/Rome (massimo 100 record, has_more segnala
troncamento); eventi ogni ora (batch 100, cursore persistente); health
ogni ora al minuto 15 solo per errore/stale rilevanti. Oggetto fisso
[CENTRO MONITORING] con tipo/data, allegato centro-monitoring.json.
Deduplica per giorno/cursore/stato e fingerprint; retry al ciclo successivo
con attesa minima dopo errore. Se il processo termina dopo accettazione
SMTP ma prima del salvataggio del cursore, è possibile un duplicato
(l'SMTP non offre una transazione con il DB). Nessuna consegna reale
effettuata: test con trasporto simulato.

## Modifiche e rischi

File preesistenti modificati solo per registrare l'estensione:

- ApiConnectionController: scope dedicati e validazione incompatibilità
  con scope ordinari, solo sulle connessioni nuove/dedicate.
- DeveloperPortalController: guida monitoring; OpenAPI comune invariato.
- ApiConnectionPermissions e ApiConnectionsPanel: opzioni e sottopannello
  visibili soltanto per creazione general o connessione monitoring.
- routes/api.php e routes/web.php: nuovi endpoint.
- routes/console.php: nuovi scheduler isolati; quelli precedenti invariati.

Nuove tabelle: monitoring_capture_states (generazione e ultimo successo),
monitoring_capture_attempts (ultimo tentativo ed errore generico),
monitoring_records (hash), monitoring_events (registro incrementale),
monitoring_email_settings (preferenza disattivata),
monitoring_email_deliveries (deduplica, cursore e stato invio).
Nessuna alterazione di schema operativo. Le migrazioni sono nuove e sono
state eseguite esclusivamente nella DB di test in memoria. Nessun push,
deploy, modifica di impostazioni di produzione o invio reale.
