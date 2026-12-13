# Centro AI — collegare gli agenti

**Stato:** implementazione locale, da approvare prima della pubblicazione.
Nessuna modifica o migrazione in produzione, nessun invio email.

## Collegare un agente (dopo il deploy)

1. Accedere al Centro con il proprio account attivo. Da **Profilo → Sicurezza →
   Centro AI**, oppure `/monitoring/ai`, aprire la gestione.
2. Assegnare un nome univocamente riconoscibile, una scadenza (massimo un anno),
   i moduli di lettura, i clienti/progetti specifici o l'opzione esplicita
   "tutti consentiti". Se nessun ambito è indicato, non vengono concessi
   clienti o progetti. Gli ambiti sono sempre intersecati con i permessi e
   le appartenenze effettive del proprietario. I metadati degli altri utenti
   non sono concessi per default; solo un superadmin può esplicitamente
   autorizzare il team nei moduli che già lo prevedono.
3. Lasciare selezionato **Solo MCP con OAuth** per usare un Dot o un client
   compatibile. Confermare con la password del proprio account esclusivamente nel
   Centro. Copiare l’URL del server. L’agente non riceve la password.
4. Per abilitare anche il portale privato, deselezionare Solo MCP in creazione
   oppure impostare una password agente nella modifica della connessione.
   Usare 20–72 byte e una password diversa da quella del Centro.
   Il portale è disponibile su `/monitoring/ai/agents/{uuid}`.
   Il portale non crea una sessione utente Centro. Cookie distinto Secure,
   HttpOnly, SameSite Strict, path per agente, inattività 30 min e massimo 8h.
   Snapshot, eventi, health e dettagli usano i filtri/paginazione Monitoring.
   WebMCP è disponibile solo se il browser espone l'API compatibile.
5. **MCP:** nel client compatibile inserire
   `https://centro.lu3g.com/monitoring/ai/mcp` come server remoto Streamable HTTP
   con OAuth. Il client deve supportare discovery, registrazione dinamica pubblica
   (RFC 7591), authorization code + PKCE S256, refresh token e redirect URI
   registrato esattamente. Scegliere una connessione propria nella schermata
   di consenso autenticata del Centro; controllare nome client, indirizzo di
   ritorno, ambiti e scadenza. Il client deve custodire i token nella propria
   memoria/archivio sicuro. Non deve ricevere password Centro o password agente.
   Non usare connessioni che richiedono di incollare il Bearer in un URL.
6. Per cambiare nome/ambiti/scadenza o password, aprire la connessione nella
   gestione; il salvataggio invalida i grant precedenti. Revoca definitiva
   elimina i grant e blocca browser e MCP. Una modifica dei permessi/ruolo
   o disattivazione dell'utente blocca le richieste successive; per riabilitare
   una sessione non basta riutilizzare il vecchio token: nuovo consenso/login.

La connessione Dotta attuale **rimane separata e funzionante** su
`/monitoring/dotta` e `/monitoring/dotta/setup`, senza migrazione automatica
delle credenziali o della cronologia. Le API Bearer Monitoring precedenti
restano identiche. Le nuove connessioni non creano token Sanctum, non utilizzano
un utente Centro impersonato e non possono autenticare API ordinarie.

## MCP e OAuth

- Trasporto stateless Streamable HTTP, POST JSON-RPC, risposte JSON,
  GET/DELETE 405 (nessuno stream SSE persistente), versioni negoziate
  2025-03-26, 2025-06-18, 2025-11-25.
- Tool: `centro_monitoring_snapshot`, `centro_monitoring_events`,
  `centro_monitoring_health`, `centro_monitoring_item`. Annotazioni read-only,
  nessuno strumento di modifica o generico.
- Discovery RFC 9728: `/.well-known/oauth-protected-resource/monitoring/ai/mcp`.
  Discovery authorization server RFC 8414:
  `/.well-known/oauth-authorization-server/monitoring/ai/oauth`.
