# Modulo contabile

> Aggiornamento 4 dicembre 2026: il progetto è in transizione multi-tenant.
> I flussi operativi e l'isolamento contabile richiedono le verifiche del
> piano; non usare questa guida come autorizzazione al rilascio.

Il modulo contabile usa questa separazione logica:

- `invoices`, `received_invoices`, `fatturapa_notifications`: documenti fiscali e stato SDI.
- `prima_note`: testata contabile del fatto amministrativo.
- `movimenti_contabili`: righe dare/avere in partita doppia.
- `piani_dei_conti`, `conti`: struttura del piano dei conti gerarchico.
- `codici_iva`: regole deterministiche IVA con aggancio a conti IVA, ricavi e costi.
- `scadenze`, `pagamenti`: ciclo incassi/pagamenti indipendente ma collegato alla prima nota.

Regole operative:

- Fattura attiva: DARE cliente, AVERE ricavi, AVERE IVA a debito.
- Fattura passiva: DARE costi, DARE IVA a credito, AVERE fornitore.
- Incasso cliente: DARE banca/cassa, AVERE cliente.
- Pagamento fornitore: DARE fornitore, AVERE banca/cassa.

Principi di integrazione:

- La contabilizzazione resta indipendente dallo stato SDI, ma il documento contabile rimane tracciato al documento fiscale sorgente.
- Le regole sono solo esplicite: conto riga, codice IVA, tipo documento, configurazione di sistema.
- La quadratura DARE/AVERE viene verificata in modo deterministico prima del commit logico della registrazione.

## Workflow Utente

Questa sezione descrive il flusso operativo lato utente per contabilizzare:

- una fattura attiva appena emessa;
- una fattura passiva appena ricevuta/importata.

Nota generale:

- con il modulo contabilità abilitato, verificare la prima nota dei documenti
  confermati; una bozza non equivale a una fattura emessa;
- in `ordinaria` l'utente vede anche la partita doppia;
- in `semplificata` le scritture vengono comunque generate internamente, ma possono restare nascoste in interfaccia.

### 1. Workflow Utente - Fattura Attiva Appena Fatta

Obiettivo:

- emettere la fattura al cliente;
- verificare che il sistema abbia generato la prima nota di emissione;
- controllare scadenza e importo da incassare.

Passi operativi:

1. Apri il menu `Fatture` e crea la fattura.
	Commento: il punto di ingresso tipico e `Fatture -> Nuova fattura` oppure la creazione da ordine/DDT, se il flusso commerciale parte da documenti precedenti.

2. Compila i dati principali della fattura.
	Commento: verifica cliente, data documento, righe, imponibile, aliquote IVA e totale. La contabilizzazione usa questi dati; se qui c'e un errore, l'errore si riflette direttamente in prima nota.

3. Salva e conferma la fattura.
	Commento: con contabilità abilitata il sistema registra la prima nota di tipo `emissione_fattura_attiva` per la fattura non più in bozza.

4. Apri la scheda della fattura appena salvata.
	Commento: nella scheda e presente il riquadro `Contabilita` con il collegamento alla `Prima nota (emissione)`.

5. Controlla che la `Prima nota (emissione)` sia presente.
	Commento: se vedi un riferimento tipo `#ID · data`, la registrazione esiste gia. Se invece compare `Non ancora registrata`, la contabilizzazione non e andata a buon fine e va verificata.

6. Entra nella prima nota dal link dedicato.
	Commento: qui l'utente controlla la registrazione contabile generata dal documento fiscale, senza doverla reinserire manualmente.

7. Verifica la logica contabile della fattura attiva.
	Commento: la scrittura attesa e:

- DARE cliente;
- AVERE ricavi;
- AVERE IVA a debito.

8. Controlla che imponibile, IVA e totale coincidano con la fattura.
	Commento: il controllo minimo utente e che i totali della prima nota tornino con il documento emesso. Se non coincidono, di solito il problema nasce da righe, aliquote o configurazione conti/codici IVA.

9. Verifica la scadenza nel riquadro `Contabilita` oppure nel menu `Contabilita -> Scadenze`.
	Commento: la scadenza rappresenta il credito verso cliente ancora da incassare. Il campo `Residuo` e il valore che resta aperto.

10. Se necessario, apri `Contabilita -> Prima Nota` e cerca per numero fattura o nome cliente.
	 Commento: questo e il controllo trasversale piu utile quando vuoi vedere se la registrazione e presente anche nell'archivio contabile generale.

11. Quando il cliente paga, registra l'incasso dal flusso pagamenti/incassi.
	 Commento: la scrittura attesa di incasso e:

- DARE banca/cassa;
- AVERE cliente.

12. Ricontrolla il residuo della scadenza.
	 Commento: a pagamento registrato, il residuo deve ridursi o azzerarsi. Questo e il segnale operativo che la fattura e stata contabilizzata e poi incassata correttamente.

Sintesi pratica per l'utente:

