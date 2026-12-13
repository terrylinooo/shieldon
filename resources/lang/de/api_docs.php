<?php

declare(strict_types=1);

// The panel's API docs in this language: each English text of the
// OpenAPI document and the MCP catalog => its translation. A key must
// match the English exactly; see Shieldon\Laravel\Http\Panel\DocsTranslator.
return [
    'Shieldon REST API' => 'Shieldon REST API',
    'The firewall\'s rules, logs, edge firewalls and audit log, for scripts and agents.' => 'Regeln, Protokolle, Edge-Firewalls und Audit-Log der Firewall, für Skripte und Agenten.',
    'Every request carries an API key made on the panel\'s API keys screen: `Authorization: Bearer shd_...`. A key holds scopes ("resource:action") its account holds itself, and is checked again on every request: it stops working when revoked, expired, used from an address outside its allow list, or when its account is deleted, and loses a scope as soon as its account does.

Errors share one shape: `{"error": {"code", "message"}}`, with `fields` on 422, `permission` on 403 and `retry_after` on 429. Each key has a rate limit a minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); past it the answer is 429 with `Retry-After`.

A ban made with a key is refused (422, `refusal` says why) for a private or reserved address, the server\'s own addresses (edge `never_block`), an allowed address or a verified search engine crawler, and past the key\'s bans an hour (429, `refusal`: `limit`). A key whose writes need a person\'s approval only reads here; its writes go through the MCP server, which holds them for approval.

Every change made with a key is recorded in the audit log under the key\'s name. Times are ISO 8601 in UTC. The examples use addresses set aside for documentation (RFC 5737, RFC 3849); a real ban made with a key refuses them as reserved.' => 'Jede Anfrage enthält einen API-Schlüssel, der auf der Seite „API-Schlüssel“ des Panels erstellt wurde: `Authorization: Bearer shd_...`. Ein Schlüssel hat Scopes ("resource:action"), die sein Konto selbst besitzt, und wird bei jeder Anfrage erneut geprüft: Er funktioniert nicht mehr, wenn er widerrufen wurde, abgelaufen ist, von einer Adresse außerhalb seiner Zulassungsliste verwendet wird oder sein Konto gelöscht wurde, und er verliert einen Scope, sobald sein Konto ihn verliert.

Fehler haben eine einheitliche Form: `{"error": {"code", "message"}}`, mit `fields` bei 422, `permission` bei 403 und `retry_after` bei 429. Jeder Schlüssel hat ein Rate-Limit pro Minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); wird es überschritten, lautet die Antwort 429 mit `Retry-After`.

Eine Sperre per Schlüssel wird abgelehnt (422, `refusal` nennt den Grund) für private oder reservierte Adressen, die eigenen Adressen des Servers (Edge-`never_block`), zugelassene Adressen oder verifizierte Suchmaschinen-Crawler sowie oberhalb der Sperren pro Stunde, die der Schlüssel erlaubt (429, `refusal`: `limit`). Ein Schlüssel, dessen Schreibzugriffe die Freigabe durch eine Person brauchen, kann hier nur lesen; seine Schreibzugriffe laufen über den MCP-Server, der sie bis zur Freigabe zurückhält.

