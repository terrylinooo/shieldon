# Vietare le richieste effettuate per altri siti

[Tutta la documentazione](README.md)

L'[honeypot](honeypot.md) e le [sonde degli scanner](scanner-probes.md)
vietano un client che richiede un URL che nessun visitatore del sito
chiede normalmente. Questa pagina spiega perché una richiesta effettuata
da un browser per un altro sito viene negata ma non vietata per
impostazione predefinita, che cosa intercetta l'opzione che vieta anche
queste richieste e qual è il relativo costo.

## Il rischio

Entrambi gli URL sono pubblici, quindi chiunque può inserirne uno in una
pagina: un `<img src="https://your-site/.env">` su un forum fa sì che il
browser di ogni lettore lo richieda, dall'indirizzo del lettore stesso.
Vietare queste richieste permetterebbe a qualsiasi pagina di far vietare
i tuoi visitatori.

## Cosa inviano i browser

I browser indicano da dove proviene una richiesta nell'header `Sec-Fetch-Site`:

| Valore | Richiesta |
|---|---|
| `same-origin` | Dalle tue stesse pagine. |
| `none` | Un indirizzo digitato, oppure un segnalibro. |
| `same-site` | Da un'altra origine dello stesso sito (un sottodominio fratello). |
| `cross-site` | Da qualsiasi altro sito. |

Per impostazione predefinita, una richiesta effettuata per un altro sito o
un'altra origine (`cross-site` o `same-site`) viene negata e registrata
nei log, ma non vieta nessuno. Ogni stage dispone di un'opzione per
vietare anche queste richieste: `honeypot.ban_cross_site` e
`probes.ban_cross_site` (*Ban requests made for other sites* nella scheda
dello stage nella pagina [Componenti delle regole](rule-components.md)),
entrambe disattivate per impostazione predefinita.

## L'opzione

- **Disattivata** (predefinita): nessuno può far vietare i tuoi
  visitatori incorporando l'URL. Tuttavia, l'header dipende da ciò che
  dichiara il client, quindi uno scanner che invia
  `Sec-Fetch-Site: cross-site` a ogni richiesta viene negato ogni volta
  e non viene mai vietato.
- **Attivata**: quegli scanner vengono vietati, e con essi qualsiasi
  visitatore il cui browser sia stato portato da una pagina a richiedere
  l'URL (un'immagine, un link ping, un prefetch, un link seguito), su
  qualsiasi sito, finché quella pagina resta online.

L'opzione intercetta solo uno scanner ingenuo che falsifica `cross-site`.
Uno scanner che invia ciò che invia un indirizzo digitato
(`Sec-Fetch-Site: none` con `Sec-Fetch-Dest: document`) viene negato e
registrato nei log ogni volta ma non viene mai vietato, indipendentemente
da come sia impostata l'opzione: una persona che incolla l'URL invia gli
stessi header.

## Perché ci sono due opzioni

Le opzioni sono separate perché i rischi sono diversi. Un percorso sonda
è noto a tutti, quindi qualsiasi pagina può incorporarne uno. Una
trappola honeypot è nascosta nei tuoi script e una pagina deve prima
leggere il tuo bundle per trovarne una; attivare l'opzione dell'honeypot
ha un costo minore. Lascia disattivata l'opzione delle sonde a meno che
tali scanner non ti causino più problemi di questo rischio.

Un browser troppo vecchio per inviare `Sec-Fetch-*` (Safari prima del
2023) viene vietato in ogni caso, come uno scanner.

## Vedi anche

- [Honeypot](honeypot.md): gli altri hit che l'honeypot nega senza applicare un ban.
- [Sonde degli scanner](scanner-probes.md).
