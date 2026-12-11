# Verifica pre-deploy Monitoring — 11 dicembre 2026

**Stato: locale; non pubblicato.** Gate di polling e trasporto email false.
Nessuna migrazione in produzione, configurazione reale, invio o push.
La verifica funzionale locale è superata; l'attivazione automatica richiede
una prova di carico su MySQL in staging e approvazione esplicita.

## Configurazione iniziale

Nuovo file config/monitoring.php, senza modifiche all'ambiente esistente:

| Variabile | Default | Effetto |
|---|---|---|
| MONITORING_CAPTURE_ENABLED | false | Consente il solo scheduler monitoring:capture se true |
| MONITORING_CAPTURE_INTERVAL_MINUTES | 5 | Frequenza cron (1, 2, 3, 4, 5, 6, 10, 12, 15, 20, 30, 60); invalidi -> 5 |
| MONITORING_EMAIL_ENABLED | false | Consente scheduling/trasporto email solo con abilitazione esplicita della connessione |

Il flag capture non modifica il comando manuale, eseguibile solo per
operazioni autorizzate. Gli scheduler precedenti rimangono invariati.
Non disattivare il cron generale del Centro. L'health marca capture stale
dopo due intervalli (minimo 5 minuti) e le sincronizzazioni esterne dopo
24 ore senza successo.

## Benchmark iniziale (prima dell’ottimizzazione)

Comando **solo in ambiente di test, SQLite :memory:**:

    php vendor/bin/phpunit tests/Performance/MonitoringCaptureBenchmarkTest.php

Il test verifica esplicitamente ambiente testing e database in memoria.
Fixture sintetica: 20 clienti, 40 progetti, 10 utenti, una connessione
con scope clients/projects/tasks, 250 e 1.000 task con assegnatari,
follower, dipendenze ogni quinta task dopo le prime 40, date e stati.
Per ogni volume: inizializzazione, rilettura senza cambiamenti, modifica
di dieci task. Nessuna connessione SMTP reale. Misure ottenute con
hrtime/getrusage/memory_get_peak_usage e listener SQL (solo contatori,
nessun valore di query nei risultati). Il tempo comprende il comando
completo e hash/eventi, esclude la preparazione fixture.

| Task | Fase | Durata ms | CPU ms | SQL ms | Query | Scritture monitoring | Picco PHP MiB |
|---:|---|---:|---:|---:|---:|---:|---:|
| 250 | Iniziale | 427,89 | 427,64 | 163,77 | 4.037 | 314 | 52,5 |
| 250 | Invariata | 371,79 | 371,66 | 147,42 | 3.415 | 2 | 52,5 |
| 250 | 10 variazioni | 394,23 | 393,98 | 154,26 | 3.445 | 22 | 52,5 |
| 1.000 | Iniziale | 2.038,63 | 2.037,34 | 1.178,09 | 14.424 | 1.064 | 52,5 |
| 1.000 | Invariata | 1.866,61 | 1.861,74 | 1.102,09 | 12.302 | 2 | 54,5 |
| 1.000 | 10 variazioni | 1.948,37 | 1.946,61 | 1.131,02 | 12.332 | 22 | 54,5 |

**Zero scritture SQL fuori dalle tabelle monitoring in tutte le sei
acquisizioni.** Il test ha verificato anche numero record, assenza di
duplicati nelle riletture, eventi delle dieci variazioni. 1 test, 22
asserzioni superate (circa 7,8 secondi complessivi).

Interpretazione: nel caso invariato da 1.000 task, il wall time locale
occupa circa lo 0,62% dei 300 secondi di intervallo; 12.302 query ogni
5 minuti equivalgono in media a circa 41 query/s, ma sono concentrate
nel ciclo. Questo è un costo significativo dovuto soprattutto alle
letture relazionali per record. Non è una misura della CPU o della
latenza MySQL/Plesk. A titolo illustrativo, 3 ms di latenza aggiuntiva
per query seriale equivalgono a circa 37 secondi supplementari: il
budget di 45 secondi potrebbe essere superato con dataset più grandi
o connessioni multiple. I risultati non coprono il volume reale o
tutti i 25 moduli contemporaneamente, né dimostrano l'assenza di lock
o rallentamenti su MySQL. Picco PHP include il framework/test runner.

**Criterio iniziale per autorizzare l'attivazione (vedere anche il benchmark aggiornato in fondo):** ripetere su staging MySQL
con volume rappresentativo autorizzato e scope effettivi (nessuna
copia indiscriminata di dati riservati), misurare p95 durata/CPU/SQL,
connessioni e latenza delle normali richieste in parallelo. Verificare
più cicli a 5 minuti, nessun errore/budget superato, assenza di
scritture operative, latenza operativa sostanzialmente invariata.
Obiettivo prudenziale p95 capture < 30 s, margine rispetto al budget
45 s. Se non soddisfatto, tenere false e valutare ottimizzazione
delle query/batching del solo monitoring prima dell'approvazione.

