# Sonde degli scanner

[Tutta la documentazione](README.md)

Gli scanner di vulnerabilità provano gli stessi percorsi su ogni sito: `/.env`, `/.git/config`, `/wp-login.php`, `/phpmyadmin/`, `/backup.sql`, `/vendor/phpunit/.../eval-stdin.php`, il nome di una web shell. La fase `ProbeRule` rifiuta tali richieste e banna un client che continua a provare. Questa pagina tratta il ban, il catalogo dei percorsi, come scegliere i gruppi e scrivere i pattern, perché le tue rotte vincono sempre e come la fase intercetta le richieste a cui nessuna rotta risponde. Fuori da Laravel, consulta [Senza Laravel](without-laravel.md).

## Cosa fa

`ProbeRule` rifiuta una richiesta verso un percorso sonda, con qualsiasi metodo, registrata nei log con la motivazione `scan_probe`, e banna il client una volta che ha effettuato `probes.ban_after` richieste di questo tipo entro `probes.ban_window` secondi (3 entro 10 minuti per impostazione predefinita) per `probes.ban_seconds` (un giorno; 0 o null per sempre, il che lo invia anche ai [firewall edge](edge-firewalls.md)). Ciascuna sonda viene comunque rifiutata: il conteggio risparmia soltanto una persona che ha seguito un link obsoleto, mentre uno scanner ne prova decine.

- Il conteggio viene mantenuto nello store dei contatori, quindi è condiviso dai tuoi server quando lo è lo store (uno store `array` lo dimentica dopo ogni richiesta, quindi nulla viene bannato finché `ban_after` è maggiore di 1; il doctor avvisa al riguardo).
- Somma la finestra corrente e quella precedente, in modo che uno scanner che distanzia le proprie sonde sul bordo della finestra venga comunque contato.
- Conta un client IPv6 in base alla sua rete (`ipv6_prefix`, /64 di default), come fa il filtro di frequenza; viene bannato ciascun indirizzo intercettato dal conteggio.
- Richieste che arrivano contemporaneamente salvano un solo ban.
- Il ban viene segnalato tramite [avviso](alerts.md) come `probe_ban`, che è disattivato di default in `notifications.events`, poiché le sonde sono il rumore di fondo di qualsiasi sito pubblico.

## Il catalogo

I percorsi sono organizzati in gruppi, mantenuti in `Shieldon\Core\Probes\DefaultCatalogue` e aggiornati con il pacchetto:

| Gruppo | Esempi |
|---|---|
| `dotfiles` | `.env`, `.env.*`, `.git/`, `.svn/`, `.aws/`, `.ssh/`, `.htpasswd`, `.DS_Store`, `.idea/`, a qualsiasi profondità |
| `wordpress` | `wp-login.php`, `xmlrpc.php`, `wp-config.php*`, `wp-admin/`, `wp-includes/`, `wp-content/plugins/` (non `wp-content/uploads`) |
| `db_admin` | `phpmyadmin*/`, `adminer*.php` a qualsiasi profondità; `/pma/`, `/adminer/` dalla radice |
| `server_info` | `phpinfo.php`, `info.php`, `server-status` |
| `cms` | percorsi di Drupal, Joomla, Magento, TYPO3 e altri CMS |
| `frameworks` | `_ignition/`, `telescope/`, `horizon/`, `_debugbar/`, `vendor/phpunit/`; `/actuator/` dalla radice |
| `config_files` | `config.json`, `config.php.bak`, `web.config`, `docker-compose.yml`, `composer.json` |
| `backups` | `*.sql` e i relativi archivi, `backup.zip`, `site.tar.gz`, `*.php.bak` e altre copie degli editor; `/backup/`, `/backups/` dalla radice |
| `webshells` | `shell*.php`, `c99.php`, `wso*.php`, `alfa*.php` |
| `devices` | percorsi di router, gateway VPN, Exchange, Tomcat, WebLogic e Solr |
| `php_files` | qualsiasi URL `.php`, `.asp`, `.aspx` o `.jsp`; disattivato di default, per un'app che non ne serve nessuno |

Un pattern che è una parola ordinaria (`backups`, `adminer`, `actuator`) corrisponde solo a partire dalla radice, quindi `/settings/backups` rimane tuo.

## Scegliere gruppi e pattern

In `config/shieldon.php`:

