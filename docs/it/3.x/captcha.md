# Driver CAPTCHA

[Tutta la documentazione](README.md)

Un visitatore sottoposto a verifica vede una pagina con un CAPTCHA.
Risolverlo rimuove il ban temporaneo e azzera i conteggi dei filtri,
così la richiesta successiva passa. Questa pagina confronta i driver,
spiega come quelli self-hosted gestiscono i propri token e approfondisce
la proof of work e il puzzle a scorrimento: cosa dimostra ciascuno, cosa
non ferma e quanto costa.

## Scegliere un driver

`shieldon.captcha.driver` (`SHIELDON_CAPTCHA_DRIVER`) sceglie cosa deve
risolvere un visitatore sottoposto a verifica; la pagina Settings del
pannello può cambiarlo a runtime. Dopo aver cambiato driver (specialmente
verso `slider`, di cui controlla chiavi, directory di cache e viste),
esegui una volta `php artisan shieldon:doctor`.

| Driver | Cosa fa il visitatore | Terze parti |
|---|---|---|
| `image` (predefinito) | Digita i caratteri di un'immagine disegnata con GD. | Nessuna. |
| `pow` | Nulla: il browser lavora per un istante e invia il modulo da solo. | Nessuna. |
| `slider` | Trascina un tassello del puzzle nello spazio mancante di un'immagine disegnata con GD (oppure usa i tasti freccia). | Nessuna. |
| `recaptcha`, `recaptcha_v3` | Seleziona la casella di Google, oppure nulla (v3 assegna un punteggio in background). | Google. |
| `turnstile` | Di solito nulla; decide Cloudflare. | Cloudflare. |

- I driver `image` e `slider` richiedono l'estensione GD (`ext-gd`);
  senza di essa, il primo visitatore sottoposto a verifica riceve una
  pagina di errore.
- `recaptcha` e `recaptcha_v3` leggono `RECAPTCHA_SITE_KEY` e
  `RECAPTCHA_SECRET_KEY`; `turnstile` legge `TURNSTILE_SITE_KEY` e
  `TURNSTILE_SECRET_KEY`. `captcha.timeout` (5 secondi) è il tempo massimo
  che Shieldon attende per la loro risposta.
- Con `recaptcha_v3`, un visitatore con punteggio inferiore a `min_score`
  (0.5) non ha alcun puzzle di riserva e continua a vedere "the check
  failed" finché il ban non scade, quindi non affidarti esclusivamente a
  esso per pagine che le persone devono poter raggiungere.
- Gli script dei provider devono essere consentiti dalla tua
  Content-Security-Policy; le pagine di Shieldon usano il nonce fornito da
  `Vite::useCspNonce()` quando presente.

Per aggiungere un tuo driver, consulta [Estendere](extending.md).

## La rotta di verifica

Il modulo invia i dati a `captcha.route.path` (`shieldon/challenge`) e
rimanda il visitatore alla pagina richiesta. La rotta viene eseguita al
di fuori del gruppo di middleware `web`: non necessita di sessione né di
token CSRF, e i middleware che impostano la lingua dalla sessione o
dall'utente non vengono eseguiti per essa, quindi una pagina mostrata
dopo una risposta errata usa la lingua predefinita dell'applicazione.

`captcha.route.middleware` (`throttle:10,1`, 10 al minuto) impedisce ai
client di inondare i provider con richieste di verifica attraverso questa
rotta ed è ciò che frena i risolutori automatici basati su script.

## Token self-hosted

I tre driver self-hosted non usano alcuna sessione: il modulo trasporta
un token legato all'IP del visitatore, valido per un solo tentativo e
consumato nello store dei contatori. È firmato con `SHIELDON_CAPTCHA_SECRET`
quando impostato, altrimenti con una chiave derivata da `APP_KEY`. Su più
server, ciascuno necessita della stessa chiave e dello stesso store dei
contatori; consulta [Esecuzione su più server](several-servers.md).

## Proof of work

La proof of work (`pow`) segue lo spirito di
[ALTCHA](https://altcha.org/): la pagina pubblica lo SHA-256 di un salt
casuale e di un numero segreto, e uno script nel browser prova i numeri
finché non lo trova, quindi invia il modulo; il server verifica la risposta
con un solo hash. Lo script è incorporato nella pagina, anche su pagine
HTTP; non ci sono file esterni, cookie o tracciamento.

- Ciò che dimostra è che il client esegue JavaScript; consumare CPU non
  è l'obiettivo. Un risolutore automatico (la stessa ricerca in codice
  nativo) paga pochi millisecondi per token, e la risoluzione supera la
  verifica e azzera i conteggi dei filtri, quindi un client del genere è
  frenato solo dal throttle della rotta di verifica
  (`captcha.route.middleware`, 10 al minuto); nemmeno l'escalation lo
  ferma. Per fermare gli scraper, rendi più restrittivo quel throttle
  oppure usa `image`, `turnstile` o `recaptcha`.