Jede Änderung per Schlüssel wird unter dem Namen des Schlüssels im Audit-Log protokolliert. Zeitangaben sind ISO 8601 in UTC. Die Beispiele verwenden Adressen, die für Dokumentationszwecke reserviert sind (RFC 5737, RFC 3849); eine echte Sperre per Schlüssel lehnt sie als reserviert ab.',
    'The key in use.' => 'Der verwendete Schlüssel.',
    'What the firewall stopped lately.' => 'Was die Firewall zuletzt abgewehrt hat.',
    'Stored allows and bans.' => 'Gespeicherte Zulassungen und Sperren.',
    'Blocked and challenged requests.' => 'Blockierte Anfragen und Anfragen mit CAPTCHA-Prüfung.',
    'The edge firewalls: status, sync and blocklists.' => 'Die Edge-Firewalls: Status, Synchronisierung und Sperrlisten.',
    'The settings in force (read only; credentials never shown).' => 'Die geltenden Einstellungen (nur lesend; Zugangsdaten werden nie angezeigt).',
    'Who changed what.' => 'Wer was geändert hat.',
    'How the install is set up and whether it is healthy (read only; secrets only "set" or "not set").' => 'Wie die Installation konfiguriert ist und ob sie fehlerfrei läuft (nur lesend; Geheimnisse nur als "set" oder "not set").',
    'The key in use: its name, scopes and limits.' => 'Der verwendete Schlüssel: Name, Scopes und Limits.',
    'OK.' => 'OK.',
    'This document.' => 'Dieses Dokument.',
    'The dashboard\'s figures and how the firewall is set up.' => 'Die Kennzahlen des Dashboards und die Konfiguration der Firewall.',
    'The stored rules, newest first; ?ip= for one address.' => 'Die gespeicherten Regeln, die neuesten zuerst; ?ip= für eine einzelne Adresse.',
    'Allow or ban an address, for good or for a number of seconds. 409 when it has a rule already.' => 'Lässt eine Adresse zu oder sperrt sie, dauerhaft oder für eine Anzahl von Sekunden. 409, wenn sie bereits eine Regel hat.',
    'An IPv4 or IPv6 address.' => 'Eine IPv4- oder IPv6-Adresse.',
    'For how long; null or left out for good.' => 'Wie lange; null oder weggelassen für dauerhaft.',
    'The rule of one address.' => 'Die Regel einer Adresse.',
    'Store a rule for the address, replacing any it has.' => 'Speichert eine Regel für die Adresse und ersetzt eine vorhandene.',
    'Lift a ban or take an allow back. Lifting a ban starts the address\'s filter counts over unless reset_counters is 0.' => 'Hebt eine Sperre auf oder nimmt eine Zulassung zurück. Das Aufheben einer Sperre setzt die Filterzähler der Adresse zurück, sofern reset_counters nicht 0 ist.',
    'Removed.' => 'Entfernt.',
    'The log of blocked and challenged requests, newest first.' => 'Das Protokoll der blockierten Anfragen und der Anfragen mit CAPTCHA-Prüfung, die neuesten zuerst.',
    'How the edge firewalls are set up and what the last sync of each did. Never a credential.' => 'Wie die Edge-Firewalls konfiguriert sind und was die letzte Synchronisierung jeder einzelnen bewirkt hat. Niemals Zugangsdaten.',
    'Queue a sync of the edge firewalls now. 422 when none is switched on.' => 'Plant jetzt eine Synchronisierung der Edge-Firewalls ein. 422, wenn keine eingeschaltet ist.',
    'Read the provider\'s list with the saved settings; nothing is changed. A failure is "ok": false with a safe message.' => 'Liest die Liste des Anbieters mit den gespeicherten Einstellungen; es wird nichts geändert. Ein Fehlschlag ist "ok": false mit einer Meldung ohne vertrauliche Details.',
    'What the provider holds after its last sync, or the bans pending or kept off it.' => 'Was der Anbieter nach seiner letzten Synchronisierung enthält, oder die Sperren, die für ihn ausstehen oder von ihm ausgenommen sind.',
    'Ban an address for good; the next sync pushes it to every provider. 409 when it has a rule already.' => 'Sperrt eine Adresse dauerhaft; die nächste Synchronisierung überträgt sie an jeden Anbieter. 409, wenn sie bereits eine Regel hat.',
    'Take addresses off the edge firewalls: lift their bans, or keep the bans and list the addresses in never_block.' => 'Entfernt Adressen von den Edge-Firewalls: hebt ihre Sperren auf oder behält die Sperren und trägt die Adressen in never_block ein.',
    'The settings in force, each with its value, default and whether it is stored.' => 'Die geltenden Einstellungen, jeweils mit Wert, Standardwert und der Angabe, ob sie gespeichert sind.',
    'The audit log, newest first.' => 'Das Audit-Log, die neuesten Einträge zuerst.',
    'Part of the name an entry was recorded under, in any case.' => 'Teil des Namens, unter dem ein Eintrag protokolliert wurde, ohne Beachtung der Groß- und Kleinschreibung.',
    'How the install is set up (versions, environment, the switches of config/shieldon.php with the environment variable that sets each, cached configuration and routes) and the checks of shieldon:doctor without network calls. Credentials, APP_KEY, tokens and webhook URLs are only true (set) or false (not set).' => 'Wie die Installation konfiguriert ist (Versionen, Umgebung, die Schalter von config/shieldon.php mit der jeweils zugehörigen Umgebungsvariablen, gecachte Konfiguration und Routen), dazu die Prüfungen von shieldon:doctor ohne Netzwerkzugriffe. Zugangsdaten, APP_KEY, Tokens und Webhook-URLs erscheinen nur als true (gesetzt) oder false (nicht gesetzt).',
    'An API key: "shd_" followed by its id and secret.' => 'Ein API-Schlüssel: "shd_", gefolgt von seiner ID und seinem Geheimnis.',
    'ISO 8601, inclusive.' => 'ISO 8601, einschließlich.',
    'ISO 8601, exclusive.' => 'ISO 8601, ausschließlich.',
    'No key, or a key that is unknown, revoked, expired, used from an address it does not allow, or whose account is gone.' => 'Kein Schlüssel oder ein Schlüssel, der unbekannt, widerrufen oder abgelaufen ist, von einer nicht zugelassenen Adresse verwendet wird oder dessen Konto nicht mehr existiert.',
    'The key lacks the permission (error.permission), or its account does. A key whose writes need a person\'s approval only reads here: a write it holds answers with error.approval_required true; make it through the MCP server, or with a key without approval.' => 'Dem Schlüssel fehlt die Berechtigung (error.permission), oder seinem Konto. Ein Schlüssel, dessen Schreibzugriffe die Freigabe durch eine Person brauchen, kann hier nur lesen: Ein Schreibzugriff mit ihm wird mit error.approval_required true beantwortet; führen Sie ihn über den MCP-Server aus oder mit einem Schlüssel ohne Freigabepflicht.',
    'Not found.' => 'Nicht gefunden.',
    'The address has a rule already. On /edge/blocklist the message ends "; change it on the Rules page." instead.' => 'Die Adresse hat bereits eine Regel. Bei /edge/blocklist endet die Meldung stattdessen mit "; change it on the Rules page.".',
    'The input is refused; error.fields has the messages by input, error.refusal why a ban may not be made with a key.' => 'Die Eingabe wird abgelehnt; error.fields enthält die Meldungen je Eingabefeld, error.refusal den Grund, warum eine Sperre nicht per Schlüssel erfolgen darf.',
    'Past the key\'s rate limit or its bans an hour (error.refusal "limit"), or too many refused keys from this address; see Retry-After.' => 'Rate-Limit des Schlüssels oder seine Sperren pro Stunde überschritten (error.refusal "limit") oder zu viele abgelehnte Schlüssel von dieser Adresse; siehe Retry-After.',
    'The key holds the permission, but its writes need a person\'s approval: on the REST API it only reads.' => 'Der Schlüssel hat die Berechtigung, aber seine Schreibzugriffe brauchen die Freigabe durch eine Person: Über die REST-API kann er nur lesen.',
    'Why a hard limit refused a ban.' => 'Warum eine feste Grenze eine Sperre abgelehnt hat.',
    'What the row is (mcp, rest_api, debug...), or the environment variable\'s name in "variables".' => 'Was die Zeile ist (mcp, rest_api, debug...), bzw. in "variables" der Name der Umgebungsvariablen.',
    'For kind "secret", only whether it is set.' => 'Bei der Art "secret" nur, ob ein Wert gesetzt ist.',
    'The config key, such as shieldon.mcp.enabled.' => 'Der Konfigurationsschlüssel, z. B. shieldon.mcp.enabled.',
    'The environment variable config/shieldon.php reads it from.' => 'Die Umgebungsvariable, aus der config/shieldon.php den Wert liest.',
    'The panel page it can be changed on: a stage\'s options are changed on its card of the Rule components page.' => 'Die Panel-Seite, auf der sich der Wert ändern lässt: Die Optionen einer Stufe werden auf ihrer Karte auf der Seite „Regelkomponenten“ geändert.',
    'The inspection stage whose option it is (ip, frequency...), shown on that stage\'s card of the Rule components page; null for the others.' => 'Die Prüfstufe, zu der die Option gehört (ip, frequency...), angezeigt auf der Karte dieser Stufe auf der Seite „Regelkomponenten“; null bei allen anderen.',
    'A value stored from the panel is in force over the configuration.' => 'Ein im Panel gespeicherter Wert hat Vorrang vor der Konfiguration.',
    'The command that changes it.' => 'Der Befehl, mit dem er sich ändern lässt.',
    'Empty: it continues the check before it.' => 'Leer: Setzt die vorherige Prüfung fort.',
    'The configuration file the variables were read from.' => 'Die Konfigurationsdatei, aus der die Variablen gelesen wurden.',
    'The public id, after "shd_".' => 'Die öffentliche ID nach "shd_".',
    'What the key was given.' => 'Was dem Schlüssel erteilt wurde.',
    'What it may do now: its scopes its account still holds.' => 'Was er jetzt darf: seine Scopes, die sein Konto noch besitzt.',
    'Requests a minute.' => 'Anfragen pro Minute.',
    'Its writes need a person\'s approval: it only reads on this API.' => 'Seine Schreibzugriffe brauchen die Freigabe durch eine Person: Über diese API kann er nur lesen.',
    'The most bans it may make in an hour.' => 'Die Höchstzahl an Sperren, die er pro Stunde vornehmen darf.',
    'Shieldon is the web application firewall of this site. Use these tools to see what it
