# Componenti delle regole

[Tutta la documentazione](README.md)

La pagina **Rule components** del pannello ordina le fasi di ispezione, le attiva e le disattiva, ne raccoglie le opzioni e consente di creare nuovi componenti senza scrivere codice. Questa pagina spiega da dove proviene l'ordine, il [controllo di ordinamento](#controllo-di-ordinamento) che valuta ogni modifica, come vengono tenute separate le modifiche apportate da più persone, i componenti creati nel pannello e la simulazione (*dry run*) che prova una richiesta contro la pipeline. Per le fasi stesse, consulta [Come funziona](how-it-works.md).

## La pagina

![La pagina Rule components: ciascuna fase di ispezione come scheda nell'ordine di esecuzione, con ciò che decide, il costo su una richiesta, le sue opzioni, un interruttore e i pulsanti su e giù.](../../images/panel-components.png)

La pagina (`components:view`) elenca ogni fase della pipeline come una scheda, nell'ordine in cui viene eseguita: cosa decide e quanto costa su una richiesta (verifica in memoria, una query su database, scritture dei contatori o ricerche DNS), le sue opzioni (le impostazioni che erano sulla pagina Settings, salvate dalla scheda con `settings:update`), un interruttore e i pulsanti per spostarla su e giù. Uno screen reader annuncia ogni spostamento («Request frequency moved to position 3 of 12»). Ogni modifica si applica dalla richiesta successiva e viene registrata nel [registro di audit](admin-panel.md).

Quattro permessi coprono la pagina:

| Permesso | Cosa consente |
|---|---|
| `components:view` | Vedere la pagina, verificare un ordine e provare una richiesta. |
| `components:create` | Creare un componente. |
| `components:update` | Modificare un componente, salvare l'ordine e gli interruttori, e ripristinare la pipeline alla configurazione. |
| `components:delete` | Eliminare un componente. |

![La scheda About della pagina Rule components: come funziona la pipeline di ispezione e il controllo di ordinamento lato server che non segnala nulla da correggere.](../../images/panel-components-about.png)

La scheda **About** della pagina spiega come funziona l'ordine ed elenca ciò che il [controllo di ordinamento](#controllo-di-ordinamento) rileva nell'ordine in corso di modifica; la scheda mostra un pallino quando presenta errori o avvisi.

## Da dove proviene l'ordine

`shieldon.stages` rimane il valore predefinito e la pagina salva solo ciò che modifichi rispetto a esso, in tre impostazioni che solo questa pagina modifica (l'endpoint Settings le rifiuta):

- `pipeline.order`: l'ordine, salvato solo quando differisce da quello predefinito.
- `pipeline.enabled` e `pipeline.disabled`: le fasi attivate o disattivate rispetto al loro stato predefinito. Una fase che non hai mai commutato continua a seguire la configurazione.

Vengono unite alla configurazione a ogni richiesta:

- Senza nulla di salvato, le fasi configurate vengono eseguite nel loro ordine. Anche le fasi proprie di Shieldon omesse da `shieldon.stages` vengono elencate, disattivate, dopo la fase integrata che le precede nell'ordine predefinito; i componenti creati nel pannello compaiono prima del primo filtro, disattivati.
- Un ordine salvato viene mantenuto. Una fase aggiunta successivamente (una classe aggiunta a `shieldon.stages`, un nuovo componente) viene inserita dopo la fase che la precede nell'ordine predefinito; una fase rimossa viene omessa e segnalata da `shieldon:doctor` e dalla pagina finché l'ordine non viene salvato di nuovo.
- Una fase in `pipeline.disabled` è disattivata, una in `pipeline.enabled` è attivata e qualsiasi altra è attiva quando `shieldon.stages` la include. Quindi aggiungere una classe a `shieldon.stages`, o rimuoverne una, continua a funzionare anche dopo che la pagina ha salvato un ordine, a meno che quella fase non sia stata commutata lì.

Una fase disattivata non viene mai istanziata, quindi il suo costruttore non costa nulla e sue opzioni non valide non possono compromettere una richiesta.

### Ripristinare la configurazione

La pagina contrassegna ogni interruttore impostato lì («Set here»). **Back to the configuration** (`components:update`, registrato nell'audit; l'API è `DELETE /shieldon/api/components/pipeline`) dimentica tutte e tre le impostazioni. La conferma indica quanti componenti creati lì vengono disattivati (un componente è disattivato a meno che non venga attivato lì) e l'azione viene valutata come un ordine: un ripristino che lascia disattivate le regole salvate mentre i ban sono attivi richiede nuovamente la password.

`php artisan shieldon:pipeline --reset` fa lo stesso dal server: elenca le fasi che disattiva e ciò che rileva poi il controllo di ordinamento, e chiede conferma; senza un terminale (uno script di deploy) richiede `--force`. Viene registrato anch'esso nel registro di audit. `shieldon:pipeline` da solo stampa l'ordine in vigore e quali fasi sono state commutate dalla pagina; lo stesso fanno `shieldon:doctor` e la [pagina System](admin-panel.md).

## Controllo di ordinamento

Ogni ordine viene valutato sul server prima di essere salvato (e così ogni modifica a un componente attivato), e la pagina mostra ciò che rileva mentre modifichi. Un ordine con un errore viene rifiutato (422, con i rilievi). Solo le fasi che dichiarano cosa sono ([`DescribedStage`](extending.md)) vengono valutate.

Alcune regole si applicano a qualsiasi fase, in base a ciò che dichiara di fare:

| Rilievo | Tipo | Motivo |
|---|---|---|
| Una fase che può consentire viene eseguita sotto un filtro | errore per le fasi proprie di Shieldon, avviso per un componente o una fase dell'applicazione | Il visitatore che lascia passare viene prima contato, e potrebbe essere sfidato. Un componente potrebbe volerlo di proposito (contare tutti, poi lasciare che un'API salti il controllo del cookie). |
| Una fase che nega o sfida (non un filtro, e che non può consentire) viene eseguita sotto un filtro | avviso | La richiesta viene prima contata e il filtro potrebbe invece sfidarla o bannarla. |
| Una ricerca DNS che non può consentire viene eseguita prima di una fase più economica che nega | avviso | La richiesta che la fase economica negherebbe costa una ricerca DNS. |
| Tutte le fasi sono disattivate | avviso | Ogni richiesta viene lasciata passare. |

Altre proteggono ciò che un amministratore si aspetta dalle fasi proprie di Shieldon, tramite il loro id:

| Rilievo | Tipo | Motivo |
|---|---|---|
| Le regole salvate (`rule_list`) vengono eseguite sotto una fase che blocca (non un filtro), diversa dalla regola IP e da una fase che può consentire (la riga successiva) | errore | Un indirizzo consentito nella pagina Rules può comunque essere bloccato. |
| Una fase che può consentire, diversa dalla regola IP, viene eseguita sopra le regole salvate | errore per i crawler attendibili, avviso per un componente o una fase dell'applicazione | Chi viene lasciato passare salta i ban manuali e temporanei. |
| La regola IP (`ip`) viene eseguita sotto una fase che blocca, diversa dalle regole salvate | errore | La sua lista di autorizzazione non vince più. |
| Le regole salvate vengono eseguite sopra la regola IP | avviso | Un ban vince sulla lista di autorizzazione IP. |
| Un componente o una fase dell'applicazione che può consentire viene eseguita sopra la regola IP | avviso | Chi viene lasciato passare salta la lista di rifiuto IP. |
| Una fase che blocca (non un filtro) e non può consentire, diversa dalla regola IP, dalle regole salvate e da una fase che richiede ban, viene eseguita sopra i crawler attendibili | avviso | Un vero motore di ricerca corrispondente viene bloccato prima di essere verificato. |
| Una fase che richiede ban (l'honeypot, le sonde degli scanner) viene eseguita sopra una fase che può consentire, diversa dalla regola IP e dalle regole salvate | avviso | Chiunque quella fase lascerebbe passare, come un crawler attendibile, viene invece bannato. |
| Il limite online viene eseguito senza il filtro di frequenza sopra di esso | avviso | Un bot che scarta il cookie occupa un posto a ogni richiesta. |
| Le regole salvate sono disattivate mentre i ban temporanei sono attivi | avviso | I ban vengono salvati ma nulla agisce su di essi. |

Mantieni quindi l'[honeypot](honeypot.md) e le [sonde degli scanner](scanner-probes.md) sotto la regola IP, le regole salvate e i crawler attendibili, come sono per impostazione predefinita.

### Modifiche che allentano il firewall

Una modifica che introduce un rilievo che allenta il firewall richiede nuovamente la password come le altre modifiche sensibili (423 finché non viene fornita): tutte le fasi disattivate, le regole salvate disattivate mentre i ban temporanei sono attivi, oppure un componente o una fase dell'applicazione che può consentire collocati sopra le regole salvate o la regola IP (chiunque lasci passare, tramite un header o uno user agent che chiunque può inviare, salta i ban o la lista di rifiuto IP). Questo vale per il salvataggio di un ordine, per la modifica di un componente attivato (un rifiuto trasformato in un'autorizzazione) e per il ripristino. Si tratta della consueta [finestra di conferma](panel-accounts.md): entro 15 minuti dall'inserimento della password non c'è alcuna richiesta e la scheda dei rilievi continua a indicare cosa allenta la modifica.

## Salvare contemporaneamente

Le modifiche all'ordine e ai componenti vengono eseguite una alla volta sotto un lock di cache (`settings.cache_store`), e ciascuna viene valutata rispetto allo stato interno al lock, così due persone che salvano nello stesso momento non possono salvare insieme qualcosa che nessun controllo consentirebbe; chi attende troppo ottiene un 409 e riprova. Il lock è valido tanto quanto lo store: uno privo di lock, oppure il driver `null` o `array`, non blocca nulla tra due richieste, mentre `file` o `apc` bloccano su un solo server (`shieldon:doctor` lo segnala quando ci sono componenti in uso).

La pagina restituisce anche la versione della pipeline caricata (`version` in `GET /shieldon/api/components`, un hash delle tre impostazioni e dei componenti salvati) insieme a un salvataggio, un ripristino o una modifica a un componente: se qualcun altro ha modificato la pipeline nel frattempo, il server risponde 409, la pagina la ricarica, mantiene la tua modifica adattata a essa e tu salvi di nuovo. Uno script che chiama l'API del pannello può omettere `version` e avere l'ultima parola.

`Shieldon::updateSettings()` e `shieldon:migrate-config` scrivono direttamente le impostazioni, senza controllo di ordinamento e senza lock. `updateSettings()` accetta anche le chiavi `pipeline.*`, quindi un ordine scritto in quel modo non viene valutato; `migrate-config` non le scrive mai (indica quali classi aggiungere a `shieldon.stages`). Affida la gestione dell'ordine alla pagina e a `shieldon:pipeline`.

## Componenti creati nel pannello

Con `components:create`, crea un componente senza codice: un nome, a cosa serve, da una a 20 condizioni e se una richiesta debba soddisfarle tutte o almeno una, per poi consentirla, negarla o sfidarla. Una condizione legge il percorso, il metodo, un header (è presente, è uguale a, contiene), lo user agent (contiene, è uguale a) o l'indirizzo (in un intervallo IPv4 o IPv6), e può essere negata.

### Come viene confrontato un percorso

- Il percorso di una richiesta viene letto in due modi, entrambi decodificati una volta: come lo confronta il router di Laravel (rimosso l'eventuale `/` finale e poi decodificato, così `//` iniziali, `.`, `..` e una `/` codificata restano), e risolto, con questi elementi collassati. Così `/%61dmin` e `/admin/` risultano `/admin` in entrambi i casi, mentre `/x/../admin`, `//admin` e `/admin%2F` sono altre rotte per il router (vi risponde una rotta catch-all) e `/admin` una volta risolti. Altri router possono leggere un percorso diversamente; poiché un'autorizzazione richiede entrambe le letture, si resta dalla parte sicura. «Starts with» non conta mai un segmento vuoto come sottostante al percorso, quindi `/webhooks//x` non rientra in `/webhooks`.
- Un componente che nega o sfida corrisponde quando le sue condizioni valgono su almeno una delle due letture, così `/x/../admin` viene comunque bloccato da un rifiuto su `/admin`; uno che consente corrisponde solo quando valgono su entrambe, così `/x/../webhooks` o `/webhooks/../admin` non possono sfruttare un'autorizzazione scritta per `/webhooks`. Una condizione negata sul percorso segue la stessa regola: un rifiuto su «POST e non `/api`» blocca `POST /login/../api`.
- Il percorso di una condizione viene scritto in forma risolta (il modulo rifiuta sequenze di escape `%`, `//`, `.`, `..` e `/` finale).
- «Is» confronta l'intero percorso; «starts with» si ferma a un segmento, quindi `/webhooks` corrisponde a `/webhooks` e `/webhooks/github` ma non a `/webhooksevil`; in un pattern `*` indica qualsiasi sequenza di caratteri, incluso `/`.
- Un metodo `GET` corrisponde anche a `HEAD`, che Laravel instrada allo stesso modo.

Non ci sono espressioni regolari, quindi una condizione non può essere resa lenta; un pattern contiene al massimo 8 `*` e viene confrontato nel caso peggiore in tempo O(n·m) (lunghezza del percorso per lunghezza del pattern, entrambe limitate).

### Usare un componente

Una richiesta bloccata da un componente viene registrata nei log con la motivazione `custom_rule` e il nome del componente. Un nuovo componente parte disattivato: prova prima una richiesta, poi attivalo e salva l'ordine.

I componenti sono conservati nella tabella `shieldon_components` (al massimo 100) e messi in cache con le impostazioni (`settings.cache_store`, `settings.cache_ttl`); ogni server compila un componente una volta per versione della tabella e vengono letti solo i componenti attivati, quindi un sito che non ne esegue nessuno non paga alcun costo per essi.

Una riga non più valida (modificata a mano nel database) viene elencata nella pagina con l'indicazione del problema e può essere eliminata lì. Finché è disattivata nulla la legge; mentre è attivata ogni richiesta attraverso il middleware fallisce con un 500, poiché il firewall applica il principio fail-closed anziché saltare una regola, finché non viene eliminata nella pagina; fino ad allora `shieldon:doctor` fallisce su di essa.

I componenti non possono leggere la query string né il corpo della richiesta (un `Visitor` non contiene nessuno dei due). Per qualsiasi cosa che una condizione non possa esprimere, scrivi una [tua fase personalizzata](extending.md).

## Provare una richiesta

La pagina esegue una richiesta di esempio (indirizzo, metodo, percorso, user agent, header) attraverso l'ordine salvato o quello in corso di modifica, e indica quale fase deciderebbe e perché. Vengono eseguite solo le fasi verificate in memoria: le regole salvate, i crawler attendibili, la regola DNS inversa e i filtri vengono saltati, quindi una prova non conta, non salva e non esegue alcuna ricerca.

## Vedi anche

- [Come funziona](how-it-works.md): le fasi e i loro verdetti.
- [Estensione](extending.md): fasi personalizzate, che compaiono su questa pagina.
- [Limitazioni note](known-limitations.md): l'API REST e il server MCP non leggono né modificano ancora la pipeline.
