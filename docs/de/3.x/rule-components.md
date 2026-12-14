# Regelkomponenten

[Gesamte Dokumentation](README.md)

Die Seite **Regelkomponenten** im Panel legt die Reihenfolge der Inspektionsstufen fest, schaltet sie ein und aus, verwaltet ihre Optionen und erstellt neue Komponenten ohne Code. Diese Seite erklärt, woher die Reihenfolge stammt, welche Reihenfolgenprüfung jede Änderung bewertet, wie Änderungen mehrerer Personen voneinander getrennt bleiben, welche Komponenten Sie im Panel bauen können und wie der Testlauf eine Anfrage gegen die Pipeline prüft. Zu den Stufen selbst siehe [Funktionsweise](how-it-works.md).

## Die Seite

![Die Seite Regelkomponenten: Jede Inspektionsstufe als Karte in ihrer Ausführungsreihenfolge, mit Entscheidungsgrundlage, Kosten pro Anfrage, Optionen, einem Schalter sowie Schaltflächen zum Verschieben nach oben und unten.](../../images/panel-components.png)

Die Seite (`components:view`) listet jede Stufe der Pipeline als Karte in der Reihenfolge auf, in der sie ausgeführt wird: was sie entscheidet und was sie pro Anfrage kostet (Prüfung im Arbeitsspeicher, eine Datenbankabfrage, Zähler-Schreibvorgänge oder DNS-Lookups), ihre Optionen (die Einstellungen, die früher auf der Einstellungsseite lagen, gespeichert von der Karte mit `settings:update`), ein Schalter sowie Schaltflächen nach oben und unten. Ein Screenreader liest jede Verschiebung vor („Request frequency moved to position 3 of 12“). Jede Änderung gilt ab der nächsten Anfrage und wird im [Audit-Log](admin-panel.md) protokolliert.

Vier Berechtigungen decken die Seite ab:

| Berechtigung | Erlaubte Aktionen |
|---|---|
| `components:view` | Die Seite ansehen, eine Reihenfolge prüfen und eine Anfrage testen. |
| `components:create` | Eine Komponente erstellen. |
| `components:update` | Eine Komponente ändern, Reihenfolge und Schalter speichern und die Pipeline auf die Konfiguration zurücksetzen. |
| `components:delete` | Eine Komponente löschen. |

![Der Tab Über der Seite Regelkomponenten: Wie die Inspektions-Pipeline funktioniert und dass die serverseitige Reihenfolgenprüfung nichts zu beanstanden hat.](../../images/panel-components-about.png)