## Revisione dei sette file preesistenti

Diff verificato rispetto a HEAD, 7 file, 38 inserimenti / 5 rimozioni.
Le rimozioni sono sostituzioni di righe di registrazione/scope, non
eliminazioni di funzionalità.

| File | Modifica | Controllo |
|---|---|---|
| app/Http/Controllers/ApiConnectionController.php | Estende elenco e validazione scope general, rifiuta mix monitoring/ordinari | Scope ordinari ancora accettati, connessioni esistenti non convertibili |
| app/Http/Controllers/DeveloperPortalController.php | Guida e esempio monitoring | OpenAPI comune e guide precedenti invariati |
| resources/js/Components/ApiConnectionPermissions.vue | Opzione esplicita per creare connessione monitoring e scope modulo | Default general precedente invariato; validazione backend rifiuta mix |
| resources/js/Components/ApiConnectionsPanel.vue | Sottopannello email solo per connessione monitoring attiva | Nessuna variazione pannello connessioni ordinarie |
| routes/api.php | Quattro GET sotto /api/v1/monitoring | Route precedenti invariate, middleware autenticazione/rate limit comune |
| routes/web.php | OpenAPI dedicato e tre route amministrative email | Route preesistenti invariate |
| routes/console.php | Quattro scheduler monitoring dietro flag | I due gate false e cron */5; scheduler precedenti intatti |

Limiti residui: l'API amministrativa general_scopes contiene voci
aggiuntive (estensione intenzionale); le normali API pubbliche e loro
OpenAPI restano invariati. L'autenticazione comune registra accessi e
last_used_at, come prima; non è una mutazione dei record operativi.
Il polling produce variazioni osservate, non storico intraintervallo.
Le fonti mancanti restano null/unknown/not_configured; non si
ricostruiscono dati inesistenti. I record di testo libero possono
contenere dati inseriti manualmente: verificare la minimizzazione e
gli ambiti prima di consegnare i report. Nessuna garanzia di consegna
esattamente una volta via SMTP (possibile crash tra accettazione e DB).

## Rilascio (procedura futura, NON eseguita)

1. Ottenere approvazione esplicita per pubblicazione e migrazioni additive.
   Registrare SHA corrente di produzione e SHA del rilascio, controllare
   diff e stato dei backup esistenti. Prima del deploy verificare
   migrate:status sul server: se risultano migrazioni pendenti estranee
   alle due monitoring, fermarsi, perché lo script esegue migrate --force.
2. Preparare/testare staging, incluse le due nuove migrazioni, con
   MONITORING_CAPTURE_ENABLED=false, MONITORING_EMAIL_ENABLED=false.
   Validare configurazione cache condivisa e schema/index MySQL.
   Non inserire credenziali in Git. Non creare token reali né attivare email.
3. Solo con approvazione, creare commit dei file sorgente, aggiornare
   main senza force push seguendo AGENTS.md. Il workflow GitHub Actions
   Deploy production usa scripts/deploy-production.sh: compila in staging,
   manutenzione, checkout, copia asset con hash/manifest coerenti,
   migrate --force, cache, riapertura. Non versionare public/build.
4. Attendere esito conclusivo e controllare che il passo Deploy on Plesk
   non sia saltato. Controllare versione effettiva, route, migrazioni
   additive, configurazione effettiva (entrambi i gate false), navigazione
   preesistente e API legacy. Non eseguire schedule:run per una verifica:
   lancerebbe anche altri job del Centro. Usare schedule:list e
   verificare direttamente i flag (schedule:list elenca eventi anche
   se condizionalmente disabilitati).
5. In Impostazioni > Connessioni API, creare nuova general, scegliere
   «Configura monitoraggio Dotta (sola lettura)», nome dedicato, scadenza
   breve, solo scope monitoring:read e moduli necessari; delimitare
   clienti/progetti/persone, includere Luigi solo dove necessario.
   Non scegliere indiscriminatamente "Tutti". Il riferimento attivo è
   luigi.pistone@lu3g.it, soggetto ai permessi reali. Non cambiare il
   ruolo di Luigi per aggirare restrizioni. Nessun webhook, scope di
   scrittura o sito callback. Verificare che il token ordinario non
   acceda a monitoring e viceversa. Consegnare il token una sola volta
   tramite un canale sicuro, mai URL/email/log. Revoca da pannello.
