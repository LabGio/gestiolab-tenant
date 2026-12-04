# Proposta tecnica: miglioramento aggancio prodotto su fatture passive

> **Proposta storica:** descrive la situazione e le fasi ipotizzate prima
> della conversione multi-tenant; non indica automaticamente ciò che è
> ancora da realizzare né certifica l'isolamento aziendale. Verificare il
> codice e il piano attuale prima di usarla per decisioni operative.

## Obiettivo

Rendere l'aggancio prodotto sulle righe di fattura passiva piu' affidabile, spiegabile e manutenibile, riducendo:

- i mancati agganci automatici
- i falsi positivi del fuzzy matching
- il lavoro manuale ripetitivo per fornitore
- i casi in cui il magazzino resta bloccato per assenza di prodotto associato

L'obiettivo principale e' introdurre un matching prioritario per fornitore + codice articolo XML, mantenendo compatibilita' con il flusso attuale basato su descrizione.

## Stato attuale

### Flusso esistente

All'import o alla risincronizzazione delle righe XML della fattura passiva:

1. la riga viene salvata in `received_invoice_lines`
2. se la riga e' in `inventory_mode = auto`, il sistema prova il match prodotto
3. prova prima un match diretto di `product_code` su `products.sku`, poi su `products.barcode`
4. se non trova nulla, prova un match per `supplier_id + descrizione normalizzata`
5. se non esiste gia' un alias, prova fuzzy matching su `products.name` e `products.description`
6. se la soglia e' superata, crea un alias persistente
7. se nessun match e' disponibile, registra il caso tra i non agganciati

Quando l'utente salva manualmente una riga con un prodotto selezionato, il sistema conferma un alias stabile tra `supplier_id + descrizione` e `product_id`.

### Limiti emersi

1. il codice articolo del fornitore non viene memorizzato come chiave stabile di apprendimento
2. il fuzzy matching puo' creare alias persistenti troppo presto
3. la descrizione e' una chiave fragile: basta una piccola variazione per rompere il match
4. l'interfaccia non espone il motivo dell'aggancio e il livello di affidabilita'
5. i non agganciati esistono a livello dati, ma manca una coda operativa in UI

## Direzione proposta

### Principio guida

Il sistema deve usare i segnali in ordine di affidabilita' decrescente:

1. alias esplicito per fornitore + codice articolo
2. match diretto su SKU o barcode globali
3. alias esplicito per fornitore + descrizione normalizzata
4. suggerimento fuzzy non definitivo
5. coda di revisione manuale

Questo evita che il fuzzy matching diventi la fonte primaria di verita'.

## Proposta architetturale

### 1. Nuova entita' per alias su codice fornitore

Introdurre una nuova tabella dedicata al mapping stabile tra fornitore e codice articolo esterno.

Nome proposto: `supplier_product_code_aliases`

Campi proposti:

- `id`
- `supplier_id`
- `code_type`
- `code_value`
- `normalized_code`
- `product_id`
- `confidence`
- `source`
- `last_used_at`
- `created_at`
- `updated_at`

Vincoli proposti:

- unique su `supplier_id + normalized_code`
- indice su `product_id`
- indice su `supplier_id + code_type`

Note:

- `normalized_code` serve per uniformare spazi, maiuscole, separatori e varianti banali
- `source` puo' essere ad esempio `manual`, `sku_exact`, `barcode_exact`, `review_confirmed`
- `code_type` va mantenuto a scopo diagnostico, ma il match puo' basarsi prima su `normalized_code`

### 2. Estensione del contesto di match sulla riga

Senza rompere lo schema attuale di `received_invoice_lines`, conviene aggiungere supporto logico a tutti i codici articolo presenti in XML, non solo al primo.

Dato che il parsing gia' salva tutti i codici in `meta.codici_articolo`, il motore di matching dovrebbe:

1. leggere `product_code` principale
2. leggere anche i codici addizionali da `meta.codici_articolo`
3. costruire una lista ordinata di candidate external codes
4. tentare il matching su tutti i codici prima di passare alla descrizione

Non e' obbligatorio cambiare subito lo schema delle righe, perche' il dato esiste gia' in `meta`.

### 3. Nuovo motore di matching a pipeline esplicita

Il servizio puo' restare concentrato in `ProductMatchingService`, ma va reso piu' esplicito. Propongo un metodo unico, ad esempio:

`matchReceivedInvoiceLine(ReceivedInvoice $invoice, ReceivedInvoiceLine $line): ProductMatchResult`

