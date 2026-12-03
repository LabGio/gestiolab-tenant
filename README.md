<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

# GestioLab - Sistema di Gestione Fatturazione Completo

Sistema Laravel completo per la gestione della fatturazione elettronica italiana con integrazione FatturaPA.

## 📋 Caratteristiche Principali

### ✨ Gestione Fatture Completa
- Creazione e gestione fatture
- Ordini e preventivi
- Documenti di trasporto (DDT)
- Clienti e fornitori
- Prodotti e categorie

### 🔌 Integrazione FatturaPA Completa
- **Fatturazione Attiva (Invio)**
  - Generazione XML conforme FatturaPA v1.2
  - Upload automatico a FatturaPA via API
  - Monitoraggio stato trasmissione in tempo reale
  - Notifiche di accettazione/rifiuto
  - Download ricevute di trasmissione

- **Fatturazione Passiva (Ricezione)**
  - Download automatico fatture ricevute
  - Parsing XML e estrazione dati
  - Collegamento automatico a fornitori
  - Archiviazione e gestione
  - Statistiche e analisi

- **Sistema Notifiche**
  - Polling automatico Pool FatturaPA (ogni 5 min)
  - Aggiornamento automatico stato fatture
  - Tracciamento completo degli eventi
  - Gestione errori e retry

## 🚀 Quick Start

### Installazione Rapida (10 minuti)

```bash
# Clone il repository
git clone <repo> gestiolab
cd gestiolab

# Setup ambiente
cp .env.example .env

# Installa dipendenze
composer install
npm install

# Configura database
php artisan migrate

# La piattaforma configura FatturaPA separatamente per ogni azienda.
```

La conversione multi-tenant è in corso: invii, job e comandi aziendali
rimangono bloccati fino alle verifiche integrate dei blocchi successivi.
Il cron HTTP richiede HTTPS e il token nell'header `X-Cron-Token`; dietro
un proxy HTTPS devono essere configurati esplicitamente i proxy attendibili.

**Per dettagli completi:** Leggi [FATTURAPA_GUIDE.md](FATTURAPA_GUIDE.md)

## 📚 Documentazione

- **[FATTURAPA_GUIDE.md](FATTURAPA_GUIDE.md)** - Guida unica (setup + comandi + troubleshooting)
- **[COMPANY_SETTINGS_README.md](COMPANY_SETTINGS_README.md)** - Configurazione dati aziendali

## 🔢 Numerazione documenti

La piattaforma imposta i numeri iniziali per ogni azienda alla creazione;
valgono per l'anno di creazione e negli altri anni si parte da 1. Le bozze
non hanno un numero definitivo: il progressivo è assegnato alla conferma
e non viene riutilizzato dopo la cancellazione.

## Impostazioni assistenza

Ogni azienda ha tariffe e soglie proprie, modificabili dalla piattaforma e
dall'amministratore aziendale. Alla creazione i valori sono: diritto di
chiamata 40 €, 30 minuti inclusi, tariffa oraria 40 €, avviso di scadenza
14 giorni prima e soglia minuti residui 60. Non si configurano più tramite
variabili `ASSISTANCE_*`.

I comandi aziendali `assistance:expire-subscriptions`,
`assistance:notify-subscriptions` e `agenda:send-reminder-emails`
richiedono `--tenant=ID` e il modulo abilitato. Rimangono bloccati durante
la transizione: scheduler e gestione delle sospensioni non sono ancora
operativi. Per le notifiche automatiche di assistenza e agenda, gli esiti
email incerti sono mostrati alla piattaforma per la verifica; l'operatore
può confermare l'invio o autorizzare un nuovo tentativo. L'invio richiede
MySQL e non può avvenire all'interno di una transazione del chiamante.
La conferma del server di posta non garantisce la consegna al destinatario.

## 🏗️ Architettura Tecnica

### Servizi Implementati
- `FatturapaService` - Integrazione API FatturaPA
- `FatturaXmlGenerator` - Generazione XML conforme standard
- `PassiveInvoiceService` - Gestione fatture ricevute

### Controller
- `FatturapaController` - Gestione invio e notifiche fatture
- `PassiveInvoiceController` - Gestione fatture ricevute
- `InvoiceController` - Gestione fatture (legacy)

### Job Scheduler
- `PollFatturapaNotifications` - Polling pool ogni 5 min
- `DownloadReceivedInvoices` - Download ogni 30 min
- `ProcessReceivedInvoices` - Processing ogni ora
- `ArchiveOldReceivedInvoices` - Archiviazione giornaliera

### Database Tables
- `invoices` - Fatture emesse (con campi FatturaPA)
- `fatturapa_notifications` - Notifiche ricevute
- `received_invoices` - Fatture ricevute
- Tabelle legacy: customers, products, orders, quotes, ddts, ecc.

## 🌐 Navigazione

| URL | Funzione |
|-----|----------|
| `/` | Homepage |
| `/dashboard` | Dashboard principale |
| `/invoices` | Gestione fatture |
| `/fatturapa` | Dashboard FatturaPA |
| `/fatturapa/list` | Fatture inviate |
| `/passive-invoices` | Dashboard fatturazione passiva |
| `/passive-invoices/list` | Fatture ricevute |
| `/company` | Dati aziendali |
| `/customers` | Gestione clienti |
| `/products` | Gestione prodotti |

## 🔐 Configurazione Sicurezza

- API Key in variabili ambiente (non committate)
- Validazione di tutti i dati XML
- Logging completo operazioni
- Rate limiting supportato
- Timeout configurabili
- Protezione CSRF
- SQL injection prevention

## 📊 Statistiche Progetto

- **Linee di codice:** 3,500+
- **File creati:** 15+
- **Service methods:** 30+
- **Database tables:** 10+
- **Routes:** 50+
- **Views:** 20+

## ✅ Stato Implementazione

- [x] Servizi API FatturaPA
- [x] Generazione XML
- [x] Upload fatture
- [x] Sistema notifiche
- [x] Fatturazione passiva
- [x] Job scheduler
- [x] Dashboard
- [x] Documentazione

## 📞 Supporto

### Problemi?

1. **Leggi la guida unica:**
  ```bash
  cat FATTURAPA_GUIDE.md
  ```

3. **Contatta FatturaPA:**
   - https://www.fatturapa.gov.it

### Link Utili

- **API FatturaPA:** https://api.fatturapa.com/ws/V10.svc/rest/help
- **Sito Ufficiale:** https://www.fatturapa.gov.it
- **Documentazione Laravel:** https://laravel.com/docs

## 📝 Changelog Recente

### v1.0.0 - Gennaio 2025
- ✅ Implementazione completa fatturazione elettronica
- ✅ Integrazione API FatturaPA
- ✅ Sistema notifiche
- ✅ Fatturazione passiva
- ✅ Job scheduler
- ✅ Documentazione completa

## 🛠️ Tech Stack

- **Framework:** Laravel 12
- **Database:** MySQL 8.0+
- **Queue:** Database (configurable)
- **Cache:** Redis (optional)
- **Email:** SMTP/Log
- **PDF:** DomPDF
- **Frontend:** Blade Templates + Tailwind CSS

## 📄 License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

---

**Versione:** 1.0.0  
**Data:** Gennaio 2025  
**Autore:** GestioLab Development Team  
**Status:** ✅ Production Ready

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