blocks and why, and, when the key allows, to ban or unban an address or push the bans to
the edge firewalls.

- Read first: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Every write tool (ban_ip, unban_ip, sync_edge) takes "dry_run": true to show what it
  would do without doing it. Use it before a real call, and give a "note" saying why.
- Some keys need a person\'s approval for every write: the answer is then "pending", and
  nothing happens until someone approves it in the panel. Do not ask again.
- Some addresses can never be banned with a key: private and reserved ranges, the
  server\'s own addresses, allowed addresses and verified search engine crawlers. Each key
  also has a limit of bans an hour. A refusal says which; do not try to work around it.' => 'Shieldon ist die Web Application Firewall dieser Website. Mit diesen Tools sehen Sie, was sie
blockiert und warum, und können, sofern der Schlüssel es erlaubt, eine Adresse sperren oder
entsperren oder die Sperren an die Edge-Firewalls übertragen.

- Zuerst lesen: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Jedes schreibende Tool (ban_ip, unban_ip, sync_edge) nimmt "dry_run": true an, um zu zeigen,
  was es tun würde, ohne es zu tun. Verwenden Sie das vor einem echten Aufruf und geben Sie
  in "note" eine Begründung an.
- Manche Schlüssel brauchen für jeden Schreibzugriff die Freigabe durch eine Person: Die
  Antwort lautet dann "pending", und nichts geschieht, bis jemand im Panel zustimmt. Fragen
  Sie nicht erneut.
