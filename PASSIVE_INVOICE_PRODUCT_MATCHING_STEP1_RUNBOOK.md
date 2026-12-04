# Runbook operativo - Punto 1 aggancio prodotti fatture passive

> **Runbook storico, non operativo durante la transizione multi-tenant.**
> Le istruzioni successive descrivono un rollout precedente e non sono
> state verificate per aziende separate. Il comando di backfill è bloccato
> dalla transizione e non va usato neppure in dry-run per aggirarla.
> Non eseguire migrazioni, backfill, chiamate al provider o test con dati
> reali seguendo questo documento. Dopo la conversione serviranno una
> procedura aggiornata, dati sintetici e verifiche su almeno due aziende.

## Scopo

Questo file descrive come completare il punto 1 del rollout del nuovo aggancio prodotti per fatture passive:

1. eseguire le migration necessarie
2. verificare che il codice applicato sia attivo
3. fare un test manuale guidato su casi reali
4. eseguire un backfill iniziale opzionale sugli alias codice fornitore
5. controllare i KPI iniziali dopo il rilascio

## Ambito del rilascio

Il rollout attiva queste funzionalita':

- alias stabile per `fornitore + codice articolo XML`
- metadata di match su `received_invoice_lines`
- coda review dei prodotti non agganciati
- azione `Ignora / non prodotto`
- KPI di matching in dashboard e statistiche
- comando CLI di backfill degli alias codice

## File coinvolti

Migration nuove:

- `database/migrations/2026_08_04_120000_create_supplier_product_code_aliases_table.php`
- `database/migrations/2026_08_04_120100_add_match_metadata_to_received_invoice_lines_table.php`
- `database/migrations/2026_08_04_130000_add_review_status_to_supplier_unmatched_products_table.php`

Comando operativo:

- `php artisan products:backfill-supplier-code-aliases`

UI di verifica:

- `/passive-invoices`
- `/passive-invoices/list`
- `/passive-invoices/statistics`
- `/passive-invoices/unmatched-products`

## Prerequisiti

Prima di procedere verifica:

1. backup del database disponibile
2. accesso shell al server applicativo
3. accesso come utente autenticato al backend
4. almeno 3-5 fatture passive reali con righe prodotto gia' note
5. almeno 1 fattura o fornitore con descrizioni variabili o codice articolo esterno noto

## Sequenza consigliata

### 1. Mettere il codice sul server

Portare in ambiente il branch o la release che contiene il nuovo matching.

Verifica minima:

```bash
git status
php artisan about
```

### 2. Eseguire le migration

Lanciare:

```bash
php artisan migrate
```

Se vuoi un controllo prima dell'esecuzione:

```bash
php artisan migrate --pretend
```

Verifica attesa:

- tabella `supplier_product_code_aliases` presente
- colonne `match_strategy`, `match_confidence`, `match_explanation` presenti su `received_invoice_lines`
- colonne `status`, `resolved_at`, `resolved_product_id` presenti su `supplier_unmatched_products`

### 3. Verificare i test automatici minimi

Se l'ambiente lo consente, eseguire almeno questa suite:

```bash
php artisan test tests/Feature/PassiveInvoiceProductMatchingTest.php tests/Feature/PassiveInvoiceWorkflowTest.php tests/Feature/PassiveInvoiceNewProductTest.php
```

Esito atteso:

- tutti i test passano

## Test manuale guidato

### Caso A - Match automatico da codice fornitore

Obiettivo:

- verificare che una riga con codice articolo gia' appreso trovi il prodotto senza intervento manuale

Passi:

1. aprire una fattura passiva di un fornitore gia' lavorato
2. verificare una riga con `Codice XML` noto
3. controllare che la riga mostri badge tipo `Codice fornitore`, `SKU` o `Barcode`
4. controllare che `Prodotto` sia gia' valorizzato
5. controllare che il carico sia abilitato solo se la quantita' e' valida

Esito atteso:

- la riga e' gia' agganciata
- il motivo del match e' visibile in pagina

### Caso B - Suggerimento fuzzy senza auto-conferma

Obiettivo:

- verificare che il sistema non assegni da solo un prodotto incerto

Passi:

1. aprire una fattura passiva con descrizione simile a un prodotto esistente ma senza alias codice e senza alias descrizione
2. controllare il badge della riga
3. verificare che sia indicato `Suggerimento`
4. verificare che il prodotto non sia agganciato automaticamente

Esito atteso:

- la riga resta da confermare
- il sistema non crea un'associazione silenziosa

### Caso C - Conferma manuale da fattura

Obiettivo:

- verificare che una conferma manuale insegni davvero il match al sistema

Passi:

