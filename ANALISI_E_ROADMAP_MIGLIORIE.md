# Analisi del progetto e roadmap di miglioramento

> **Documento storico:** analisi del 24 ottobre 2026, precedente alla
> decisione di convertire il progetto in multi-tenant. Affermazioni su
> architettura, sicurezza, test e priorità descrivono quella data e non
> certificano lo stato attuale. Per decisioni e verifiche correnti usare
> [STATO_PIANO_MULTI_TENANT.txt](STATO_PIANO_MULTI_TENANT.txt) e
> [PIANO_MULTI_TENANT.txt](PIANO_MULTI_TENANT.txt).

**Data dell’analisi:** 24 ottobre 2026  
**Destinatari:** prodotto e sviluppo GestioLab  
**Contesto:** gestionale web destinato principalmente a microimprese e PMI italiane

## Sintesi

GestioLab ha già una base funzionale ampia: anagrafiche, preventivi e ordini, DDT, fatturazione, note di credito, fatturazione elettronica attiva e passiva, prima nota e scadenze, gestione interventi, portale operatori, agenda, audit e lavorazioni conto terzi. La struttura Laravel include servizi di dominio e job in coda; sono presenti feature flag per attivare moduli opzionali.

**Non proporrei una riscrittura.** Investirei prima su protezione dei dati, affidabilità dei processi fiscali e di deploy, recuperabilità, test automatizzati e facilità d’uso per una piccola azienda senza reparto IT. Queste attività sono più urgenti dell’aggiunta di altri moduli.

L’applicazione appare orientata a una singola azienda attiva per installazione, scelta ragionevole per il mercato di riferimento. Non introdurrei complessità multi-tenant finché non esiste un requisito concreto di erogazione SaaS a più aziende.

## Perimetro e limiti

Ho esaminato struttura e file sorgente tracciati, rotte, modelli e servizi principali, configurazione, migrazioni, documentazione, test disponibili e workflow di deploy. Il repository contiene circa 135 migrazioni e diversi moduli applicativi; il documento è una valutazione architetturale e di prodotto, non una revisione riga per riga di ogni file.

Ho eseguito `php artisan test`: **83 test superati e 4 falliti** (506 asserzioni). Tre errori provengono da `ProductMatchingServiceTest`, che chiama `findOrCreateMatch()` non presente nel servizio; un test di `PassiveInvoiceWorkflowTest` si aspetta lo stato `processed`, mentre il risultato osservato è `received`. Questi file di test sono presenti localmente ma ignorati da Git: vanno prima riallineati con il comportamento desiderato e poi versionati.

Questa analisi non costituisce certificazione fiscale, parere legale o penetration test. Le regole di fatturazione, IVA e conservazione devono essere convalidate con commercialista, consulente e fornitori qualificati.

## Priorità immediate

| Priorità | Evidenza | Intervento proposto |
|---|---|---|
| **P0 — prima di distribuire o condividere il repository** | Sono versionati un file storico `old.env`, file SQL/XML di esempio e template d’ambiente con valori che sembrano credenziali non fittizie. Il dump SQL e l’XML di fattura possono contenere dati personali o aziendali. | Rimuovere dal repository i file operativi e i dati reali; sostituire i valori d’esempio con placeholder. Se una credenziale è mai stata valida, ruotarla e valutare la rimozione dalla cronologia Git. Tenere fixture anonime in una directory di test esplicitamente autorizzata. Non pubblicare valori o contenuti del dump. |
| **P0 — riservatezza dei documenti e delle firme** | La rotta pubblica `/storage/{path}` serve file dal disco `public` prima del gruppo `auth`; sul disco sono salvate firme DDT. La rotta è più ampia della rotta pubblica dedicata al logo aziendale. | Spostare firme e documenti riservati su un disco privato e servirli solo tramite controller autenticati e autorizzati sul singolo DDT/WorkOrder. Limitare la rotta pubblica ai soli asset deliberatamente pubblici (ad esempio i loghi) o rimuovere il fallback generico. Verificare anche PDF, XML, allegati e backup. |
| **P0 — trasporto del deploy** | Il workflow di deploy `g_test` usa FTP sulla porta 21. FTP non protegge le credenziali e il contenuto del trasferimento con cifratura. | Passare a SFTP/SSH o a un meccanismo di deploy cifrato disponibile sull’hosting. Verificare credenziali, permessi e chiavi; evitare che il deploy trasferisca dump, configurazioni storiche, file di test o fixture non necessarie. |
| **P1 — test riproducibili** | `.gitignore` ignora l’intera directory `/tests`: solo 6 file di test risultano tracciati, mentre ne esistono 30 nel workspace. Il workflow di deploy controlla la build frontend ma non esegue la suite. | Correggere le regole di ignore, includere i test desiderati nel repository e far fallire la CI quando test o build non passano. Prima, risolvere i 4 fallimenti osservati decidendo se correggere test o comportamento applicativo. |
| **P1 — impostazioni per il mercato italiano** | La configurazione predefinita usa locale `en` e Faker `en_US`, mentre il fuso orario di visualizzazione è già `Europe/Rome`. | Usare `it`/`it_IT` come impostazioni predefinite; uniformare traduzioni, date, separatori decimali, valuta EUR, messaggi di validazione e formati PDF. Conservare timestamp in UTC nel database e convertirli in modo coerente in UI, email, agenda e documenti. |

