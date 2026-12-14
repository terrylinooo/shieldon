# Funktionsweise

[Gesamte Dokumentation](README.md)

Diese Seite erklärt, was Shieldon mit einer Anfrage macht: die verwendeten Begriffe, die Schutzebenen, die Inspektions-Pipeline, die jede Anfrage durchläuft, die möglichen Entscheidungen, die Regeln und Filter, die zu diesen Entscheidungen führen, sowie die daraus folgenden Sperren. Die verlinkten Seiten behandeln jeden Baustein im Detail.

## Begriffe

| Begriff | Bedeutung |
|---|---|
| Stufe | Ein Schritt in der Inspektions-Pipeline: eine Regel oder ein Filter. |
| Regel | Eine Stufe, die anhand der Eigenschaften der Anfrage entscheidet (Adresse, User-Agent, Header, Pfad). |
| Filter | Eine Stufe, die anhand des Client-Verhaltens über die Zeit entscheidet (Zähler). |
| Komponente | Eine Stufe, wie sie auf der Seite [Regelkomponenten](rule-components.md) des Panels dargestellt wird; außerdem eine auf dieser Seite ohne Code erstellte Stufe. |
| Entscheidung | Das Ergebnis einer Stufe: `allow`, `deny`, `challenge` oder `queue`. |
| Blockiert | Eine Anfrage, die eine andere Entscheidung als `allow` erhalten hat. Blockierte Anfragen werden protokolliert. |
| Vertrauenswürdiger Crawler | Ein Suchmaschinen-Crawler (Google, Bing und andere), der per DNS verifiziert wurde. |
| Temporäre Sperre | Eine Sperre, die beginnt, wenn eine Stufe (meist ein Filter) einen Besucher herausfordert; sie endet nach einer festgelegten Zeit oder sobald der Besucher das CAPTCHA löst. |
| Dauerhafte Sperre | Eine Sperre, die nie von selbst abläuft und durch kein CAPTCHA aufgehoben werden kann: eine eskalierte Sperre, eine manuelle Sperre ohne Ablaufzeit oder eine von einer Stufe angeforderte Sperre ohne Ablaufzeit. Diese sowie manuelle Sperren mit Ablaufzeit werden an die [Edge-Firewalls](edge-firewalls.md) weitergegeben. |
| Manuelle Sperre | Eine Sperre, die über das Panel, Artisan, die Facade, die API oder einen KI-Agenten mit oder ohne Ablaufzeit angelegt wurde. Ein CAPTCHA kann sie nicht aufheben. |
| Von einer Stufe angeforderte Sperre | Eine Sperre, die eine Stufe beim Ablehnen anfordert, etwa beim Honeypot: standardmäßig für einen Tag oder ohne Ablaufzeit. |

## Schutzebenen

![Die Schutzebenen von Shieldon: Anfragen passieren zunächst die Edge-Sperrliste (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF), die gesperrte Clients verwirft, danach eine optionale Server-Ebene mit fail2ban, und schließlich die Firewall-Middleware sowie Inspektions-Pipeline Ihrer PHP-Anwendung mit den Ergebnissen allow, deny 403, challenge CAPTCHA oder queue 503; ablaufende Sperren bleiben in der Anwendung, während dauerhafte Sperren (durch Eskalation, standardmäßig deaktiviert) und manuelle Sperren an den Edge weitergegeben und für fail2ban in ein Protokoll geschrieben werden.](../../images/layers.svg)

Shieldon verteidigt in mehreren Ebenen. Von außen nach innen trifft eine Anfrage auf:

