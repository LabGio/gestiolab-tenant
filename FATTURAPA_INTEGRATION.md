# Gestione Fatturazione Elettronica FatturaPA

Sistema completo di integrazione con le API di FatturaPA per la gestione della fatturazione elettronica italiana.

## 📋 Indice

- [Installazione](#installazione)
- [Configurazione](#configurazione)
- [Funzionalità](#funzionalità)
- [Utilizzo](#utilizzo)
- [API Endpoints](#api-endpoints)
- [Architettura](#architettura)

## 🚀 Installazione

### 1. Variabili di Ambiente

Aggiungi al file `.env`:

```env
FATTURAPA_API_KEY=your_api_key_here
FATTURAPA_TIMEOUT=30
FATTURAPA_POLLING_ENABLED=true
FATTURAPA_POLLING_INTERVAL=300
FATTURAPA_PASSIVE_ENABLED=true
FATTURAPA_PASSIVE_AUTO_DOWNLOAD=true
```

### 2. Migration

Esegui le migration:

```bash
php artisan migrate
```

Vengono create tre nuove tabelle:
- `invoices` - colonne aggiuntive per FatturaPA
- `fatturapa_notifications` - notifiche ricevute da FatturaPA
- `received_invoices` - fatture ricevute (fatturazione passiva)

### 3. Configurazione Company Settings

Assicurati che i dati aziendali siano completi in **Company Settings**:
- Partita IVA
- Ragione Sociale
- Indirizzo completo
- CAP, Comune, Provincia, Paese

## ⚙️ Configurazione

### File di Configurazione

Il file `config/fatturapa.php` contiene tutte le configurazioni:

```php
'api_key' => env('FATTURAPA_API_KEY', ''),
'polling' => [
    'enabled' => env('FATTURAPA_POLLING_ENABLED', true),
    'interval' => env('FATTURAPA_POLLING_INTERVAL', 300),
],
'passive' => [
    'enabled' => env('FATTURAPA_PASSIVE_ENABLED', true),
    'auto_download' => env('FATTURAPA_PASSIVE_AUTO_DOWNLOAD', true),
]
```

### Scheduling (Cron Jobs)

Per il polling automatico, aggiungi in `app/Console/Kernel.php`:

```php
protected function schedule(Schedule $schedule)
{
    // Polling notifiche ogni 5 minuti
    $schedule->job(PollFatturapaNotifications::class)
        ->everyFiveMinutes()
        ->withoutOverlapping();

    // Download fatture ricevute ogni 30 minuti
    $schedule->job(DownloadReceivedInvoices::class)
        ->everyThirtyMinutes()
        ->withoutOverlapping();

    // Processing fatture ricevute ogni ora
    $schedule->job(ProcessReceivedInvoices::class)
        ->hourly()
        ->withoutOverlapping();

    // Archiviazione fatture vecchie giornalmente
    $schedule->job(new ArchiveOldReceivedInvoices(90))
        ->daily()
        ->withoutOverlapping();
}
```

## 🎯 Funzionalità

### 1. Fatturazione Attiva (Invio)

**Processo di invio:**
1. Selezione fattura da inviare
2. Generazione file XML conforme FatturaPA
3. Upload a FatturaPA via API
4. Ricezione acknowledgement
5. Monitoraggio dello stato tramite Pool

**Status della fattura:**
- `draft` - Bozza locale
- `sent` - Inviata a FatturaPA
- `accepted` - Accettata da SDI
- `notified` - Notificata al cliente
- `rejected` - Rifiutata con errore
- `discarded` - Scartata

**Servizi:**
- `FatturapaService` - Connessione APIs
- `FatturaXmlGenerator` - Generazione XML

**Controller:**
- `FatturapaController` - Gestione invio e status

### 2. Sistema Notifiche

**Polling automatico del Pool:**
- Recupera gli eventi di trasmissione ogni 5 minuti
- Aggiorna automaticamente lo stato delle fatture
- Registra tutte le notifiche nel database

**Tipi di notifiche:**
- Trasmissione - Fattura trasmessa a FatturaPA
- Ricevimento - Accettata da SDI
- Consegna - Notificata al cliente
- Rifiuto - Rejected con errore
- Scarto - Scartata

**Job:**
- `PollFatturapaNotifications` - Recupera notifiche da FatturaPA

### 3. Fatturazione Passiva (Ricezione)

**Processo di ricezione:**
1. Download automatico fatture ricevute via PAAL
2. Parsing del file XML
3. Estrazione dati (numero, data, fornitore, importi)
4. Archiviazione e collegamento al cliente
5. Elaborazione e contabilizzazione

**Status delle fatture ricevute:**
- `received` - Scaricata, in attesa di elaborazione
- `processed` - Elaborata e contabilizzata
- `archived` - Archiviata

**Servizi:**
- `PassiveInvoiceService` - Gestione ricezione e processing

**Controller:**
- `PassiveInvoiceController` - Dashboard e gestione

**Jobs:**
- `DownloadReceivedInvoices` - Download mensile
- `ProcessReceivedInvoices` - Processing batch
- `ArchiveOldReceivedInvoices` - Archiviazione

## 📖 Utilizzo

### Invio di una Fattura

```php
// Nel Controller o Job
$invoice = Invoice::find(1);

// Verifica connessione
$service = new FatturapaService();
if (!$service->verify()) {
    throw new Exception('Impossibile connettersi a FatturaPA');
}

// Genera XML
$generator = new FatturaXmlGenerator($invoice);
$xml = $generator->generate();
$fileName = $generator->getFileName();

// Upload a FatturaPA
$uploadStart = $service->uploadStart($fileName);
$uploadUrl = $uploadStart['Complete'];

$service->uploadFile($uploadUrl, $xml, $fileName);
$service->uploadStop($uploadStart['Name']);

// Aggiorna status
$invoice->update([
    'fatturapa_key' => $uploadStart['Name'],
    'fatturapa_status' => 'sent',
    'fatturapa_sent_at' => now(),
]);
```

### Verifica Status

```php
$invoice = Invoice::find(1);

// Controlla il Pool per aggiornamenti
$poolData = $service->getPaal();

// Aggiorna lo status se trovato
// Il polling automatico lo fa ogni 5 minuti
```

### Download Fatture Ricevute

```php
$passiveService = new PassiveInvoiceService();

// Download tutte le fatture ricevute
$downloaded = $passiveService->downloadAllReceivedInvoices();

// Processing
$passiveService->processPendingReceivedInvoices();

// Archiviazione di fatture vecchie
$passiveService->archiveOldReceivedInvoices(90); // 90 giorni
```

## 🔌 API Endpoints

### Route di Controllo

**FatturaPA Attiva:**
```
GET  /fatturapa/                    - Dashboard
GET  /fatturapa/list                - Lista fatture inviate
GET  /fatturapa/send/{invoice}      - Form di invio
POST /fatturapa/send/{invoice}      - Invia fattura
GET  /fatturapa/show/{invoice}      - Dettaglio fattura
POST /fatturapa/check-status/{id}   - Aggiorna status
GET  /fatturapa/{invoice}/download-xml      - Download XML
GET  /fatturapa/{invoice}/download-receipt  - Download ricevuta
GET  /fatturapa/notifications       - Lista notifiche
GET  /fatturapa/notifications/{id}  - Dettaglio notifica
```

**FatturaPA Passiva:**
```
GET  /passive-invoices/             - Dashboard
GET  /passive-invoices/list         - Lista fatture ricevute
GET  /passive-invoices/{id}         - Dettaglio fattura
GET  /passive-invoices/{id}/download-xml - Download XML
POST /passive-invoices/download-all - Download tutte
POST /passive-invoices/process-all  - Processing tutte
POST /passive-invoices/{id}/process - Elabora singola
POST /passive-invoices/{id}/archive - Archivia
GET  /passive-invoices/statistics   - Statistiche
```

## 🏗️ Architettura

### Servizi

#### `FatturapaService`
- Gestisce tutte le connessioni alle APIs di FatturaPA
- Metodi per upload, download, verifica, polling
- Gestione retry e timeout

#### `FatturaXmlGenerator`
- Trasforma Invoice in XML FatturaPA 1.2
- Rispetta lo standard italiano
- Gestisce metadati e trasmissione

#### `PassiveInvoiceService`
- Download e processing fatture ricevute
- Parsing XML e estrazione dati
- Archiviazione e collegamento clienti

### Modelli

#### `Invoice` (modificato)
- Nuove relazioni con `FatturapaNotification`
- Campi: `fatturapa_key`, `fatturapa_status`, `fatturapa_sent_at`, ecc.
- Scopes per filtraggio status

#### `FatturapaNotification`
- Registra tutte le notifiche ricevute
- Relazione con Invoice
- Tracking elaborazione

#### `ReceivedInvoice`
- Fatture ricevute da fornitori
- Metadati XML
- Collegamento a Cliente

### Jobs

#### `PollFatturapaNotifications`
- Esecuzione: ogni 5 minuti
- Recupera Pool da FatturaPA
- Aggiorna status fatture e crea notifiche

#### `DownloadReceivedInvoices`
- Esecuzione: ogni 30 minuti
- Download da PAAL
- Parsing e storage

#### `ProcessReceivedInvoices`
- Esecuzione: ogni ora
- Elaborazione batch fatture ricevute
- Validazione e categorizzazione

#### `ArchiveOldReceivedInvoices`
- Esecuzione: giornalmente
- Archiviazione fatture dopo 90 giorni

## 📊 Stato dei Dati

### Fatture Inviate (Invoices con fatturapa_status)

```
draft → sent → accepted → notified
         ↓
      rejected
         ↓
      discarded
```

### Fatture Ricevute (ReceivedInvoice)

```
received → processed → archived
```

### Notifiche (FatturapaNotification)

```
pending → processed / failed
```

## 🔐 Sicurezza

- API Key conservata in variabile d'ambiente
- Validazione di tutti i dati XML
- Logging di tutte le operazioni
- Gestione degli errori con retry automatico
- Crittografia file in storage

## 📱 Best Practices

1. **Verifica API Key** prima di ogni invio
2. **Monitora il polling** per eventuali errori
3. **Archivia regolarmente** le fatture ricevute
4. **Valida i dati** aziendali in Company Settings
5. **Testa in staging** prima della produzione
6. **Configura le notifiche email** per gli errori
7. **Mantieni i file XML** per audit trail

## 🐛 Troubleshooting

### Errore: API Key non valida
- Verificare la chiave in `.env`
- Rigenerare se necessario da FatturaPA
- Testare con `$service->verify()`

### Errore: Fattura rifiutata
- Controllare `fatturapa_error_details`
- Validare i dati aziendali
- Verificare i dati cliente (VAT, indirizzo)

### Notifiche non ricevute
- Verificare che polling sia abilitato
- Controllare i log del job
- Testare manualmente `$service->getPool()`

### File XML non trovato
- Verificare che `storage/app/fatturapa` esista
- Controllare permessi di filesystem
- Rigenerare il file XML

## 📞 Supporto

Per supporto contattare FatturaPA:
- **Sito:** https://www.fatturapa.gov.it
- **API Docs:** https://api.fatturapa.com/ws/V10.svc/rest/help

## 📝 Changelog

### v1.0.0 (2025-01-09)
- Implementazione iniziale
- Gestione invio fatture
- Sistema notifiche
- Fatturazione passiva completa