- prima emetti la fattura;
- poi controlli il box `Contabilita` nella scheda fattura;
- poi apri la prima nota;
- infine monitori la scadenza fino all'incasso.

### 2. Workflow Utente - Fattura Passiva Ricevuta

Obiettivo:

- acquisire la fattura fornitore;
- controllare classificazione contabile e IVA;
- verificare prima nota di ricezione e debito verso fornitore;
- preparare il pagamento.

Passi operativi:

1. Importa o crea la fattura passiva ricevuta.
	Commento: il flusso puo partire da notifica/XML ricevuto oppure da creazione della fattura passiva collegata alla notifica. Il sistema crea il documento passivo e ne salva i dati fiscali principali.

2. Apri la scheda della fattura passiva.
	Commento: nella scheda trovi il riquadro `Contabilità` con `Prima nota (ricezione)`, `Scadenza` e accessi rapidi a `Prima nota`, `Scadenze` e `Pagamenti`.

3. Verifica che la `Prima nota (ricezione)` sia gia presente.
	Commento: alla ricezione/import il sistema prova a registrarla automaticamente. Se il link e presente, la contabilizzazione iniziale esiste gia.

4. Controlla le righe fattura nell'area `Righe fattura (ibrido: auto + manuale)`.
	Commento: questo e il punto piu importante per la fattura passiva, perche da qui dipendono conto costo e codice IVA usati nella scrittura.

5. Se le righe non sono complete, usa `Sync da XML`.
	Commento: il pulsante rilegge le `DettaglioLinee` del file XML. Le classificazioni in modalita `MANUAL` non devono essere sovrascritte.

6. Controlla per ogni riga il conto contabile e il codice IVA assegnati.
	Commento: la contabilizzazione passiva usa regole esplicite. In pratica l'utente deve verificare che ogni costo stia finendo nel conto giusto e con l'IVA giusta.

7. Correggi manualmente le righe che non sono classificate bene.
	Commento: questo passaggio e fondamentale per avere una scrittura attendibile. Se una riga e di consulenza, merci, servizi, cespiti o spese varie, il conto deve riflettere quella natura.

8. Dopo le modifiche, verifica o rigenera la contabilizzazione della fattura.
	Commento: il sistema e pensato per rigenerare la prima nota della fattura passiva quando cambia la ripartizione per conti, cosi la partita doppia resta coerente con la classificazione finale delle righe.

9. Apri la prima nota della fattura passiva.
	Commento: qui controlli la registrazione contabile della ricezione del documento fornitore.

10. Verifica la logica contabile della fattura passiva.
	 Commento: la scrittura attesa e:

- DARE costi;
- DARE IVA a credito;
- AVERE fornitore.

11. Se il codice IVA prevede casi speciali, controlla le righe generate con piu attenzione.
	 Commento: reverse charge, split o IVA indetraibile possono produrre movimenti diversi dalla casistica base. In questi casi il controllo utente sul codice IVA e ancora piu importante.

12. Controlla la scadenza della fattura passiva.
	 Commento: la scadenza rappresenta il debito aperto verso il fornitore. Il `Residuo` indica quanto resta da pagare.

13. Usa `Contabilita -> Scadenze` per vedere tutte le fatture passive aperte.
	 Commento: questo e il punto pratico per programmare i pagamenti e non limitarsi al singolo documento.

14. Quando effettui il pagamento, registra il movimento nel flusso `Pagamenti`.
	 Commento: la scrittura attesa di pagamento e:

- DARE fornitore;
- AVERE banca/cassa.

15. Ricontrolla il residuo dopo il pagamento.
	 Commento: se il residuo si azzera, il ciclo passivo e chiuso correttamente sia lato documentale sia lato contabile.

Sintesi pratica per l'utente:

- prima acquisisci la fattura passiva;
- poi controlli e sistemi le righe;
- poi apri la prima nota di ricezione;
- infine monitori la scadenza fino al pagamento.

### 3. Checklist Rapida Utente

Per fattura attiva:

- fattura salvata correttamente;
- prima nota di emissione presente;
- totale coerente;
- scadenza generata;
- residuo aggiornato dopo l'incasso.

Per fattura passiva:

- fattura importata o creata correttamente;
- righe classificate con conto e codice IVA corretti;
- prima nota di ricezione presente;
- debito fornitore corretto;
- scadenza generata;
- residuo aggiornato dopo il pagamento.

### 4. Commenti Operativi Importanti

- La contabilizzazione non va pensata come un inserimento separato: in questo modulo nasce direttamente dal documento fattura.
- La qualita della registrazione dipende soprattutto da tre elementi: righe documento, codice IVA, conto contabile.
- Per la fattura attiva il controllo utente e soprattutto di verifica.
- Per la fattura passiva il controllo utente e anche di classificazione, quindi piu delicato.
- Se una prima nota non compare, il primo controllo da fare e sulla scheda documento; il secondo e nell'archivio `Contabilita -> Prima Nota`.
