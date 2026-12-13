<?php

declare(strict_types=1);

// The panel's API docs in this language: each English text of the
// OpenAPI document and the MCP catalog => its translation. A key must
// match the English exactly; see Shieldon\Laravel\Http\Panel\DocsTranslator.
return [
    'Shieldon REST API' => 'API REST di Shieldon',
    'The firewall\'s rules, logs, edge firewalls and audit log, for scripts and agents.' => 'Le regole, i log, i firewall edge e il registro di audit del firewall, per script e agenti.',
    'Every request carries an API key made on the panel\'s API keys screen: `Authorization: Bearer shd_...`. A key holds scopes ("resource:action") its account holds itself, and is checked again on every request: it stops working when revoked, expired, used from an address outside its allow list, or when its account is deleted, and loses a scope as soon as its account does.

Errors share one shape: `{"error": {"code", "message"}}`, with `fields` on 422, `permission` on 403 and `retry_after` on 429. Each key has a rate limit a minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); past it the answer is 429 with `Retry-After`.

A ban made with a key is refused (422, `refusal` says why) for a private or reserved address, the server\'s own addresses (edge `never_block`), an allowed address or a verified search engine crawler, and past the key\'s bans an hour (429, `refusal`: `limit`). A key whose writes need a person\'s approval only reads here; its writes go through the MCP server, which holds them for approval.

Every change made with a key is recorded in the audit log under the key\'s name. Times are ISO 8601 in UTC. The examples use addresses set aside for documentation (RFC 5737, RFC 3849); a real ban made with a key refuses them as reserved.' => 'Ogni richiesta porta una chiave API creata nella schermata Chiavi API del pannello: `Authorization: Bearer shd_...`. Una chiave dispone degli ambiti ("resource:action") posseduti dal proprio account e viene verificata di nuovo a ogni richiesta: smette di funzionare quando viene revocata, quando scade, quando viene usata da un indirizzo esterno alla sua lista consentiti o quando il suo account viene eliminato, e perde un ambito non appena lo perde il suo account.

Tutti gli errori hanno la stessa struttura: `{"error": {"code", "message"}}`, con `fields` su 422, `permission` su 403 e `retry_after` su 429. Ogni chiave ha un limite di richieste al minuto (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); superato questo limite, la risposta è 429 con `Retry-After`.

Un blocco richiesto con una chiave viene rifiutato (422, `refusal` ne indica il motivo) per un indirizzo privato o riservato, per gli indirizzi del server stesso (`never_block` dei firewall edge), per un indirizzo consentito o per un crawler verificato di un motore di ricerca, nonché oltre il limite di blocchi all\'ora della chiave (429, `refusal`: `limit`). Una chiave le cui scritture richiedono l\'approvazione di una persona qui può solo leggere; le sue scritture passano dal server MCP, che le trattiene in attesa di approvazione.

