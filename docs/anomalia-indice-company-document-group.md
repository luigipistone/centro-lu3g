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
