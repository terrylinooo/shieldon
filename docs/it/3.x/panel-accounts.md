# Account del pannello

[Tutta la documentazione](README.md)

Il pannello di amministrazione dispone di account propri, separati dagli utenti della tua applicazione. Questa pagina illustra come crearli, l'accesso, i ruoli e i permessi, l'autenticazione a due fattori e la conferma richiesta prima di modifiche sensibili, oltre a come far accedere invece gli utenti della tua applicazione tramite un gate.

## Creazione degli account

Ogni account ha un nome utente, una password di almeno 12 caratteri (sottoposta ad hashing con `Hash` di Laravel), un nome visualizzato, un ruolo e un insieme di permessi. Il primo account è un Proprietario e può essere creato esclusivamente dal server:

```bash
php artisan shieldon:admin create admin            # asks for the password twice, hidden
printf '%s\n' "$PASSWORD" | php artisan shieldon:admin create admin --password-stdin
```

| `shieldon:admin` | |
|---|---|
| `create {username} [--name=] [--role=owner] [--password-stdin]` | Crea un account (Proprietario, a meno che `--role` non specifichi `admin`, `operator` o `viewer`). |
| `password {username} [--password-stdin]` | Imposta una nuova password; l'account viene disconnesso ovunque. |
| `delete {username} [--force]` | Elimina un account; l'ultimo Proprietario viene preservato. |
| `list` | Elenca gli account, i rispettivi ruoli, lo stato del secondo fattore e l'ultimo accesso. |
| `reset-2fa {username}` | Disattiva il secondo fattore di un account, ad esempio in caso di smarrimento del telefono. |

Le password vengono lette da un prompt nascosto oppure dallo standard input, mai da un argomento da riga di comando, e non vengono mai stampate né registrate nei log. Dopo il primo Proprietario, i Proprietari aggiungono gli altri account dalla pagina Utenti del pannello.

## Accesso

![La pagina di accesso: il logo di Shieldon sopra una scheda bianca con nome utente, password e il pulsante Accedi.](../../images/panel-login.png)

