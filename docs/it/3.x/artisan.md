# Comandi Artisan e la facade

[Tutta la documentazione](README.md)

Tutto ciò che fa il pannello può essere eseguito anche dal server. Questa pagina elenca i comandi Artisan di Shieldon, la facade `Shieldon` da usare nel tuo codice e gli eventi inviati da Shieldon.

## Comandi

| Comando | |
|---|---|
| `shieldon:install [--force]` | Pubblica la configurazione e i file del pannello; propone di eseguire le migrazioni e creare il primo Proprietario. `--force` sovrascrive una configurazione già pubblicata in precedenza. |
| `shieldon:admin {task} [username]` | Gestisce gli account del pannello: `create`, `password`, `delete`, `list`, `reset-2fa`. Vedi [Account del pannello](panel-accounts.md). |
| `shieldon:doctor [--edge]` | Verifica la configurazione; `--edge` interroga anche ciascun provider edge per leggerne l'elenco. La pagina Sistema del pannello esegue gli stessi controlli. |
| `shieldon:ban {ip} [--seconds=]` | Blocca un indirizzo, in modo permanente o temporaneo. Un CAPTCHA non può revocarlo. |
| `shieldon:unban {ip} [--keep-counters]` | Revoca un blocco e azzera i contatori dell'indirizzo (`--keep-counters` li mantiene, così un client ancora oltre un limite continua a essere sottoposto a verifica). |
| `shieldon:list [--type=] [--limit=] [--page=]` | Elenca i consensi e i blocchi memorizzati, dal più recente al più vecchio (`--type`: `allow`, `deny` o `temporary_deny`; 50 per pagina). |
| `shieldon:prune [--log-days=] [--audit-days=]` | Elimina regole scadute, vecchi log, vecchie voci del registro di audit e vecchie richieste di approvazione; pianificalo ogni giorno. |
| `shieldon:migrate-config {path} [--dry-run]` | Converte un file `config.json` della 2.x in impostazioni. Vedi [UPGRADE.md](../../../UPGRADE.md). |
| `shieldon:honeypot [generate\|list\|check] [--count=] [--keyword=*] [--force] [--json]` | Genera il file delle trappole dell'honeypot, ne elenca le trappole (`--json`: i percorsi, per una build senza Vite) oppure verifica che nessuna route risponda a una trappola. Vedi [Honeypot](honeypot.md). |
| `shieldon:pipeline [--reset] [--force]` | Stampa l'ordine di ispezione attivo e le fasi modificate nella pagina Componenti delle regole; `--reset` le riporta a `shieldon.stages`, previa conferma (`--force` senza terminale). Vedi [Componenti delle regole](rule-components.md). |
| `shieldon:alert-test` | Invia un avviso di prova a ogni destinazione configurata e riporta l'esito di ciascuna. Vedi [Avvisi](alerts.md). |
| `shieldon:edge-sync [--dry-run]` | Invia i blocchi permanenti ai firewall edge; pianificalo. Vedi [Firewall edge](edge-firewalls.md). |
| `shieldon:edge-ranges [preset] [--file=] [--path=]` | Aggiorna gli intervalli pubblicati dal provider edge per il preset dei proxy attendibili, nel database letto da ogni server; pianificalo ogni settimana. `--file` legge un file scaricato dal provider (i service tag di Azure); `--path` scrive invece un file in una directory, per PHP senza framework. |

`shieldon:admin`, `shieldon:ban`, `shieldon:unban` e `shieldon:pipeline --reset` vengono registrati nel [registro di audit](admin-panel.md).

## La facade

Le stesse azioni da codice:

```php
use Shieldon\Laravel\Facades\Shieldon;

Shieldon::ban('203.0.113.7');              // for good
Shieldon::ban('203.0.113.8', seconds: 3600);
Shieldon::allow('198.51.100.1');           // skips every later stage
Shieldon::unban('203.0.113.7');
Shieldon::rule('203.0.113.8');             // the stored rule, or null
Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
```

La facade mette inoltre a disposizione `unban($ip, resetCounters: false)`, `allow($ip, seconds: ...)` per un consenso a tempo, `revokeAllow($ip)`, `resetCounters($ip)`, `settings()` (le impostazioni attive), `updateSettings($values, forget: [...])` per riportare delle chiavi al valore della configurazione e `prune($logDays)`.

`updateSettings()` scrive le impostazioni direttamente, senza il [controllo dell'ordine](rule-components.md) per le chiavi `pipeline.*`; lascia la gestione dell'ordine al pannello e a `shieldon:pipeline`.

## Eventi

Ogni azione invia un evento (`Shieldon\Core\Events\IpBanned`, `VisitorBlocked`, `BanEscalated`, `CaptchaPassed`, ...) tramite l'event dispatcher di Laravel, così puoi ascoltarli come qualsiasi altro evento. [fail2ban](fail2ban.md) mostra un listener che registra su log ogni blocco permanente. Una richiesta di approvazione per un agente invia `Shieldon\Laravel\Events\ApprovalRequested`.

## Vedi anche

- [Installazione](installation.md): i comandi da eseguire e pianificare.
- [Estensione](extending.md).