Il risultato dovrebbe contenere:

- `matched` boolean
- `product_id`
- `strategy` es. `supplier_code_alias`, `product_sku`, `product_barcode`, `supplier_description_alias`, `fuzzy_suggestion`, `none`
- `confidence`
- `explanation`
- `should_persist_alias`

Questo consente di:

- spiegare in UI perche' una riga e' stata agganciata
- distinguere un match automatico certo da un suggerimento
- evitare side effect nascosti nel mezzo del matching

### 4. Separare match certo da suggerimento fuzzy

Modifica chiave: il fuzzy matching non deve piu' creare subito un alias persistente.

Comportamento proposto:

- se il match arriva da alias codice o alias descrizione confermato, il prodotto viene assegnato automaticamente
- se il match arriva da SKU/barcode esatto, il prodotto viene assegnato automaticamente e il sistema puo' proporre di apprendere il mapping fornitore-codice
- se il match arriva da fuzzy, il sistema salva un suggerimento, ma non consolida l'alias finche' l'utente non conferma

Questo punto riduce il rischio di errori auto-appresi.

### 5. Apprendimento esplicito su salvataggio manuale

Quando l'utente salva manualmente una riga con `product_id` valorizzato:

- se la riga ha uno o piu' codici articolo XML, creare o aggiornare gli alias in `supplier_product_code_aliases`
- in parallelo mantenere l'alias descrittivo gia' esistente, ma come fallback secondario
- registrare il tipo di apprendimento nel campo `source`

In questo modo la correzione manuale diventa molto piu' utile per le fatture future dello stesso fornitore.

### 6. UI: rendere visibile il motivo del match

Nella schermata delle righe fattura aggiungere indicatori non invasivi:

- `Agganciato da codice fornitore`
- `Agganciato da SKU`
- `Agganciato da alias descrizione`
- `Suggerito da similarita' 86%`
- `Nessun match automatico`

Azioni utili in UI:

- conferma suggerimento
- cambia prodotto
- crea nuovo prodotto
- apprendi mapping per il fornitore
- ignora suggerimento

### 7. Coda di revisione dei non agganciati

Estendere l'uso di `supplier_unmatched_products` con una pagina di backoffice dedicata.

Vista proposta:

- filtro per fornitore
- ordinamento per occorrenze o ultima comparsa
- esempio di contesto riga
- suggerimenti prodotto candidati
- azione rapida per creare alias codice o alias descrizione

Questo trasforma un log tecnico in uno strumento operativo.

## Schema logico proposto

```mermaid
flowchart TD
    A[Riga XML importata] --> B{Codici articolo presenti?}
    B -->|Si| C[Cerca alias fornitore-codice]
    C -->|Trovato| D[Assegna prodotto]
    C -->|Non trovato| E[Cerca SKU o barcode globale]
    B -->|No| F[Cerca alias fornitore-descrizione]
    E -->|Trovato| D
    E -->|Non trovato| F
    F -->|Trovato| D
    F -->|Non trovato| G[Calcola suggerimento fuzzy]
    G -->|Alta confidenza| H[Proponi suggerimento da confermare]
    G -->|Bassa confidenza| I[Registra non agganciato]
    D --> J[Abilita magazzino se qty valida]
    H --> K[Attesa conferma utente]
    K -->|Conferma| L[Persisti alias corretto]
```

## Impatto tecnico previsto

### Database

Nuova migration consigliata:

- `create_supplier_product_code_aliases_table`

Possibili evoluzioni successive:

- aggiungere a `supplier_unmatched_products` un campo `match_status` per distinguere `open`, `reviewed`, `resolved`, `ignored`
- aggiungere a `received_invoice_lines` campi opzionali come `match_strategy`, `match_confidence`, `match_explanation`

Per ridurre l'impatto iniziale, questi ultimi campi possono essere introdotti in una seconda fase.

### Backend

Refactoring minimo consigliato:

1. introdurre una value object `ProductMatchResult`
2. introdurre lookup su `supplier_product_code_aliases`
3. centralizzare tutta la sequenza di matching in un solo metodo orchestratore
4. spostare la logica di apprendimento manuale in un metodo esplicito del service

### Frontend

Modifiche mirate alla pagina fattura passiva:

- badge del tipo di match sulla riga
- sezione suggerimenti quando il match e' fuzzy
- pulsante esplicito `Conferma e apprendi`
- pulsante esplicito `Associa e apprendi per codice`