- **Edge.** Cloudflare, AWS WAF, Google Cloud Armor oder Azure WAF vor dem Server. Dauerhafte Sperren werden dorthin übertragen, sodass ein gesperrter Client verworfen wird, bevor er auf dem Server Ressourcen verbraucht. Hinter einem Edge-Dienst liest Shieldon die echte Adresse des Clients aus dem Header des Edge-Anbieters aus. Siehe [Edge-Firewalls](edge-firewalls.md).
- **Server** (optional). fail2ban zwischen Edge und Anwendung. Shieldon verändert niemals die Firewall des Servers selbst, aber ein paar eigene Zeilen können jede dauerhafte Sperre in ein Protokoll schreiben, das fail2ban einliest, sodass die Server-Firewall den Client verwirft, bevor PHP überhaupt startet. Dies eignet sich für einen einzelnen Server, der direkt von Besuchern erreicht wird; hinter einem Edge sieht der Server nur die Adresse des Edge-Dienstes. Siehe [fail2ban](fail2ban.md).
- **Anwendung.** Shieldon läuft vor Ihrem Anwendungscode. Seine Regeln entscheiden anhand der Merkmale einer Anfrage, seine Filter anhand des Client-Verhaltens; ein verdächtiger Client erhält ein CAPTCHA und eine temporäre Sperre, und wer fortfährt, kann dauerhaft gesperrt werden.

## Die Inspektions-Pipeline

![Wie eine Anfrage die Inspektions-Pipeline durchläuft: Die Stufen laufen der Reihe nach, zuerst die IP-Regel und die gespeicherten Regeln, dann die vertrauenswürdigen Crawler, der Honeypot, die Scanner-Probes und die übrigen Regeln, danach die Filter; die erste Stufe, die eine Entscheidung zurückgibt, bestimmt das Ergebnis; allow lässt die Anfrage zur Anwendung durch, deny antwortet mit 403, challenge zeigt ein CAPTCHA und startet eine temporäre Sperre, queue antwortet mit 503; eine Anfrage, über die keine Stufe entscheidet, wird durchgelassen.](../../images/pipeline.svg)

Jede Anfrage wird zu einem `Visitor` (IP, User-Agent, Header, Session, Methode, Pfad). Die `Firewall` führt ihn durch die Inspektions-Pipeline: die aktivierten Stufen in festgelegter Reihenfolge (`shieldon.stages` oder die auf der Seite [Regelkomponenten](rule-components.md) des Panels gespeicherte Reihenfolge). Die erste Stufe, die eine Entscheidung liefert, gibt den Ausschlag; ein Besucher, der alle Stufen passiert, wird durchgelassen.

Die Standardreihenfolge in `config/shieldon.php`:

| Stufe | Standardmäßig aktiv | Entscheidungsgrundlage |
|---|---|---|
| `IpRule` | Ja | Die IP-Zulassungs- und Ablehnungslisten in Konfiguration und Einstellungen. |
| `RuleListRule` | Ja | Die in der Datenbank gespeicherten Freigaben und Sperren. |
| `TrustedBotRule` | Ja | Vertrauenswürdige Crawler: Suchmaschinen, per DNS verifiziert. |
| `HoneypotRule` | Ja (tut nichts, bis die Fallen-Datei existiert) | Eine Anfrage an eine [Köder-URL](honeypot.md). |
| `ProbeRule` | Ja | Ein Pfad, den [Schwachstellen-Scanner](scanner-probes.md) testen. |
| `UserAgentRule` | Ja | Der User-Agent. |
| `HeaderRule` | Ja (Listen sind anfangs leer) | Die Header der Anfrage. |
| `RdnsRule` | Nein | Der Reverse-DNS-Name des Clients. |
| `FrequencyFilter` | Ja | Wie viele Anfragen der Client gesendet hat. |
| `CookieFilter` | Nein | Ob der Client das Skript des [JavaScript-Cookies](javascript-cookie.md) ausgeführt hat. |
| `RefererFilter` | Nein | Anfragen ohne `Referer`. |
| `MultiSessionFilter` | Nein | Anzahl der Sessions pro Client. |
| `SessionLimitFilter` | Nein | Gleichzeitig aktive Besucher auf der Website. |

Belassen Sie die Regeln vor den Filtern: Eine erlaubte IP oder ein vertrauenswürdiger Crawler überspringt jede nachfolgende Stufe nach seiner Regel. Eine deaktivierte Stufe wird gar nicht erst instanziiert und verursacht daher keinerlei Kosten. Eine Anfrage, über die keine Stufe entscheidet, erhält `Verdict::undecided()`, was einem Durchlassen entspricht; lesen Sie [Erweiterung](extending.md), bevor Sie Entscheidungen in eigenem Code vergleichen.

