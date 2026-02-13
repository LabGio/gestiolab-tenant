# FatturaPA (GestioLab) — Guida Unica

Questa è la documentazione *unificata* per l’integrazione FatturaPA in GestioLab.

## Obiettivi e moduli

- **Fatturazione attiva (send)**: generazione XML + upload a FatturaPA + tracciamento stato.
- **Fatturazione passiva (receive)**: download fatture ricevute + parsing XML + gestione lifecycle (received/processed/archived).
- **Notifiche (Pool)**: polling periodico del *Pool* per registrare eventi e, per il passivo, innescare lo scarico automatico.

## Requisiti

- PHP/Laravel (progetto già configurato).
- DB configurato e migrations eseguite.
- **API Key FatturaPA** valida.

## Configurazione (.env)

Minimo indispensabile:

```env
FATTURAPA_API_KEY=
FATTURAPA_API_BASE=https://api.fatturapa.com/ws/V10.svc/rest
FATTURAPA_TIMEOUT=30

FATTURAPA_POLLING_ENABLED=true
FATTURAPA_POLLING_INTERVAL=300

FATTURAPA_PASSIVE_ENABLED=true
FATTURAPA_PASSIVE_AUTO_DOWNLOAD=true
FATTURAPA_PASSIVE_AUTO_PROCESS=true
FATTURAPA_PASSIVE_ARCHIVE_DAYS=90

FEATURE_FATTURAPA_SEND=true
```

Note:
- `FEATURE_FATTURAPA_SEND` governa l’accesso UI/rotte di invio (attivo).
- Il polling del Pool viene schedulato se **send** è attivo *oppure* se il modulo **passivo** è abilitato.

## Migrazioni

Eseguire:

```bash
php artisan migrate
```

Tabelle principali:
- `invoices` (colonne aggiuntive FatturaPA: `fatturapa_key`, `fatturapa_status`, timestamp, errori, path file)
- `received_invoices` (fatture passive)
- `fatturapa_notifications` (eventi del Pool; ora supporta anche il link alle passive con `received_invoice_id`)

## Comandi utili

- Test configurazione/connessione:
  ```bash
  php artisan fatturapa:test
  ```

- Simulazione invio fattura (attivo):
  ```bash
  php artisan fatturapa:simulate --list
  php artisan fatturapa:simulate {INVOICE_ID} --dry-run
  php artisan fatturapa:simulate {INVOICE_ID}
  ```

- Polling Pool manuale (attivo + passivo):
  ```bash
  php artisan fatturapa:poll
  # oppure in coda
  php artisan fatturapa:poll --queue
  ```

## Scheduling (Laravel 11+)

Questo progetto usa `routes/console.php` per schedulare (non `app/Console/Kernel.php`).

Per eseguire lo scheduler:

- In sviluppo (consigliato):
  ```bash
  php artisan schedule:work
  ```

- In produzione via cron (standard Laravel):
  ```bash
  * * * * * cd /path/to/gestiolab && php artisan schedule:run >> /dev/null 2>&1
  ```

## Notifiche: come funziona il Pool

### Dati grezzi (OData)

FatturaPA restituisce un oggetto con un URL `Complete` che punta ad Azure Table Storage.
Quel `Complete` va interrogato con `?$format=json` (o `&$format=json`) per ottenere una risposta JSON con:

```json
{ "value": [ ... ] }
```

### Mapping (attivo vs passivo)

Le righe del Pool hanno tipicamente un `RowKey` del tipo:

- `YYYYMMDDHHMMSS-V-...` → **V** = eventi/documenti *attivi* (invio)
- `YYYYMMDDHHMMSS-A-...` → **A** = eventi/documenti *passivi* (ricezione)

Il job [app/Jobs/PollFatturapaNotifications.php](app/Jobs/PollFatturapaNotifications.php) classifica anche il “kind”:
- `_RC_` → `receipt`
- `_MT_` → `metadata`
- `.xml` / `.xml.p7m` → documento XML (firmato o meno)

### Persistenza

Ogni riga nuova del Pool viene salvata in `fatturapa_notifications`.

- **Attivo**: prova a collegarsi a `invoices` tramite `fatturapa_key` (che è `UploadStart.Name`).
- **Passivo**: prova a collegarsi a `received_invoices` con una euristica (RowKey ↔ `notification_id`, `Name` ↔ `fatturapa_key`, filename ↔ `xml_file_name`).

### Auto-download passivo

Quando arrivano **nuove righe passive** (direzione `A`) e `FATTURAPA_PASSIVE_AUTO_DOWNLOAD=true`, il polling enqueua `DownloadReceivedInvoices`.

Il download vero e proprio avviene via **PAAL** (servizio [app/Services/PassiveInvoiceService.php](app/Services/PassiveInvoiceService.php)) e deduplica usando `received_invoices.fatturapa_key`.

## Workflow Fatturazione Passiva

1. **Pool polling** registra eventi passivi e, se abilitato, innesca download.
2. `DownloadReceivedInvoices` scarica i documenti ricevuti via PAAL e crea record in `received_invoices`.
3. `ProcessReceivedInvoices` elabora i record in stato `received`.
4. `ArchiveOldReceivedInvoices` archivia i record vecchi (configurabile in giorni).

UI:
- Dashboard passivo: `/passive-invoices`

## Cosa puoi fare dal browser (UI)

### Fatturazione attiva (invio)

Percorso: `/fatturapa`

