# Copertura Centro AI

La ricerca consulta il database di Centro su richiesta e restituisce pagine da 25, 50 o 100 record. Le autorizzazioni si valutano prima di cercare, filtrare o aprire una scheda. Valgono il modulo concesso, il ruolo attuale del proprietario, gli ambiti cliente/progetto e gli eventuali vincoli su utente e partecipazione. I collegamenti restano nel portale privato e ogni apertura ricalcola l'accesso. Il registro incrementale continua a usare l'acquisizione condivisa.

## Inventario delle sezioni

| Sezione | Consultabile nella versione locale | Mancante o escluso |
|---|---|---|
| Dashboard | I dati sottostanti coperti da progetti, task, richieste, calendario e stato fonti | Widget, personalizzazioni e riepiloghi specifici della dashboard |
| Clienti | Ricerca per nome, ragione sociale, ID e partita IVA, scheda con dati fiscali e recapiti già presenti, filiali e cliente principale visibili, collegamenti a contatti, progetti, task, richieste e documenti di progetto autorizzati | Note libere |
| Progetti | Nome, cliente, stato, contatori dei task visibili, task con scadenza, richieste, fasi già salvate con attività collegate e documenti di progetto | Messaggi, descrizioni libere e contenuti binari Drive. Le integrazioni WordPress e Figma espongono solo lo stato operativo |
| Task | Stato, priorità, ricorrenze, scadenze, assegnatari e follower consentiti dalla connessione, dipendenze autorizzate con link e indicazione di blocco | Testi liberi, contenuto degli allegati, collegamenti esterni e assegnatari fuori dall'ambito utenti. Una dipendenza non autorizzata resta anonima |
| Richieste clienti | Oggetto, stato, aggiornamenti e collegamenti quando cliente e progetto sono entrambi autorizzati, con la casella del proprietario. Richieste parziali o senza associazioni con consenso separato | Richieste di altre caselle, corpo messaggi, allegati, accesso alla casella e credenziali Gmail |
| Calendario | Riunioni autorizzate, periodi, stato e fonte, festività e indisponibilità approvate | Calendari e riunioni esterni oltre le informazioni già importate, token e link privati |
| Documenti | Titolo, categoria, anno, formato, dimensione e stato di lettura dei documenti aziendali ammessi per destinatario. Metadati dei file e delle risorse di progetto collegati al cliente o progetto | Contenuto, URL di storage, versioni, contenuto Drive, documenti del personale come compensi, contratti e documenti d'identità, messaggi e gruppi aziendali |
| Password | Conteggio aggregato di rotazioni dichiarate nelle raccolte ammesse | Vault e singoli elementi, password, URL di accesso, token, codici, hash e metadati dei segreti |
| Preferiti | — | Preferenze e collegamenti personali |
| Strumenti | Stato delle proprie operazioni Airmail, conversioni video, SMTP, test SMTP e cancellazione di siti di test secondo i ruoli | File, cronologia integrale, indirizzi tecnici, configurazioni, identificativi esterni e risultati contenenti segreti |
| Assenze | Fasce di indisponibilità approvate visibili all'agente | Motivi, note, documenti giustificativi, presenze complete, report amministrativi e rettifiche |
| Social, Newsletter, SEO | Cliente, servizio, cadenza, responsabile autorizzato e ultimo task completato visibile e attività per cliente e servizio | Calendario editoriale esterno, note e link privati |
| ADV | — | ADV/Ads rimane escluso secondo il vincolo precedente |
| Notifiche | Stato e tipo delle proprie notifiche legate a task autorizzati | Altri tipi e messaggi completi |
| Utenti | Nomi di assegnatari e follower già autorizzati nella scheda task. Rubrica operativa con nome, funzione, reparto, divisione e telefono aziendale per gli utenti compresi nell’ambito e con i permessi di amministrazione richiesti | Informazioni personali e contrattuali, credenziali |
| Agenzia AI | Stato delle lavorazioni collegate a progetti autorizzati | Prompt, contenuti, risposte integrali, istruzioni private e segreti |
| Inventario | Dotazioni assegnate, condizione e garanzia, metadati e scadenza delle licenze | Inventario completo, acquisti e chiavi di licenza |
| Impostazioni | Stato dei backup e della sincronizzazione per i ruoli abilitati | Configurazione, log attività, accessi, dati di integrazione, dump, impostazioni email e credenziali |
| Profilo e AI Monitoring | Consultazione attraverso il portale privato e MCP | Dati personali del profilo, amministrazione delle connessioni e scritture da parte degli agenti |

## Consenso e verifica

I dettagli delle risorse già concesse usano gli stessi ambiti per modulo e record. Documenti di progetto, contatti, fasi e rubrica richiedono rispettivamente `monitoring:project_files:read`, `monitoring:client_contacts:read`, `monitoring:project_sections:read` e `monitoring:team_directory:read`. Le connessioni esistenti li ricevono solo dopo una concessione esplicita, anche per Dotta legacy. Le fasi sono lette da quelle già salvate, senza creare fasi predefinite.

L'estensione mantiene i limiti di visibilità Monitoring dove sono più stretti di Centro, per esempio per i non superadmin nei progetti e task. La tabella descrive le differenze ancora da colmare e le esclusioni di riservatezza. La copertura attuale non equivale a una replica completa di tutte le schermate Centro.