## Entscheidungen

| Entscheidung | Was der Besucher erhält |
|---|---|
| `allow` | Ihre Anwendung. |
| `deny` | Eine 403-Ablehnungsseite. |
| `challenge` | Eine 403-Seite mit einem [CAPTCHA](captcha.md). Das Lösen hebt die temporäre Sperre des Besuchers auf, setzt seine Zähler zurück und leitet ihn zur ursprünglich angeforderten Seite weiter. |
| `queue` | Eine 503-Seite mit dem Hinweis, dass die Website ausgelastet ist (Besucherlimit). |

Clients, die JSON erwarten, erhalten stattdessen `{"message", "action"}`, zusammen mit `retry_after` und einem `Retry-After`-Header, sobald die Sperre endet, beziehungsweise einer `position` in der Warteschlange. `Retry-After` wird bewusst auch bei den 403-Seiten mitgesendet: Eine temporäre Sperre endet irgendwann, und Clients werten diesen Header bereits als „später wiederkommen“ aus. Bei einem Besucher, der gerade einen Filter ausgelöst hat, entspricht der Wert der Dauer der temporären Sperre, nicht dem Zeitfenster des Filters.

Interne Grundcodes (wie `minutely_limit`) werden niemals angezeigt, es sei denn, Sie aktivieren `pages.show_reason`: hilfreich für den Support, verrät einem Scraper jedoch, welches Limit er erreicht hat. Die Seiten selbst sind Blade-Views, die Sie veröffentlichen können; siehe [Seiten und Übersetzungen](configuration.md#seiten-und-übersetzungen).

## Regeln

**Regeln** entscheiden anhand der Eigenschaften der Anfrage:

- `IpRule`: IPv4- und IPv6-Adressen sowie CIDR-Bereiche. Die Zulassungsliste gewinnt; `deny_all` lehnt jeden ab, der nicht ausdrücklich zugelassen ist.
- `RuleListRule`: die in der Datenbank gespeicherten Freigaben und Sperren (manuelle Freigaben und Sperren, temporäre Sperren, von Stufen angeforderte Sperren).
- `TrustedBotRule`: Google, Bing, Yahoo, Yandex, Facebook und Twitter sowie beliebige weitere von Ihnen ergänzte Crawler, verifiziert per Vorwärts- und Rückwärts-DNS. Ein vertrauenswürdiger Crawler wird durchgelassen; Nachahmer, die deren User-Agent fälschen, werden abgelehnt. Jedes Ergebnis wird pro Adresse gespeichert, und neue Adressen werden innerhalb eines Lookup-Budgets pro Client und insgesamt (`rules.trusted_bots`) geprüft, sodass eine Flut gefälschter Crawler nicht sämtliche Worker in DNS-Abfragen blockieren kann.
- `HoneypotRule`: sperrt einen Client, der eine Köder-URL aufruft; siehe [Honeypot](honeypot.md).
- `ProbeRule`: lehnt Pfade ab, die Schwachstellen-Scanner testen, wie `/.env` oder `/wp-login.php`, und sperrt Clients, die weiter versuchen; siehe [Scanner-Probes](scanner-probes.md).
- `UserAgentRule`: Teilzeichenketten von abzulehnenden User-Agents (standardmäßig SEO-Crawler und Archivierer) sowie optional ein leerer User-Agent.
- `HeaderRule`: abzulehnende Header-Werte sowie Header, die jeder Browser sendet und die eine Anfrage enthalten muss.
- `RdnsRule`: lehnt Hostnamen unter den von Ihnen angegebenen Domains ab sowie optional Clients ohne Hostnamen oder mit einem Hostnamen, der nicht zurückauflöst. Diese Regel führt bei jeder Anfrage einen DNS-Lookup durch (pro Adresse gecacht) und hat kein Lookup-Budget; aktivieren Sie sie daher nur hinter einer Instanz, die dies begrenzt, etwa einem CDN oder einem Proxy-Rate-Limit.

`config/shieldon.php` dokumentiert die Optionen jeder Regel unter `rules`.

## Filter

**Filter** zählen das Verhalten jedes Clients und fordern einen Client heraus, sobald ein Grenzwert überschritten wird:

- `FrequencyFilter`: Anfragen pro Sekunde, Minute, Stunde und Tag (standardmäßig 5, 60, 1.000 und 5.000; `null` deaktiviert ein einzelnes Limit).
- `CookieFilter`: ein per JavaScript gesetzter Cookie; siehe [Der JavaScript-Cookie](javascript-cookie.md).
- `RefererFilter`: Anfragen ohne `Referer`.
- `MultiSessionFilter`: unterschiedliche Sessions pro Client. Voraussetzung ist, dass die Session-Middleware vor Shieldon läuft.
- `SessionLimitFilter`: gleichzeitig aktive Besucher. Statt einer Herausforderung wird ein Besucher oberhalb des Limits in die Warteschlange gestellt (503). Besucher werden anhand der Session gezählt, sodass ein Bot, der seinen Session-Cookie verwirft, bei jeder Anfrage einen neuen Platz belegt: Belassen Sie den Frequenzfilter davor.

Ein Client ist eine IPv4-Adresse oder ein IPv6-`/64`-Netz (`shieldon.ipv6_prefix`). Die Zähler werden im Cache-Store für Zähler (`shieldon.counters.cache_store`) gehalten, den sich alle Worker teilen müssen.

## Sperren

- **Temporäre Sperren.** Ein Besucher, den eine Stufe (meist ein Filter) herausfordert, wird für `bans.temporary_seconds` (eine Stunde) gesperrt und sieht bei jeder Anfrage das CAPTCHA, bis er es löst oder die Sperre abläuft. `null` schaltet dies aus: Die Herausforderung gilt dann nur so lange wie das ausgelöste Zeitfenster.
- **Eskalation** (standardmäßig deaktiviert, wie in 2.x). Ein gesperrter Besucher, der weiterhin in schneller Folge Anfragen sendet, wird dauerhaft gesperrt: `bans.escalation.attempts` (10) Anfragen, jeweils höchstens `within` (5) Sekunden nach der vorherigen; eine Pause von mehr als `reset_after` (1.800) Sekunden setzt den Zähler zurück. Dies kostet einen Datenbank-Schreibvorgang pro Anfrage eines gesperrten Besuchers. Aktivieren Sie dies mit Bedacht: Eine dauerhafte Sperre läuft nie ab, und auch reguläre Nutzer können sie auslösen (jemand, der die Herausforderungsseite neu lädt, eine Single-Page-App, die pro Ansicht mehrere Anfragen absetzt, viele Nutzer hinter derselben geteilten IP-Adresse oder Social-Media-Crawler, die einen Link mehrfach abrufen).
- **Manuelle Sperren** werden auf der Seite „Rules“ im Panel, mit [`shieldon:ban`](artisan.md), über die [Facade](artisan.md), die [REST-API](api.md) oder einen [KI-Agenten](mcp.md) angelegt. Ein CAPTCHA kann sie nicht aufheben.
- **Von einer Stufe angeforderte Sperren.** Der [Honeypot](honeypot.md) und die [Scanner-Probes](scanner-probes.md) sperren den Client selbst, standardmäßig für einen Tag; auch eine [eigene Stufe](extending.md) kann dies tun.

Sperren werden von der Stufe `RuleListRule` ausgewertet. Ohne sie werden temporäre Sperren zwar noch gespeichert, aber nichts reagiert auf sie – setzen Sie in diesem Fall auch `bans.temporary_seconds` auf `null`. Dauerhafte Sperren lassen sich an die [Edge-Firewalls](edge-firewalls.md) und an [fail2ban](fail2ban.md) weitergeben.

## Siehe auch

- [Regelkomponenten](rule-components.md): Stufen neu anordnen, umschalten und eigene Komponenten im Panel erstellen.
- [Konfiguration](configuration.md): Alle Optionen der Regeln, Filter und Sperren.
- [Bekannte Einschränkungen](known-limitations.md).