6. Dopo ulteriore approvazione operativa e benchmark staging favorevole,
   inizializzare con php artisan monitoring:capture, verificare
   health/snapshot/events, e impostare MONITORING_CAPTURE_ENABLED=true
   e intervallo 5, rigenerare config:cache secondo il processo del
   server. Verificare più cicli reali con scope ristretto. Mantenere
   MONITORING_EMAIL_ENABLED=false e preferenza email disattivata.
7. Email è un'attivazione separata e successiva: anteprima senza invio,
   approvare destinatario unico, ambiti, mittente/trasporto dedicati,
   credenziali protette; solo allora abilitare entrambi i gate email.
   Non abilitare come effetto del deploy.

## Rollback (procedura futura, NON eseguita)

- Per fermare il monitoring, impostare entrambi i flag false, rigenerare
  cache di configurazione, disabilitare preferenza email e revocare
  esclusivamente i token monitoring se necessario; attendere che i job
  già avviati terminino, verificare lock e ultimi tentativi. Non fermare
  il cron globale o i worker operativi.
- Se necessario ripristinare codice: usare un revert mirato dei commit
  monitoring (mai reset/force push di main); verificare con il diff
  che non si annullino aggiornamenti di altri utenti. Rilanciare il
  workflow approvato, rigenerare asset e cache. Verificare che route
  e UI legacy funzionino e che gli scheduler monitoring non esistano
  nella versione ripristinata. Se il workflow fallisce lasciando
  manutenzione attiva, non riaprire fino a ripristino verificato.
- Le sei tabelle additive possono rimanere inerti senza influenzare il
  Centro. Non usare migrate:rollback generico: potrebbe annullare
  migrazioni di altri moduli e cancellare il registro. Una rimozione
  delle sole tabelle monitoring richiede un'autorizzazione separata e
  un backup. Nessuna ricostruzione di fonti mancanti. Se in futuro
  si reinstallano le tabelle lasciate intatte, prima controllare
  generazione, scope e connessioni revocate; nessun invio automatico.

## Esito dei test locali

- Suite Unit/Feature completa: 423 test, 3.830 asserzioni, tutti superati.
- MonitoringTest: 8 test, 115 asserzioni, tutti superati. Copertura:
  chiusura, riapertura, cancellazione, rilettura senza duplicati,
  deduplicazione email simulata, esclusione ADV, cliente/task fuori
  ambito, revoca/variazione permessi e cursore invalido, redazione
  campi riservati, stale/errore/fonte mancante, entrambi i gate
  scheduler disabilitati, configurazione intervallo e fallback,
  anteprima senza invio, assenza di mutazioni sui record operativi.
- Benchmark separato: 1 test, 22 asserzioni, superato.
- Build Vite: riuscita. git diff --check: nessun errore.
- git ls-files public/build: vuoto. Nessun file compilato versionato.
- Esito: preparazione locale verificata; non autorizza automaticamente
  rilascio, migrazioni, attivazione scheduler o invii.

## Aggiornamento: acquisizione in batch e staging MySQL

Ottimizzato esclusivamente il percorso capture. Nessuna modifica a
migrazioni, tabelle, indici, scheduler precedenti, interfaccia o contratti API.
I flag capture/email restano false; intervallo default 5 minuti.

- MonitoringCaptureBatch precarica assegnatari/follower per blocchi di
  200 ID autorizzati; filtra gli utenti come prima. Le dipendenze sono
  lette in gruppo con conteggio totale e join sulla query autorizzata,
  conservando l'ordine e l'esatta semantica SQL del blocco.
- Contatori progetti raggruppati per progetto; articoli inventario
  recuperati per i soli ID della pagina. Nessun accesso extra a record
  esclusi, nessun caricamento di contenuti sensibili.
- MonitoringRecords condivide il serializzatore; i percorsi API e email
  usano ancora il percorso per record. Capture passa le relazioni
  precaricate, senza query relazionali per singolo record.
- MonitoringCapture usa pagine keyset, legge gli ID precedenti e gli hash
  solo per la pagina corrente; upsert, eventi e rimozioni in gruppo.
  Mantiene hash HMAC, changed_fields, tombstone, transaction e controllo
  budget/permessi preesistenti.

Benchmark finale (stessa fixture documentata sopra, estesa a 5.000 task):
tempo end-to-end, memoria di picco PHP inclusa l'applicazione, numero SQL
e scritture. Confronto hash e verifiche evento fuori dagli intervalli
cronometrati. Le misure sono singole esecuzioni, non p95.