## Estensione locale del 12 dicembre

Portale, WebMCP, MCP remoto e API Monitoring condividono snapshot, dettaglio, eventi e health. I permessi seguenti sono facoltativi per ogni singola connessione. Il salvataggio delle autorizzazioni può richiedere un nuovo consenso. Per i client privi di MCP resta il portale con login dedicato e rinnovo già previsto.

| Ambito | Criteri e limiti |
|---|---|
| `monitoring:ongoing:read` | Continuative senza progetto, solo assegnate o seguite dal proprietario, con ambito tutti i progetti. Per quelle senza cliente serve anche tutti i clienti. |
| `monitoring:subtasks:read` | Sottoattività aggiuntive per partecipazione diretta o al padre. Richiede anche il modulo di origine. I figli di progetto già visibili ai superadmin restano in Task. |
| `monitoring:unlinked_requests:read` | Casella propria e ruolo abilitato. Una relazione mancante richiede ambito completo per quella dimensione. |
| `monitoring:drive:read` | Nome, dimensione e date degli allegati del Drive configurato, con permesso Strumenti e accesso al modulo e al record padre. Nessun download o percorso privato. |

Il filtro `period=active` verifica la sovrapposizione delle date pianificate, `period=due` considera la scadenza. La data pianificata non prova le ore realmente lavorate. I meeting restano in Calendario. Il filtro `person` cerca assegnatari per nome o ID tra quelli autorizzati. I filtri `task_id` e `parent_id` permettono di navigare le relazioni. La data di lettura è `generated_at`, l'ultimo aggiornamento della fonte è `last_activity_at` se disponibile.

**Dato mancante.** Centro salva i singoli task e le regole ma manca una chiave stabile della serie. Nessuna proiezione viene generata o conteggiata. Le schede editoriali derivano dagli aggiornamenti servizio e dai task collegati. Non risulta un calendario editoriale separato nelle tabelle esaminate.

**Collegamento alla fonte.** Contenuti binari Drive, riepiloghi specifici della dashboard, storico completo strumenti e altre viste non integrate restano fuori. I dettagli liberi possono contenere segreti e sono esclusi. Le schede documento non segnano aperture o letture.

**Autorizzazione.** La visibilità resta limitata all'intersezione tra ruolo, moduli, selezioni di record e partecipazione. Un modulo negato restituisce 403 in ricerca. Per un singolo record il 404 è uguale per assenza e accesso negato. Per fonti non inizializzate il portale segnala indisponibilità. I campi vuoti vengono indicati come dati assenti.

## Uso diretto dal Dot

La ricerca legge Centro su richiesta. Chiamare lo strumento snapshot con il modulo e i filtri necessari. Per aprire una scheda, passare entity_type ed entity_id a item come type e id. Ogni voce di `details.related` è un insieme di parametri per una nuova ricerca paginata. Descrive un percorso disponibile, senza anticipare se ci saranno risultati. Le autorizzazioni vengono ricalcolate a ogni passo.

- `parent_client_id` cerca le filiali verificando anche la capogruppo.
- `section_id` richiede accesso alle fasi e controlla la corrispondenza del progetto.
- `service_id` insieme a `client_id` richiede una scheda editoriale autorizzata.
- `recurring=1` seleziona attività già salvate con ricorrenza attiva. Le attività semplicemente previste non generano risultati.
- Nei risultati esterni controllare `sources`. Un elenco vuoto con sincronizzazione obsoleta, ignota, in errore o assente non garantisce che la fonte remota sia vuota. Drive resta limitato ai metadati locali. Nessuna lettura dei file remoti o verifica degli ACL remoti.

Per i controlli periodici conservare il cursore per agente e insieme di moduli. Dopo la prima lettura usare events con events_cursor, poi memorizzare next_cursor dopo aver elaborato ciascuna pagina. Continuare finché has_more è vero. Il cursore riguarda i moduli e non i filtri di ricerca. Se scade, inizializzare una nuova lettura. Le pagine di eventi caricano i record visibili e le loro relazioni in batch. Una richiesta senza nuovi eventi evita le query sui moduli.

## Dipendenze conservate

Il registro incrementale richiede ancora monitoring:capture. La sua rimozione richiederebbe una fonte alternativa affidabile anche per cancellazioni e revoche. I portali restano disponibili per connessioni browser esistenti e per Dotta legacy. Per dismetterli verificare prima l’uso di ciascuna connessione, migrare i proprietari con consenso e provare i loro controlli pianificati. Le API Bearer legacy rimangono separate da OAuth. Le email restano disattivate. Nessuna modifica alle configurazioni di produzione o al calendario dei job.

La scelta Solo MCP vale per le nuove connessioni. Il campo password_hash vuoto blocca l’accesso tramite password e non equivale a una password vuota valida. Impostare una password dedicata abilita il portale e invalida le precedenti autorizzazioni. Il rinnovo OAuth resta soggetto alla scadenza, alla revoca e ai permessi effettivi. La selezione di tutti i moduli non estende le selezioni di clienti, progetti o altri utenti.
