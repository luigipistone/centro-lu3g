# Gestione siti di test

## Accesso e autorizzazione

- Solo superadmin, salvo checkbox esplicita per i manager in Impostazioni > Accessi > Sezioni.
- Le autorizzazioni vengono controllate su pagina, richiesta, polling e nuovamente prima dell'esecuzione.
- Nessuna scansione, apertura di pagina o installazione avvia cancellazioni.
- Ogni eliminazione richiede il nome esatto della cartella e un token cifrato personale valido 15 minuti. Il token vincola cartella, database e impronta del sito. La conferma avvisa che non viene creato alcun backup.

## Installazione server

Dopo il deploy, eseguire come root:

```bash
bash /var/www/vhosts/lu3g.com/centro.lu3g.com/scripts/setup-testing-sites.sh
```

Lo script copia helper e parser in percorsi di sistema di proprieta root, prepara directory private e installa una regola sudo limitata al solo helper. Non riavvia nginx, non modifica siti, non esegue eliminazioni. Eseguirlo nuovamente dopo aggiornamenti del runner/parser; il codice privilegiato non viene caricato dalla cartella modificabile dell'applicazione.

Lo scheduler Laravel gia configurato esegue `centro:delete-testing-sites` ogni minuto. Il comando esegue solo richieste pending confermate dal Centro, una per ciclo, senza retry automatici distruttivi. In caso di perdita del worker riconcilia l'esito dal registro root; non ripete l'operazione.

## Verifiche e pulizia senza backup

L'helper accetta solo nomi di sottocartelle immediate di `/var/www/vhosts/lu3g.com/testing.lu3g.com`. Esclude uploads, link simbolici, hard link, mount e file speciali. Non include/esegue wp-config.php: il parser legge soltanto valori letterali.

Verifica impronta e database, host MySQL locale, appartenenza Plesk a lu3g.com/testing.lu3g.com, URL home/siteurl e tabelle WordPress. Blocca installazioni multisito, tabelle con prefissi estranei e riferimenti allo stesso database in altri wp-config sotto `/var/www/vhosts`. Configurazioni dinamiche o non leggibili e alias non verificabili bloccano la cancellazione: non esiste un pulsante per forzare.

Limite del controllo: software non WordPress o riferimenti al database memorizzati fuori dai wp-config non possono essere identificati automaticamente. Prima di confermare assicurarsi che il database sia dedicato al sito di test.

Per gli altri siti il parser legge soltanto la definizione letterale e univoca di `DB_NAME`, senza eseguire il file e senza richiedere credenziali o prefissi conformi alle regole dei siti da pulire. Nomi dinamici, mancanti o definiti piu volte continuano a bloccare la procedura. Il nome letto viene usato esclusivamente per il confronto, mai interpolato in query SQL. La validazione completa e restrittiva resta obbligatoria sul sito oggetto della pulizia.

La vista `wp-config.php` dell'installer Duplicator/Duplicator Pro viene esclusa solo nel percorso noto `dup-installer/templates/default/pages-parts/step3/options-tabs/wp-config.php`, sia nel plugin sia in un installer estratto, con i marcatori del template e senza riferimenti alle costanti database o al prefisso. Non si escludono genericamente le cartelle dei plugin o degli installer. Per altre configurazioni non interpretabili l'errore indica il percorso, senza esporre credenziali.

La cartella originale viene spostata, non copiata, in `/var/www/vhosts/.centro-testing-quarantine/<id>/site`, fuori dal percorso pubblico e accessibile solo a root. Questo impedisce nuove richieste web durante lo svuotamento. Non si creano archivi, dump SQL o copie di sicurezza. Se le verifiche falliscono prima dello svuotamento, viene ripristinata la cartella originale.

Il percorso storico `/var/backups/centro-testing-sites/<id>/` conserva soltanto `result.json` per le nuove operazioni, necessario per evitare ripetizioni e riconciliare gli esiti. Gli eventuali vecchi backup non vengono cancellati da questo aggiornamento e restano accessibili solo a root.

Superate le verifiche si rimuovono tabelle, viste, trigger, routine ed eventi dal database, senza eliminare lo schema, gli utenti o i permessi. Si verifica che il database esista e sia vuoto, quindi si rimuove la cartella in quarantena. Le credenziali MySQL non vengono restituite al browser, registrate nei log o passate negli argomenti di processo.

La versione 3 dell'helper accetta solo `clear-site-no-backup`; i comandi precedenti vengono rifiutati. Il Centro richiede la versione 3: dopo il deploy rilanciare l'installer da root prima di usare lo strumento. Non vengono eseguite operazioni durante l'installazione.

## Esiti e recupero

- `failed`: nessuno svuotamento database tentato; cartella originale conservata/ripristinata. Aggiornare l'elenco prima di una nuova conferma.
- `complete`: cartella rimossa, database vuoto conservato con utenti e credenziali; nessun backup.
- `partial`: nessun retry; cartella bloccata. Un amministratore server deve controllare Plesk, registro root e quarantena. Il database potrebbe essere parzialmente svuotato e non esiste un dump per ripristinarlo.
- `running`: operazione in corso o esito in riconciliazione. Non ripetere manualmente il comando delete.

Il Centro non consente il recupero dei contenuti rimossi. In caso di errore parziale non eliminare la quarantena e non ripetere l'operazione senza un controllo manuale del database e dei file rimasti. Eventuali backup esterni devono essere gestiti separatamente.

Non viene eseguito alcun test distruttivo sui siti reali. I test automatizzati usano directory temporanee e comandi database simulati.