Der Tab **Über** der Seite erklärt, wie die Reihenfolge funktioniert, und listet auf, was die [Reihenfolgenprüfung](#die-reihenfolgenprüfung) in der aktuell bearbeiteten Reihenfolge findet; der Tab zeigt einen Punkt, wenn Fehler oder Warnungen vorliegen.

## Woher die Reihenfolge stammt

`shieldon.stages` bleibt der Standardwert, und die Seite speichert ausschließlich Ihre Abweichungen davon in drei Einstellungen, die nur diese Seite verändert (der Settings-Endpunkt lehnt sie ab):

- `pipeline.order`: die Reihenfolge, wird erst gespeichert, sobald sie vom Standard abweicht.
- `pipeline.enabled` und `pipeline.disabled`: die Stufen, die entgegen ihrem Standardwert ein- oder ausgeschaltet wurden. Eine Stufe, die Sie nie umgeschaltet haben, folgt weiterhin der Konfiguration.

Bei jeder Anfrage werden sie mit der Konfiguration zusammengeführt:

- Wenn nichts gespeichert ist, laufen die konfigurierten Stufen in ihrer Reihenfolge. Shieldons eigene Stufen, die in `shieldon.stages` fehlen, werden ebenfalls aufgelistet, ausgeschaltet, jeweils nach der eingebauten Stufe vor ihnen in der Standardreihenfolge; im Panel erstellte Komponenten stehen ausgeschaltet vor dem ersten Filter.
- Eine gespeicherte Reihenfolge bleibt erhalten. Eine seither hinzugekommene Stufe (eine zu `shieldon.stages` hinzugefügte Klasse, eine neue Komponente) wird nach der Stufe vor ihr in der Standardreihenfolge einsortiert; eine entfernte Stufe wird ausgelassen und von `shieldon:doctor` sowie der Seite benannt, bis die Reihenfolge erneut gespeichert wird.
- Eine Stufe in `pipeline.disabled` ist aus, eine in `pipeline.enabled` ist an, und jede andere ist an, wenn `shieldon.stages` sie aufführt. Dadurch wirkt sich das Hinzufügen oder Entfernen einer Klasse in `shieldon.stages` auch nach dem Speichern einer Reihenfolge im Panel noch aus, sofern diese Stufe dort nicht umgeschaltet wurde.

Eine ausgeschaltete Stufe wird niemals instanziiert, sodass ihr Konstruktor nichts kostet und fehlerhafte Optionen keine Anfrage beeinträchtigen können.

### Zurück zur Konfiguration

Die Seite markiert jeden dort gesetzten Schalter („Set here“). **Back to the configuration** (`components:update`, im Audit-Log erfasst; der API-Aufruf ist `DELETE /shieldon/api/components/pipeline`) verwirft alle drei Einstellungen. Die Bestätigung nennt die Anzahl dort erstellter Komponenten, die dadurch ausgeschaltet werden (eine Komponente ist aus, sofern sie dort nicht eingeschaltet wurde), und der Vorgang wird wie eine Reihenfolge geprüft: Ein Zurücksetzen, das die gespeicherten Regeln abschaltet, während Sperren aktiv sind, fragt erneut nach dem Passwort.

`php artisan shieldon:pipeline --reset` bewirkt dasselbe vom Server aus: Der Befehl listet die ausgeschalteten Stufen sowie das Ergebnis der Reihenfolgenprüfung auf und fragt nach; ohne Terminal (etwa in einem Deploy-Skript) ist `--force` erforderlich. Auch dies wird im Audit-Log vermerkt. `shieldon:pipeline` allein gibt die wirksame Reihenfolge aus und welche Stufen über die Seite umgeschaltet wurden; ebenso verfahren `shieldon:doctor` und die [Systemseite](admin-panel.md).

## Die Reihenfolgenprüfung

Jede Reihenfolge wird vor dem Speichern auf dem Server geprüft (ebenso jede Änderung an einer eingeschalteten Komponente), und die Seite zeigt bereits während der Bearbeitung, was sie findet. Eine Reihenfolge mit einem Fehler wird abgelehnt (422 mit den Befunden). Geprüft werden nur Stufen, die angeben, was sie tun ([`DescribedStage`](extending.md)).

Einige Regeln gelten für jede Stufe anhand ihrer Selbstbeschreibung:

| Befund | Art | Begründung |
|---|---|---|
| Eine Stufe, die `allow` zurückgeben kann, läuft nach einem Filter | Fehler bei Shieldons eigenen Stufen, Warnung bei einer Komponente oder Anwendungsstufe | Der durchgelassene Besucher wird zuerst gezählt und unter Umständen herausgefordert. Bei einer Komponente kann das beabsichtigt sein (alle zählen, danach eine API an der Cookie-Prüfung vorbeilassen). |
| Eine Stufe, die ablehnt oder herausfordert (kein Filter und kann nicht `allow` zurückgeben), läuft nach einem Filter | Warnung | Die Anfrage wird zuerst gezählt, und der Filter kann sie stattdessen herausfordern oder sperren. |
| Ein DNS-Lookup, der nicht `allow` zurückgeben kann, läuft vor einer günstigeren Stufe, die ablehnt | Warnung | Eine Anfrage, die von der günstigen Stufe ohnehin abgelehnt würde, verursacht unnötig einen DNS-Lookup. |
| Alle Stufen sind ausgeschaltet | Warnung | Jede Anfrage wird durchgelassen. |

Weitere Prüfungen schützen anhand der ID das, was Administratoren von Shieldons eigenen Stufen erwarten:

| Befund | Art | Begründung |
|---|---|---|
| Die gespeicherten Regeln (`rule_list`) laufen nach einer blockierenden Stufe (kein Filter), außer der IP-Regel und einer Stufe, die `allow` zurückgeben kann (nächste Zeile) | Fehler | Eine auf der Seite „Rules“ zugelassene Adresse kann trotzdem blockiert werden. |
| Eine Stufe, die `allow` zurückgeben kann, außer der IP-Regel, läuft vor den gespeicherten Regeln | Fehler bei den vertrauenswürdigen Crawlern, Warnung bei einer Komponente oder Anwendungsstufe | Wer dadurch durchgelassen wird, umgeht manuelle und temporäre Sperren. |
| Die IP-Regel (`ip`) läuft nach einer blockierenden Stufe, außer den gespeicherten Regeln | Fehler | Ihre Zulassungsliste gewinnt nicht mehr. |
| Die gespeicherten Regeln laufen vor der IP-Regel | Warnung | Eine Sperre sticht die IP-Zulassungsliste aus. |
| Eine Komponente oder Anwendungsstufe, die `allow` zurückgeben kann, läuft vor der IP-Regel | Warnung | Wer dadurch durchgelassen wird, umgeht die IP-Ablehnungsliste. |
| Eine blockierende Stufe (kein Filter), die nicht `allow` zurückgeben kann, außer der IP-Regel, den gespeicherten Regeln und einer Stufe, die Sperren anfordert, läuft vor den vertrauenswürdigen Crawlern | Warnung | Eine echte Suchmaschine, auf die sie zutrifft, wird blockiert, bevor sie verifiziert werden kann. |
| Eine Stufe, die Sperren anfordert (Honeypot, Scanner-Probes), läuft vor einer Stufe, die `allow` zurückgeben kann, außer der IP-Regel und den gespeicherten Regeln | Warnung | Wer von jener Stufe durchgelassen würde, etwa ein vertrauenswürdiger Crawler, wird stattdessen gesperrt. |
| Das Besucherlimit läuft ohne den Frequenzfilter davor | Warnung | Ein Bot, der seinen Cookie verwirft, belegt bei jeder Anfrage einen neuen Platz. |
| Die gespeicherten Regeln sind aus, während temporäre Sperren aktiv sind | Warnung | Sperren werden gespeichert, aber nichts reagiert auf sie. |

Belassen Sie daher den [Honeypot](honeypot.md) und die [Scanner-Probes](scanner-probes.md) wie im Standard unterhalb der IP-Regel, der gespeicherten Regeln und der vertrauenswürdigen Crawler.

### Änderungen, die die Firewall lockern

Eine Änderung, die einen Befund einführt, der die Firewall lockert, verlangt genau wie andere sensible Änderungen eine erneute Passworteingabe (423, bis sie erfolgt): alle Stufen aus, die gespeicherten Regeln aus bei aktiven temporären Sperren, oder eine Komponente bzw. Anwendungsstufe mit `allow` vor den gespeicherten Regeln oder der IP-Regel (wer über einen Header oder User-Agent durchgelassen wird, den jeder senden kann, umgeht Sperren oder die IP-Ablehnungsliste). Das gilt für das Speichern einer Reihenfolge, das Ändern einer eingeschalteten Komponente (wenn ein `deny` zu einem `allow` geändert wird) und das Zurücksetzen. Es greift das übliche [Bestätigungsfenster](panel-accounts.md): Innerhalb von 15 Minuten nach Eingabe des Passworts erscheint keine erneute Abfrage, die Befundkarte nennt aber weiterhin, was die Änderung lockert.

## Gleichzeitiges Speichern

Änderungen an der Reihenfolge und an den Komponenten erfolgen nacheinander unter einem Cache-Lock (`settings.cache_store`), und jede Änderung wird gegen den Zustand innerhalb des Locks geprüft, sodass zwei gleichzeitig speichernde Personen nicht zusammen etwas ablegen können, was keine Prüfung allein erlaubt hätte; wer zu lange wartet, erhält ein 409 und versucht es erneut. Der Lock ist nur so zuverlässig wie der Store: Ein Store ohne Locks oder der `null`- bzw. `array`-Treiber sperrt zwischen zwei Anfragen nichts, und `file` oder `apc` sperren nur auf einem einzelnen Server (`shieldon:doctor` weist darauf hin, sobald Komponenten verwendet werden).

Die Seite sendet außerdem die geladene Version der Pipeline (`version` in `GET /shieldon/api/components`, ein Hash der drei Einstellungen und der gespeicherten Komponenten) beim Speichern, Zurücksetzen oder Ändern einer Komponente mit: Hat jemand anderes die Pipeline zwischenzeitlich geändert, antwortet der Server mit 409, die Seite lädt sie neu, passt Ihre Bearbeitung darauf an und Sie speichern erneut. Ein Skript, das die Panel-API aufruft, kann `version` weglassen und erhält damit das letzte Wort.

`Shieldon::updateSettings()` und `shieldon:migrate-config` schreiben Einstellungen direkt, ohne Reihenfolgenprüfung und ohne Lock. `updateSettings()` akzeptiert auch die `pipeline.*`-Schlüssel, sodass eine auf diesem Weg geschriebene Reihenfolge nicht geprüft wird; `migrate-config` schreibt sie niemals (es nennt die Klassen, die in `shieldon.stages` einzutragen sind). Überlassen Sie die Reihenfolge der Panel-Seite und `shieldon:pipeline`.

## Im Panel erstellte Komponenten

Mit `components:create` bauen Sie eine Komponente ohne Code: einen Namen, den Verwendungszweck, ein bis 20 Bedingungen, ob eine Anfrage alle oder mindestens eine erfüllen muss, und anschließend `allow`, `deny` oder `challenge`. Eine Bedingung prüft den Pfad, die Methode, einen Header (ist gesetzt, ist gleich, enthält), den User-Agent (enthält, ist gleich) oder die Adresse (in einem IPv4- oder IPv6-Bereich) und kann negiert werden.

### Wie ein Pfad abgeglichen wird

- Der Pfad einer Anfrage wird auf zwei Arten gelesen, jeweils einmal dekodiert: so wie Laravels Router ihn abgleicht (abschließendes `/` entfernt, dann dekodiert, sodass führende `//`, `.`, `..` und ein kodiertes `/` erhalten bleiben) und aufgelöst, also bereinigt. Dadurch werden `/%61dmin` und `/admin/` auf beide Arten zu `/admin`, während `/x/../admin`, `//admin` und `/admin%2F` für den Router andere Routen sind (eine Catch-all-Route beantwortet sie) und aufgelöst `/admin` ergeben. Andere Router können Pfade unterschiedlich interpretieren; da ein `allow` beide Lesarten verlangt, liegt man auf der sicheren Seite. „Starts with“ zählt ein leeres Segment niemals als unterhalb des Pfades liegend, sodass `/webhooks//x` nicht unter `/webhooks` fällt.
- Eine Komponente, die ablehnt oder herausfordert, greift, wenn ihre Bedingungen auf mindestens eine der beiden Lesarten zutreffen, sodass `/x/../admin` durch ein `deny` auf `/admin` weiterhin blockiert wird; eine Komponente, die durchlässt, greift nur, wenn die Bedingungen auf beide Lesarten zutreffen, sodass `/x/../webhooks` oder `/webhooks/../admin` sich kein für `/webhooks` gedachtes `allow` erschleichen können. Eine negierte Pfadbedingung folgt derselben Regel: Ein `deny` auf „POST und nicht `/api`“ blockiert `POST /login/../api`.
- Der Pfad einer Bedingung wird aufgelöst geschrieben (das Formular lehnt `%`-Maskierungen, `//`, `.`, `..` und ein abschließendes `/` ab).
- „Is“ vergleicht den gesamten Pfad; „starts with“ endet an einer Segmentgrenze, sodass `/webhooks` auf `/webhooks` und `/webhooks/github` zutrifft, nicht aber auf `/webhooksevil`; ein `*` im Muster steht für beliebige Zeichenfolgen einschließlich `/`.
- Eine Methode `GET` passt auch auf `HEAD`, was Laravel identisch routet.

Es gibt keine regulären Ausdrücke, sodass eine Bedingung nicht künstlich verlangsamt werden kann; ein Muster enthält höchstens 8 `*` und wird im schlimmsten Fall in O(n·m)-Zeit abgeglichen (Pfadlänge mal Musterlänge, beide begrenzt).

### Eine Komponente verwenden

Eine von einer Komponente blockierte Anfrage wird mit dem Grund `custom_rule` und dem Namen der Komponente protokolliert. Eine neue Komponente startet ausgeschaltet: Testen Sie zuerst eine Anfrage, schalten Sie sie dann ein und speichern Sie die Reihenfolge.

Komponenten werden in der Tabelle `shieldon_components` gespeichert (höchstens 100) und zusammen mit den Einstellungen gecacht (`settings.cache_store`, `settings.cache_ttl`); jeder Server baut eine Komponente einmal pro Tabellenversion, und es werden nur eingeschaltete Komponenten gelesen, sodass eine Website ohne aktive Komponenten dafür nichts bezahlt.

Ein Datensatz, der nicht mehr dem Schema entspricht (etwa nach manueller Bearbeitung in der Datenbank), wird auf der Seite mit der Fehlerbeschreibung aufgeführt und kann dort gelöscht werden. Solange er ausgeschaltet ist, liest ihn nichts; solange er eingeschaltet ist, schlägt jede Anfrage durch die Middleware mit einem 500-Fehler fehl – da die Firewall im Zweifel dichtmacht, statt eine Regel zu überspringen –, bis er auf der Seite gelöscht wird; `shieldon:doctor` meldet bis dahin einen Fehler.

Komponenten können weder den Query-String noch den Request-Body lesen (ein `Visitor` enthält keines von beiden). Für alles, was eine Bedingung nicht ausdrücken kann, schreiben Sie eine [eigene Stufe](extending.md).

## Anfrage testen

Die Seite führt eine Beispielanfrage (Adresse, Methode, Pfad, User-Agent, Header) durch die gespeicherte oder gerade bearbeitete Reihenfolge und zeigt an, welche Stufe sie entscheiden würde und warum. Dabei laufen nur die im Arbeitsspeicher geprüften Stufen: Die gespeicherten Regeln, die vertrauenswürdigen Crawler, die Reverse-DNS-Regel und die Filter werden übersprungen, sodass ein Testlauf nichts zählt, speichert oder abfragt.

## Siehe auch

- [Funktionsweise](how-it-works.md): Die Stufen und ihre Entscheidungen.
- [Erweiterung](extending.md): Eigene Stufen, die ebenfalls auf dieser Seite erscheinen.
- [Bekannte Einschränkungen](known-limitations.md): Die REST-API und der MCP-Server lesen oder ändern die Pipeline noch nicht.
