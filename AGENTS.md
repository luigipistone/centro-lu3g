# Istruzioni del progetto

## Pubblicazione delle modifiche

Per richiesta esplicita del proprietario, le modifiche richieste devono essere
pubblicate sul sito online https://centro.lu3g.com, anche nelle chat successive,
salvo diversa indicazione dell'utente per la singola attività. La pubblicazione
ordinaria è già autorizzata: non chiedere ogni volta una nuova conferma.

- Completare la modifica ed eseguire le verifiche pertinenti.
- Salvare in un commit soltanto le modifiche relative alla richiesta, preservando
  eventuale lavoro preesistente, e integrare gli aggiornamenti di `origin/main`.
- Pubblicare su `main` senza force push. Il push avvia il workflow GitHub Actions
  `.github/workflows/deploy-production.yml`, che esegue il deploy su Plesk e
  rigenera gli asset frontend tramite `scripts/deploy-production.sh`.
- Seguire il workflow fino all'esito finale e verificare che il deploy su Plesk
  sia stato realmente eseguito, non saltato. Quando possibile, verificare anche
  il comportamento sul sito online.
- Non considerare la richiesta completata dopo la sola modifica locale o build:
  comunicare la pubblicazione soltanto dopo averne verificato l'esito.
- Se push, deploy o verifica online sono bloccati, riportare chiaramente cosa è
  stato completato, cosa resta da pubblicare o verificare e la causa del blocco.
  Non dichiarare disponibile online una modifica che non è stata pubblicata.

Questa autorizzazione riguarda il normale flusso di pubblicazione delle modifiche
richieste; non autorizza operazioni distruttive estranee alla richiesta.

## Asset frontend e pagina bianca dopo il deploy

Il 9 dicembre 2026 una scheda aperta prima della pubblicazione mostrava una pagina
bianca durante la navigazione. La Console riportava
`Page not found: ./Pages/Centro/WebRepositories.vue` dal vecchio bundle
`app-BD_h-A4v.js`. Quel bundle e il relativo manifest obsoleto erano ancora
versionati in Git e venivano ripristinati dal checkout prima della copia della
build nuova. Dopo le correzioni seguenti, l'utente ha verificato una successiva
pubblicazione navigando nella scheda già aperta senza refresh manuale.

- `public/build/` deve restare ignorata da Git e priva di file versionati, incluso
  `manifest.json`. Non usare `git add -f`, non ripristinare questi file da vecchi
  commit e non committare l'output di `npm run build`. Verificare con
  `git ls-files public/build`: l'output deve essere vuoto.
- Generare sempre gli asset dai sorgenti aggiornati. Il deploy esegue `npm ci`
  e `npm run build` in staging prima del passaggio in produzione; pubblicare
  insieme manifest e asset della stessa build. Una build locale serve alla
  verifica e non sostituisce il deploy.
- Conservare la gestione degli asset precedenti in `scripts/deploy-production.sh`:
  i file con hash delle versioni precedenti vengono mantenuti sul server per le
  schede già aperte. Questa compatibilità sul server non significa versionare
  nuovamente i vecchi file compilati nel repository.
- Mantenere `Cache-Control: no-store, private` nelle risposte gestite da
  `HandleInertiaRequests` e il controllo della versione Inertia basato sul
  manifest. Non disabilitare il cambio versione per evitare il reload.
- Mantenere `registerAssetRecovery()` in `resources/js/app.js` e la gestione
  di `vite:preloadError` e delle promise rifiutate con `Page not found: ./Pages/`
  in `resources/js/utils/assetRecovery.js`. Il recupero deve restare limitato
  tramite sessionStorage per evitare cicli di reload.
- Per modifiche a questo flusso eseguire i test
  `node --test tests/js/assetRecovery.test.mjs` e
  `php artisan test --filter=DeploymentAssetTest`, oltre alla build. La prova
  online richiede una scheda aperta prima di un deploy con asset diversi, poi
  navigazione verso un'altra pagina senza refresh manuale. Un deploy riuscito
  da solo non dimostra che la prova nel browser sia riuscita.
