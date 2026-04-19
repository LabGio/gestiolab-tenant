# Modulo Contabile Finale

Il modulo contabile usa questa separazione logica:

- `invoices`, `received_invoices`, `fatturapa_notifications`: documenti fiscali e stato SDI.
- `prima_note`: testata contabile del fatto amministrativo.
- `movimenti_contabili`: righe dare/avere in partita doppia.
- `piani_dei_conti`, `conti`: struttura del piano dei conti gerarchico.
- `codici_iva`: regole deterministiche IVA con aggancio a conti IVA, ricavi e costi.
- `scadenze`, `pagamenti`: ciclo incassi/pagamenti indipendente ma collegato alla prima nota.

Mapping del file `db_v1.txt` sul modello applicativo attuale:

- `piano_dei_conti` -> `piani_dei_conti` + `conti`
- `movimenti_contabili` (testata) -> `prima_note`
- `movimenti_righe` -> `movimenti_contabili`
- `codici_iva` -> `codici_iva`

Regole operative:

- Fattura attiva: DARE cliente, AVERE ricavi, AVERE IVA a debito.
- Fattura passiva: DARE costi, DARE IVA a credito, AVERE fornitore.
- Incasso cliente: DARE banca/cassa, AVERE cliente.
- Pagamento fornitore: DARE fornitore, AVERE banca/cassa.

Principi di integrazione:

- La contabilizzazione resta indipendente dallo stato SDI, ma il documento contabile rimane tracciato al documento fiscale sorgente.
- Le regole sono solo esplicite: conto riga, codice IVA, tipo documento, configurazione di sistema.
- La quadratura DARE/AVERE viene verificata in modo deterministico prima del commit logico della registrazione.