La pagina di accesso si trova su `{panel.path}/login` (`/shieldon/login`). Un accesso non riuscito segnala soltanto che le credenziali non corrispondono, indipendentemente dal fatto che il nome utente esista o meno; i tentativi vengono limitati per coppia nome utente e indirizzo e per indirizzo IP. L'accesso assegna un nuovo ID alla sessione, conserva l'account in una chiave di sessione dedicata a Shieldon (l'utente `Auth` della tua applicazione resta intatto) e termina dopo `shieldon.panel.session_minutes` (30, `SHIELDON_PANEL_SESSION_MINUTES`) minuti di inattività, oppure immediatamente al cambio della password. La disconnessione avviene tramite richiesta POST.

Ogni accesso, riuscito o meno, viene annotato nel [registro di audit](admin-panel.md).

## Ruoli e permessi

Ogni permesso rappresenta un'azione su un'area del pannello: `dashboard`, `rules`, `logs`, `edge`, `edge_credentials`, `settings`, `components`, `users`, `api_keys`, `approvals`, `audit` e `system`, con le azioni `view`, `create`, `update`, `delete`, oltre a `logs:export`, `edge:sync` ed `edge:test`. Un ruolo seleziona il proprio preset predefinito; ogni casella resta modificabile per singolo account, tranne per il fatto che un Proprietario possiede tutti i permessi e solo i Proprietari possiedono i permessi `users`.

| Ruolo | Preset |
|---|---|
| Proprietario | Tutto, ed è l'unico ruolo che gestisce gli account. |
| Amministratore | Tutto tranne gli account (incluse la pagina Sistema e il registro di audit). |
| Operatore | Regole, log, firewall edge, chiavi API e approvazioni; visualizza la dashboard, le impostazioni, i componenti delle regole e se le credenziali sono impostate. |
| Visualizzatore | Visualizza la dashboard, le regole, i log, i firewall edge, le impostazioni, i componenti delle regole e le approvazioni, oltre a vedere se le credenziali sono impostate; non modifica nulla. |

Il server verifica il permesso a ogni chiamata API; il pannello si limita a nascondere ciò che un account non può utilizzare. Le credenziali edge sono in sola scrittura: il pannello indica se una credenziale è impostata, mai qual è il suo valore. L'ultimo Proprietario non può essere eliminato né assegnato a un altro ruolo.

`audit:view` mostra il ruolo, i permessi e gli indirizzi di accesso di ogni account (vedi [Registro di audit](admin-panel.md)), anche a un account privo di `users:view`.

![La pagina Utenti: la tabella degli account con il ruolo di ciascuna persona, lo stato dell'autenticazione a due fattori, l'ultimo accesso e le azioni, e la scheda per scegliere quali ruoli devono usare l'autenticazione a due fattori.](../../images/panel-users.png)

## Autenticazione a due fattori

![La pagina Account: il riepilogo dell'account connesso, il modulo di cambio password e la scheda dell'autenticazione a due fattori con lo stato attuale e il pulsante di configurazione.](../../images/panel-account.png)

Nella pagina Account ciascuna persona può cambiare la propria password e attivare un secondo fattore: un codice TOTP generato da un'app di autenticazione (RFC 6238: 30 secondi, 6 cifre), configurato tramite un codice QR mostrato nella pagina, più 10 codici di recupero monouso visualizzati una sola volta. I segreti sono cifrati con la chiave della tua applicazione, i codici di recupero sono memorizzati come hash e ogni codice viene accettato una sola volta.

Nella pagina Utenti un Proprietario può rendere obbligatorio il secondo fattore per alcuni ruoli (tali account dovranno configurarlo subito dopo l'accesso con la password) e reimpostare quello di un altro account. `shieldon:admin reset-2fa` esegue la stessa operazione dal server.

## Conferma delle modifiche sensibili

La modifica di account o permessi, delle credenziali edge e dei secondi fattori, la creazione di una chiave API e una [modifica della pipeline che allenta il firewall](rule-components.md) richiedono nuovamente la password (o un codice) quando l'ultima verifica risale a più di 15 minuti prima. Finché non viene fornita, il server risponde con stato 423. Questo comportamento vale per gli account propri di Shieldon; in modalità gate spetta alla tua applicazione (vedi sotto).

## Usare invece gli utenti della tua applicazione

Imposta `SHIELDON_PANEL_AUTH=gate` (`shieldon.panel.auth`) per consentire l'accesso agli utenti già autenticati della tua applicazione tramite il gate `viewShieldon`, senza pagina di accesso né account propri di Shieldon, in stile single sign-on. Finché non definisci il gate, l'accesso viene negato a tutti. Definiscilo nel metodo `boot()` di un service provider:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewShieldon', fn (User $user) => $user->is_admin);
```

Chiunque superi il gate possiede tutti i permessi tranne quelli relativi agli account. Ogni permesso è concesso a meno che tu non definisca un gate chiamato `shieldon:<area>:<action>` per quel permesso; solo i permessi dotati di un gate seguono la sua regola:

```php
Gate::define('shieldon:rules:delete', fn (User $user) => $user->is_security_lead);
```

In modalità gate il pannello non richiede nuovamente la password prima di una modifica sensibile (la modalità sudo spetta all'applicazione, così come il secondo fattore). Per mantenerla, proteggi quei permessi con un gate che richieda una conferma recente tramite la route `password.confirm` della tua applicazione:

```php
Gate::define('shieldon:edge_credentials:update', fn (User $user) => $user->is_admin
    && time() - session('auth.password_confirmed_at', 0) < config('auth.password_timeout', 10800));
```

Per reindirizzare gli ospiti alla pagina di accesso dell'applicazione invece di restituire un 403, aggiungi il tuo middleware di autenticazione (`auth`) a `shieldon.panel.middleware`, solo in modalità gate; in modalità `shieldon` lascialo escluso, altrimenti la schermata di accesso dell'applicazione precederebbe quella del pannello.

Il menu dell'account mostra l'utente dell'applicazione per nome (`name`, `username` o `email`) e offre soltanto la scelta della lingua: l'account, la sua password, il secondo fattore e la disconnessione appartengono alla tua applicazione, e il pannello non ha una propria sessione da chiudere. Le pagine Utenti e Account sono disattivate. Le chiavi API, l'API REST, il server MCP e la Documentazione API appartengono agli account propri del pannello, quindi non sono disponibili in modalità gate.

`php artisan shieldon:doctor` verifica la modalità impostata, avvisa se non esiste ancora alcun Proprietario e segnala errore in modalità gate finché `viewShieldon` non è definito.

## Vedi anche

- [Pannello di amministrazione](admin-panel.md).
- [Comandi Artisan](artisan.md): `shieldon:admin`.
