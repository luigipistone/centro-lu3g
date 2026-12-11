# Anomalia storica: indice company_document_group

Data rilevazione: 11 dicembre 2026, preflight Centro AI Monitoring.

La migrazione storica `2026_06_19_001000_create_company_documents_tables`
definisce un indice univoco sul paio `(company_document_id, document_group_id)`
con nome generato più lungo del limite MariaDB 10.5 di 64 caratteri.
Una ricostruzione da database vuoto si arresta con errore 1059. In produzione
la migrazione è già registrata e la tabella e colonne sono presenti, ma
il precedente controllo del catalogo non ha trovato un indice univoco
composito equivalente.

L'11 dicembre il proprietario ha autorizzato **soltanto** questa anomalia
come eccezione al preflight, subordinata a verifica in sola lettura
dell'impatto sulla nuova funzionalità. Non è autorizzata alcuna correzione
di schema, indice, dati, registrazioni migrations o file storici.

Il modulo AI Monitoring non scrive sulla tabella. La sola proiezione
`documents` usa una sottoquery IN per i documenti destinati ai gruppi
dell'utente: la presenza ripetuta della stessa coppia non moltiplica
le righe del risultato esterno; la visibilità resta condizionata
dall'utente e dagli ambiti. L'indice potrebbe influire sulle prestazioni
o su altre operazioni ordinarie, che sono fuori perimetro.
La valutazione effettiva pre-deploy verifica assenza di altri scostamenti,
piano e durata delle letture e assenza di duplicati, senza alterare nulla.

## Verifica effettiva autorizzata e rilascio

- MariaDB produzione 10.5.29: storia delle migrazioni verificata, unica
  pendente la nuova migrazione AI; indice composto ancora assente.
- In transazione di sola lettura: zero coppie duplicate, piano EXPLAIN
  disponibile, proiezione IN equivalente a EXISTS e senza duplicazioni
  per tutti gli 11 utenti attivi; massimo 8 ms al primo controllo e
  6 ms al ricontrollo immediatamente prima della migrazione.
- Nessuna modifica alla tabella, all'indice, alle migrazioni storiche o
  alle registrazioni storiche. L'eccezione è specifica per questo rilascio
  e non costituisce autorizzazione a correggere la tabella.
- Applicata esclusivamente `2026_12_11_000300_create_ai_monitoring_tables`
  dopo backup privato verificato (33.087.325 byte, 137 tabelle, SHA-256
  verificato e terminazione del dump presente).