- Scope minimo `monitoring:read`: consenso alla connessione scelta; scope
  specifici `monitoring:{modulo}:read` restringono ulteriormente il grant.
  Resource binding al solo endpoint MCP; redirect URI HTTPS (HTTP loopback
  consentito per client locali); PKCE obbligatorio; codice monouso 5 minuti;
  access token 10 minuti (mai oltre scadenza connessione); refresh ruotato,
  monouso, durata famiglia massima 30 giorni per default o scadenza connessione, senza
  ampliamento di scope. Replay di un refresh consumato invalida la famiglia.
  Token/revoke via POST, segreti memorizzati come hash; niente segreti nei log.
- Metadati accessi: ID connessione, canale, operazione fissa, esito HTTP,
  timestamp; l'ultimo accesso è visualizzato nella gestione. Nessun payload,
  query, record, token, codice, password o indirizzo IP nei nuovi log.
- TLS obbligatorio in produzione, limitazione richieste, CSRF su form proprietario
  e browser, nessuna sessione Centro elaborata sui flussi macchina, risposta
  di dati no-store. Non è una certificazione formale OAuth/MCP.

### Compatibilità verificata

SDK Python MCP ufficiale **1.29.0**, usando un server HTTP locale e un DB
sintetico: discovery, DCR, PKCE, consenso tramite login proprietario,
initialize (2025-11-25), list tools, chiamata dei quattro tool e rinnovo automatico
dopo scadenza simulata del token accesso. Test riproducibile in
`tests/Support/ai-monitoring-sdk-smoke.py` (esclusivamente loopback e database
di test in /tmp/centro-ai-sdk). Nessuna verifica con client commerciali:
ChatGPT, Claude o altri potrebbero richiedere capacità, modalità OAuth,
registrazione preconfigurata o politiche di accesso diverse. Non promettere
compatibilità fino a una prova effettiva con ciascun client.

## Acquisizione e limiti

Il comando esistente `monitoring:capture` continua a servire Dotta.
Per i nuovi agenti c'è **una sola acquisizione per proprietario** sulla
unione di moduli e ambiti autorizzati (non una per agente).
Riusa paginazione e hash delle proiezioni di Monitoring; snapshot e dettagli
sono letti live dai medesimi query builder. Le letture degli eventi filtrano
nuovamente la visibilità effettiva per ogni agente. ID cursori criptati e
vincolati a connessione/scope/generazione; non riutilizzabili tra agenti.
La paginazione degli eventi filtra gli ID autorizzati prima di calcolare has_more;
gli ID evento sono pseudonimi stabili per agente, non sequenziali condivisi.
Le righe rimosse che non possono essere ricontrollate in ambito vengono
omesse dal nuovo feed (nessuna prova di visibilità corrente); `changed_fields`
è vuoto per i nuovi agenti per non rivelare metadati fuori ambito da una
proiezione condivisa. Un cambio dell'unione o della visibilità del proprietario
richiede nuova baseline e invalida i cursori precedenti; non si ricostruisce
lo storico mancante. Il feed legacy Dotta non cambia. L'acquisizione mantiene
il budget esistente; i proprietari vengono ordinati per tentativo meno recente.
Carico e latenza in presenza di molti proprietari vanno misurati sull'hosting
reale (non garantire il completamento di tutti entro cinque minuti).

Non sono acquisiti dati aggiuntivi esterni. ADV/Ads e campi riservati esclusi
come prima. Non viene creato un mailer, né sono programmate email per agenti;
in produzione mantenere `MONITORING_EMAIL_ENABLED=false` e capture attiva a 5m.

## Diff, database e deploy

Nuove tabelle, senza modifiche alle tabelle operative:
- `ai_monitoring_owners`: una chiave acquisizione separata per proprietario.
- `ai_monitoring_connections`: nome, owner, scope/policy, hash password,
  versione, scadenza, revoca, ultimo accesso.
- `ai_monitoring_oauth_clients`: client pubblici e URI registrati.
- `ai_monitoring_grants`: digest dei grant, scadenza, famiglia e contesto minimo.
- `ai_monitoring_access_logs`: metadati accessi senza segreti.

La migrazione nuova `2026_12_11_000300_create_ai_monitoring_tables` si aggiunge
alle due Monitoring già esistenti. Riutilizza le tabelle Monitoring di
acquisizione con nuove chiavi proprietario; nessuna modifica schema esistente.
Il diff dei file esistenti è limitato a MonitoringAccess, MonitoringRecords,
MonitoringCapture, CaptureMonitoring, MonitoringController, routing, template
Dotta riutilizzato, link nel profilo. Nessuna modifica alle API ordinarie,
mailer, permessi/ruoli, scheduler o asset compilati versionati.

