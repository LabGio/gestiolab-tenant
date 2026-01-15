# Guida Simulazione Invio FatturaPA

## Comando Creato

È stato creato il comando artisan `fatturapa:simulate` per testare l'invio di fatture al sistema FatturaPA.

## Utilizzo

### 1. Visualizza le fatture disponibili

```bash
php artisan fatturapa:simulate --list
```

Questo comando mostra tutte le fatture presenti nel database con i loro dettagli.

### 2. Simulazione in modalità Dry-Run (senza invio reale)

```bash
php artisan fatturapa:simulate {INVOICE_ID} --dry-run
```

Esempio:
```bash
php artisan fatturapa:simulate 11 --dry-run
```

**Cosa fa:**
- ✓ Verifica la configurazione aziendale
- ✓ Genera il file XML FatturaPA
- ✓ Salva il file XML localmente in `storage/app/private/fatturapa/test/`
- ✗ NON invia realmente al sistema FatturaPA

### 3. Invio reale a FatturaPA

```bash
php artisan fatturapa:simulate {INVOICE_ID}
```

Esempio:
```bash
php artisan fatturapa:simulate 11
```

**Cosa fa:**
- ✓ Verifica la configurazione aziendale
- ✓ Genera il file XML FatturaPA
- ✓ Verifica la connessione con FatturaPA (API Key)
- ✓ Avvia l'upload
- ✓ Carica il file XML su FatturaPA
- ✓ Salva una copia locale in `storage/app/private/fatturapa/invoices/`
- ✓ Completa l'invio allo SDI (Sistema di Interscambio)
- ✓ Aggiorna lo stato della fattura nel database

### 4. Invio interattivo

Se esegui il comando senza parametri, verrà mostrata la lista delle fatture e potrai scegliere quale inviare:

```bash
php artisan fatturapa:simulate
```

## Requisiti

### 1. Configurazione API Key

Assicurati che nel file `.env` sia configurata la chiave API di FatturaPA:

```env
FATTURAPA_API_KEY=your_api_key_here
```

### 2. Configurazione Aziendale

Verifica che nel database sia presente la configurazione aziendale (tabella `company_settings`):

```bash
php artisan tinker
>>> App\Models\CompanySetting::first()
```

Se non esiste, creala tramite:
```bash
php artisan db:seed --class=CompanySettingSeeder
```

Oppure inseriscila manualmente nell'applicazione web.

### 3. Fattura con Cliente

La fattura deve avere:
- Un cliente associato con P.IVA valida
- Almeno un item/riga fattura
- Importo totale calcolato

## Processo di Invio

Il comando esegue questi step:

1. **Verifica Configurazione**: Controlla che esistano i dati aziendali necessari
2. **Generazione XML**: Crea il file XML nel formato FatturaPA standard
3. **Verifica API**: Testa la connessione con il servizio FatturaPA
4. **Upload Start**: Inizializza la sessione di upload
5. **Upload File**: Carica il contenuto XML
6. **Upload Stop**: Completa l'invio e lo invia allo SDI

## Output del Comando

Il comando fornisce un output dettagliato con:

- Tabella informativa sulla fattura
- Progress indicator per ogni step [1/6] ... [6/6]
- Indicatori di successo ✓ o errore ✗
- Informazioni su file generati e percorsi
- Suggerimenti per i prossimi passi

## File Generati

### In modalità Dry-Run:
- `storage/app/private/fatturapa/test/IT{PIVA}_{NUMERO}.xml`

### In modalità Invio Reale:
- `storage/app/private/fatturapa/invoices/IT{PIVA}_{NUMERO}.xml`

Dove:
- `{PIVA}` = Partita IVA dell'azienda (senza IT)
- `{NUMERO}` = Numero fattura senza caratteri speciali

Esempio: `IT00000000000_FAT2026000001.xml`

## Monitoraggio Post-Invio

Dopo l'invio, puoi:

1. **Controllare il database**:
   ```bash
   php artisan tinker
   >>> $invoice = App\Models\Invoice::find(11)
   >>> $invoice->fatturapa_status  // 'sent'
   >>> $invoice->fatturapa_sent_at
   >>> $invoice->fatturapa_key
   ```

2. **Monitorare le notifiche** (se configurato):
   ```bash
   php artisan fatturapa:poll
   ```

3. **Verificare nel dashboard web**:
   - Accedi all'applicazione web
   - Vai alla sezione FatturaPA
   - Controlla lo stato della fattura

## Troubleshooting

### Errore: "FatturaPA API Key non configurata"
- Verifica che `FATTURAPA_API_KEY` sia presente nel file `.env`
- Riavvia i servizi dopo aver modificato `.env`

### Errore: "Configurazione aziendale non trovata"
- Esegui: `php artisan db:seed --class=CompanySettingSeeder`
- Oppure crea manualmente i dati aziendali

### Errore: "Impossibile connettersi a FatturaPA"
- Verifica che l'API Key sia corretta
- Controlla la connessione internet
- Verifica che il servizio FatturaPA sia online

### Errore nella generazione XML
- Verifica che la fattura abbia tutti i dati necessari
- Controlla che il cliente abbia una P.IVA valida
- Assicurati che ci siano righe fattura

## Opzioni Avanzate

### Verbose Mode
Per vedere più dettagli (incluso preview XML):
```bash
php artisan fatturapa:simulate 11 --dry-run -v
```

### Force Re-send
Per re-inviare una fattura già inviata:
```bash
php artisan fatturapa:simulate 11
# Il comando chiederà conferma se la fattura è già stata inviata
```

## Test Completo

Per testare l'intero flusso in sicurezza:

```bash
# 1. Elenca le fatture
php artisan fatturapa:simulate --list

# 2. Simula senza inviare (dry-run)
php artisan fatturapa:simulate 11 --dry-run

# 3. Verifica il file XML generato
cat storage/app/private/fatturapa/test/IT00000000000_FAT2026000001.xml

# 4. Se tutto ok, invia realmente (solo in ambiente di test!)
# php artisan fatturapa:simulate 11
```

## Note di Sicurezza

⚠️ **ATTENZIONE**: 
- In modalità di **invio reale** (senza `--dry-run`), la fattura viene effettivamente inviata al Sistema di Interscambio
- Usa sempre `--dry-run` per i test
- Testa in un ambiente di staging prima di usare in produzione
- Le fatture inviate allo SDI hanno valore legale

## Stati FatturaPA

Una fattura può avere questi stati:

- `null` o `draft`: Non ancora inviata
- `sent`: Inviata allo SDI, in attesa di risposta
- `accepted`: Accettata dallo SDI
- `rejected`: Rifiutata dallo SDI
- `error`: Errore durante l'invio

## Prossimi Sviluppi

Possibili miglioramenti futuri:
- Invio batch di fatture multiple
- Schedulazione automatica invii
- Notifiche email sullo stato
- Dashboard real-time dello stato invii
- Esportazione report invii

---

**Creato da**: GitHub Copilot  
**Data**: 09/01/2026  
**Versione**: 1.0