### Dettaglio dei rischi P0

1. **Credenziali e dati nel repository.** I template `.env.example` e `.env.testing.example` contengono password DB non vuote e il repository include `old.env` con chiavi per database, storage, posta e integrazioni. Anche se fossero credenziali di sviluppo, sono esempi da non riutilizzare: sostituirle e ruotare quelle eventualmente attive. Il dump `gestiolab.sql` e il file XML di fattura vanno trattati come dati sensibili finché non si verifica che siano sintetici e anonimizzati.
2. **Firma e storage pubblico.** Le firme sono archiviate su `public` e la rotta di fallback serve il contenuto del disco senza autenticazione. Una firma del cliente è un dato personale e una prova documentale: deve avere accesso controllato, log degli accessi sensibili e criteri di conservazione/cancellazione definiti. Non basta che i nomi dei file siano difficili da indovinare.
3. **Deploy.** Oltre alla cifratura, il deploy dovrebbe usare una lista positiva di file necessari all’applicazione, mantenere `.env` fuori dalla webroot, non sincronizzare i dati di sviluppo e prevedere una procedura documentata di rollback. La configurazione attuale va confrontata con la struttura effettiva dell’hosting prima di cambiare il workflow.

## Roadmap proposta

### Fase 1 — mettere in sicurezza e rendere recuperabile

- **Bonifica repository e deploy.** Separare codice, configurazioni d’esempio e dati; aggiungere regole esplicite per dump, backup, fatture di esempio e file di storage. Verificare che la directory pubblica del server contenga solo gli asset pubblici. Controllare anche gli altri workflow oltre a `g_test`.
- **Storage privato per documenti.** Centralizzare caricamento e download dei documenti sensibili; applicare autorizzazione per record e ruolo, nomi non prevedibili e controllo del MIME. Non esporre XML ricevuti, allegati, firme o ricevute SdI tramite URL pubblici permanenti.
- **Backup e ripristino verificati.** Automatizzare backup cifrati di database e file, conservarne copie fuori dall’hosting e provare periodicamente un ripristino completo su ambiente isolato. Documentare frequenza, responsabile, retention e obiettivo massimo di perdita dei dati.
- **Configurazione production-ready.** Fornire una checklist per `APP_ENV=production`, `APP_DEBUG=false`, URL HTTPS, chiave applicativa, cookie sicuri, connessioni e credenziali per ambiente. Non copiare mai file `.env` di sviluppo in produzione. Rendere ripetibile la procedura di deploy anche per hosting condiviso.
- **Cron e code affidabili.** Gli endpoint HTTP del cron richiedono token e HTTPS, ma accettano anche il token in query string e le rotte ammettono GET. Preferire chiamate POST con token solo in header, rate limit e, quando possibile, allowlist di rete; evitare che i token finiscano nei log. Monitorare job falliti, ritardi della coda e ultima esecuzione del polling FatturaPA, con avviso comprensibile all’amministratore.
- **Accesso per ruolo.** Mantenere separati i guard di utenti, agenti e operatori, ma introdurre permessi granulari per le operazioni amministrative e contabili. Verificare le policy record per record in particolare su fatture, dati bancari, firme, esportazioni e portali esterni; aggiungere autenticazione a più fattori per gli account amministrativi se il profilo di rischio lo richiede.

### Fase 2 — affidabilità amministrativa e fiscale