Ogni modifica eseguita con una chiave viene registrata nel registro di audit con il nome della chiave. Gli orari sono in formato ISO 8601 in UTC. Gli esempi usano indirizzi riservati alla documentazione (RFC 5737, RFC 3849); un blocco reale richiesto con una chiave li rifiuta in quanto riservati.',
    'The key in use.' => 'La chiave in uso.',
    'What the firewall stopped lately.' => 'Cosa ha fermato di recente il firewall.',
    'Stored allows and bans.' => 'Consensi e blocchi salvati.',
    'Blocked and challenged requests.' => 'Richieste bloccate e sottoposte a verifica.',
    'The edge firewalls: status, sync and blocklists.' => 'I firewall edge: stato, sincronizzazione ed elenchi dei bloccati.',
    'The settings in force (read only; credentials never shown).' => 'Le impostazioni in vigore (sola lettura; le credenziali non vengono mai mostrate).',
    'Who changed what.' => 'Chi ha modificato cosa.',
    'How the install is set up and whether it is healthy (read only; secrets only "set" or "not set").' => 'Come è configurata l\'installazione e se funziona correttamente (sola lettura; per i segreti solo "set" o "not set").',
    'The key in use: its name, scopes and limits.' => 'La chiave in uso: nome, ambiti e limiti.',
    'OK.' => 'OK.',
    'This document.' => 'Questo documento.',
    'The dashboard\'s figures and how the firewall is set up.' => 'I dati della dashboard e la configurazione del firewall.',
    'The stored rules, newest first; ?ip= for one address.' => 'Le regole salvate, dalla più recente; ?ip= per un singolo indirizzo.',
    'Allow or ban an address, for good or for a number of seconds. 409 when it has a rule already.' => 'Consente o blocca un indirizzo, in modo permanente o per un certo numero di secondi. 409 se esiste già una regola per l\'indirizzo.',
    'An IPv4 or IPv6 address.' => 'Un indirizzo IPv4 o IPv6.',
    'For how long; null or left out for good.' => 'Durata; null o omesso per renderlo permanente.',
    'The rule of one address.' => 'La regola di un indirizzo.',
    'Store a rule for the address, replacing any it has.' => 'Salva una regola per l\'indirizzo, sostituendo l\'eventuale regola esistente.',
    'Lift a ban or take an allow back. Lifting a ban starts the address\'s filter counts over unless reset_counters is 0.' => 'Revoca un blocco o rimuove un consenso. Revocare un blocco azzera i contatori dei filtri dell\'indirizzo, a meno che reset_counters non sia 0.',
    'Removed.' => 'Rimossa.',
    'The log of blocked and challenged requests, newest first.' => 'Il log delle richieste bloccate e sottoposte a verifica, dalla più recente.',
    'How the edge firewalls are set up and what the last sync of each did. Never a credential.' => 'Come sono configurati i firewall edge e cosa ha fatto l\'ultima sincronizzazione di ciascuno. Nessuna credenziale.',
    'Queue a sync of the edge firewalls now. 422 when none is switched on.' => 'Mette subito in coda una sincronizzazione dei firewall edge. 422 se nessuno è attivo.',
    'Read the provider\'s list with the saved settings; nothing is changed. A failure is "ok": false with a safe message.' => 'Legge l\'elenco del provider con le impostazioni salvate, senza modificare nulla. In caso di errore restituisce "ok": false con un messaggio sicuro.',
    'What the provider holds after its last sync, or the bans pending or kept off it.' => 'Ciò che il provider contiene dopo l\'ultima sincronizzazione, oppure i blocchi in attesa o esclusi.',
    'Ban an address for good; the next sync pushes it to every provider. 409 when it has a rule already.' => 'Blocca un indirizzo in modo permanente; la prossima sincronizzazione lo invia a tutti i provider. 409 se esiste già una regola.',
    'Take addresses off the edge firewalls: lift their bans, or keep the bans and list the addresses in never_block.' => 'Rimuove indirizzi dai firewall edge: ne revoca il blocco oppure mantiene il blocco aggiungendo gli indirizzi a never_block.',
    'The settings in force, each with its value, default and whether it is stored.' => 'Le impostazioni in vigore, ciascuna con valore attuale, valore predefinito e indicazione se è salvata nel pannello.',
    'The audit log, newest first.' => 'Il registro di audit, dalla voce più recente.',
    'Part of the name an entry was recorded under, in any case.' => 'Parte del nome con cui è stata registrata una voce, senza distinzione tra maiuscole e minuscole.',
    'How the install is set up (versions, environment, the switches of config/shieldon.php with the environment variable that sets each, cached configuration and routes) and the checks of shieldon:doctor without network calls. Credentials, APP_KEY, tokens and webhook URLs are only true (set) or false (not set).' => 'Come è configurata l\'installazione (versioni, ambiente, opzioni di config/shieldon.php con la relativa variabile d\'ambiente, configurazione e route in cache) e i controlli di shieldon:doctor senza chiamate di rete. Per credenziali, APP_KEY, token e URL dei webhook viene restituito solo true (impostato) o false (non impostato).',
    'An API key: "shd_" followed by its id and secret.' => 'Una chiave API: "shd_" seguito dal suo ID e dal segreto.',
    'ISO 8601, inclusive.' => 'ISO 8601, incluso.',
    'ISO 8601, exclusive.' => 'ISO 8601, escluso.',
    'No key, or a key that is unknown, revoked, expired, used from an address it does not allow, or whose account is gone.' => 'Nessuna chiave, oppure chiave sconosciuta, revocata, scaduta, usata da un indirizzo non consentito o appartenente a un account eliminato.',
    'The key lacks the permission (error.permission), or its account does. A key whose writes need a person\'s approval only reads here: a write it holds answers with error.approval_required true; make it through the MCP server, or with a key without approval.' => 'Alla chiave manca il permesso (error.permission), oppure manca al suo account. Una chiave le cui scritture richiedono l\'approvazione di una persona qui può solo leggere: una scrittura che possiede risponde con error.approval_required true; eseguila tramite il server MCP oppure con una chiave che non richiede approvazione.',
    'Not found.' => 'Non trovato.',
    'The address has a rule already. On /edge/blocklist the message ends "; change it on the Rules page." instead.' => 'Esiste già una regola per l\'indirizzo. Su /edge/blocklist il messaggio termina invece con "; change it on the Rules page.".',
    'The input is refused; error.fields has the messages by input, error.refusal why a ban may not be made with a key.' => 'Dati rifiutati; error.fields contiene i messaggi per ciascun campo, error.refusal indica perché un blocco non può essere creato con una chiave.',
    'Past the key\'s rate limit or its bans an hour (error.refusal "limit"), or too many refused keys from this address; see Retry-After.' => 'Superato il limite di richieste al minuto o di blocchi all\'ora della chiave (error.refusal "limit"), oppure troppe chiavi rifiutate da questo indirizzo; vedi Retry-After.',
    'The key holds the permission, but its writes need a person\'s approval: on the REST API it only reads.' => 'La chiave possiede il permesso, ma le sue scritture richiedono l\'approvazione di una persona: sull\'API REST può solo leggere.',
    'Why a hard limit refused a ban.' => 'Motivo per cui un limite rigido ha rifiutato un blocco.',
    'What the row is (mcp, rest_api, debug...), or the environment variable\'s name in "variables".' => 'Cosa rappresenta la riga (mcp, rest_api, debug…), oppure il nome della variabile d\'ambiente in "variables".',
    'For kind "secret", only whether it is set.' => 'Per il tipo "secret", indica soltanto se è impostato.',
    'The config key, such as shieldon.mcp.enabled.' => 'La chiave di configurazione, ad esempio shieldon.mcp.enabled.',
    'The environment variable config/shieldon.php reads it from.' => 'La variabile d\'ambiente da cui la legge config/shieldon.php.',
    'The panel page it can be changed on: a stage\'s options are changed on its card of the Rule components page.' => 'La pagina del pannello in cui si può modificare: le opzioni di una fase si modificano nella sua scheda nella pagina Componenti delle regole.',
    'The inspection stage whose option it is (ip, frequency...), shown on that stage\'s card of the Rule components page; null for the others.' => 'La fase di ispezione a cui appartiene l\'opzione (ip, frequency…), mostrata nella relativa scheda della pagina Componenti delle regole; null per le altre.',
    'A value stored from the panel is in force over the configuration.' => 'È in vigore un valore salvato dal pannello al posto della configurazione.',
    'The command that changes it.' => 'Il comando che la modifica.',
    'Empty: it continues the check before it.' => 'Vuoto: prosegue il controllo precedente.',
    'The configuration file the variables were read from.' => 'Il file di configurazione da cui sono state lette le variabili.',
    'The public id, after "shd_".' => 'L\'ID pubblico, dopo "shd_".',
    'What the key was given.' => 'Gli ambiti assegnati alla chiave.',
    'What it may do now: its scopes its account still holds.' => 'Cosa può fare ora: gli ambiti della chiave ancora posseduti dal suo account.',
    'Requests a minute.' => 'Richieste al minuto.',
    'Its writes need a person\'s approval: it only reads on this API.' => 'Le sue scritture richiedono l\'approvazione di una persona: su questa API può solo leggere.',
    'The most bans it may make in an hour.' => 'Il numero massimo di blocchi che può creare in un\'ora.',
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
  also has a limit of bans an hour. A refusal says which; do not try to work around it.' => 'Shieldon è il web application firewall di questo sito. Usa questi strumenti per vedere
