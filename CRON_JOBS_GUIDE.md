# Guida Cron Job

Questa guida elenca i file reali da schedulare in cron per GestioLab e quando usarli.

> **Transizione multi-tenant:** scheduler e worker sono bloccati. Gli esempi
> seguenti descrivono anche percorsi precedenti e non devono essere attivati
> finché il blocco 8 non sarà completato e verificato.

## Configurazione consigliata

Con la configurazione attuale del progetto:

- le schedule Laravel sono definite in `routes/console.php`;
- la coda di default e `database` (`config/queue.php`);
- assistenza e agenda vengono accodate dal dispatcher aziendale;
- la conversione delle automazioni FatturaPA è ancora da completare.

Quindi, in produzione, la configurazione standard richiede **due cron job**:

1. scheduler Laravel ogni minuto;
2. worker coda ogni minuto.

## File da mettere in cron job

### 1. `cron/schedule.php`.

File da schedulare ogni minuto.

Fa partire `php artisan schedule:run` e quindi esegue tutto quello definito in `routes/console.php`.

Cron consigliato:

```cron
* * * * * /usr/bin/php /home/giovanni/progetti/gestiolab/cron/schedule.php >> /home/giovanni/progetti/gestiolab/storage/logs/cron-schedule.log 2>&1
```

Il dispatcher aziendale prevede queste esecuzioni:

- `assistance:expire-subscriptions` alle `07:50`;
- `assistance:notify-subscriptions` alle `08:00`;
- `agenda:send-reminder-emails` ogni 5 minuti;
- il polling FatturaPA resta da collegare agli intervalli aziendali.

### 2. `cron/queue-worker.php`.

File da schedulare ogni minuto se `QUEUE_CONNECTION` non e `sync`.

Con il progetto attuale e obbligatorio, perche la queue di default e `database` e alcuni task schedulati vengono messi in coda.

Cron consigliato:

```cron
* * * * * /usr/bin/php /home/giovanni/progetti/gestiolab/cron/queue-worker.php >> /home/giovanni/progetti/gestiolab/storage/logs/cron-queue.log 2>&1
```

Il wrapper avvia `queue:work` in modalita controllata:

- legge la coda configurata;
- processa i job disponibili;
- si ferma quando la coda e vuota;
- verifica il limite di tempo tra un lavoro e il successivo: un singolo job
  può durare più di 55 secondi.

Per i job aziendali usare `QUEUE_CONNECTION=database` e un
`DB_QUEUE_RETRY_AFTER` maggiore del timeout massimo del job; il default
previsto è 360 secondi per job con timeout di 300 secondi.

Variabili opzionali supportate:

```dotenv
CRON_QUEUE_CONNECTION=database
CRON_QUEUE_NAME=default
CRON_QUEUE_SLEEP=1
CRON_QUEUE_TRIES=3
CRON_QUEUE_TIMEOUT=120
CRON_QUEUE_MAX_TIME=55
CRON_QUEUE_MEMORY=256
CRON_QUEUE_FORCE=true
```

## File opzionale

### 3. `cron/fatturapa.php`.

Questo file **non e obbligatorio** nella configurazione standard.

Serve come runner dedicato FatturaPA, utile in questi casi:

- hosting condiviso dove vuoi un job separato solo per FatturaPA;
- recovery del backlog passivo;
- fallback quando vuoi forzare polling e download file Pool URI in sequenza.

Cosa esegue:

1. `fatturapa:poll` inline;
2. `fatturapa:pool-download-files --pending-only --only-passive --sync`.

Cron esempio ogni 5 minuti:

```cron
*/5 * * * * /usr/bin/php /home/giovanni/progetti/gestiolab/cron/fatturapa.php >> /home/giovanni/progetti/gestiolab/storage/logs/fatturapa-cron.log 2>&1
```

Variabile opzionale:

```dotenv
FATTURAPA_POOL_URI_DOWNLOAD_LIMIT=50
```

## Quale configurazione usare

### Scenario A. Standard Laravel

Usa solo:

- `cron/schedule.php`
- `cron/queue-worker.php`

E la configurazione consigliata per questo progetto.

### Scenario B. Hosting molto limitato, solo job dedicato FatturaPA