- **Documento fiscale come workflow esplicito.** Modellare stati e transizioni consentite per fatture, note di credito e documenti inviati a SdI. Dopo emissione/registrazione, impedire modifiche silenziose a importi, righe e numerazione; gestire correzioni con il flusso previsto (ad esempio nota di credito o documento sostitutivo, secondo il caso).
- **Numerazione senza collisioni.** Rendere atomica l’assegnazione dei progressivi per tipo, anno e azienda con vincolo univoco a database e gestione dei tentativi concorrenti. Testare creazione simultanea e rollback; non affidarsi solo alla ricerca del “primo numero libero”.
- **Precisione monetaria.** Rivedere l’uso di `float` nei calcoli contabili e negli importi residui. Usare DECIMAL nel database e una strategia decimale deterministica (o centesimi interi dove appropriato), con regole di arrotondamento esplicite e test sui casi limite, righe multiple, aliquote e acconti.
- **IVA e regole fiscali verificabili.** Versionare codici IVA e regole con date di validità, evitando di incorporare valori fiscali che possono cambiare. Aggiungere test per aliquote e nature, esenzioni, reverse charge, split payment, ritenute, bollo e altri casi supportati dal prodotto. Definire chiaramente cosa viene calcolato dal gestionale e cosa resta sotto responsabilità del professionista.
- **FatturaPA/SdI end-to-end.** Per fatture attive e passive, coprire con fixture anonimizzate generazione XML, validazione XSD, invio, ricevute, scarti, notifiche duplicate, retry e riconciliazione dello stato. Rendere idempotenti i job e preservare XML e ricevute con tracciabilità. Non dichiarare “conservazione a norma” sulla sola base del salvataggio dei file: integrare o documentare un processo/servizio conforme e validato.
- **Prima nota e quadratura.** Estendere i test della partita doppia a fatture, pagamenti parziali, acconti, note di credito e fatture passive; garantire che ogni scrittura sia bilanciata e che una ripetizione del job non duplichi movimenti. Rendere chiari all’utente gli errori di classificazione e la necessità di revisione contabile.
- **Integrità referenziale.** Per conversioni preventivo-ordine, DDT-fattura, scadenze-pagamenti e movimenti magazzino, verificare transazioni, vincoli, idempotenza e gestione delle cancellazioni. L’operatore deve poter ricostruire chi ha cambiato cosa e quando.

### Fase 3 — qualità operativa per PMI

- **Onboarding guidato.** Aggiungere una procedura iniziale breve: dati aziendali, regime fiscale, indirizzi, aliquote, numerazioni, pagamenti, logo, configurazione invio e test del primo documento. Evidenziare campi mancanti prima di generare XML o PDF.
- **Dashboard orientata all’azione.** Privilegiare scadenze imminenti/scadute, crediti e debiti aperti, fatture da inviare o con scarto, preventivi da seguire e interventi in agenda. Ogni indicatore dovrebbe portare direttamente alla lista filtrata e avere definizioni trasparenti.
- **Importazione con anteprima.** Per clienti, fornitori, prodotti e fatture passive, offrire template CSV, anteprima errori, deduplicazione, conferma e report scaricabile. Nessun import dovrebbe lasciare un risultato parziale non spiegato.
- **Anagrafiche italiane robuste.** Validare formalmente codice fiscale, partita IVA, CAP, provincia e codice destinatario/PEC quando pertinenti; accettare esplicitamente controparti estere. Non confondere validità sintattica con verifica ufficiale.
- **Esperienza mobile e accessibile.** Conservare il portale operatori, già utile per interventi e firme, e testarlo su smartphone reali: caratteri leggibili, target touch, rete instabile, ripresa bozza e feedback chiaro per firma o salvataggio non riuscito. Applicare accessibilità di base a form, errori e navigazione da tastiera anche nel backoffice.
- **Riduzione dell’errore umano.** Aggiungere ricerca globale per cliente/documento, conferme contestuali per azioni irreversibili, filtri salvabili e messaggi che spieghino come risolvere uno scarto SdI o un dato incompleto. Preferire annullamento tracciato a cancellazione definitiva di documenti amministrativi.
- **Esportazioni e riconciliazione.** Dare priorità a export filtrati di scadenze, pagamenti, movimenti e documenti per il commercialista, con totali riconciliabili e tracciamento di chi ha generato il file. Valutare import estratti conto solo dopo aver definito il processo di abbinamento e revisione manuale.
- **Dati personali e retention.** Definire tempi e responsabilità di conservazione, accesso, esportazione e cancellazione per anagrafiche, log, firme e allegati. Evitare di cancellare dati amministrativi soggetti a obblighi di conservazione; concordare le regole con il consulente.

