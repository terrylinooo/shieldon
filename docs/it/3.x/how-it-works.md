# Come funziona

[Tutta la documentazione](README.md)

Questa pagina spiega cosa fa Shieldon con una richiesta: i termini che usa, i livelli in cui difende, la pipeline di ispezione attraversata da ogni richiesta, i verdetti che può emettere, le regole e i filtri che li determinano e i ban che ne seguono. Le pagine collegate da qui trattano ciascun elemento nel dettaglio.

## Terminologia

| Termine | Significato |
|---|---|
| Fase (*Stage*) | Un passaggio della pipeline di ispezione: una regola o un filtro. |
| Regola (*Rule*) | Una fase che decide in base a come appare la richiesta (indirizzo, user agent, header, percorso). |
| Filtro (*Filter*) | Una fase che decide in base a come si comporta il client nel tempo (i suoi conteggi). |
| Componente (*Component*) | Una fase così come viene mostrata nella pagina [Componenti delle regole](rule-components.md) del pannello; oppure una fase creata su quella pagina senza codice. |
| Verdetto (*Verdict*) | Ciò che decide una fase: `allow`, `deny`, `challenge` o `queue`. |
| Bloccata (*Blocked*) | Una richiesta che ha ricevuto qualsiasi verdetto diverso da `allow`. Le richieste bloccate vengono registrate nei log. |
| Crawler attendibile (*Trusted crawler*) | Un crawler di un motore di ricerca (Google, Bing e altri) verificato tramite DNS. |
| Ban temporaneo | Un ban che inizia quando una fase (di solito un filtro) sottopone una sfida a un visitatore; termina dopo un certo tempo oppure quando il visitatore risolve il CAPTCHA. |
| Ban permanente | Un ban che non termina mai da solo e che un CAPTCHA non può rimuovere: un ban per escalation, un ban manuale senza scadenza o un ban richiesto da una fase senza scadenza. Questi, insieme ai ban manuali con scadenza, vengono inviati ai [firewall edge](edge-firewalls.md). |
| Ban manuale | Un ban creato dal pannello, con Artisan, la facade, l'API o un agente IA, con o senza scadenza. Un CAPTCHA non può rimuoverlo. |
| Ban richiesto da una fase | Un ban che una fase richiede quando nega l'accesso, come quello dell'honeypot: dura un giorno per impostazione predefinita, oppure non ha scadenza. |

## Livelli