Prima di pubblicare: approvazione esplicita, backup verificato, preflight
migrazioni (solo la nuova, eccezioni storiche Orchestrator già note), verifica
TLS e URL canonico OAuth sul Plesk, completamento del deploy ordinario, verifica
login proprietario e portal guest, prova distinta di un collegamento MCP
HTTPS autorizzato senza inviare dati a clienti non approvati; misura del carico.
Il rollback deve ripristinare i sorgenti precedenti e, solo se autorizzato,
rimuovere la nuova migrazione: il suo down elimina esclusivamente righe
Monitoring con capture_id presenti nella nuova mappa e poi le cinque tabelle.
Non toccare le chiavi Dotta, gli eventi legacy o le tabelle operative.
Definire prima della messa in esercizio una politica di retention per i
nuovi log/grant; nessuna cancellazione automatica di storico implementata.


## Esiti delle verifiche pre-deploy

- Suite SQLite completa: 434 test; test mirati comprendono isolamento tra
  proprietari, sessioni indipendenti, scope e filtri, 103 record in due
  pagine, rifiuto del cursore altrui, eventi fuori ambito esclusi anche dal
  calcolo di has_more, revoca, sospensione, scadenza, PKCE errato, scope OAuth
  non ampliabili, rinnovo e replay. Suite Dotta e Monitoring legacy incluse.
- Build frontend: riuscita; nessun artefatto compilato versionato.
- MySQL 8.4 isolato: installazione delle due migrazioni Monitoring e della
  nuova migrazione AI verificata; rollback selettivo della nuova migrazione
  verificato conservando la riga Monitoring legacy.
- La suite MySQL da database completamente vuoto è bloccata da una migrazione
  storica estranea, `2026_06_19_000500_create_push_subscriptions_table`:
  MySQL 8.4 rifiuta l'indice univoco su colonna TEXT endpoint (errore 1170).
  Nessuna correzione alla migrazione ordinaria: il test MySQL completo va
  ripetuto in staging con schema già migrato compatibile con MariaDB di
  produzione. Il test isolato della nuova migrazione non equivale alla suite.
- SDK MCP 1.29.0: prova di interoperabilità su HTTP loopback riuscita, inclusa
  rotazione del token. Prova HTTPS e client proprietari rimangono da validare
  su ambiente autorizzato, non in questa fase locale.

## Verifica finale MariaDB 10.5.29 (11 dicembre 2026)

- Un'installazione da schema vuoto su MariaDB 10.5.29 si blocca nella migrazione
  storica `2026_06_19_001000_create_company_documents_tables`: nome indice
  `company_document_group_company_document_id_document_group_id_unique`
  superiore a 64 caratteri (1059). Non modificata.
- Per isolare Monitoring è stato materializzato uno schema di fixture senza
  dati reali a partire dalle colonne/indici dello schema migrato SQLite,
  con nomi compatibili nella sola fixture. Non è un dump della produzione
  né una prova di tutte le migrazioni storiche. La nuova migrazione è stata
  applicata realmente su MariaDB.
- Rilevata e corretta la semantica MariaDB 10.5 dei primi TIMESTAMP non nulli
  (ON UPDATE implicito): le scadenze della nuova migrazione usano DATETIME.
  Nessuna modifica a migrazioni storiche o tabelle operative.
- Suite Monitoring su fixture MariaDB: 21 test, 492 asserzioni superate;
  regressione SQLite: 436 test, 4207 asserzioni. Test email con ID generati,
  non assunzione errata di contatore AUTOINCREMENT ripristinato al rollback.
- 7 proprietari, 19 connessioni nuove, Dotta sintetica separata, 1500 task:
  8 acquisizioni totali (non 19), baseline 1.371 ms / 843 query / 36 MiB,
  incrementale 1.049 ms / 840 query / 36 MiB, nessun errore.
- 18 agenti simultanei più Dotta, 54 pagine, 4500 letture di task, ambiti
  esatti. Dopo aver riusato la serializzazione batch solo nelle nuove
  connessioni: 4,04 s complessivi, p50 460 ms, p95 2871 ms, massimo 3303 ms
  (prima 20,39 s, p95 14508 ms). Fixture locale, non benchmark hosting.