cosa blocca e perché e, se la chiave lo consente, per bloccare o sbloccare un indirizzo
o inviare i blocchi ai firewall edge.

- Leggi prima: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Ogni strumento di scrittura (ban_ip, unban_ip, sync_edge) accetta "dry_run": true per
  mostrare cosa farebbe senza eseguirlo. Usalo prima di una chiamata reale e indica in
  "note" il motivo.
- Alcune chiavi richiedono l\'approvazione di una persona per ogni scrittura: in quel caso
  la risposta è "pending" e non succede nulla finché qualcuno non approva la richiesta
  nel pannello. Non riproporla.
- Alcuni indirizzi non possono mai essere bloccati con una chiave: intervalli privati e
  riservati, gli indirizzi del server stesso, gli indirizzi consentiti e i crawler
  verificati dei motori di ricerca. Ogni chiave ha inoltre un limite di blocchi all\'ora.
  Un eventuale rifiuto indica quale; non cercare di aggirarlo.',
    'Get the dashboard' => 'Ottieni la dashboard',
    'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.' => 'Quanto ha bloccato il firewall nelle ultime 24 ore e negli ultimi giorni, le regole che contiene e come è configurato (stato, fasi, CAPTCHA, durata dei blocchi). Richiede dashboard:view.',
    'Search the firewall log' => 'Cerca nel log del firewall',
    'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.' => 'Cosa ha fatto il firewall ai visitatori, dal più recente: indirizzo, azione (deny, challenge, queue), motivo, richiesta e orario, con filtri e paginazione. Richiede logs:view.',
    'Only this IP address.' => 'Solo questo indirizzo IP.',
    'Only this action.' => 'Solo questa azione.',
    'Only this reason.' => 'Solo questo motivo.',
    'From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.' => 'Da questo istante ISO 8601 in poi, ad esempio 2026-12-01T00:00:00Z.',
    'Before this ISO 8601 time.' => 'Prima di questo istante ISO 8601.',
    'The page, from 1.' => 'La pagina, a partire da 1.',
    'Entries a page, 25 by default.' => 'Voci per pagina, 25 per impostazione predefinita.',
    'List the rules' => 'Elenca le regole',
    'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.' => 'Le regole salvate, dalla più recente: consensi, blocchi e blocchi temporanei del firewall, ciascuno con motivo, scadenza e stato sui firewall edge. Richiede rules:view.',
    'Only the rule of this IP address.' => 'Solo la regola di questo indirizzo IP.',
    'Only rules of this type.' => 'Solo regole di questo tipo.',
    'Rules a page, 25 by default.' => 'Regole per pagina, 25 per impostazione predefinita.',
    'Check an IP address' => 'Verifica un indirizzo IP',
    'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.' => 'La situazione di un indirizzo IP: consentito, bloccato, bloccato temporaneamente dal firewall o senza regola; indica anche se una chiave può bloccarlo (gli intervalli privati e riservati, gli indirizzi del server stesso, gli indirizzi consentiti e i crawler verificati non lo sono mai). Richiede rules:view.',
    'The IPv4 or IPv6 address.' => 'L\'indirizzo IPv4 o IPv6.',
    'Explain why an IP address is blocked' => 'Spiega perché un indirizzo IP è bloccato',
    'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.' => 'Perché un indirizzo IP è stato bloccato: la sua regola (un blocco manuale o il blocco temporaneo del firewall con il filtro che lo ha applicato), da quando e fino a quando, e le voci di log più recenti, riassunti in una frase. Richiede rules:view e logs:view.',
    'Get the edge firewalls\' status' => 'Ottieni lo stato dei firewall edge',
    'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.' => 'I firewall edge (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) a cui vengono inviati i blocchi permanenti: quali sono attivi, se operano solo in simulazione (dry run), eventuali problemi di configurazione e cosa ha aggiunto, rimosso ed escluso l\'ultima sincronizzazione di ciascuno. Nessuna credenziale. Richiede edge:view.',
    'Ban an IP address' => 'Blocca un indirizzo IP',
    'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.' => 'Blocca un indirizzo IP: ogni sua richiesta viene respinta, per "seconds" o in modo permanente, e il blocco viene inviato ai firewall edge. Solo per un indirizzo che non ha ancora una regola. Mai per intervalli privati o riservati, indirizzi del server stesso, indirizzi consentiti o crawler verificati, ed entro il limite di blocchi all\'ora della chiave. Provalo prima con dry_run. Con una chiave le cui scritture richiedono approvazione, attende l\'approvazione di una persona. Richiede rules:create.',
    'How long the ban lasts; leave it out for good.' => 'Durata del blocco; omettilo per renderlo permanente.',
    'Why: shown to the person who approves it.' => 'Motivo: mostrato alla persona che approva la richiesta.',
    'Only say what would happen.' => 'Indica soltanto cosa accadrebbe.',
    'Lift the ban of an IP address' => 'Revoca il blocco di un indirizzo IP',
    'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.' => 'Revoca il blocco di un indirizzo IP, manuale o applicato dal firewall, e azzera i suoi contatori dei filtri a meno che reset_counters non sia false. Provalo prima con dry_run. Con una chiave le cui scritture richiedono approvazione, attende l\'approvazione di una persona. Richiede rules:delete.',
    'Start the filters\' counts for it over (the default), so it is not challenged again at once.' => 'Azzera i contatori dei filtri per questo indirizzo (predefinito), così non viene subito sottoposto di nuovo a verifica.',
    'Sync the edge firewalls' => 'Sincronizza i firewall edge',
    'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.' => 'Mette subito in coda una sincronizzazione dei blocchi permanenti verso i firewall edge, come il pulsante Sincronizza del pannello, a meno che non ce ne sia già una in coda. Provalo prima con dry_run. Con una chiave le cui scritture richiedono approvazione, attende l\'approvazione di una persona. Richiede edge:sync.',
    'Where each kind of data is kept (counters, rules, logs, settings): its store or connection, driver and table, or the class the app bound in its place, and whether every server sees the same data.' => 'Dove viene conservato ciascun tipo di dato (contatori, regole, log, impostazioni): store o connessione, driver e tabella, oppure la classe registrata dall\'app al suo posto, e se tutti i server vedono gli stessi dati.',
    'The firewall is switched on (shieldon.enabled).' => 'Il firewall è attivo (shieldon.enabled).',
    'The inspection stages switched on, in the order they run: a stage by its class name, a component built in the panel as component:<id>.' => 'Le fasi di ispezione attive, nell\'ordine in cui vengono eseguite: una fase con il nome della sua classe, un componente creato nel pannello come component:<id>.',
    'How long a challenged visitor stays banned; null when the challenge lasts only as long as the window that tripped.' => 'Per quanto tempo resta bloccato un visitatore sottoposto a verifica; null se la verifica dura solo quanto la finestra che l\'ha fatta scattare.',
    'Repeated attempts while banned turn a temporary ban into a permanent one.' => 'Tentativi ripetuti durante un blocco trasformano un blocco temporaneo in permanente.',
    'Blocked and challenged requests are logged (shieldon.logs.enabled).' => 'Le richieste bloccate e sottoposte a verifica vengono registrate (shieldon.logs.enabled).',
    'The providers switched on (edge.drivers).' => 'I provider attivi (edge.drivers).',
    'A sync only logs what it would change.' => 'Una sincronizzazione registra soltanto cosa cambierebbe.',
    'The most bans pushed, the most recent first.' => 'Numero massimo di blocchi inviati, a partire dai più recenti.',
    'Why a provider cannot be used, by its name.' => 'Perché un provider non può essere utilizzato, per nome.',
    'The last sync of each provider; null when they cannot be read.' => 'L\'ultima sincronizzazione di ciascun provider; null se non è possibile leggerle.',
    'The trusted proxy preset (shieldon.trusted_proxies.preset).' => 'Il preset di proxy attendibile (shieldon.trusted_proxies.preset).',
    'Entries held, bans pending and kept off, and held entries the next sync takes off.' => 'Voci presenti, blocchi in attesa ed esclusi, e voci presenti che verranno rimosse alla prossima sincronizzazione.',
    'Bans past max_entries, which are not pushed.' => 'Blocchi oltre max_entries, che non vengono inviati.',
    'A sync is queued and has not started.' => 'Una sincronizzazione è in coda e non è ancora iniziata.',
    'Bans left out, by why.' => 'Blocchi esclusi, raggruppati per motivo.',
    'Entries the provider holds after the sync; null when its list could not be read.' => 'Voci presenti sul provider dopo la sincronizzazione; null se non è stato possibile leggerne l\'elenco.',
    'Why the sync failed; null when it succeeded.' => 'Motivo del fallimento della sincronizzazione; null se è riuscita.',
    'The provider\'s last sync; null before the first.' => 'L\'ultima sincronizzazione del provider; null prima della prima.',
    'With keep_ban false: the addresses whose bans were lifted.' => 'Con keep_ban false: gli indirizzi il cui blocco è stato revocato.',
    'With keep_ban false: the addresses that had no ban.' => 'Con keep_ban false: gli indirizzi che non avevano alcun blocco.',
    'With keep_ban true: the addresses added to never_block.' => 'Con keep_ban true: gli indirizzi aggiunti a never_block.',
    'With keep_ban true: never_block as it is now.' => 'Con keep_ban true: il valore attuale di never_block.',
    'Active rules by type.' => 'Regole attive per tipo.',
    'Logged requests of the last 24 hours by action.' => 'Richieste registrate nelle ultime 24 ore per azione.',
    'Logged requests of the last "days" days by action.' => 'Richieste registrate negli ultimi "days" giorni per azione.',
    'Until it expires; null when it never does.' => 'Fino alla scadenza; null se non scade mai.',
    'Requests the address kept sending while banned.' => 'Richieste che l\'indirizzo ha continuato a inviare mentre era bloccato.',
    'Where the rule stands at the edge firewalls; null for a rule never pushed. Only in the list.' => 'Stato della regola sui firewall edge; null per una regola mai inviata. Presente solo nell\'elenco.',
    'Held by every provider, by some, kept off all of them, or not pushed yet.' => 'Presente su tutti i provider, su alcuni, esclusa da tutti o non ancora inviata.',
    'Why it is kept off a provider.' => 'Perché è esclusa da un provider.',
    'Where it stands with each provider, by its name.' => 'Stato su ciascun provider, per nome.',
    'The entry as the provider holds it.' => 'La voce così come la conserva il provider.',
    'Held and kept by the next sync, held and taken off by it, added by it, or kept off.' => 'Presente e mantenuta alla prossima sincronizzazione, presente e rimossa, aggiunta oppure esclusa.',
    'Why it is kept off or taken off.' => 'Perché viene esclusa o rimossa.',
    'The ban it stands for; null when there is none.' => 'Il blocco a cui corrisponde; null se non ce n\'è nessuno.',
    'The values it takes, when it takes only some.' => 'I valori ammessi, quando accetta solo determinati valori.',
    'Values it is likely to take; others are accepted.' => 'Valori più comuni; ne sono accettati anche altri.',
    'The value in force.' => 'Il valore in vigore.',
    'The value config/shieldon.php gives it, which forgetting the stored value brings back.' => 'Il valore fornito da config/shieldon.php, che viene ripristinato eliminando il valore salvato.',
    'The provider\'s list was read.' => 'L\'elenco del provider è stato letto.',
    'It could not be read.' => 'Non è stato possibile leggerlo.',
    'With keep_ban false: the bans lifted.' => 'Con keep_ban false: i blocchi revocati.',
    'With keep_ban true: the addresses kept off the edge.' => 'Con keep_ban true: gli indirizzi esclusi dai firewall edge.',
    'For a credential, whose value and default are always null: whether one is in force.' => 'Per una credenziale, il cui valore e predefinito sono sempre null: indica se ce n\'è una in vigore.',
    'For a credential: whether config/shieldon.php gives one.' => 'Per una credenziale: indica se config/shieldon.php ne fornisce una.',
];
