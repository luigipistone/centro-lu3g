# Deploy della scadenza opzionale di AI Monitoring

## Evidenze disponibili

- Il commit `266e9cdb` coincide con `origin/main` e con la revisione registrata dall’ultimo deploy verificato. Il job [Deploy su Plesk](https://github.com/luigipistone/centro-lu3g/actions/runs/48828676592/job/150136795487) riportava `Nothing to migrate`.
- Rispetto alla revisione pubblicata, il candidato aggiunge un solo file di migrazione, `2026_12_11_000400_allow_ai_monitoring_without_expiration.php`. I file delle migrazioni già versionate risultano identici.
- La nuova migrazione cambia solo la nullabilità di `expires_at` nelle tabelle `ai_monitoring_connections` e `ai_monitoring_grants`. Le colonne restano `DATETIME`.
- Il confronto con i log di produzione è in sola lettura. La conferma del registro attuale richiede una connessione al database di produzione con permessi di lettura. Il backup verificato in questa sessione proviene da staging.

## Prova in staging

MariaDB 10.5 con schema isolato e dati sintetici. Il dump è stato verificato con SHA-256 e ripristinato in un secondo database. Il confronto delle righe di connessioni, grant e registro migrazioni con l’originale è risultato identico.

| Prova | Risultato |
|---|---|
| Applicazione della sola nuova migrazione | Righe identiche, comprese due date di connessione (attiva e scaduta) e una data di grant |
| Rollback selettivo con sole date | Righe identiche, colonne nuovamente `NOT NULL` |
| Rollback selettivo con una connessione a `NULL` | Rifiutato dal controllo iniziale. Connessione, date, schema e registro migrazioni conservati |
| Rollback selettivo con connessione e refresh grant a `NULL` | Rifiutato dal controllo iniziale. Entrambe le righe conservate integralmente |

I file della prova sono in `/tmp/centro-ai-rollback.Wysn2E`. Il container temporaneo è stato arrestato.

## Procedura per la finestra di deploy

1. Confermare la revisione live e il candidato. Leggere il registro `migrations` con un account in sola lettura e confrontarlo con l’elenco completo dei file del candidato. Verificare che l’insieme delle pendenti sia esattamente composto da `2026_12_11_000400_allow_ai_monitoring_without_expiration`. Le tre registrazioni storiche di Orchestrator e l’indice storico di `company_document_group` vanno verificati secondo il preflight già documentato. Fermare il rilascio se emerge un altro scostamento.
2. Verificare nome, tipo, nullabilità e indici di entrambe le colonne `expires_at`. Rilevare numero di righe e impronta delle coppie `(id, expires_at)` e `(digest, expires_at)` ordinate, senza esporre righe o digest delle credenziali nei log. Controllare spazio disco, durata prevista dell’ALTER e acquisire il lock di deploy.
3. Nella finestra autorizzata, limitare le scritture sulle connessioni e sui grant durante il confronto. Creare un backup privato del database con il servizio Centro. Verificare esito, dimensione, checksum e completamento del dump. Ripristinarlo in un database separato autorizzato per quel backup e confrontare conteggi, registro migrazioni e impronte delle scadenze. Usare un contenitore o ambiente con accesso ristretto e le stesse tutele della produzione. Il backup di staging sintetico non sostituisce questo passaggio.
4. Mettere in servizio il candidato e applicare esclusivamente il file previsto secondo la procedura di deploy controllata. Durante la migrazione, tenere sospese le scritture di connessioni e grant per evitare corse con login, rinnovi o modifiche.
   ```sh
   php artisan migrate --force --no-interaction --path=database/migrations/2026_12_11_000400_allow_ai_monitoring_without_expiration.php
   ```
5. Confrontare impronte e conteggi prima di riaprire le scritture. Verificare lo storico migrazioni, i due `DATETIME` ora nullable, portale, login, OAuth, Dotta, acquisizione e configurazione email. Riprendere le scritture dopo i controlli concordati.

## Ripristino durante la finestra

Finché entrambe le tabelle sono prive di `NULL`, con scritture sospese e la migrazione come ultima registrata:

```sh
php artisan migrate:rollback --force --step=1 --no-interaction --path=database/migrations/2026_12_11_000400_allow_ai_monitoring_without_expiration.php
```

Confrontare le scadenze e ripristinare la revisione precedente secondo la procedura di deploy. MariaDB applica gli ALTER separatamente. Se uno dei due fallisce, controllare entrambe le definizioni e fermare la procedura fino alla diagnosi.

Se esiste almeno un `NULL` in una delle due tabelle, il rollback dello schema è incompatibile con la conservazione dei record. Mantenere lo schema nullable e la versione applicativa che lo gestisce. Anche tornare al solo codice precedente è incompatibile con il corretto trattamento di quei record nei controlli di scadenza.

Impostare `MONITORING_AI_ALLOW_NO_EXPIRATION=false` e rigenerare la cache di configurazione con `php artisan config:cache` nel rilascio attivo, secondo la procedura di deploy. Il valore predefinito è `false`. Conservare il codice compatibile e lo schema nullable. Il blocco rifiuta nuove connessioni senza data e il passaggio da una data a nessuna scadenza. Le connessioni già a `NULL` restano utilizzabili via browser e OAuth, revocabili e convertibili a una data. Verificare che una POST diretta rispetti il blocco e che login e rinnovo continuino a funzionare per le connessioni già autorizzate.