| DB | Task | Fase | Query totali | Tempo ms | CPU PHP ms | SQL ms | Picco PHP MiB | Scritture monitoring |
|---|---:|---|---:|---:|---:|---:|---:|---:|
| sqlite | 250 | initial | 77 | 48.47 | 48.47 | 8.60 | 54.5 | 8 |
| sqlite | 250 | unchanged | 71 | 31.49 | 31.44 | 5.46 | 54.5 | 2 |
| sqlite | 250 | ten_changes | 75 | 31.91 | 31.91 | 5.53 | 54.5 | 6 |
| sqlite | 1000 | initial | 108 | 107.39 | 107.32 | 25.48 | 54.5 | 11 |
| sqlite | 1000 | unchanged | 99 | 101.71 | 101.53 | 20.36 | 54.5 | 2 |
| sqlite | 1000 | ten_changes | 105 | 100.53 | 100.47 | 20.24 | 54.5 | 8 |
| sqlite | 5000 | initial | 308 | 534.31 | 533.99 | 165.25 | 54.5 | 31 |
| sqlite | 5000 | unchanged | 279 | 493.62 | 492.28 | 134.61 | 56.5 | 2 |
| sqlite | 5000 | ten_changes | 293 | 505.20 | 504.68 | 140.89 | 56.5 | 16 |
| mysql | 250 | initial | 77 | 122.05 | 55.66 | 77.18 | 52.5 | 8 |
| mysql | 250 | unchanged | 71 | 67.76 | 33.99 | 38.34 | 50.5 | 2 |
| mysql | 250 | ten_changes | 75 | 72.32 | 35.11 | 43.48 | 50.5 | 6 |
| mysql | 1000 | initial | 108 | 216.37 | 104.21 | 129.77 | 52.5 | 11 |
| mysql | 1000 | unchanged | 99 | 164.96 | 92.36 | 83.55 | 52.5 | 2 |
| mysql | 1000 | ten_changes | 107 | 170.12 | 93.99 | 87.85 | 52.5 | 10 |
| mysql | 5000 | initial | 308 | 889.99 | 420.59 | 522.74 | 52.5 | 31 |
| mysql | 5000 | unchanged | 279 | 838.88 | 464.36 | 426.24 | 54.5 | 2 |
| mysql | 5000 | ten_changes | 293 | 766.88 | 434.75 | 381.01 | 54.5 | 16 |

Zero scritture fuori dalle tabelle monitoring in ciascuna delle 18
acquisizioni finali. Parità verificata confrontando la serializzazione
per record e batch, hash persistiti e diff di eventi (creazione, modifica,
rimozione, dipendenze visibili/nascoste, progetto senza task, persone,
calendario, inventario, ruolo non-superadmin). Il benchmark confronta
tutti i clienti/progetti e 20 task campione per volume, verifica
esattamente 10 eventi e changed_fields per 10 aggiornamenti,
e zero eventi nei cicli invariati. Test benchmark SQLite e MySQL:
391 asserzioni ciascuno, passati. Suite completa: 424 test,
3.860 asserzioni superate.

### Staging MySQL isolato

MySQL Community Server 8.4.13, container temporaneo nel workspace Cloud,
porta vincolata a loopback, DB sintetico centro_monitoring_benchmark.
Non è il server Plesk e non è uno staging remoto esistente. Nessun dato
reale copiato, scheduler e email disabilitati, solo comando capture
manuale nel test. Il test verifica driver, APP_ENV=testing, DB/schema,
utente, loopback, assenza DB_URL e opt-in prima di RefreshDatabase.
Il benchmark MySQL usa una lista esplicita di migrazioni originali
pertinenti, inclusi indici task esistenti e entrambe le migrazioni
monitoring. La lista è nel test. Le prove di migrazione completa su DB
vuoto hanno incontrato due incompatibilità preesistenti:
- create_push_subscriptions_table: indice UNIQUE su colonna TEXT senza
  lunghezza (errore MySQL 1170);
- create_company_documents_tables: nome indice superiore a 64 caratteri
  (errore MySQL 1059).

Nessuna delle migrazioni preesistenti è stata modificata o sostituita.
La prova riuscita certifica il percorso clienti/progetti/task sullo
schema pertinente MySQL, non l'intera installazione MySQL da zero.
Per ripetere, predisporre esclusivamente un MySQL test dedicato con
database centro_monitoring_benchmark e utente monitor_bench, impostare
DB_CONNECTION=mysql, DB_HOST=127.0.0.1, DB_PORT, DB_DATABASE e credenziali
test, DB_URL vuoto, APP_ENV=testing, MONITORING_BENCHMARK_MYSQL=1,
MONITORING_CAPTURE_ENABLED=false e MONITORING_EMAIL_ENABLED=false.
Eseguire lo stesso file PHPUnit, con estensione pdo_mysql disponibile.
Non puntare mai a produzione: RefreshDatabase ricrea il DB sintetico.
SQLite resta la suite completa standard.

