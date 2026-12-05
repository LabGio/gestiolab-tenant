# FatturaPA in GestioLab

## Stato e avvertenze

La conversione multi-tenant dell'integrazione è **incompleta**. Il blocco
di transizione impedisce le operazioni aziendali interessate: non attivare
polling, code, cron o invii reali. Nessun esempio seguente costituisce
autorizzazione a contattare il provider.

Il polling è stato parzialmente convertito per azienda, ma mancano
classificazione strutturata delle notifiche, gestione degli esiti e
verifiche integrate. Le notifiche attive non verificate restano in attesa,
le fatture collegate sono indicate come da verificare e il reinvio delle
fatture già inviate è temporaneamente disabilitato. Dettagli ed esempi
necessari: [COSA_SERVE_NOTIFICHE_FATTURAPA.txt](COSA_SERVE_NOTIFICHE_FATTURAPA.txt).

## Configurazione

I parametri tecnici comuni sono `FATTURAPA_API_BASE`, `FATTURAPA_TIMEOUT`,
`FATTURAPA_HTTP_RETRIES` e `FATTURAPA_HTTP_RETRY_SLEEP_MS`. La piattaforma
configura per ogni azienda chiave API, polling, passive, notifiche, cache,
abbinamento prodotti e parametri XML; verifica manualmente che la chiave
appartenga all'azienda prima di inserirla.

La chiave è cifrata, non è mostrata, può essere sostituita o rimossa e non
può essere assegnata a due aziende. Una chiave mancante non usa credenziali
globali. Proteggere `APP_KEY` e includerla nel piano di backup; prima di una
rotazione conservare la vecchia chiave in `APP_PREVIOUS_KEYS` e pianificare
la ricifratura prima di rimuoverla. Non inserire chiavi o URL firmati in
documenti, comandi o log.

Polling e ricezione passive sono indipendenti dal modulo aziendale di invio.
L'intervallo del polling è per azienda, in minuti interi e almeno un minuto.
I report di download passive sono distinti dalle notifiche degli eventi e
sono previsti solo se abilitati e con indirizzo aziendale configurato.

## Flussi previsti e limiti attuali

- **Attivo:** generazione XML e invio delle fatture confermate; le bozze non
  possono essere inviate. La verifica end-to-end degli esiti SdI è aperta.
- **Pool:** il polling registra eventi per l'azienda e cerca i collegamenti
  ai documenti; non attribuisce un esito fiscale definitivo a una notifica
  attiva non verificata. Le notifiche di vendita o direzione incerta senza
  fattura o nota collegata sono visibili solo nell'elenco della piattaforma,
  senza payload né URL; non sono necessariamente errori. Gli acquisti senza
  fattura restano visibili all'azienda.
- **Passivo:** eventi e documenti ricevuti possono essere acquisiti,
  elaborati e archiviati. Se il download automatico è abilitato, il polling
  lo ritenta anche per eventi già registrati. I percorsi di recupero e i file
  devono ancora essere collaudati end-to-end. Elaborazione e archiviazione
  in blocco segnalano un errore se almeno una fattura fallisce, pur
  continuando con le altre; eventuali operazioni già riuscite restano
  eseguite. L'elaborazione non aggiorna lo stato di una fattura se
  l'applicazione dei relativi movimenti di magazzino fallisce.
  La lavorazione rimane manuale, con dati preselezionati: l'opzione
  «elaborazione automatica» non pianifica lavori. L'archiviazione automatica
  avviene invece giornalmente per fatture elaborate da più giorni della
  soglia aziendale, anche se non saldate; zero la disattiva. Le impostazioni
  sono ricontrollate all'esecuzione. La transizione resta bloccata.
- Gli eventi FatturaPA rimangono consultabili nell'applicazione; non sono
  previste email automatiche per tali eventi.

I record principali sono `invoices`, `received_invoices` e
`fatturapa_notifications`. I file scaricati e gli URL del provider possono
contenere dati riservati o token temporanei; la protezione complessiva e la
retention sono ancora da definire e verificare.
I download e le letture XML/Pool verificano tenant e cartella del singolo
documento o notifica; per le passive la cartella deriva dalla chiave
FatturaPA della fattura. Percorsi precedenti non conformi sono respinti.
Su autorizzazione del committente sono stati eliminati 91 vecchi XML/P7M
dalle cartelle storiche locali; altri ambienti non sono stati modificati.
I percorsi privati rifiutano symlink già presenti, ma il controllo non è
atomico con l'accesso: occorre impedire modifiche non autorizzate alle
directory. Un arresto improvviso può lasciare file temporanei privati.
Permessi e assetto di eventuali altri ambienti restano da verificare.

## Esiti fiscali da completare

- Scarto SdI verificato: correzione salvata e reinvio manuale con lo stesso
  numero e un nuovo nome file.
- Rifiuto PA NE/EC02 verificato nei termini: nuova bozza collegata, senza
  nota di credito, con nuovo numero assegnato alla conferma.
- Contestazione B2B/B2C o PA oltre i termini: nota di credito e nuova
  fattura, non reinvio dello stesso documento.

Questi flussi non sono ancora implementati integralmente. Descrizioni libere
o un rifiuto generico non bastano a scegliere il percorso; occorrono codici,
XML e correlazioni verificati. Non automatizzare il reinvio.

## Componenti e comandi

Il servizio `FatturapaService` comunica con il provider; i job FatturaPA
ricevono un tenant esplicito. `PollFatturapaNotifications` registra gli
eventi; i job di download, elaborazione e archiviazione gestiscono le passive.
Il dispatcher è descritto in [CRON_JOBS_GUIDE.md](CRON_JOBS_GUIDE.md).

I comandi aziendali `fatturapa:poll --tenant=ID_AZIENDA` e
`fatturapa:pool-download-files --tenant=ID_AZIENDA`, il controllo di
connessione `fatturapa:test --tenant=ID_AZIENDA` e il collegamento metadati
`fatturapa:link-purchase-metadata --tenant=ID_AZIENDA` restano bloccati
durante la transizione. Il controllo di connessione contatta il provider:
richiede autorizzazione esplicita e non certifica la possibilità di inviare.
`fatturapa:simulate --tenant=ID_AZIENDA` può elencare fatture con `--list`
o generare un XML di prova per una fattura confermata, senza invii al
provider; anche senza `--dry-run` non effettua invii reali. Richiede il
modulo di invio abilitato e salva l'XML sul disco privato. Gli altri comandi
storici non sono una scorciatoia per aggirare il blocco; verificare
conversione e permessi prima di usarli in un ambiente autorizzato.

## Diagnostica

- Chiave assente: la piattaforma deve configurarla per l'azienda corretta.
- Polling bloccato: è il comportamento previsto durante la transizione.
- Evento non riconosciuto o collegamento incerto: mantenere il caso in
  verifica, senza dedurre lo stato da parole nella descrizione.
- File o download non disponibili: verificare il caso senza esporre nei log
  il payload o URL firmati. Non presumere un guasto permanente del provider.

Lo stato complessivo e i test effettivamente eseguiti sono documentati in
[STATO_PIANO_MULTI_TENANT.txt](STATO_PIANO_MULTI_TENANT.txt).