- `max_number` imposta la difficoltà, ossia il numero massimo di tentativi
  eseguiti dal browser (da 1.000 a 10.000.000). Caso peggiore al valore
  predefinito di 250.000: circa 0,3 secondi in Chrome desktop (misurato),
  da 1 a 1,5 secondi su un telefono di fascia media e circa 3 su un
  vecchio telefono di fascia bassa (stimato); la media è la metà.
  Raddoppiando `max_number` raddoppiano tutti i tempi.
- Con una Content-Security-Policy, la pagina deve passare il proprio nonce
  (`Vite::useCspNonce()`; `FormOptions` senza Laravel) altrimenti lo script
  viene bloccato. Il CAPTCHA `image` non richiede alcuno script. Finché
  lo script non viene eseguito, la riga di stato indica cosa fare quando
  non parte: attivare JavaScript o contattare il sito se le sue
  impostazioni bloccano il controllo.
- Dopo un tentativo fallito attende che il visitatore prema il pulsante
  invece di inviare il modulo da solo. In una scheda in background
  continua a lavorare, a intervalli più lunghi.

## Puzzle a scorrimento

Il puzzle a scorrimento (`slider`) segue l'interazione di
[rc-slider-captcha](https://github.com/caijf/rc-slider-captcha): GD
ritaglia uno spazio a forma di tassello da un'immagine e il visitatore vi
trascina il pezzo con mouse, dito o penna, oppure lo sposta con i tasti
freccia (Shift per dieci pixel, Home ed End) e preme Invio o il pulsante.
Al rilascio, il cursore si blocca, segnala che la risposta è in corso di
invio e invia il modulo un istante dopo; nulla indica un successo prima
che il server lo abbia verificato. Dopo un tentativo fallito attende il
pulsante e il tassello può ancora essere spostato.

### Cosa non ferma

Il suo vantaggio rispetto a `image` è l'usabilità sugli schermi touch,
nulla di più. Tieni ben presente cosa non ferma:

- **Tentativi alla cieca.** Uno script che non guarda mai l'immagine e
  invia una coordinata x qualsiasi nell'intervallo disponibile supera la
  verifica in (2 × tolerance + 1) / posizioni dei suoi tentativi: circa
  il 5% con i valori predefiniti (misurato: 5,4% su 4.000 tentativi). Il
  driver rifiuta impostazioni superiori al 6%. Ogni successo supera la
  verifica e azzera i conteggi.
- **Individuazione dello spazio mancante.** È chiaramente visibile
  nell'immagine. L'ombreggiatura dello spazio cambia a ogni rendering, il
  che vanifica un confronto a multiplo fisso; tuttavia, template matching
  normalizzato (una chiamata OpenCV), rilevamento dei bordi o un modello
  di visione lo trovano comunque. Un finto incavo più tenue di un'altra
  forma può essere ritagliato alla sua destra (mai alla sua sinistra,
  dove un visitatore che trascina dall'inizio lo incontrerebbe per primo):
  costringe le persone a osservare la forma e non aggiunge nulla contro le
  macchine, poiché l'incavo più scuro o quello più a sinistra resta
  comunque quello reale.
- **Trascinamenti simulati.** I controlli sul trascinamento (almeno
  300 ms, `min_duration`; una traccia del puntatore che non sia una linea
  retta a velocità costante) vengono eseguiti dal browser del visitatore,
  e una risposta da tastiera non ha alcuna traccia, quindi un bot può
  inviare qualsiasi dato superi il controllo. Aumentano il costo di uno
  script, nulla di più.

### Il limite di errori

Ciò che frena uno script sono il throttle della rotta di verifica
(`captcha.route.middleware`, 10 al minuto) e il **limite di errori**:
dopo `max_misses` risposte errate (3), un client — conteggiato come lo
conteggiano i filtri (un indirizzo IPv4 oppure una rete IPv6 di
`ipv6_prefix` bit) — attende fino a `miss_window` secondi (600) e il suo
modulo indica quanti minuti mancano. Ogni risposta consuma il proprio
tentativo appena arriva, prima di essere verificata, quindi anche le
risposte inviate tutte insieme vengono conteggiate. Uno script alla cieca
supera quindi la verifica circa una finestra su sei (misurato: 15,8% su
3.000 finestre da dieci minuti). Contano solo le risposte con un token
autentico, quindi nessuno può bloccare un altro indirizzo. Per gli
scraper, usa `turnstile` o `recaptcha`.

Il costo del limite di errori: **tutti coloro che condividono uno stesso
indirizzo sono un unico client.** I visitatori dietro il NAT di un
operatore (CGNAT), in un ufficio o su una /64 di una scuola lo
condividono; quando uno di loro sbaglia tre volte, ogni visitatore
sottoposto a verifica lì attende fino a dieci minuti. Le leve su cui
agire: aumentare `max_misses`, accorciare `miss_window`, impostare
`max_misses` a `0` per disattivare il limite (uno script alla cieca passa
quindi circa il 5,4% dei tentativi, frenato solo dal throttle della rotta)
oppure scegliere un altro driver per un sito con molti visitatori dietro
indirizzi condivisi.

### Verifica di una risposta

Solo x è segreto e non lascia mai il server: il token trasporta un HMAC
di questo valore, e il server verifica la x inviata e i pixel entro
`tolerance` (4, da 1 a 10) da essa, al massimo 9 HMAC. Una risposta per
token, giusta o sbagliata.

### Dimensioni, immagini e costi

L'immagine misura `width` per `height` (320 per 160; da 200 a 640 per
100 a 400 pixel) e il tassello `piece_size` (50; da 30 a 80). Ogni
`form()` disegna due immagini, incorporate come URI `data:`. Misurato sul
nostro container di test (PHP 8.4, senza estensione di coverage): circa
3,6 ms di CPU contro 1,0 ms per `image`, e una pagina di circa 30 KB
(un'immagine PNG a 256 colori di circa 9 KB, il tassello di circa 2,5 KB,
codificati in base64).

`backgrounds` accetta immagini proprie (percorsi assoluti a file JPEG,
PNG, GIF o WebP di al massimo 12 megapixel; circa il doppio della
dimensione del puzzle è più che sufficiente), ritagliate per adattarsi e
inviate come JPEG quando GD lo supporta. Il primo utilizzo di un'immagine
grande la decodifica (un PNG da 12 MP: da 95 a 145 ms e 83 MB); una
copia scalata al doppio del puzzle viene conservata nel processo e in
`cache_path` (`storage/framework/cache/shieldon`; `null` la mantiene solo
nel processo), dopodiché una pagina richiede circa 6 ms nello stesso
processo e 17 ms (5 MB) in uno nuovo.

### La directory di cache

- Solo le pagine servite scrivono copie: la directory viene creata dalla
  prima pagina, con i permessi predefiniti meno l'umask così come crea la
  propria la cache su file di Laravel, e ogni copia è leggibile solo dal
  proprio proprietario. I comandi Artisan non vi scrivono mai, quindi un
  comando eseguito come root o come utente di deploy non lascia nulla che
  l'utente del server web non possa usare; i worker di Octane mantengono
  la propria copia nel processo. L'utente del server web deve poter
  scrivere nella directory.
- Una copia viene usata solo se l'utente del processo che legge ne è il
  proprietario e ha la dimensione scalata; una nuova versione
  dell'immagine, o una nuova dimensione del puzzle, sostituisce la vecchia
  copia del file. Le copie di immagini che non usi più rimangono: svuota
  `cache_path` dopo aver modificato `backgrounds`.
- Il comando doctor indica con quale utente ha controllato la directory.
  La pagina System del pannello (`GET /system`) viene eseguita come
  utente del server web e avvisa quando quell'utente non può scrivere
  nella directory o non ne è proprietario. `php artisan shieldon:doctor`,
  eseguito come utente di deploy o root, annota soltanto il proprietario e
  i permessi della directory, poiché una directory creata dal server web
  non è di sua proprietà; controlla lì oppure eseguilo come utente del
  server web (`sudo -u www-data php artisan shieldon:doctor`). Entrambi
  avvisano quando la directory manca e non può essere creata, e quando un
  layout o una vista di verifica pubblicati omettono gli stili dello
  slider.

### Stili e accessibilità

- L'immagine si ridimensiona proporzionalmente con la pagina; lo script
  converte i pixel dello schermo in quelli dell'immagine. I suoi stili si
  trovano nel layout di verifica di Shieldon, che li ottiene da qualsiasi
  driver che implementi `HasStyles`; una tua pagina personale necessita di
  `$captcha->styles()` nel proprio `<style>`. Un layout pubblicato deve
  mantenere `@stack('styles')`; consulta [Configurazione](configuration.md).
  Come per `pow`, una CSP richiede il nonce e la riga di stato indica cosa
  fare quando lo script è bloccato.
- Accessibilità: il cursore ha `role="slider"` con il relativo valore, le
  istruzioni da tastiera vengono lette quando riceve il focus e ogni
  spostamento da tastiera abilita il pulsante del modulo. Un visitatore
  che non può vedere l'immagine non può risolverlo: mantieni il link di
  contatto nella pagina di verifica (`pages.contact_url`) oppure offri un
  altro driver.

## Vedi anche

- [Come funziona](how-it-works.md): il ban temporaneo che un CAPTCHA rimuove.
- [Senza Laravel](without-laravel.md): costruire un driver in PHP puro.
- [Estendere](extending.md): un proprio driver.
