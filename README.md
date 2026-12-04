# GestioLab

Gestionale Laravel per anagrafiche, preventivi, ordini, DDT, fatture,
contabilità, interventi, agenda e integrazione FatturaPA.

## Stato del progetto

La conversione multi-tenant è in corso: **non è pronta per il rilascio**.
Il blocco di transizione impedisce le operazioni aziendali interessate,
compresi invii e automazioni. Il blocco 8 (job, cron e notifiche FatturaPA)
e le verifiche di file, sicurezza e rilascio sono ancora aperti. Non
disattivare il blocco né attivare invii o cron reali per seguire le guide.

La piattaforma gestisce aziende, moduli e credenziali FatturaPA; ogni
account ha email globalmente univoca e un solo ruolo. Gli account aziendali
appartengono a una sola azienda. Le bozze documentali non hanno numero
definitivo: il progressivo è assegnato alla conferma.

Per lo stato aggiornato e le decisioni aperte vedere
[STATO_PIANO_MULTI_TENANT.txt](STATO_PIANO_MULTI_TENANT.txt); il piano
completo, inclusa la cronologia, è in [PIANO_MULTI_TENANT.txt](PIANO_MULTI_TENANT.txt).

## Documentazione

L'[indice dei documenti](INDICE_DOCUMENTAZIONE.md) descrive ogni file nella
root, distinguendo guide correnti, piani e materiale storico.

- [Impostazioni aziendali](COMPANY_SETTINGS_README.md)
- [Integrazione FatturaPA](FATTURAPA_GUIDE.md)
- [Cron e code](CRON_JOBS_GUIDE.md)
- [Dati necessari per le notifiche FatturaPA](COSA_SERVE_NOTIFICHE_FATTURAPA.txt)

## Ambiente di sviluppo

Il progetto richiede PHP 8.2 o superiore, Composer, Node.js e un database
MySQL compatibile; usa Laravel 12. Il piano richiede MySQL 8.0.16 o
superiore e una verifica di compatibilità sull'hosting effettivo.

1. Installare le dipendenze con `composer install` e `npm install`.
2. Preparare un file `.env` locale a partire da `.env.example`, sostituendo
   i valori di esempio con configurazioni appropriate e non condividendo
   credenziali. Il template non è una configurazione pronta per produzione.
3. Su una nuova installazione generare `APP_KEY` con `php artisan key:generate`.
   Non rigenerare la chiave di un'installazione esistente: serve anche a
   decifrare le credenziali e va conservata nel piano di backup.
4. Configurare un database isolato e, previa verifica e autorizzazione
   dell'ambiente, eseguire le migrazioni con `php artisan migrate`.
5. Per gli asset usare `npm run dev` in sviluppo o `npm run build` per la
   build. Configurare accessi e aziende secondo il piano.

Non copiare configurazioni, dump o documenti reali nell'ambiente di test.
La sola installazione non certifica isolamento tenant o idoneità al rilascio.

## Test e sicurezza

Usare un database di test dedicato e dati sintetici. Il committente esegue
la suite lunga; l'ultima suite completa comunicata (290 test, 1712 asserzioni)
precede gli ultimi cambiamenti del blocco 8 e non li certifica.

Non inserire segreti o dati personali nei log o nella documentazione.
Il piano prevede ulteriori verifiche su file privati, backup, ripristino,
audit e deploy. I loghi pubblici non rendono pubblici firme o documenti.
