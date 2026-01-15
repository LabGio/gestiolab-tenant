# Quick Start - Fatturazione Elettronica FatturaPA

## ⚡ Setup Veloce (10 minuti)

### 1. Configurazione Ambiente (.env)

```bash
# Aggiungi al file .env
FATTURAPA_API_KEY=your_api_key_from_fatturapa
FATTURAPA_POLLING_ENABLED=true
FATTURAPA_PASSIVE_ENABLED=true
FATTURAPA_PASSIVE_AUTO_DOWNLOAD=true
```

### 2. Database Migration

```bash
php artisan migrate
```

Crea tre nuove tabelle:
- `invoices` - aggiunge colonne FatturaPA
- `fatturapa_notifications` - notifiche ricevute
- `received_invoices` - fatture ricevute

### 3. Dati Aziendali (Obbligatorio!)

Vai su **Company Settings** e compila:
- ✅ Partita IVA (formato: IT12345678901)
- ✅ Ragione Sociale
- ✅ Indirizzo completo
- ✅ CAP, Città, Provincia
- ✅ Paese (default: IT)

### 4. Verifica Connessione

```bash
php artisan tinker
# Poi esegui:
$service = new \App\Services\FatturapaService();
$service->verify(); // Deve restituire true
```

Se false, controlla:
- API Key in `.env`
- Connessione internet
- Firewall

### 5. Configurare Job Scheduler

Modifica `app/Console/Kernel.php` - metodo `schedule()`:

```php
protected function schedule(Schedule $schedule)
{
    // Polling notifiche - ogni 5 minuti
    $schedule->job(\App\Jobs\PollFatturapaNotifications::class)
        ->everyFiveMinutes()
        ->withoutOverlapping();

    // Download fatture ricevute - ogni 30 minuti
    $schedule->job(\App\Jobs\DownloadReceivedInvoices::class)
        ->everyThirtyMinutes()
        ->withoutOverlapping();

    // Processing fatture ricevute - ogni ora
    $schedule->job(\App\Jobs\ProcessReceivedInvoices::class)
        ->hourly()
        ->withoutOverlapping();

    // Archiviazione fatture vecchie - giornalmente
    $schedule->job(new \App\Jobs\ArchiveOldReceivedInvoices(90))
        ->daily()
        ->withoutOverlapping();
}
```

Poi avvia lo scheduler:
```bash
# Aggiungi al crontab
* * * * * cd /path/to/gestiolab && php artisan schedule:run >> /dev/null 2>&1
```

### 6. Creare Cartelle Storage

```bash
mkdir -p storage/app/fatturapa/invoices
mkdir -p storage/app/fatturapa/receipts
mkdir -p storage/app/fatturapa/received

chmod 755 storage/app/fatturapa/*
```

## 📝 Primo Utilizzo

### Inviare la prima Fattura

1. **Vai su:** `http://localhost/invoices` (o tuo domain)
2. **Apri una fattura** (o creane una nuova)
3. **Click su:** "Invia a FatturaPA" (pulsante blu)
4. **Controlla:** Lo status cambierà a "sent"
5. **Monitora:** Vai su FatturaPA dashboard per vedere lo stato

### Visualizzare Fatturazione Passiva

1. **Vai su:** `http://localhost/passive-invoices`
2. **Click su:** "Download All" per scaricare fatture ricevute
3. **Vedi:** Le fatture ricevute appaiono nella lista
4. **Processa:** Click su "Process" per ognuna
5. **Archivia:** Click su "Archive" dopo 90 giorni

## 🛑 Troubleshooting Rapido

### ❌ Errore: "API Key non configurata"
```bash
# Verifica .env
grep FATTURAPA_API_KEY .env

# Se vuoto, ottieni la key da:
# https://www.fatturapa.gov.it/portal/cms/cms_cms_menup.jsp?contentId=cms_navigazione_gestione_credenziali
```

### ❌ Errore: "Impossibile connettersi a FatturaPA"
```bash
# Verifica connessione
curl -I https://api.fatturapa.com/ws/V10.svc/rest

# Se timeout, controlla firewall
telnet api.fatturapa.com 443
```

### ❌ Errore: "Dati aziendali incompleti"
- Vai a Company Settings
- Compila TUTTI i campi richiesti
- Verifica che VAT sia nel formato IT + 11 cifre

### ❌ Job non eseguiti
```bash
# Verifica cron
crontab -l | grep schedule:run

# Se non c'è, aggiungilo:
crontab -e
# Aggiungi: * * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1

# Prova manualmente:
php artisan schedule:run
```

### ❌ File XML non generati
```bash
# Verifica cartelle
ls -la storage/app/fatturapa/

# Se non esistono:
mkdir -p storage/app/fatturapa/{invoices,receipts,received}
chmod 755 storage/app/fatturapa

# Se permessi sono il problema:
php artisan storage:link
```

## 📊 Commands Utili

```bash
# Testa la connessione FatturaPA
php artisan tinker
> $s = new \App\Services\FatturapaService()
> $s->verify()

# Esegui manualmente il polling
php artisan queue:work (se usi queue)
# O per job immediati:
php artisan dispatch \App\Jobs\PollFatturapaNotifications

# Vedi i log
tail -f storage/logs/laravel.log

# Pulisci cache
php artisan cache:clear
php artisan config:cache
php artisan config:clear
```

## 🗺️ Navigazione

Dopo setup, accedi a:

| URL | Funzione |
|-----|----------|
| `/fatturapa` | Dashboard FatturaPA |
| `/fatturapa/list` | Fatture inviate |
| `/passive-invoices` | Dashboard fatture ricevute |
| `/passive-invoices/list` | Lista fatture ricevute |
| `/invoices` | Tutte le fatture (legacy) |
| `/company` | Dati aziendali |

## ✅ Checklist Setup Completo

- [ ] API Key in `.env`
- [ ] Migration eseguita (`php artisan migrate`)
- [ ] Company Settings compilati
- [ ] Cartelle storage create
- [ ] Connessione testata
- [ ] Job scheduler configurato
- [ ] Cron job aggiunto
- [ ] Prima fattura inviata con successo
- [ ] Notifiche ricevute nel dashboard
- [ ] Fatturazione passiva funzionante

## 🔗 Link Utili

- **FatturaPA:** https://www.fatturapa.gov.it
- **API Docs:** https://api.fatturapa.com/ws/V10.svc/rest/help
- **Supporto:** support@fatturapa.gov.it
- **Documentazione Locale:** `/FATTURAPA_INTEGRATION.md`

## 📞 Supporto

Se hai problemi:

1. **Controlla i log:**
   ```bash
   tail -f storage/logs/laravel.log
   ```

2. **Leggi la documentazione completa:**
   ```bash
   cat FATTURAPA_INTEGRATION.md
   ```

3. **Contatta FatturaPA:**
   - https://www.fatturapa.gov.it/portal/cms/cms_cms_menup.jsp?contentId=cms_navigazione_supporto

---

**Tempo Stimato Setup:** 10-15 minuti  
**Difficoltà:** ⭐⭐☆☆☆ (Media-Bassa)  
**Prerequisiti:** API Key FatturaPA attiva