Esito: riduzione N+1 verificata (1.000 task invariati: 12.302 -> 99
query, circa -99,2%). 5.000 task MySQL in meno di un secondo nel test.
Resta da valutare carico concorrente, volumi/moduli effettivi e p95
sull'hosting reale prima di attivare: la prova locale non certifica
Plesk. I limiti del polling e del registro non cambiano. Nessun push,
deploy o invio effettuato; nessuna migrazione in produzione.

### Feed email paginato (formato 1.1)

Un solo messaggio per report: `centro-monitoring.json` è il manifest, non una
pagina dati. Contiene l'ID comune, data UTC, conteggi di tutti i moduli autorizzati
(inclusi quelli vuoti), elenco ordinato dei file, completezza, troncamento e
stato delle fonti. Ogni allegato elencato contiene lo stesso `report_id` e al
massimo 100 record. Consumare tutte le parti: il limite non è globale.
Le attività aperte in scadenza entro sette giorni (incluse quelle scadute)
precedono le altre aperte e quelle concluse; seguono i progetti e gli altri
moduli. Le proiezioni e gli ambiti delle API non cambiano. Il feed maschera
etichette con assegnazioni di credenziali riconoscibili; ciò non equivale a
una classificazione completa di qualunque testo libero. Le fonti esterne
non disponibili o non aggiornate sono separate dalla completezza delle
pagine del database Centro; nessun dato mancante viene ricostruito.

Gli eventi sono letti fino a un watermark fisso, in batch da 100, anche
quando un batch non ha record visibili. Il cursore persistente avanza
dopo accettazione SMTP di tutti gli allegati; i soli eventi non più
autorizzati possono essere scartati senza invio. Una mancata accettazione
mantiene il cursore precedente. Un'interruzione dopo accettazione SMTP
ma prima del salvataggio del cursore può produrre una ripetizione:
deduplicare per `event_id`. In caso di rifiuto per dimensione del messaggio,
non troncare il report: il tentativo fallisce e viene conservato il cursore.

### Accesso browser privato Dotta

`/monitoring/dotta` è un portale separato: non autentica un account Centro e
non crea né conserva token Sanctum. La configurazione
`MONITORING_DOTTA_CONNECTION_ID` identifica esclusivamente la connessione
Monitoring definitiva; la connessione, il proprietario attivo, l'utente di
riferimento, gli scope e i permessi effettivi vengono verificati a ogni lettura.
Le quattro operazioni usano gli stessi handler e filtri Monitoring, senza
modificare le API Bearer. La pagina non include il layout o navigazione Centro.

Il proprietario della connessione, autenticato normalmente in Centro, apre
`/monitoring/dotta/setup`, conferma la password Centro e sceglie una password
Dotta distinta di almeno 20 byte. Il solo hash, la versione e l'ID connessione
sono salvati atomicamente in `storage/app/monitoring-dotta/credential.json`
(directory 0700, file 0600), non pubblica e fuori dai dischi serviti via web.
La credenziale può essere cambiata o revocata dalla stessa pagina. Non passare
password via URL, repository, log, CLI o email.

Cookie dedicato Secure, HttpOnly, SameSite Strict, limitato al percorso del
portale; sessione server-side in cache con 30 minuti di inattività e 8 ore
massime. La revoca/scadenza della connessione, cambi di permessi o di password,
logout e pulizia della cache invalidano la sessione. Il form usa CSRF; le
richieste di login e lettura sono limitate. Il flusso Dotta non concede alcuna
autorizzazione nelle altre aree di Centro (un eventuale login Centro preesistente
rimane indipendente). Nessun dato viene memorizzato in localStorage.

Il browser può conservare il cursore tramite il JSON restituito; il portale
mantiene il cursore nella memoria della scheda mentre è aperta. Il pulsante
"Eventi da questo snapshot" usa il watermark dello snapshot dello stesso
modulo. WebMCP è opzionale e registra quattro strumenti di sola lettura solo
in browser che espongono la relativa API; non c'è un server MCP pubblico.

Produzione: `MONITORING_EMAIL_ENABLED=false`, impostazione di invio della
connessione disabilitata; `MONITORING_CAPTURE_ENABLED=true`,
`MONITORING_CAPTURE_INTERVAL_MINUTES=5`. Nessuna nuova migrazione richiesta.
