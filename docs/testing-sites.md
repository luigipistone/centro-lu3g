# Gestione siti di test

## Accesso e autorizzazione

- Solo superadmin, salvo checkbox esplicita per i manager in Impostazioni > Accessi > Sezioni.
- Le autorizzazioni vengono controllate su pagina, richiesta, polling e nuovamente prima dell'esecuzione.
- Nessuna scansione, apertura di pagina o installazione avvia cancellazioni.
- Ogni eliminazione richiede il nome esatto della cartella, consenso al backup e un token cifrato personale valido 15 minuti. Il token vincola cartella, database e impronta del sito.

## Installazione server

Dopo il deploy, eseguire come root:

```bash
bash /var/www/vhosts/lu3g.com/centro.lu3g.com/scripts/setup-testing-sites.sh
```

Lo script copia helper e parser in percorsi di sistema di proprieta root, prepara directory private e installa una regola sudo limitata al solo helper. Non riavvia nginx, non modifica siti, non esegue eliminazioni. Eseguirlo nuovamente dopo aggiornamenti del runner/parser; il codice privilegiato non viene caricato dalla cartella modificabile dell'applicazione.

Lo scheduler Laravel gia configurato esegue `centro:delete-testing-sites` ogni minuto. Il comando esegue solo richieste pending confermate dal Centro, una per ciclo, senza retry automatici distruttivi. In caso di perdita del worker riconcilia l'esito dal registro root; non ripete l'operazione.

## Verifiche e backup

L'helper accetta solo nomi di sottocartelle immediate di `/var/www/vhosts/lu3g.com/testing.lu3g.com`. Esclude uploads, link simbolici, hard link, mount e file speciali. Non include/esegue wp-config.php: il parser legge soltanto valori letterali.

Verifica impronta e database, host MySQL locale, appartenenza Plesk a lu3g.com/testing.lu3g.com, URL home/siteurl e tabelle WordPress. Blocca installazioni multisito, tabelle con prefissi estranei e riferimenti allo stesso database in altri wp-config sotto `/var/www/vhosts`. Configurazioni dinamiche o non leggibili e alias non verificabili bloccano la cancellazione: non esiste un pulsante per forzare.

Limite del controllo: software non WordPress o riferimenti al database memorizzati fuori dai wp-config non possono essere identificati automaticamente. Prima di confermare assicurarsi che il database sia dedicato al sito di test.

La cartella viene spostata temporaneamente in `/var/www/vhosts/.centro-testing-quarantine/<id>/site`, fuori dal percorso pubblico e accessibile solo a root. Anche la directory genitore e di proprieta root. Durante il backup il sito non e raggiungibile. Viene prodotto un archivio tar.gz verificato e un dump SQL con lock delle tabelle del database interessato. Se i file cambiano durante il backup, l'eliminazione viene bloccata.

Backup: `/var/backups/centro-testing-sites/<id>/`, permessi 0700, file 0600. Include archivio, SQL, manifest con SHA-256 e risultato. I backup possono contenere dati personali e credenziali: non sono pubblicati o scaricabili dal browser. Non e prevista scadenza automatica: controllare lo spazio e gestire la conservazione manualmente. Il controllo preventivo richiede tre volte la dimensione stimata piu 1 GiB libero.

Solo dopo il backup si rimuovono tabelle, viste, trigger, routine ed eventi dal database, senza eliminare lo schema, gli utenti o i permessi. Si verifica che il database esista e sia vuoto, quindi si rimuove la cartella in quarantena. Le credenziali MySQL non vengono restituite al browser, registrate nei log o passate negli argomenti di processo.

La versione 2 dell'helper accetta solo `clear-site`; il vecchio comando `delete` viene rifiutato. Il Centro richiede la versione 2: dopo il deploy rilanciare l'installer da root prima di usare lo strumento. Non vengono eseguite operazioni durante l'installazione.

## Esiti e recupero

- `failed`: nessuno svuotamento database tentato; cartella originale conservata/ripristinata. Aggiornare l'elenco prima di una nuova conferma.
- `complete`: cartella rimossa, database vuoto conservato con utenti e credenziali; backup conservato.
- `partial`: nessun retry; cartella bloccata. Un amministratore server deve controllare Plesk, registro root, archivio e quarantena. Il database potrebbe essere parzialmente svuotato.
- `running`: operazione in corso o esito in riconciliazione. Non ripetere manualmente il comando delete.

Ripristino esclusivamente manuale da root: verificare gli hash nel manifest, verificare l'esistenza del database in Plesk, ricrearlo se necessario insieme ai permessi dell'utente WordPress, importare il dump e ripristinare la cartella con proprietario e permessi originali. Non sovrascrivere una nuova installazione con lo stesso nome. Non eliminare la quarantena senza aver accertato l'esito del database.

Non viene eseguito alcun test distruttivo sui siti reali. I test automatizzati usano directory temporanee e comandi database simulati.
