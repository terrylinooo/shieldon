# Anfragen für andere Websites sperren

[Gesamte Dokumentation](README.md)

Der [Honeypot](honeypot.md) und die [Scanner-Probes](scanner-probes.md)
sperren einen Client, wenn er eine URL anfordert, die kein Besucher Ihrer
Website aufruft. Diese Seite erklärt, warum eine Anfrage, die ein Browser
für eine andere Website ausgelöst hat, standardmäßig zwar abgelehnt, aber
nicht gesperrt wird, was der Schalter zum Sperren solcher Anfragen erfasst
und welchen Preis er hat.

## Das Risiko

Beide URLs sind öffentlich, sodass jeder sie in eine Seite einbinden
kann: Ein `<img src="https://your-site/.env">` in einem Forum veranlasst
den Browser jedes Lesers, diese URL von der Adresse des Lesers aus
anzufordern. Würde man diese Anfragen sperren, könnte jede beliebige
Website Ihre Besucher aussperren.

## Was Browser senden

Browser geben in `Sec-Fetch-Site` an, woher eine Anfrage stammt:

| Wert | Anfrage |
|---|---|
| `same-origin` | Von Ihren eigenen Seiten. |
| `none` | Eine direkt eingegebene Adresse oder ein Lesezeichen. |
| `same-site` | Von einem anderen Origin derselben Website (eine benachbarte Subdomain). |
| `cross-site` | Von einer beliebigen anderen Website. |

Standardmäßig wird eine Anfrage für eine andere Website oder einen anderen
Origin (`cross-site` oder `same-site`) abgelehnt und protokolliert, sperrt
aber niemanden. Jede Stage hat einen Schalter, um auch diese zu sperren:
`honeypot.ban_cross_site` und `probes.ban_cross_site` (*Anfragen für
andere Websites sperren* auf der Karte der jeweiligen Stage auf der Seite
[Regelkomponenten](rule-components.md)); beide sind standardmäßig
deaktiviert.

## Der Schalter

- **Aus** (Standard): Niemand kann Ihre Besucher durch das Einbetten der
  URL sperren lassen. Da der Header jedoch vom Client stammt, wird ein
  Scanner, der bei jeder Anfrage `Sec-Fetch-Site: cross-site` sendet,
  jedes Mal abgelehnt und niemals gesperrt.
- **An**: Diese Scanner werden gesperrt – ebenso wie jeder Besucher, dessen
  Browser von einer Seite auf einer beliebigen Website dazu veranlasst
  wurde, die URL anzufordern (über ein Bild, einen Link-Ping, ein Prefetch
  oder einen angeklickten Link), solange diese Seite online bleibt.

Der Schalter erfasst nur einen naiven Scanner, der `cross-site` fälscht.
Ein Scanner, der die Header einer eingegebenen Adresse sendet
(`Sec-Fetch-Site: none` mit `Sec-Fetch-Dest: document`), wird unabhängig
von der Schalterstellung jedes Mal abgelehnt und protokolliert, aber
niemals gesperrt: Eine Person, die die URL einfügt, sendet dieselben
Header.

## Warum es zwei Schalter gibt

Die Schalter sind getrennt, weil das Risiko unterschiedlich ist. Ein
Probe-Pfad ist jedem bekannt, sodass jede Seite ihn einbetten kann. Eine
Honeypot-Falle ist in Ihren Skripten verborgen, und eine Seite muss zuerst
Ihr Bundle auslesen, um eine zu finden; den Schalter des Honeypots
einzuschalten ist daher weniger riskant. Lassen Sie den Schalter für Probes
ausgeschaltet, es sei denn, solche Scanner belasten Sie stärker als dieses
Risiko.

Ein Browser, der zu alt ist, um `Sec-Fetch-*` zu senden (Safari vor 2023),
wird in beiden Fällen gesperrt – genau wie ein Scanner.

## Siehe auch

- [Honeypot](honeypot.md): die weiteren Treffer, die der Honeypot ohne
  Sperre ablehnt.
- [Scanner-Probes](scanner-probes.md).