- Dashboard invio e stato documenti.
- Lista “da inviare” e dettaglio fattura.
- Invio fattura (solo se `FEATURE_FATTURAPA_SEND=true`).
- Check status (aggiorna lo stato leggendo le info lato FatturaPA).
- Download XML e ricevute associate.
- Pagine notifiche:
  - `/fatturapa/notifications`
  - dettaglio notifica.

Nota: questa parte include azioni che possono portare all’invio; per test “safe” usa i comandi/azioni di sola lettura (Pool) descritti sotto.

### Fatturazione passiva (ricezione)

Percorso: `/passive-invoices`

- **Scarica notifiche (Pool)**
  - Esegue il polling del Pool e registra gli eventi in `fatturapa_notifications`.
  - Non usa PAAL, quindi funziona anche se PAAL è in errore.
- **Scarica file (Pool URI) — bulk**
  - Scarica (max 10 per click) i file collegati alle notifiche passive usando la `URI` presente nella notifica.
  - Salva su storage privato e valorizza `fatturapa_notifications.file_path`.
- **Notifiche (Pool)**: `/passive-invoices/notifications`
  - Elenco notifiche con filtri (stato/direzione/file).
  - Azioni per singola notifica:
    - **Scarica da Pool (URI)**: scarica e salva *solo* quel file (utile per gestire manualmente il backlog).
    - **Scarica file**: scarica il file *già salvato* localmente (compare quando `file_path` è valorizzato).
    - **Marca processata**: chiude manualmente la notifica (status `processed`).
- **Processa in sospeso**
  - Elabora le fatture passive già presenti in `received_invoices` con stato `received`.
- **Archivia processate**
  - Archivia le fatture secondo la logica del service.

Nella lista/dettaglio fattura ricevuta puoi:
- vedere allegati estratti;
- scaricare l’XML salvato;
- collegare la fattura a un cliente;
- vedere le notifiche Pool collegate (quando c’è un match).

## Cosa schedulare per automatizzare

### Prerequisiti runtime

- Scheduler Laravel attivo:
  - dev: `php artisan schedule:work`
  - prod: cron che lancia `php artisan schedule:run` ogni minuto.
- Queue worker attivo (consigliato): con `QUEUE_CONNECTION=database`, avvia `php artisan queue:work`.
  - Serve perché le schedule che usano `Schedule::job(...)` dispatchano job in coda.

### Se il tuo hosting permette di schedulare “solo un file”

Hai due strade, entrambe valide:

1) **Standard Laravel (consigliato)**: schedula `artisan schedule:run` (è un solo file/command) e gestisci tutto da `routes/console.php`.

2) **Wrapper unico**: usa il runner [cron/fatturapa.php](cron/fatturapa.php) e schedula *solo quello*.
  - È utile su shared hosting dove vuoi una singola entry che lancia più comandi in sequenza.

Esempio cron (ogni 5 minuti):

```bash
*/5 * * * * /usr/bin/php /path/to/gestiolab/cron/fatturapa.php >> /path/to/gestiolab/storage/logs/fatturapa-cron.log 2>&1
```

Opzionale: limita quanti file (Pool URI) scaricare a giro:

```env
FATTURAPA_POOL_URI_DOWNLOAD_LIMIT=50
```

### 1) Poll notifiche (Pool) — consigliato sempre

È già schedulato in [routes/console.php](routes/console.php) tramite `PollFatturapaNotifications`.

- Frequenza: usa `FATTURAPA_POLLING_INTERVAL` (secondi).
- Effetto:
  - salva nuove righe in `fatturapa_notifications`;
  - aggiorna lo stato per l’attivo (se trova match su `invoices`);
  - per il passivo registra il backlog (in attesa di aggancio) e, se abilitato, può innescare download.

### 2) Download file da Pool via URI (fallback quando PAAL è giù)

Se PAAL è in errore (500), puoi automatizzare il download dei file collegati alle notifiche usando:

- comando: `php artisan fatturapa:pool-download-files --limit=50 --sync=0`
- consigli:
  - pianifica ogni 5-10 minuti finché scarichi il backlog;
  - tieni `--limit` moderato per evitare carichi eccessivi.

### 3) Download fatture ricevute (PAAL) — quando torna stabile

Quando PAAL funziona, l’automazione ideale è:

- download: job `DownloadReceivedInvoices` (crea record in `received_invoices` e salva XML)
- process: job `ProcessReceivedInvoices` (parsing/agganci interni)
- archive: job `ArchiveOldReceivedInvoices` (pulizia a retention)

Suggerimento frequenze (indicative):
- download: ogni 5-10 minuti
- process: ogni 5-10 minuti
- archive: 1 volta al giorno (notte)

Nota: oggi PAAL risulta in errore 500; finché non rientra, concentra l’automazione su Pool + URI.

## Troubleshooting

- `FATTURAPA_API_KEY non configurata`: valorizza `FATTURAPA_API_KEY` e riesegui `php artisan config:clear`.
- Polling non gira: avvia `php artisan schedule:work` o configura cron su `schedule:run`.
- Nessun evento nel Pool: verifica che l’API key abbia eventi e che il polling sia abilitato.
- Passivo non scarica: verifica `FATTURAPA_PASSIVE_ENABLED=true` e `FATTURAPA_PASSIVE_AUTO_DOWNLOAD=true`.

## Note di sicurezza

- Evita di committare API key o log contenenti SAS URL; il codice fa masking della key nei log dove possibile.
