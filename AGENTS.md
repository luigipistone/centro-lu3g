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