1. scegliere una riga non agganciata
2. selezionare il prodotto corretto
3. salvare la fattura
4. aprire un'altra fattura dello stesso fornitore con lo stesso codice articolo oppure descrizione equivalente

Esito atteso:

- la prima riga viene salvata come `Confermato manualmente`
- il sistema crea alias descrittivo e alias codice fornitore
- la fattura successiva viene agganciata in automatico

### Caso D - Nuovo prodotto da fattura

Obiettivo:

- verificare che la creazione di un nuovo prodotto continui a funzionare

Passi:

1. selezionare `Nuovo prodotto` su una riga con quantita' valida
2. salvare
3. verificare creazione prodotto e movimento di magazzino

Esito atteso:

- prodotto creato correttamente
- riga marcata come `Nuovo prodotto`
- carico presente se la riga lo richiede

### Caso E - Review queue dei non agganciati

Obiettivo:

- verificare il flusso operativo della coda review

Passi:

1. aprire `/passive-invoices/unmatched-products`
2. verificare che gli elementi aperti compaiano nello stato `Aperti`
3. usare un suggerimento rapido su una riga
4. verificare che il record passi a `Risolti`
5. su un'altra riga usare `Ignora / non prodotto`
6. verificare che il record passi a `Ignorati`

Esito atteso:

- la coda si svuota dei casi reali lavorati
- i casi non di magazzino non continuano a tornare tra gli aperti

## Backfill iniziale consigliato

Il backfill non e' obbligatorio per avviare il sistema, ma conviene farlo presto per aumentare subito il tasso di match automatico.

### Dry run iniziale

```bash
php artisan products:backfill-supplier-code-aliases --dry-run
```

Serve a capire quante righe storiche possono generare alias senza scrivere nulla.

### Backfill limitato per un fornitore pilota

```bash
php artisan products:backfill-supplier-code-aliases --supplier=ID_FORNITORE
```

Usalo su 1-2 fornitori rilevanti per convalidare il risultato sui dati reali.

### Backfill completo

```bash
php artisan products:backfill-supplier-code-aliases
```

### Backfill a blocchi

Se vuoi procedere per lotti:

```bash
php artisan products:backfill-supplier-code-aliases --limit=500
```

## Cosa controllare dopo il backfill

Verifiche consigliate:

1. aprire `/passive-invoices/statistics`
2. controllare la sezione `Agganci per strategia`
3. aprire `/passive-invoices`
4. controllare la card `Agganci automatici`
5. aprire `/passive-invoices/unmatched-products`
6. verificare il numero di `Aperti`, `Ignorati`, `Risolti`

Segnali positivi attesi:

- aumento di `supplier_code_alias`
- diminuzione progressiva dei casi `fuzzy_suggestion`
- diminuzione dei record `open` in review queue

## Query/controlli rapidi opzionali

Se hai accesso SQL, puoi verificare rapidamente:

```sql
select count(*) from supplier_product_code_aliases;
select status, count(*) from supplier_unmatched_products group by status;
select match_strategy, count(*) from received_invoice_lines group by match_strategy order by count(*) desc;
```

## Criteri di accettazione del rollout

Considera il punto 1 completato quando:

1. le migration sono applicate senza errori
2. i test automatici mirati passano
3. almeno un fornitore pilota aggancia automaticamente una fattura grazie al codice articolo
4. la review queue e' usabile da browser
5. il team sa distinguere un caso `Suggerimento` da un caso `Codice fornitore`

## Rischi operativi da tenere presenti

1. se fai il backfill completo senza un dry run iniziale, potresti apprendere codici storici sporchi senza accorgertene subito
2. se gli utenti ignorano il badge `Suggerimento`, potrebbero aspettarsi un aggancio automatico che non deve avvenire
3. se una riga non e' un prodotto di magazzino, va marcata `Ignora / non prodotto` invece di forzare un'associazione

## Ordine consigliato in produzione

1. `php artisan migrate`
2. `php artisan test tests/Feature/PassiveInvoiceProductMatchingTest.php tests/Feature/PassiveInvoiceWorkflowTest.php tests/Feature/PassiveInvoiceNewProductTest.php`
3. `php artisan products:backfill-supplier-code-aliases --dry-run`
4. `php artisan products:backfill-supplier-code-aliases --supplier=ID_FORNITORE_PILOTA`
5. verifica manuale su 3-5 fatture passive
6. `php artisan products:backfill-supplier-code-aliases`
7. verifica KPI da dashboard e statistiche

## Nota finale

Questo runbook copre il rollout funzionale. Non sostituisce le normali procedure del tuo ambiente per backup, manutenzione applicativa o deploy.