- Revoca concorrente: 1 agente rifiutato e 17 altri ancora autorizzati.
- SDK MCP ufficiale: quattro tool, OAuth e rinnovo su MariaDB; due richieste
  contemporanee con stesso refresh: una accettata, una rifiutata, famiglia
  revocata. Il termine di 30 giorni è fissato al consenso originario;
  accessi e refresh non oltrepassano il termine (o la scadenza connessione).
  Nuovo consenso manuale necessario, senza ricreare la connessione.

### Esito del preflight di produzione (sola lettura)

Il workflow di verifica ha raggiunto il controllo dell'indice composito
`company_document_group(company_document_id, document_group_id)`: le migrazioni
storiche risultavano registrate e l'unica nuova migrazione candidata era quella
AI; le colonne richieste erano presenti, ma non risulta l'indice univoco
composito equivalente atteso. Esito **bloccante** (uscita 7).
Nessun backup, migrazione, deploy o modifica di dati/indici in produzione
eseguiti in questa fase; non si è corretta la migrazione storica.

### Rilascio controllato del 11 dicembre 2026

Eccezione specifica autorizzata e verificata in sola lettura; vedere il
documento separato `docs/anomalia-indice-company-document-group.md`.
Backup privato verificato, unica nuova migrazione eseguita sul database
MariaDB 10.5.29. Verificato portale Dotta, confini HTTP 401 delle API
preesistenti, login richiesto per gestione agenti, metadata OAuth
HTTPS, PKCE e refresh. Una transazione sintetica con ambiti vuoti,
interamente annullata senza credenziali persistenti, ha verificato
scambio codice, quattro strumenti, rinnovo e rilevamento replay.
Nessun dato operativo letto dal test sintetico e nessuna email inviata.

### Opzione «Ricorda agente fino a revoca»

Il proprietario può selezionarla esplicitamente nella schermata privata di
consenso OAuth per il client e la connessione scelti. Non è preselezionata né
può essere imposta dal client tramite discovery, parametri URL o refresh.
Senza opzione, resta valido il limite di 30 giorni. Con opzione, non occorre
ripetere il consenso ogni 30 giorni: la famiglia di refresh resta rinnovabile
fino a revoca o alla scadenza già configurata della connessione, senza
prolungarla né ampliare gli ambiti. I token di accesso durano al massimo 10
minuti; refresh ruotato, monouso, hash server-side, rilevamento replay e verifica
dell'identità e dei diritti effettivi a ogni accesso e rinnovo restano invariati.
Revoca, modifica della connessione/permessi o disattivazione invalidano il
grant. Le autorizzazioni già emesse non cambiano: occorre un nuovo consenso
per scegliere l'opzione. Nessuna migrazione o modifica alle sessioni web
ordinarie, al portale Dotta o alle sessioni browser Monitoring.

### Ricorda agente nel browser (incluso Dotta)

L'opzione esplicita, non preselezionata, è disponibile anche nel login
privato browser. È distinta dal consenso OAuth e dalle sessioni ordinarie
Centro. Due cookie dedicati, cifrati dal middleware Laravel, Secure,
HttpOnly, SameSite Strict e limitati al percorso del singolo portale:
un accesso massimo 10 minuti e una credenziale persistente di rinnovo.
Il browser può rinnovarsi automaticamente sia all'apertura del portale sia
durante una lettura, fino a revoca o alla scadenza configurata. La credenziale
persistente non è mai esposta a JavaScript o URL, è memorizzata solo come
digest server-side e ruotata in transazione a uso singolo; un replay revoca
la famiglia. Per Dotta il controllo include versione del file credenziale,
connessione, utente di riferimento, proprietario e permessi effettivi.
Il logout del portale revoca la famiglia corrente; la revoca della connessione,
la rotazione della credenziale o i cambi di permesso invalidano gli accessi.
I browser non ricordati mantengono il comportamento preesistente.
Nessuna nuova tabella o migrazione: tipi di grant browser dedicati nella
tabella Monitoring esistente. Nessun cambiamento a sessioni Centro o OAuth.
