# Cron, scheduler e code

## Stato attuale

**Non attivare scheduler, worker o cron reali durante la transizione
multi-tenant.** Il blocco 8 è ancora aperto: recupero dopo arresti,
notifiche fiscali e verifiche integrate non sono completati. Nessun esempio
qui autorizza il rilascio.
Consultare [STATO_PIANO_MULTI_TENANT.txt](STATO_PIANO_MULTI_TENANT.txt).

## Architettura prevista

`routes/console.php` registra ogni minuto `tenants:dispatch-automations`.
Il dispatcher seleziona le aziende attive e accoda lavori con tenant
esplicito. Il lavoro richiede contesto e modulo quando previsto:

- scadenza abbonamenti assistenza dalle 07:50;
- notifiche assistenza dalle 08:00;
- promemoria agenda in slot di cinque minuti;
- archiviazione passive una volta al giorno dalla mezzanotte nel fuso
  dell'applicazione, per aziende con passive abilitate e soglia maggiore
  di zero. Sono selezionate solo le fatture elaborate da più giorni della
  soglia aziendale, anche con scadenze non saldate;
- polling FatturaPA secondo l'intervallo dell'azienda, se abilitato e con
  chiave configurata, indipendentemente dal modulo di invio.

Lo scheduler registra anche una manutenzione giornaliera di piattaforma
`audit:prune-expired`: elimina dalla connessione audit, a lotti, gli eventi
che hanno raggiunto un anno, inclusi quelli di piattaforma. Non svuota
indiscriminatamente il registro. Il committente ha confermato la verifica
degli obblighi per questa conservazione; backup e log su file seguono regole
distinte. Anche il comando diretto rimane bloccato durante la transizione.
La pianificazione non prova l'esecuzione effettiva sul server.

Questi sono comportamenti implementati parzialmente, non una certificazione
operativa.

La soglia è riletta all'esecuzione: zero disattiva l'archiviazione
automatica. L'età decorre dalla data di elaborazione; lo stato e la data
sono ricontrollati sotto blocco prima dell'archiviazione. Un errore su
una fattura fa fallire il lavoro, anche se altre sono già state archiviate;
il token segue la procedura di verifica manuale descritta sotto.
La lavorazione delle passive rimane manuale: l'opzione di elaborazione
automatica non avvia alcun lavoro.

La piattaforma dispone di un flusso minimo di sospensione e riattivazione.
Alla riattivazione vengono registrati i promemoria di impegni aperti con
email non ancora registrata come inviata e scadenza già raggiunta, anche
per gli impegni senza invio email abilitato. La scadenza del promemoria è
la data dell'impegno meno l'anticipo configurato. Questi promemoria non
generano email né avvisi al login e sono visibili per verifica soltanto
alla piattaforma, che può prenderli in carico senza autorizzarne l'invio.
La registrazione resta anche dopo la presa in carico o la rimozione
dell'impegno; il promemoria già registrato rimane escluso anche se
l'impegno viene spostato. I promemoria non ancora dovuti seguono il
comportamento normale.

Il cambio di stato e il comando agenda condividono un blocco MySQL: se
l'invio agenda è in corso il cambio viene rifiutato e va riprovato. Le altre
attività già avviate non vengono interrotte. Servono ancora prove complete
su richieste e job concorrenti e sulla gestione generale della sospensione.
La tabella `tenant_missed_agenda_reminders` richiede la relativa migrazione;
la cancellazione aziendale dovrà gestirne esplicitamente la conservazione.

Un job pianificato con token ormai concluso o sostituito viene ignorato e
segnalato nei log, impedendo il rieseguimento di un vecchio job rimasto in
coda dopo il completamento. Un token pendente senza lavoro riconoscibile
nella coda database o nei lavori sospesi compare nella piattaforma. Dopo
verifica degli effetti, solo la piattaforma può indicare «già completato»
oppure autorizzare un nuovo tentativo: quest'ultimo può ripetere gli effetti
e il turno viene nuovamente pianificato alla successiva esecuzione utile.
Un lavoro presente o in esecuzione impedisce la risoluzione. I lavori
falliti dopo i tentativi disponibili restano in attesa di verifica.

Il controllo del token legge con un'unica query il payload della coda database
e i lavori sospesi, per non perdere un trasferimento fra le due tabelle;
non esportare né registrare i payload nei log. Le prove complete con worker
concorrenti, arresti reali, sospensioni e ripristino restano necessarie:
queste protezioni non certificano la ripresa operativa.

## Coda

Per il dispatcher è richiesta la connessione `database` sul database
applicativo, con `after_commit` disattivato e `retry_after` maggiore di
300 secondi. Il default `DB_QUEUE_RETRY_AFTER=360` è superiore al timeout
di 300 secondi dei job aziendali. La modalità `sync` non è un'alternativa
supportata dal dispatcher.

`cron/queue-worker.php` avvia un worker che termina quando la coda è vuota;
il limite `CRON_QUEUE_MAX_TIME` viene controllato tra i job, non interrompe
necessariamente un job in corso. Il wrapper espone anche `CRON_QUEUE_*`
per connessione, nome coda, sleep, tentativi, timeout, memoria e force:
verificare valori effettivi e compatibilità timeout/retry in fase di
collaudo, senza abbassare il retry sotto la durata massima del job.

## Entry point

- `cron/schedule.php`: avvia lo scheduler Laravel.
- `cron/queue-worker.php`: elabora la coda configurata.
- `cron/fatturapa.php`: avvia il dispatcher aziendale completo, anche per
  assistenza e agenda; non è un polling globale né sostituisce il worker.
- Cron HTTP: richiede HTTPS e token nell'header `X-Cron-Token`; dietro proxy
  HTTPS occorre configurare esplicitamente i proxy attendibili.

Il cron FatturaPA non è un sostituto dello scheduler generale. Non eseguire
più entry point contemporaneamente senza verificare sovrapposizioni,
frequenze, idempotenza e recupero dopo crash.

## Preparazione del rilascio

Solo dopo il completamento e l'approvazione del piano: verificare hosting e
frequenza minima disponibile, percorsi PHP e progetto, esecuzione regolare
di scheduler e worker, log privi di segreti, job falliti, timeout, retry,
sospensioni e recupero. Una frequenza di cinque minuti non garantisce
un polling aziendale configurato ogni minuto. I vincoli dell'hosting
devono essere verificati, non presunti.

`php artisan schedule:list` mostra le schedule registrate, non dimostra che
worker e automazioni funzionino; `schedule:run`, i wrapper e i comandi
aziendali possono produrre effetti e non vanno eseguiti su ambienti reali
durante la transizione.

I comandi di controllo prodotti, backfill alias fornitore, backfill
contabile e promozione utente richiedono `--tenant=ID_AZIENDA`; il backfill
contabile richiede anche il modulo contabilità abilitato. La promozione usa
il ruolo admin web già configurato, senza modificare i permessi globali.
Rimangono soggetti al blocco di transizione e non costituiscono una
procedura di rilascio.
