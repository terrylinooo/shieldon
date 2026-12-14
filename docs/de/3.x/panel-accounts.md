# Panel-Konten

[Alle Dokumentationen](README.md)

Das Admin-Panel besitzt eigene Konten, getrennt von den Benutzern Ihrer Anwendung. Diese Seite beschreibt das Erstellen solcher Konten, die Anmeldung, Rollen und Berechtigungen, die Zwei-Faktor-Authentifizierung sowie die Bestätigung vor sensiblen Änderungen und zeigt, wie Sie stattdessen die Benutzer Ihrer eigenen App über ein Gate einlassen.

## Konten erstellen

Jedes Konto besitzt einen Benutzernamen, ein Passwort mit mindestens 12 Zeichen (gehasht mit Laravels `Hash`), einen Anzeigenamen, eine Rolle und einen Satz von Berechtigungen. Das erste Konto ist ein Inhaber und kann ausschließlich auf dem Server angelegt werden:

```bash
php artisan shieldon:admin create admin            # asks for the password twice, hidden
printf '%s\n' "$PASSWORD" | php artisan shieldon:admin create admin --password-stdin
```

| `shieldon:admin` | |
|---|---|
| `create {username} [--name=] [--role=owner] [--password-stdin]` | Konto erstellen (Inhaber, sofern `--role` nicht `admin`, `operator` oder `viewer` angibt). |
| `password {username} [--password-stdin]` | Neues Passwort festlegen; das Konto wird überall abgemeldet. |
| `delete {username} [--force]` | Konto löschen; der letzte Inhaber bleibt erhalten. |
| `list` | Konten, ihre Rollen, ihr zweiter Faktor und die letzte Anmeldung. |
| `reset-2fa {username}` | Zweiten Faktor eines Kontos deaktivieren, etwa bei einem verlorenen Telefon. |

Passwörter werden über eine verdeckte Eingabeaufforderung oder über die Standardeingabe eingelesen, niemals über ein Befehlsargument, und niemals ausgegeben oder protokolliert. Nach dem ersten Inhaber legen Inhaber alle weiteren Konten auf der Seite Benutzer des Panels an.

## Anmelden

![Die Anmeldeseite: das Shieldon-Logo über einer weißen Karte mit Benutzername, Passwort und der Schaltfläche Anmelden.](../../images/panel-login.png)

Die Anmeldeseite liegt unter `{panel.path}/login` (`/shieldon/login`). Eine fehlgeschlagene Anmeldung meldet unabhängig davon, ob der Benutzername existiert, lediglich, dass die Zugangsdaten nicht übereinstimmen; Anmeldeversuche werden pro Benutzername und Adresse sowie pro Adresse gedrosselt. Bei erfolgreicher Anmeldung erhält die Sitzung eine neue ID, das Konto wird in einem eigenen Sitzungsschlüssel von Shieldon abgelegt (der `Auth`-Benutzer Ihrer App bleibt unberührt) und die Sitzung endet nach `shieldon.panel.session_minutes` (30, `SHIELDON_PANEL_SESSION_MINUTES`) Minuten Inaktivität oder sofort bei einer Passwortänderung. Das Abmelden erfolgt per POST.

Jede Anmeldung, ob erfolgreich oder fehlgeschlagen, wird im [Audit-Log](admin-panel.md) protokolliert.

## Rollen und Berechtigungen

Jede Berechtigung entspricht einer Aktion in einem Bereich des Panels: `dashboard`, `rules`, `logs`, `edge`, `edge_credentials`, `settings`, `components`, `users`, `api_keys`, `approvals`, `audit` und `system`, jeweils mit `view`, `create`, `update`, `delete` sowie `logs:export`, `edge:sync`, `edge:test`. Eine Rolle setzt ihre Standardauswahl; jedes Kontrollkästchen bleibt pro Konto anpassbar, mit der Ausnahme, dass ein Inhaber stets alle Berechtigungen besitzt und nur Inhaber die Berechtigungen für `users` innehaben.

| Rolle | Voreinstellung |
|---|---|
| Inhaber | Alles und die einzige Rolle, die Konten verwaltet. |
| Administrator | Alles außer Konten (einschließlich Systemseite und Audit-Log). |
| Operator | Regeln, Protokolle, Edge-Firewalls, API-Schlüssel und Freigaben; sieht das Dashboard, die Einstellungen, die Regelkomponenten und ob Zugangsdaten gesetzt sind. |
| Betrachter | Sieht Dashboard, Regeln, Protokolle, Edge-Firewalls, Einstellungen, Regelkomponenten und Freigaben sowie ob Zugangsdaten gesetzt sind; ändert nichts. |

Der Server prüft die Berechtigung bei jedem API-Aufruf; das Panel blendet lediglich aus, was ein Konto nicht verwenden darf. Edge-Zugangsdaten sind nur schreibbar: Das Panel zeigt an, ob ein Wert gesetzt ist, aber niemals den Wert selbst. Der letzte Inhaber kann weder gelöscht noch einer anderen Rolle zugewiesen werden.