### Fase 4 — manutenibilità e crescita

- **Test come parte del prodotto.** Tenere unit test per servizi di calcolo e feature test per flussi utente e autorizzazioni. Come baseline, coprire login/recupero account, numerazioni concorrenti, conversioni, DDT, fatture, note di credito, acconti, fatture passive, ruoli e download file. I test devono usare un database di test isolato e non dipendere da credenziali o dati personali.
- **CI distinta dal deploy.** Eseguire su ogni pull request test PHP, controlli di stile e build frontend; distribuire solo revisioni verdi e approvate. Usare credenziali di deploy dedicate e minimo privilegio. Evitare che un workflow manuale di pubblicazione sia l’unica garanzia di qualità.
- **Gestione errori e audit.** Standardizzare log strutturati con identificativo richiesta/documento, evitando token e dati personali non necessari. Rendere l’audit consultabile e protetto, registrare modifiche ai dati fiscali e ai permessi e definire retention e accesso ai log.
- **Osservabilità semplice.** Una PMI deve sapere se la posta, la coda, il backup o FatturaPA hanno smesso di funzionare senza leggere log tecnici. Aggiungere controlli di salute, alert sintetici e una pagina amministrativa con ultimo esito e azione consigliata.
- **Confini architetturali graduali.** Evitare una riorganizzazione massiva dei 63 controller. Nei nuovi interventi, spostare validazione in Form Request, autorizzazione in policy e processi multi-step in servizi transazionali; riutilizzare i servizi esistenti e consolidare duplicazioni solo quando c’è un caso concreto.
- **Performance basata su misure.** Analizzare query lente e N+1 nelle liste di fatture, prodotti, scadenze e agenda; aggiungere indici guidati dai filtri reali. Non introdurre Redis o infrastrutture aggiuntive senza misurare un bisogno.
- **Opzione SaaS futura.** Se il prodotto dovrà ospitare più aziende nello stesso database, progettare prima isolamento tenant per dati, file, job, numerazioni e autorizzazioni, con test di accesso incrociato. Per installazioni separate per cliente, mantenere semplice l’attuale modello a singola azienda attiva.

## Documentazione da aggiornare

- Sostituire le parti ancora da skeleton Laravel nel [README.md](README.md) con una guida installazione e gestione aggiornata; rivedere affermazioni come “production ready” e riepiloghi/metriche che non siano verificati dal codice e dalla CI.
- Aggiornare il riepilogo delle funzionalità: il riepilogo originario era
  datato ed è stato sostituito dalle indicazioni nel README.
- Unificare i riferimenti a setup, FatturaPA, scheduler e deploy; evitare percorsi assoluti della macchina di sviluppo come istruzioni operative riutilizzabili.
- Aggiungere procedure per backup/ripristino, gestione credenziali, aggiornamento database, recupero job falliti e contatto di assistenza.

## Ordine di esecuzione consigliato

1. **Subito:** mettere in sicurezza credenziali e dati versionati; sostituire FTP; impedire l’accesso pubblico alle firme e ai documenti.
2. **Prima del prossimo rilascio:** correggere ignore dei test, riallineare i 4 test falliti, aggiungere la CI bloccante e verificare backup/ripristino.
3. **Nella prima iterazione di prodotto:** localizzazione italiana completa, autorizzazioni granulari e verifiche automatiche sui flussi contabili/FatturaPA.
4. **Iterazioni successive:** onboarding, report operativi, import/export guidati, accessibilità e miglioramenti prestazionali guidati da misure.

## Criteri minimi di accettazione

- Nessuna credenziale o dato reale di cliente è presente nel repository o nell’artefatto di deploy.
- Firme, XML ricevuti e documenti riservati non sono scaricabili senza autenticazione e autorizzazione sul record.
- Il deploy avviene su trasporto cifrato e può essere annullato con una procedura documentata.
- Test e build eseguiti in CI; nessun fallimento noto viene ignorato o nascosto.
- Backup di database e file ripristinato con successo in una prova documentata.
- Generazione e invio dei documenti fiscali hanno test riproducibili per stati corretti, errori, retry e duplicati.
- Interfaccia, email e PDF sono coerenti con lingua, valuta, date e fuso orario italiani.
