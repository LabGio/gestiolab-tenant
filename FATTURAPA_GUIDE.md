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

## Troubleshooting

- `FATTURAPA_API_KEY non configurata`: valorizza `FATTURAPA_API_KEY` e riesegui `php artisan config:clear`.
- Polling non gira: avvia `php artisan schedule:work` o configura cron su `schedule:run`.
- Nessun evento nel Pool: verifica che l’API key abbia eventi e che il polling sia abilitato.
- Passivo non scarica: verifica `FATTURAPA_PASSIVE_ENABLED=true` e `FATTURAPA_PASSIVE_AUTO_DOWNLOAD=true`.

## Note di sicurezza

- Evita di committare API key o log contenenti SAS URL; il codice fa masking della key nei log dove possibile.