![Livelli di Shieldon: le richieste attraversano la blocklist edge (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) che scarta i client bannati, poi un livello server opzionale con fail2ban, quindi il middleware del firewall e la pipeline di ispezione dell'applicazione PHP che restituiscono allow, deny 403, challenge CAPTCHA o queue 503; i ban con scadenza restano nell'applicazione mentre i ban permanenti (per escalation, disattivati di default) e i ban manuali vengono inviati all'edge e scritti in un log per fail2ban.](../../images/layers.svg)

Shieldon difende su più livelli. Dall'esterno verso l'interno, una richiesta incontra:

- **Edge.** Cloudflare, AWS WAF, Google Cloud Armor o Azure WAF, davanti al server. I ban permanenti vengono inviati lì, in modo che un client bannato venga scartato prima che costi risorse al server. Dietro un edge, Shieldon legge l'indirizzo reale del client dall'header dell'edge. Consulta [Firewall edge](edge-firewalls.md).
- **Server** (opzionale). fail2ban, tra l'edge e l'applicazione. Shieldon non modifica mai il firewall del server, ma poche righe tue possono scrivere ogni ban permanente in un log letto da fail2ban, così che il firewall del server scarti il client prima dell'esecuzione di PHP. Questo è adatto a un singolo server raggiunto direttamente dai visitatori; dietro un edge, il server vede soltanto l'indirizzo dell'edge. Consulta [fail2ban](fail2ban.md).
- **Applicazione.** Shieldon viene eseguito davanti al tuo codice. Le sue regole decidono in base all'aspetto della richiesta, i suoi filtri in base al comportamento del client; un client sospetto riceve un CAPTCHA e un ban temporaneo, e uno che insiste può essere bannato definitivamente.

## La pipeline di ispezione

![Come una richiesta attraversa la pipeline di ispezione: le fasi vengono eseguite in ordine, prima la regola IP e le regole salvate, poi i crawler attendibili, l'honeypot, le sonde degli scanner e le altre regole, infine i filtri; decide la prima fase che restituisce un verdetto; allow lascia passare la richiesta all'app, deny risponde 403, challenge mostra un CAPTCHA e avvia un ban temporaneo, queue risponde 503; una richiesta non decisa da alcuna fase viene consentita.](../../images/pipeline.svg)

Ogni richiesta diventa un `Visitor` (IP, user agent, header, sessione, metodo, percorso). Il `Firewall` lo fa passare attraverso la pipeline di ispezione: le fasi attivate, in ordine (`shieldon.stages`, oppure l'ordine salvato nella pagina [Componenti delle regole](rule-components.md) del pannello). La prima fase che restituisce un verdetto decide; un visitatore che supera ogni fase viene consentito.

L'ordine predefinito, in `config/shieldon.php`:

| Fase | Attiva di default | In base a cosa decide |
|---|---|---|
| `IpRule` | Sì | Le liste di autorizzazione e rifiuto IP nella configurazione e nelle impostazioni. |
| `RuleListRule` | Sì | Le autorizzazioni e i ban salvati nel database. |
| `TrustedBotRule` | Sì | Crawler attendibili: motori di ricerca, verificati tramite DNS. |
| `HoneypotRule` | Sì (non fa nulla finché non esiste il file trappola) | Una richiesta verso un [URL esca](honeypot.md). |
| `ProbeRule` | Sì | Un percorso provato dagli [scanner di vulnerabilità](scanner-probes.md). |
| `UserAgentRule` | Sì | Lo user agent. |
| `HeaderRule` | Sì (le sue liste partono vuote) | Gli header della richiesta. |
| `RdnsRule` | No | Il nome DNS inverso del client. |
| `FrequencyFilter` | Sì | Quante richieste ha inviato il client. |
| `CookieFilter` | No | Se il client ha eseguito lo script del [cookie JavaScript](javascript-cookie.md). |
| `RefererFilter` | No | Richieste prive di `Referer`. |
| `MultiSessionFilter` | No | Sessioni per client. |
| `SessionLimitFilter` | No | Visitatori online contemporaneamente. |

Mantieni le regole prima dei filtri: un IP consentito o un crawler attendibile salta tutte le fasi successive alla propria regola. Una fase disattivata non viene mai istanziata, quindi non costa nulla. Una richiesta su cui nessuna fase decide ottiene `Verdict::undecided()`, cioè un'autorizzazione; consulta [Estensione](extending.md) prima di confrontare verdetti nel tuo codice.

## Verdetti

| Verdetto | Cosa riceve il visitatore |
|---|---|
| allow | La tua applicazione. |
| deny | Una pagina di rifiuto 403. |
| challenge | Una pagina 403 con un [CAPTCHA](captcha.md). Risolverlo rimuove il ban temporaneo del visitatore, azzera i suoi conteggi e lo rimanda alla pagina richiesta. |
| queue | Una pagina 503 che informa che il sito è occupato (il limite di utenti online). |

I client che si aspettano JSON ricevono invece `{"message", "action"}`, con `retry_after` e un header `Retry-After` quando il blocco termina, oppure una `position` in coda. `Retry-After` viene inviato volutamente anche con le pagine 403: un ban temporaneo ha una scadenza ed è l'header che i client già leggono per «riprova più tardi». Per un visitatore che ha appena fatto scattare un filtro, corrisponde alla durata del ban temporaneo, non alla finestra del filtro.

I codici di motivazione interni (come `minutely_limit`) non vengono mai mostrati a meno che non attivi `pages.show_reason`: utile per l'assistenza, ma rivela a uno scraper quale limite ha raggiunto. Le pagine stesse sono viste Blade che puoi pubblicare; consulta [Configurazione](configuration.md).

## Regole

Le **regole** decidono in base all'aspetto della richiesta:

- `IpRule`: indirizzi IPv4 e IPv6 e intervalli CIDR. Vince la lista di autorizzazione; `deny_all` rifiuta tutti quelli non consentiti.
- `RuleListRule`: le autorizzazioni e i ban salvati nel database (autorizzazioni e ban manuali, ban temporanei, i ban richiesti dalle fasi).
- `TrustedBotRule`: Google, Bing, Yahoo, Yandex, Facebook e Twitter, più qualsiasi crawler aggiunto da te, verificati tramite DNS inverso e diretto. Un crawler attendibile viene consentito; gli impostori che usano il suo user agent vengono rifiutati. Ogni esito viene ricordato per indirizzo e i nuovi indirizzi vengono verificati entro un budget di lookup per client e complessivo (`rules.trusted_bots`), così un'ondata di finti crawler non può bloccare tutti i worker in ricerche DNS.
- `HoneypotRule`: banna un client che richiede un URL esca; consulta [Honeypot](honeypot.md).
- `ProbeRule`: rifiuta i percorsi provati dagli scanner di vulnerabilità, come `/.env` o `/wp-login.php`, e banna un client che continua a provare; consulta [Sonde degli scanner](scanner-probes.md).
- `UserAgentRule`: frammenti di user agent da rifiutare (crawler SEO e archiviatori per impostazione predefinita) e, facoltativamente, uno user agent vuoto.
- `HeaderRule`: valori di header da rifiutare e header inviati da ogni browser che una richiesta deve possedere.
- `RdnsRule`: rifiuta gli hostname sotto i domini elencati e, facoltativamente, i client privi di hostname o il cui hostname non risolve all'indietro. Esegue una ricerca DNS a ogni richiesta (messa in cache per indirizzo) senza budget di lookup, quindi attivala solo dietro qualcosa che limiti tali richieste, come un CDN o un rate limit sul proxy.

`config/shieldon.php` documenta le opzioni di ciascuna regola sotto `rules`.

## Filtri

I **filtri** contano ciò che fa ciascun client e sottopongono una sfida al client che supera un limite:

- `FrequencyFilter`: richieste al secondo, minuto, ora e giorno (5, 60, 1.000 e 5.000 per impostazione predefinita; `null` disattiva un singolo limite).
- `CookieFilter`: un cookie impostato tramite JavaScript; consulta [Il cookie JavaScript](javascript-cookie.md).
- `RefererFilter`: richieste prive di `Referer`.
- `MultiSessionFilter`: sessioni distinte per client. Richiede che il middleware di sessione venga eseguito prima di quello di Shieldon.
- `SessionLimitFilter`: visitatori online contemporaneamente. Invece di una sfida, un visitatore oltre il limite viene messo in coda (un 503). I visitatori sono contati per sessione, quindi un bot che scarta il cookie di sessione occupa un nuovo posto a ogni richiesta: mantieni il filtro di frequenza davanti.

Un client è un indirizzo IPv4 o un `/64` IPv6 (`shieldon.ipv6_prefix`). I conteggi sono mantenuti nel cache store dei contatori (`shieldon.counters.cache_store`), che ogni worker deve condividere.

## Ban

- **Ban temporanei.** Un visitatore sfidato da una fase (di solito un filtro) viene bannato per `bans.temporary_seconds` (un'ora) e vede il CAPTCHA a ogni richiesta finché non lo risolve o il ban scade. `null` disattiva questo comportamento: la sfida dura allora solo quanto la finestra che è scattata.
- **Escalation** (disattivata di default, come nella 2.x). Un visitatore bannato che continua a inviare richieste in rapida successione viene bannato definitivamente: `bans.escalation.attempts` (10) richieste, ciascuna al massimo `within` (5) secondi dopo la precedente; una pausa più lunga di `reset_after` (1.800) secondi fa ripartire il conteggio. Costa una scrittura su database per ogni richiesta proveniente da un visitatore bannato. Attivala con cautela: un ban permanente non scade mai e anche gli utenti reali possono farlo scattare (chi ricarica la pagina di sfida, una single-page app che invia più richieste per vista, molti utenti dietro un unico IP condiviso, crawler dei social media che recuperano un link più volte).
- **Ban manuali** creati nella pagina Rules del pannello, con [`shieldon:ban`](artisan.md), la [facade](artisan.md), l'[API REST](api.md) o un [agente IA](mcp.md). Un CAPTCHA non può rimuoverli.
- **Ban richiesti da una fase.** L'[honeypot](honeypot.md) e le [sonde degli scanner](scanner-probes.md) bannano direttamente il client, per un giorno di default; anche una [tua fase personalizzata](extending.md) può farlo.

I ban vengono letti dalla fase `RuleListRule`. Senza di essa, i ban temporanei vengono comunque salvati ma nulla agisce su di essi, quindi imposta anche `bans.temporary_seconds` su `null`. I ban permanenti possono essere inviati ai [firewall edge](edge-firewalls.md) e a [fail2ban](fail2ban.md).

## Vedi anche

- [Componenti delle regole](rule-components.md): riordinare le fasi, attivarle o disattivarle e crearne di personalizzate nel pannello.
- [Configurazione](configuration.md): ogni opzione di regole, filtri e ban.
- [Limitazioni note](known-limitations.md).
