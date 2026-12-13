<?php

declare(strict_types=1);

// The keys, in dot notation, are those of
// Shieldon\Core\Alerts\AlertComposer::MESSAGES; a test compares the English
// wording of the two. The "approval" keys are Laravel's own.
return [
    'subject' => [
        'ban_escalated' => ':app: :ip è ora bloccato in modo permanente',
        'temporary_ban' => ':app: :ip è bloccato temporaneamente',
        'manual_ban' => ':app: :ip è stato bloccato da un amministratore',
        'honeypot_ban' => ':app: :ip ha richiesto un URL esca ed è stato bloccato',
        'probe_ban' => ':app: :ip ha continuato a sondare percorsi cercati dagli scanner ed è stato bloccato',
        'stage_ban' => ':app: :ip è stato bloccato da una fase di ispezione',
    ],
    'intro' => [
        'ban_escalated' => 'Un visitatore bloccato temporaneamente ha continuato a inviare richieste a raffica, quindi il blocco è diventato permanente. Resta finché non lo revochi: php artisan shieldon:unban :ip',
        'temporary_ban' => 'Un visitatore ha fatto scattare un filtro. Viene sottoposto a verifica finché il blocco non scade o finché non risolve il CAPTCHA.',
        'manual_ban' => 'Un amministratore ha bloccato questo indirizzo.',
        'honeypot_ban' => 'Un client ha richiesto uno degli URL esca nascosti nei tuoi script, che nessuna persona segue, quindi è stato bloccato. Il log del firewall indica quale.',
        'probe_ban' => 'Un client ha continuato a richiedere percorsi provati dagli scanner di vulnerabilità (come /.env o /wp-login.php) a cui nessuna route della tua app risponde, quindi è stato bloccato. Il log del firewall indica quali percorsi.',
        'stage_ban' => 'Una fase della pipeline di ispezione ha respinto questo indirizzo e ne ha chiesto il blocco. Il log del firewall riporta il motivo indicato dalla fase.',
    ],
    'summary' => [
        'ban_escalated' => ':app: in questo periodo :count altro blocco è diventato permanente|:app: in questo periodo altri :count blocchi sono diventati permanenti',
        'temporary_ban' => ':app: :count altro blocco temporaneo in questo periodo|:app: altri :count blocchi temporanei in questo periodo',
        'manual_ban' => ':app: :count altro blocco manuale in questo periodo|:app: altri :count blocchi manuali in questo periodo',
        'honeypot_ban' => ':app: :count altro blocco per URL esca in questo periodo|:app: altri :count blocchi per URL esca in questo periodo',
        'probe_ban' => ':app: :count altro blocco per sonde degli scanner in questo periodo|:app: altri :count blocchi per sonde degli scanner in questo periodo',
        'stage_ban' => ':app: :count altro blocco da una fase di ispezione in questo periodo|:app: altri :count blocchi da fasi di ispezione in questo periodo',
    ],
    'summary_intro' => 'In ogni periodo viene inviato solo il primo avviso di ciascun tipo, così un’ondata di blocchi non inonda questo canale. Questi sono stati trattenuti; i log del firewall li elencano tutti.',
    'test' => [
        'subject' => ':app: avviso di prova',
        'intro' => 'Gli avvisi di Shieldon arrivano su questo canale. Non è stato bloccato nulla.',
    ],
    'ip' => 'Indirizzo IP',
    'reason' => 'Motivo',
    'attempts' => 'Richieste consecutive',
    'expires' => 'Scadenza',
    'never' => 'Mai',
    'time' => 'Ora',
    'from' => 'Inizio',
    'until' => 'Fine',
    'site' => 'Sito',
    // Laravel's own (no AlertComposer key): the approval_requested alert,
    // written by Shieldon\Laravel\Notifications\AlertNotifier::approval().
    'approval' => [
        'subject' => [
            'ban_ip' => ':app: un agente chiede di bloccare :ip',
            'unban_ip' => ':app: un agente chiede di revocare il blocco di :ip',
            'sync_edge' => ':app: un agente chiede di sincronizzare i firewall edge',
        ],
        'intro' => 'La chiave API “:key” lo ha chiesto tramite il server MCP. Non viene fatto nulla finché una persona non lo approva nella pagina Approvazioni del pannello; se nessuno decide, la richiesta scade.',
        'key' => 'Chiave API',
        'duration' => 'Durata del blocco',
        'days' => ':count giorno|:count giorni',
        'hours' => ':count ora|:count ore',
        'minutes' => ':count minuto|:count minuti',
        'seconds' => ':count secondo|:count secondi',
        'permanent' => 'Permanente, fino alla revoca',
        'note' => 'Il motivo, con le parole dell’agente',
        'decide' => 'Approva o rifiuta',
    ],
];