| Chiave | Cosa contiene |
|---|---|
| `probes.catalogue` | `DefaultCatalogue::GROUPS`. Mantienilo, così gli aggiornamenti portano i percorsi adottati dagli scanner nel frattempo; sostituiscilo per mantenere un elenco personale. |
| `probes.extra` | Gruppi personali o pattern aggiunti a un gruppo con lo stesso nome. |
| `probes.disabled_groups` | Gruppi disattivati. |
| `probes.enabled_groups` | Gruppi di `DefaultCatalogue::OFF` attivati. |
| `probes.patterns` | Pattern personali. |
| `probes.exceptions` | Percorsi che non sono mai sonde: quelli serviti dal sito senza una rotta, o serviti in passato (un sito passato da WordPress ad altro mantiene vecchi link verso `/wp-content/...`). |
| `probes.ban_seconds`, `ban_after`, `ban_window` | Il ban. |
| `probes.ban_cross_site` | Se anche una richiesta effettuata per un altro sito comporta il ban; consulta [Richieste che non comportano il ban](#richieste-che-non-comportano-il-ban). |
| `probes.catch_unrouted` | Se viene eseguito il middleware globale `CatchProbes`; consulta [più avanti](#intercettare-le-sonde-senza-alcuna-rotta). |

`DefaultCatalogue::OFF` indica i gruppi disattivati a meno che non li attivi tu (`php_files`), e le due impostazioni dei gruppi contengono soltanto le tue modifiche rispetto a quello stato. Un gruppo aggiunto da una release successiva è attivo, a meno che la release non lo distribuisca in `OFF` perché potrebbe intercettare percorsi serviti da un'applicazione ordinaria; in entrambi i casi, le scelte salvate rimangono invariate.

Nella pagina [Componenti delle regole](rule-components.md) del pannello, la scheda della fase attiva e disattiva i gruppi, accetta i tuoi pattern e le tue eccezioni, imposta il ban, elenca i pattern di ciascun gruppo e testa un percorso rispetto alle opzioni salvate, indicando l'eventuale rotta che vi risponde (e se tale rotta si limita a cercare il percorso, vedi sotto); avvisa quando la fase è disattivata, nel qual caso non rifiuta nulla. Le impostazioni del pannello prevalgono sulla configurazione, come ovunque.

## Scrivere un pattern

Un pattern si scrive nello stesso modo di quelli del catalogo, senza espressioni regolari:

| Pattern | Corrisponde a |
|---|---|
| `/wp-login.php` | Quel percorso, dalla radice. |
| `/wp-admin/` | Una `/` finale: il percorso e tutto ciò che sta sotto di esso. |
| `/*.sql` | `*` sta per qualsiasi carattere all'interno di un segmento. |
| `**/.env` | Un primo segmento `**` corrisponde a qualsiasi profondità: `/.env`, `/api/.env` e `/laravel/core/.env` allo stesso modo. |

Le maiuscole e le minuscole vengono ignorate. Un pattern richiede almeno 3 caratteri oltre a `*` e `/`, e al massimo 8 asterischi, così nessuno può catturare ogni percorso. Un pattern non può terminare un segmento con un punto, poiché nessun percorso confrontato lo conserva.

I percorsi vengono confrontati decodificati e risolti, una `\` viene letta come `/`, ciascun segmento viene troncato al byte NUL e privato di punti e spazi finali, così `/%2eenv`, `//.env`, `/x/../.env`, `/.ENV` e `/.env.` diventano tutti `/.env`.

## Una rotta della tua applicazione vince sempre

Un percorso a cui risponde una rotta non è mai una sonda, qualsiasi cosa dicano i pattern: un'app che serve `/info.php` lo conserva.

- Le rotte che rispondono a qualsiasi cosa non contano: la rotta di fallback, una catch-all (solo parametri, uno dei quali accetta `/`, come `/{any}` con `->where('any', '.*')` o `->where('page', '.+\.html')`) e le trappole dell'honeypot.
- Una rotta che cerca il percorso conta finché serve il percorso, e smette di contare quando risponde 404: una rotta composta solo da parametri (`/{user}/{repo}`, `/{slug}`), oppure un prefisso con un parametro che accetta `/` (`storage/{path}`, che serve il disco locale, `/docs/{path}`). Così `/{slug}` conserva `/backup` se ha una pagina del genere e lo rifiuta in caso contrario, e `/storage/exports/data.sql` viene scaricato finché il file esiste. Questo vale anche con il middleware `shieldon` su quella rotta o globale: il firewall ha lasciato passare la richiesta, la rotta ha risposto 404 e la sola fase delle sonde controlla di nuovo (nessun'altra fase conta la richiesta due volte), a meno che una fase non abbia consentito esplicitamente la richiesta (la lista di autorizzazione, un crawler attendibile).
- Se un parametro accetti `/` viene determinato confrontando il suo pattern con percorsi di esempio, quindi un pattern insolito potrebbe sfuggire; assegna a una rotta simile un segmento fisso oppure elenca i suoi percorsi tra le eccezioni.
- La ricerca utilizza lo schema e l'host visti dall'applicazione (rotte di dominio, rotte `https`, l'host inoltrato di un proxy attendibile) e non effettua mai il binding di una rotta, così la richiesta in corso mantiene i propri model.
- Non viene intercettato nemmeno un percorso a cui una rotta risponde solo per altri metodi (un 405).

`shieldon:doctor` elenca i percorsi del catalogo a cui rispondono le tue rotte fisse, così puoi capire se la rotta è intenzionale (aggiungi il percorso a `probes.exceptions` per dichiararlo) o se espone qualcosa che non dovrebbe.

### Single-page app e rotte catch-all

Una single-page app, o una rotta catch-all, invia ogni percorso a un unico handler, quindi per la fase nessun percorso sonda è mai «tuo» e ciascuno viene rifiutato prima che l'handler venga eseguito. Ogni richiesta gestita da quella rotta legge le impostazioni e confronta il proprio percorso con il catalogo (entrambi compilati una volta per container) prima dell'esecuzione dell'handler. Se il tuo frontend instrada un percorso elencato da un pattern (una pagina `/backups`, una schermata `/adminer`), aggiungilo a `probes.exceptions`, oppure disattiva il relativo gruppo; il tester del pannello ti indica quale pattern cattura un percorso.

## Intercettare le sonde senza alcuna rotta

![Come una sonda degli scanner raggiunge il firewall: i 404 privi di rotta vengono intercettati dal middleware globale CatchProbes, le rotte catch-all come fallback o /{any} con where('any', '.*') vengono fermate su RouteMatched prima dell'esecuzione del loro handler, le rotte di lookup vengono controllate solo quando rispondono 404 (rieseguendo solo la fase delle sonde se il firewall è già stato eseguito) e le rotte fisse dell'app vincono sempre.](../../images/probes.svg)

La maggior parte delle sonde non corrisponde ad alcuna rotta, quindi il middleware `shieldon`, che viene eseguito sulle rotte, non le vede mai. Il provider aggiunge `CatchProbes` alla fine del middleware globale (`probes.catch_unrouted`, attivo di default) e ascolta l'evento `RouteMatched` del router:

- Quando il router sceglie la rotta di fallback o una rotta catch-all per una sonda, il firewall risponde prima che venga eseguito l'handler della rotta, così l'handler non la vede mai.
- Altrimenti il middleware lascia passare la richiesta e agisce solo su un 404. Compila quindi il catalogo (una volta per container: anche sotto Octane una volta per richiesta, come la pipeline) e, per una sonda, esegue il firewall sulla richiesta.

Una richiesta a cui risponde una tua rotta fissa, homepage inclusa, costa soltanto la lettura dello stato e nient'altro; il firewall viene eseguito una sola volta per richiesta indipendentemente da come siano posizionati entrambi. Una richiesta il cui header Host viene rifiutato da Symfony (non è un hostname valido, o non è uno dei tuoi host attendibili) viene comunque ispezionata e registrata nei log; nessuna tua rotta risulta servirla.

Il doctor avvisa quando nulla consente alla fase di vedere quelle richieste: `CatchProbes` rimosso dal middleware globale, oppure `catch_unrouted` disattivato senza il middleware `shieldon` lì. Una pagina messa in cache davanti all'applicazione (un CDN, un file statico servito dal web server) non raggiunge mai PHP; lo stesso vale per una sonda a cui risponde direttamente il web server, come `/.git/config` sotto una regola che nega i dotfile.

## Richieste che non comportano il ban

Il resto funziona come per l'[honeypot](honeypot.md):

- Un indirizzo interno viene rifiutato ma mai bannato.
- Un ban manuale resta com'è.
- Un client che dichiara lo user agent di un crawler attendibile senza essere verificato viene bannato per al massimo 10 minuti.
- La richiesta di un browser effettuata per un altro sito (un `<img>` sulla pagina di qualcuno che punta a `/.env`) viene rifiutata ma non bannata a meno che non attivi `probes.ban_cross_site`; consulta [Bannare le richieste effettuate per altri siti](cross-site-bans.md) per ciò che questa opzione intercetta e ciò che non intercetta.

Mantieni la fase sotto la regola IP, le regole salvate e i crawler attendibili, come è di default; consenti i tuoi scanner di sicurezza prima di puntarli verso il sito.

## Vedi anche

- [Honeypot](honeypot.md).
- [Bannare le richieste effettuate per altri siti](cross-site-bans.md).
- [Componenti delle regole](rule-components.md): la scheda della fase e il suo tester di percorsi.
