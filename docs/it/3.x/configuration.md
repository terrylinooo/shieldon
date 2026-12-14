# Configurazione

[Tutta la documentazione](README.md)

Shieldon si configura in `config/shieldon.php` e molte delle sue opzioni possono anche essere modificate a runtime dal pannello di amministrazione. Questa pagina associa le sezioni del file alle pagine che le illustrano, indica quali opzioni il pannello può modificare e come vengono messi in cache i valori salvati, e descrive le pagine visibili ai visitatori e le relative traduzioni.

## config/shieldon.php

Tutto si trova in `config/shieldon.php`, documentato sezione per sezione (pubblicalo con `php artisan shieldon:install`):

| Sezione | Cosa contiene |
|---|---|
| `enabled` | Disattiva il firewall senza rimuovere il middleware (`SHIELDON_ENABLED`). |
| `stages` | Le regole e i filtri da eseguire, in ordine. Aggiungi le tue classi. Consulta [Come funziona](how-it-works.md). |
| `rules`, `filters`, `ipv6_prefix` | Liste e limiti di ciascuna fase. |
| `bans` | Durata del ban temporaneo ed escalation. Consulta [Ban](how-it-works.md). |
| `honeypot`, `probes` | Il file trappola e il ban dell'honeypot; il catalogo, i gruppi, i pattern, le eccezioni e il ban delle sonde degli scanner. Consulta [Honeypot](honeypot.md) e [Sonde degli scanner](scanner-probes.md). |
| `captcha` | Il driver CAPTCHA (`image`, `pow`, `slider`, `recaptcha`, `recaptcha_v3`, `turnstile`), le sue chiavi e la rotta della sfida. Consulta [Driver CAPTCHA](captcha.md). |
| `pages` | Un link di contatto per chi viene bloccato per errore; se le pagine mostrano la motivazione. Consulta [più avanti](#pagine-e-traduzioni). |
| `panel` | Il percorso, il dominio, il middleware, la modalità di accesso, il timeout di inattività, i giorni della dashboard e il logo del pannello di amministrazione. Consulta [Pannello di amministrazione](admin-panel.md) e [Account del pannello](panel-accounts.md). |
| `api`, `mcp` | Le chiavi e i limiti dell'API REST; l'interruttore e le approvazioni del server MCP. Consulta [API REST](api.md) e [Agenti IA e MCP](mcp.md). |
| `settings` | Come vengono messe in cache le impostazioni a runtime. Consulta [più avanti](#impostazioni-a-runtime). |
| `logs`, `audit` | Conservazione dei log e coda; conservazione del registro di audit. |
| `notifications` | Dove vanno gli avvisi (e-mail, Slack, Discord, Telegram, qualsiasi canale di notifica) e con quale frequenza. Consulta [Avvisi](alerts.md). |
| `edge`, `trusted_proxies` | I firewall edge e le relative credenziali; lettura dell'indirizzo del client dietro un edge. Consulta [Firewall edge](edge-firewalls.md). |
| `database`, `counters`, `dns` | La connessione e i nomi delle tabelle, e i cache store per contatori e risposte DNS. Consulta [Esecuzione su più server](several-servers.md). |

La [pagina System](admin-panel.md) del pannello elenca ogni variabile d'ambiente letta dal file, con la relativa chiave di configurazione e il valore in vigore.

## Impostazioni a runtime

Molte opzioni possono anche essere modificate a runtime, dal pannello di amministrazione o con `Shieldon::updateSettings()`: le liste delle regole, i limiti e le finestre dei filtri, i ban e l'escalation, il driver CAPTCHA, le opzioni delle pagine, la conservazione dei log, gli eventi di notifica, le opzioni dell'honeypot e delle sonde degli scanner, l'ordine e gli interruttori della pipeline e i firewall edge (`Shieldon\Core\Settings\SettingsSchema` elenca le chiavi). Un valore salvato sostituisce quello nel file finché non viene ripristinato («Use config value» nel pannello). La lista delle fasi, le connessioni e le rotte vengono lette solo dal file, così come ogni credenziale tranne quelle dei firewall edge.

![La pagina Settings: caricamento del proprio logo e impostazioni a runtime per driver CAPTCHA, conservazione dei log, eventi di notifica e pagine per i visitatori, ciascuna con il proprio valore di configurazione.](../../images/panel-settings.png)

Le opzioni di una fase si trovano sulla relativa scheda nella pagina [Componenti delle regole](rule-components.md) anziché nella pagina Settings; quelle dei firewall edge si trovano nella pagina [Firewall edge](edge-firewalls.md).

Le impostazioni salvate vengono lette dalla tabella delle impostazioni una volta e messe in cache in `settings.cache_store` (null per lo store predefinito) per `settings.cache_ttl` secondi (un'ora; 0 legge la tabella a ogni richiesta). Una modifica scrive subito le nuove impostazioni nella cache, così i server che condividono lo store le vedono dalla richiesta successiva; con uno store non condiviso (`file`), gli altri server vedono una modifica allo scadere della propria cache. Sotto Octane un worker mantiene le impostazioni con cui è stato avviato finché non viene riavviato.

Ogni richiesta attraverso il middleware `shieldon` ha bisogno di queste impostazioni, quali che siano le fasi: finché la tabella delle impostazioni non esiste, o mentre la cache è scaduta e il database non è raggiungibile, quelle richieste falliscono anziché passare senza controllo, e lo stesso accade per un valore salvato modificato a mano che non è valido. Impostare `enabled` su false salta Shieldon senza leggerle.

## Pagine e traduzioni

Le pagine di sfida, rifiuto e coda sono viste Blade con traduzioni in inglese, cinese tradizionale, cinese semplificato e giapponese. Pubblicale per modificarle:

```bash
php artisan vendor:publish --tag=shieldon-views
php artisan vendor:publish --tag=shieldon-lang
```

Un `layout.blade.php` pubblicato deve mantenere `@stack('styles')` all'interno del suo `<style>`: la pagina di sfida inserisce lì gli stili di un driver (quelli del puzzle a scorrimento, o di un driver personalizzato che implementa `HasStyles`). Un layout pubblicato prima dell'esistenza del driver a scorrimento ne è privo e il puzzle appare senza stile; ripubblicalo oppure aggiungi la riga. `php artisan shieldon:doctor` avvisa quando il driver è quello a scorrimento e un layout pubblicato è privo dello stack, oppure una vista di sfida pubblicata è priva del blocco `@push('styles')`.

`pages.contact_url` (`SHIELDON_CONTACT_URL`) aggiunge un link per chi è stato bloccato per errore: un URL `http(s)` o `mailto`, oppure un percorso; qualsiasi altra cosa viene omessa e registrata nei log. `pages.show_reason` aggiunge il codice della motivazione, come `minutely_limit`, alle pagine e al JSON; consulta [Verdetti](how-it-works.md).

## Vedi anche

- [Installazione](installation.md).
- [Comandi Artisan e facade](artisan.md): `Shieldon::updateSettings()`.
- [Estensione](extending.md): impostazioni personalizzate.