Usa almeno:

- `cron/fatturapa.php`

Ma questa configurazione **non sostituisce** lo scheduler generale se vuoi automatizzare anche agenda e assistance.

### Scenario C. Queue sincrona

Se imposti:

```dotenv
QUEUE_CONNECTION=sync
```

puoi usare solo:

- `cron/schedule.php`

In questo caso i job vengono eseguiti direttamente durante `schedule:run`. E semplice, ma meno robusto per carichi piu alti.

## Configurazione Aruba Linux

Per un hosting Linux Aruba, la scelta consigliata per questo progetto e usare **2 cron job**, entrambi ogni 5 minuti.

### Configurazione consigliata su Aruba

Da inserire nel pannello cron di Aruba:

```cron
*/5 * * * * /usr/bin/php /home/giovanni/progetti/gestiolab/cron/schedule.php >> /home/giovanni/progetti/gestiolab/storage/logs/cron-schedule.log 2>&1
*/5 * * * * /usr/bin/php /home/giovanni/progetti/gestiolab/cron/queue-worker.php >> /home/giovanni/progetti/gestiolab/storage/logs/cron-queue.log 2>&1
```

Questa e la configurazione giusta se lasci:

```dotenv
QUEUE_CONNECTION=database
```

Con questa modalita:

- il primo cron attiva le schedule Laravel;
- il secondo cron processa i job finiti in coda;
- non serve creare cron orari separati, perche i task giornalieri sono gia gestiti internamente dallo scheduler.

### Se Aruba consente un solo cron job

Hai due possibilita.

#### Opzione 1. Cambiare la queue in sync

Nel file `.env`:

```dotenv
QUEUE_CONNECTION=sync
```

Poi scheduli solo questo:

```cron
*/5 * * * * /usr/bin/php /home/giovanni/progetti/gestiolab/cron/schedule.php >> /home/giovanni/progetti/gestiolab/storage/logs/cron-schedule.log 2>&1
```

E la soluzione piu semplice, ma meno robusta se in futuro aumentano job o tempi di esecuzione.

#### Opzione 2. Solo job dedicato FatturaPA

Se ti interessa automatizzare solo il flusso FatturaPA, puoi schedulare solo:

```cron
*/5 * * * * /usr/bin/php /home/giovanni/progetti/gestiolab/cron/fatturapa.php >> /home/giovanni/progetti/gestiolab/storage/logs/fatturapa-cron.log 2>&1
```

Questa opzione non copre agenda e assistance.

### Se il path PHP su Aruba e diverso

Su alcuni hosting il binario PHP puo non essere `/usr/bin/php`.

Se necessario, verifica dal pannello Aruba o da shell con:

```bash
which php
```

e sostituisci il path nei cron.

### Frequenza consigliata

- `ogni 5 minuti`: scelta corretta su Aruba per questo progetto;
- `ogni ora`: non consigliato, perche rallenta polling FatturaPA, reminder agenda e smaltimento coda.

Se Aruba non permette frequenze inferiori a 5 minuti, non e un problema: la configurazione corrente del progetto e gia compatibile con esecuzione ogni 5 minuti.

## Note operative

- Dopo modifiche al `.env`, se usi config cache, esegui manualmente `php artisan optimize:clear` oppure `php artisan config:clear`.
- Il runner `cron/fatturapa.php` e stato ottimizzato per non fare piu `config:clear` a ogni esecuzione: farlo via cron era costoso e invalidava inutilmente la cache configurazione.
- I log cron conviene scriverli in `storage/logs/` per facilitare il debug.

## Verifica rapida

Comandi utili:

```bash
php artisan schedule:list
php /home/giovanni/progetti/gestiolab/cron/schedule.php
php /home/giovanni/progetti/gestiolab/cron/queue-worker.php
php /home/giovanni/progetti/gestiolab/cron/fatturapa.php
```

Se vuoi verificare solo la presenza dei task oggi registrati, il risultato atteso include:

- `assistance:notify-subscriptions`;
- `assistance:expire-subscriptions`;
- `agenda:send-reminder-emails`;
- `App\Jobs\PollFatturapaNotifications`.