- Manche Adressen lassen sich per Schlüssel nie sperren: private und reservierte Bereiche,
  die eigenen Adressen des Servers, zugelassene Adressen und verifizierte Suchmaschinen-Crawler.
  Außerdem hat jeder Schlüssel ein Limit an Sperren pro Stunde. Eine Ablehnung nennt den
  Grund; versuchen Sie nicht, sie zu umgehen.',
    'Get the dashboard' => 'Dashboard abrufen',
    'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.' => 'Wie viel die Firewall am letzten Tag und in den letzten Tagen blockiert hat, welche Regeln sie enthält und wie sie konfiguriert ist (Hauptschalter, Stufen, CAPTCHA, Sperrdauer). Erfordert dashboard:view.',
    'Search the firewall log' => 'Firewall-Protokoll durchsuchen',
    'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.' => 'Wie die Firewall mit Besuchern verfahren ist, die neuesten zuerst: Adresse, Aktion (deny, challenge, queue), Grund, Anfrage und Zeitpunkt, mit Filtern und Seiten. Erfordert logs:view.',
    'Only this IP address.' => 'Nur diese IP-Adresse.',
    'Only this action.' => 'Nur diese Aktion.',
    'Only this reason.' => 'Nur dieser Grund.',
    'From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.' => 'Ab diesem Zeitpunkt in ISO 8601, z. B. 2026-12-01T00:00:00Z.',
    'Before this ISO 8601 time.' => 'Vor diesem Zeitpunkt in ISO 8601.',
    'The page, from 1.' => 'Die Seite, beginnend bei 1.',
    'Entries a page, 25 by default.' => 'Einträge pro Seite, standardmäßig 25.',
    'List the rules' => 'Regeln auflisten',
    'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.' => 'Die gespeicherten Regeln, die neuesten zuerst: Zulassungen, Sperren und die vorübergehenden Sperren der Firewall, jeweils mit Grund, Ablaufzeit und Status an den Edge-Firewalls. Erfordert rules:view.',
    'Only the rule of this IP address.' => 'Nur die Regel dieser IP-Adresse.',
    'Only rules of this type.' => 'Nur Regeln dieses Typs.',
    'Rules a page, 25 by default.' => 'Regeln pro Seite, standardmäßig 25.',
    'Check an IP address' => 'IP-Adresse prüfen',
    'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.' => 'Der Status einer IP-Adresse: zugelassen, gesperrt, von der Firewall vorübergehend gesperrt oder ohne Regel; dazu, ob ein Schlüssel sie überhaupt sperren darf (private und reservierte Bereiche, die eigenen Adressen des Servers, zugelassene Adressen und verifizierte Crawler nie). Erfordert rules:view.',
    'The IPv4 or IPv6 address.' => 'Die IPv4- oder IPv6-Adresse.',
    'Explain why an IP address is blocked' => 'Erklären, warum eine IP-Adresse blockiert ist',
    'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.' => 'Warum eine IP-Adresse blockiert wurde: ihre Regel (eine Sperre durch eine Person oder eine vorübergehende Sperre der Firewall samt dem Filter, der sie gesetzt hat), seit wann und bis wann, und die neuesten Protokolleinträge dazu, in einem Satz zusammengefasst. Erfordert rules:view und logs:view.',
    'Get the edge firewalls\' status' => 'Status der Edge-Firewalls abrufen',
    'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.' => 'Die Edge-Firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF), an die die dauerhaften Sperren übertragen werden: welche eingeschaltet sind, ob sie nur im Testlauf arbeiten (dry run), Probleme mit ihrer Konfiguration und was die letzte Synchronisierung jeder einzelnen hinzugefügt, entfernt und ausgenommen hat. Niemals Zugangsdaten. Erfordert edge:view.',
    'Ban an IP address' => 'IP-Adresse sperren',
    'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.' => 'Sperrt eine IP-Adresse: Jede Anfrage von ihr wird abgewiesen, für "seconds" oder dauerhaft, und die Sperre wird an die Edge-Firewalls übertragen. Nur für eine Adresse, die noch keine Regel hat. Nie für private oder reservierte Bereiche, die eigenen Adressen des Servers, zugelassene Adressen oder verifizierte Crawler, und nur begrenzt viele Sperren pro Stunde und Schlüssel. Zuerst mit dry_run testen. Bei einem Schlüssel, dessen Schreibzugriffe eine Freigabe brauchen, wartet die Sperre, bis eine Person sie freigibt. Erfordert rules:create.',
    'How long the ban lasts; leave it out for good.' => 'Wie lange die Sperre dauert; weglassen für dauerhaft.',
    'Why: shown to the person who approves it.' => 'Begründung: wird der Person angezeigt, die die Freigabe erteilt.',
    'Only say what would happen.' => 'Nur melden, was geschehen würde.',
    'Lift the ban of an IP address' => 'Sperre einer IP-Adresse aufheben',
    'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.' => 'Hebt die Sperre einer IP-Adresse auf, ob von einer Person oder von der Firewall selbst gesetzt, und setzt ihre Filterzähler zurück, sofern reset_counters nicht false ist. Zuerst mit dry_run testen. Bei einem Schlüssel, dessen Schreibzugriffe eine Freigabe brauchen, wartet die Aufhebung, bis eine Person sie freigibt. Erfordert rules:delete.',
    'Start the filters\' counts for it over (the default), so it is not challenged again at once.' => 'Setzt die Filterzähler der Adresse zurück (Standard), damit sie nicht sofort wieder ein CAPTCHA lösen muss.',
    'Sync the edge firewalls' => 'Edge-Firewalls synchronisieren',
    'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.' => 'Plant jetzt eine Synchronisierung der dauerhaften Sperren an die Edge-Firewalls ein, wie die Schaltfläche „Jetzt synchronisieren“ im Panel, sofern nicht bereits eine eingeplant ist. Zuerst mit dry_run testen. Bei einem Schlüssel, dessen Schreibzugriffe eine Freigabe brauchen, wartet die Synchronisierung, bis eine Person sie freigibt. Erfordert edge:sync.',
    'Where each kind of data is kept (counters, rules, logs, settings): its store or connection, driver and table, or the class the app bound in its place, and whether every server sees the same data.' => 'Wo jede Art von Daten gespeichert wird (Zähler, Regeln, Protokolle, Einstellungen): ihr Store oder ihre Verbindung, Treiber und Tabelle oder die Klasse, die die App stattdessen gebunden hat, und ob alle Server dieselben Daten sehen.',
    'The firewall is switched on (shieldon.enabled).' => 'Die Firewall ist eingeschaltet (shieldon.enabled).',
    'The inspection stages switched on, in the order they run: a stage by its class name, a component built in the panel as component:<id>.' => 'Die eingeschalteten Prüfstufen in der Reihenfolge, in der sie laufen: eine Stufe mit ihrem Klassennamen, eine im Panel erstellte Komponente als component:<id>.',
    'How long a challenged visitor stays banned; null when the challenge lasts only as long as the window that tripped.' => 'Wie lange ein Besucher, der ein CAPTCHA lösen muss, gesperrt bleibt; null, wenn die Prüfung nur so lange gilt wie das ausgelöste Zeitfenster.',
    'Repeated attempts while banned turn a temporary ban into a permanent one.' => 'Wiederholte Versuche während einer Sperre machen eine vorübergehende Sperre dauerhaft.',
    'Blocked and challenged requests are logged (shieldon.logs.enabled).' => 'Blockierte Anfragen und Anfragen mit CAPTCHA-Prüfung werden protokolliert (shieldon.logs.enabled).',
    'The providers switched on (edge.drivers).' => 'Die eingeschalteten Anbieter (edge.drivers).',
    'A sync only logs what it would change.' => 'Eine Synchronisierung protokolliert nur, was sie ändern würde.',
    'The most bans pushed, the most recent first.' => 'Die Höchstzahl übertragener Sperren, die neuesten zuerst.',
    'Why a provider cannot be used, by its name.' => 'Warum ein Anbieter nicht verwendet werden kann, nach seinem Namen.',
    'The last sync of each provider; null when they cannot be read.' => 'Die letzte Synchronisierung jedes Anbieters; null, wenn sie nicht gelesen werden kann.',
    'The trusted proxy preset (shieldon.trusted_proxies.preset).' => 'Die Vorgabe für vertrauenswürdige Proxys (shieldon.trusted_proxies.preset).',
    'Entries held, bans pending and kept off, and held entries the next sync takes off.' => 'Gespeicherte Einträge, ausstehende und ausgenommene Sperren sowie gespeicherte Einträge, die die nächste Synchronisierung entfernt.',
    'Bans past max_entries, which are not pushed.' => 'Sperren über max_entries, die nicht übertragen werden.',
    'A sync is queued and has not started.' => 'Eine Synchronisierung ist eingeplant und hat noch nicht begonnen.',
    'Bans left out, by why.' => 'Ausgelassene Sperren, nach Grund.',
    'Entries the provider holds after the sync; null when its list could not be read.' => 'Einträge, die der Anbieter nach der Synchronisierung enthält; null, wenn seine Liste nicht gelesen werden konnte.',
    'Why the sync failed; null when it succeeded.' => 'Warum die Synchronisierung fehlgeschlagen ist; null bei Erfolg.',
    'The provider\'s last sync; null before the first.' => 'Die letzte Synchronisierung des Anbieters; null vor der ersten.',
    'With keep_ban false: the addresses whose bans were lifted.' => 'Mit keep_ban false: die Adressen, deren Sperren aufgehoben wurden.',
    'With keep_ban false: the addresses that had no ban.' => 'Mit keep_ban false: die Adressen, die keine Sperre hatten.',
    'With keep_ban true: the addresses added to never_block.' => 'Mit keep_ban true: die zu never_block hinzugefügten Adressen.',
    'With keep_ban true: never_block as it is now.' => 'Mit keep_ban true: never_block in seinem aktuellen Stand.',
    'Active rules by type.' => 'Aktive Regeln nach Typ.',
    'Logged requests of the last 24 hours by action.' => 'Protokollierte Anfragen der letzten 24 Stunden nach Aktion.',
    'Logged requests of the last "days" days by action.' => 'Protokollierte Anfragen der letzten "days" Tage nach Aktion.',
    'Until it expires; null when it never does.' => 'Bis zum Ablauf; null, wenn sie nie abläuft.',
    'Requests the address kept sending while banned.' => 'Anfragen, die die Adresse während der Sperre weiter gesendet hat.',
    'Where the rule stands at the edge firewalls; null for a rule never pushed. Only in the list.' => 'Der Status der Regel an den Edge-Firewalls; null bei einer nie übertragenen Regel. Nur in der Liste.',
    'Held by every provider, by some, kept off all of them, or not pushed yet.' => 'Bei allen Anbietern gespeichert, bei einigen, von allen ausgenommen oder noch nicht übertragen.',
    'Why it is kept off a provider.' => 'Warum sie von einem Anbieter ausgenommen ist.',
    'Where it stands with each provider, by its name.' => 'Der Status bei jedem Anbieter, nach seinem Namen.',
    'The entry as the provider holds it.' => 'Der Eintrag, wie ihn der Anbieter speichert.',
    'Held and kept by the next sync, held and taken off by it, added by it, or kept off.' => 'Gespeichert und von der nächsten Synchronisierung beibehalten, gespeichert und von ihr entfernt, von ihr hinzugefügt oder ausgenommen.',
    'Why it is kept off or taken off.' => 'Warum er ausgenommen ist oder entfernt wird.',
    'The ban it stands for; null when there is none.' => 'Die zugehörige Sperre; null, wenn es keine gibt.',
    'The values it takes, when it takes only some.' => 'Die zulässigen Werte, wenn nur bestimmte erlaubt sind.',
    'Values it is likely to take; others are accepted.' => 'Wahrscheinliche Werte; andere werden ebenfalls akzeptiert.',
    'The value in force.' => 'Der geltende Wert.',
    'The value config/shieldon.php gives it, which forgetting the stored value brings back.' => 'Der Wert aus config/shieldon.php, der wieder gilt, wenn der gespeicherte Wert verworfen wird.',
    'The provider\'s list was read.' => 'Die Liste des Anbieters wurde gelesen.',
    'It could not be read.' => 'Sie konnte nicht gelesen werden.',
    'With keep_ban false: the bans lifted.' => 'Mit keep_ban false: die aufgehobenen Sperren.',
    'With keep_ban true: the addresses kept off the edge.' => 'Mit keep_ban true: die von der Edge ausgenommenen Adressen.',
    'For a credential, whose value and default are always null: whether one is in force.' => 'Bei Zugangsdaten, deren Wert und Standardwert immer null sind: ob ein Wert gilt.',
    'For a credential: whether config/shieldon.php gives one.' => 'Bei Zugangsdaten: ob config/shieldon.php einen Wert vorgibt.',
];
