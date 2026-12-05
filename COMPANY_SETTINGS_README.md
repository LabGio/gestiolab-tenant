# Dati e impostazioni aziendali

Ogni azienda ha dati propri, indirizzi, moduli e impostazioni; la piattaforma
gestisce la creazione delle aziende e le configurazioni previste dal piano.
La conversione multi-tenant è in corso: consultare
[STATO_PIANO_MULTI_TENANT.txt](STATO_PIANO_MULTI_TENANT.txt) prima di
considerare operativi i percorsi descritti.

## Dati e indirizzi

`company_settings` contiene anagrafica, dati fiscali e bancari e opzioni
usate nei documenti. `company_addresses` contiene gli indirizzi collegati;
tipi previsti: sede legale, operativa, magazzino, amministrativa,
fatturazione, spedizione e altro.

`CompanyService` richiede un contesto tenant e recupera le impostazioni
attive solo per quell'azienda. I dati sono memorizzati in cache per un'ora
con chiave che include il tenant; `clearCache()` invalida la cache del
tenant corrente. Non usare `CompanySetting::first()` per selezionare
un'azienda in un percorso multi-tenant.

Il servizio espone, tra gli altri, `getActiveCompany()`, `getLegalAddress()`,
`getAllAddresses()`, `getCompanyDataForPdf()` e
`getCompanyDataForElectronicInvoice()`. La gestione degli indirizzi deve
mantenere il collegamento al tenant; l'assenza del contesto non va aggirata.

Le rotte `/company` e `/company/addresses` sono soggette ai permessi e al
blocco di transizione. I loghi possono essere pubblici; firme e documenti
riservati non devono essere resi pubblici tramite `storage:link`.

I nuovi loghi sono pubblici nella cartella `company-logos/tenant-ID`;
sostituzione e rimozione verificano che il percorso appartenga all'azienda.
I riferimenti precedenti nella cartella comune e gli URL esterni non sono
più usati: ogni azienda deve caricare il proprio logo. Su autorizzazione
del committente sono stati eliminati tre vecchi logo locali; altri ambienti
non sono stati modificati. Eventuali vecchi file nel disco pubblico possono
essere accessibili direttamente tramite symlink: verificare il deploy.

## Numerazione

La piattaforma definisce i valori iniziali per azienda e tipo, validi
nell'anno di creazione; negli altri anni si parte da 1. Le bozze sono prive
di numero definitivo e il progressivo viene assegnato alla conferma per
azienda, anno, tipo e sezionale, senza riutilizzo dopo cancellazione.
Le vecchie variabili globali `DOCNUM_*` non sono la configurazione operativa
del nuovo sistema. Per i casi specifici, inclusi DDT di carico, consultare
il piano.

## Assistenza e FatturaPA

Tariffe e soglie assistenza sono per azienda e modificabili da piattaforma
e amministratore aziendale; non si configurano più con `ASSISTANCE_*`.
Per chiave e opzioni FatturaPA vedere [FATTURAPA_GUIDE.md](FATTURAPA_GUIDE.md).
Le funzionalità sono abilitate per azienda, non tramite le vecchie
variabili globali `FEATURE_*`.