`audit:view` zeigt Rolle, Berechtigungen und Anmelde-IP-Adressen jedes Kontos an (siehe [Audit-Log](admin-panel.md)), selbst für ein Konto ohne `users:view`.

![Die Seite Benutzer: die Kontotabelle mit Rolle, Status der Zwei-Faktor-Authentifizierung, letzter Anmeldung und Aktionen jeder Person sowie die Karte zur Auswahl, welche Rollen eine Zwei-Faktor-Authentifizierung nutzen müssen.](../../images/panel-users.png)

## Zwei-Faktor-Authentifizierung

![Die Seite Konto: die Übersicht des angemeldeten Kontos, das Formular zur Passwortänderung und die Karte für die Zwei-Faktor-Authentifizierung mit aktuellem Status und Einrichtungsschaltfläche.](../../images/panel-account.png)

Auf der Seite Konto kann jede Person ihr Passwort ändern und einen zweiten Faktor aktivieren: einen TOTP-Code aus einer Authenticator-App (RFC 6238: 30 Sekunden, 6 Ziffern), eingerichtet über einen auf der Seite dargestellten QR-Code, sowie 10 einmalige Wiederherstellungscodes, die genau einmal angezeigt werden. Die Geheimnisse werden mit Ihrem Anwendungsschlüssel verschlüsselt, die Wiederherstellungscodes gehasht gespeichert, und jeder Code wird nur einmal akzeptiert.

Auf der Seite Benutzer kann ein Inhaber für bestimmte Rollen einen zweiten Faktor verpflichtend machen (diese Konten richten ihn direkt nach dem Passwort ein) und den zweiten Faktor eines anderen Kontos zurücksetzen. `shieldon:admin reset-2fa` bewirkt dasselbe direkt vom Server aus.

## Sensible Änderungen bestätigen

Das Ändern von Konten oder Berechtigungen, Edge-Zugangsdaten und zweiten Faktoren, das Erstellen eines API-Schlüssels sowie eine [Pipeline-Änderung, die die Firewall lockert](rule-components.md), verlangen erneut das Passwort (oder einen Code), wenn die letzte Eingabe länger als 15 Minuten zurückliegt. Bis zur Bestätigung antwortet der Server mit 423. Dies gilt für Shieldons eigene Konten; im Gate-Modus liegt dies bei Ihrer App (siehe unten).

## Stattdessen die Benutzer Ihrer App verwenden

Setzen Sie `SHIELDON_PANEL_AUTH=gate` (`shieldon.panel.auth`), um die angemeldeten Benutzer Ihrer App ohne eigene Anmeldeseite und ohne Shieldon-Konten über das Gate `viewShieldon` zuzulassen, etwa für Single Sign-On. Solange Sie das Gate nicht definieren, weist es jeden ab. Definieren Sie es in der `boot()`-Methode eines Service Providers:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewShieldon', fn (User $user) => $user->is_admin);
```

Jeder Benutzer, den das Gate einlässt, besitzt alle Berechtigungen außer denen für Konten. Jede Berechtigung wird gewährt, sofern Sie kein Gate namens `shieldon:<area>:<action>` dafür definieren; nur die Berechtigungen mit eigenem Gate richten sich danach:

```php
Gate::define('shieldon:rules:delete', fn (User $user) => $user->is_security_lead);
```

Im Gate-Modus fragt das Panel vor einer sensiblen Änderung nicht erneut nach dem Passwort (der Sudo-Modus liegt wie der zweite Faktor bei Ihrer App). Um diese Absicherung zu behalten, schützen Sie die entsprechenden Berechtigungen mit einem Gate, das eine kürzliche Bestätigung über die Route `password.confirm` Ihrer App verlangt:

```php
Gate::define('shieldon:edge_credentials:update', fn (User $user) => $user->is_admin
    && time() - session('auth.password_confirmed_at', 0) < config('auth.password_timeout', 10800));
```

Um Gäste statt zu einem 403-Fehler zur Anmeldeseite Ihrer App weiterzuleiten, fügen Sie Ihre Authentifizierungs-Middleware (`auth`) zu `shieldon.panel.middleware` hinzu – jedoch ausschließlich im Gate-Modus; im Modus `shieldon` lassen Sie sie weg, sonst greift die Anmeldung Ihrer App vor der des Panels.

Das Kontomenü zeigt den Benutzer der App mit seinem Namen (`name`, `username` oder `email`) an und bietet nur die Sprachauswahl: Konto, Passwort, zweiter Faktor und Abmeldung gehören zu Ihrer App, und das Panel besitzt keine eigene Sitzung, die beendet werden könnte. Die Seiten Benutzer und Konto sind deaktiviert. API-Schlüssel, REST-API, MCP-Server und API-Dokumentation gehören zu den eigenen Konten des Panels und stehen im Gate-Modus daher nicht zur Verfügung.

`php artisan shieldon:doctor` prüft den Modus, warnt, wenn noch kein Inhaber existiert, und schlägt im Gate-Modus fehl, solange `viewShieldon` nicht definiert ist.

## Siehe auch

- [Admin-Panel](admin-panel.md).
- [Artisan-Befehle](artisan.md): `shieldon:admin`.