## Piano di implementazione

### Fase 1 - Hardening backend senza impatto UI forte

Obiettivo: aumentare l'affidabilita' subito.

Attivita':

1. aggiungere tabella `supplier_product_code_aliases`
2. leggere tutti i codici articolo dalla riga
3. usare il matching per codice come primo step
4. in `updateLines`, se il salvataggio e' manuale e c'e' un codice, apprendere alias codice
5. mantenere alias descrizione come fallback

Beneficio:

- miglioramento immediato dei casi ricorrenti per fornitore

### Fase 2 - Suggerimenti controllati

Obiettivo: ridurre falsi positivi.

Attivita':

1. cambiare il fuzzy da auto-persistente a suggerimento non definitivo
2. introdurre `ProductMatchResult`
3. aggiungere strategia e confidenza nel risultato di matching

Beneficio:

- meno errori silenziosi
- comportamento piu' spiegabile

### Fase 3 - UI di revisione operativa

Obiettivo: chiudere il loop operativo.

Attivita':

1. mostrare strategia e confidenza in pagina fattura
2. creare vista per unmatched products
3. aggiungere azioni rapide di conferma mapping

Beneficio:

- meno lavoro disperso
- piu' controllo per amministrazione e magazzino

## Compatibilita' e migrazione

La proposta e' retrocompatibile se implementata in modo incrementale:

- gli alias descrittivi attuali restano validi
- i prodotti gia' agganciati sulle righe non cambiano
- la nuova tabella di alias codice puo' iniziare vuota e popolarsi nel tempo
- la UI attuale continua a funzionare anche senza le nuove azioni di conferma

Migrazione dati facoltativa:

- si puo' eseguire un backfill leggendo le righe fatture gia' collegate a un prodotto e costruendo alias codice dai relativi `product_code` o `meta.codici_articolo`
- il backfill va limitato alle righe con `supplier_id`, `product_id` e codice valorizzato
- conviene salvare questi alias con `source = backfill`

## Rischi e contromisure

### Rischio 1: codici esterni sporchi o incoerenti

Contromisura:

- normalizzazione aggressiva ma deterministica
- tracciamento del valore originale in contesto/log

### Rischio 2: piu' codici diversi per la stessa riga

Contromisura:

- tentare tutti i codici in ordine
- apprendere solo i codici confermati manualmente o quelli gia' coerenti con un match certo

### Rischio 3: collisioni di codice tra fornitori diversi

Contromisura:

- il mapping deve sempre essere scoping per `supplier_id`

### Rischio 4: apprendimento automatico troppo aggressivo

Contromisura:

- non consolidare alias da fuzzy senza conferma
- mantenere audit log dei mapping creati

## Test consigliati

### Test unitari

1. match su alias fornitore-codice
2. fallback su SKU
3. fallback su barcode
4. fallback su alias descrizione
5. fuzzy solo come suggerimento
6. unmatched quando nessuna strategia produce risultato
7. apprendimento manuale che crea alias codice e alias descrizione

### Test feature

1. import fattura con codice articolo noto e prodotto agganciato automaticamente
2. import fattura con codice sconosciuto ma descrizione gia' appresa
3. salvataggio manuale da UI con creazione alias codice
4. risincronizzazione XML che non sovrascrive le righe in manuale
5. carico di magazzino abilitato solo con prodotto associato e qty valida

## KPI da monitorare

Per misurare il miglioramento conviene tracciare:

- percentuale righe agganciate automaticamente
- percentuale match per strategia
- numero di unmatched per fornitore
- numero di correzioni manuali per fornitore
- percentuale suggerimenti fuzzy confermati o rifiutati

## Raccomandazione finale

La soluzione piu' efficace e a minor rischio e' partire da una Fase 1 focalizzata su alias per fornitore + codice articolo XML.

Motivi:

1. sfrutta un segnale piu' stabile della descrizione
2. migliora subito i casi ricorrenti
3. non richiede uno stravolgimento dell'interfaccia
4. prepara il terreno per una UI di suggerimenti e revisione piu' robusta

## Deliverable operativi suggeriti

Se questa proposta viene approvata, i task tecnici iniziali possono essere:

1. migration e model `SupplierProductCodeAlias`
2. refactor di `ProductMatchingService` con pipeline esplicita
3. aggiornamento del salvataggio manuale per apprendere alias codice
4. test unitari e feature sul nuovo flusso
5. badge UI per mostrare la strategia di match
