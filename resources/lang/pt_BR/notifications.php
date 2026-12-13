<?php

declare(strict_types=1);

// The keys, in dot notation, are those of
// Shieldon\Core\Alerts\AlertComposer::MESSAGES; a test compares the English
// wording of the two. The "approval" keys are Laravel's own.
return [
    'subject' => [
        'ban_escalated' => ':app: :ip agora está bloqueado permanentemente',
        'temporary_ban' => ':app: :ip está bloqueado temporariamente',
        'manual_ban' => ':app: :ip foi bloqueado por um administrador',
        'honeypot_ban' => ':app: :ip acessou uma URL isca e foi bloqueado',
        'probe_ban' => ':app: :ip insistiu em sondar caminhos típicos de scanners e foi bloqueado',
        'stage_ban' => ':app: :ip foi bloqueado por uma etapa de inspeção',
    ],
    'intro' => [
        'ban_escalated' => 'Um visitante bloqueado temporariamente continuou enviando requisições em sequência rápida, então o bloqueio se tornou permanente. Ele vale até você removê-lo: php artisan shieldon:unban :ip',
        'temporary_ban' => 'Um visitante acionou um filtro. Ele vai receber um desafio até o bloqueio expirar ou até resolver o CAPTCHA.',
        'manual_ban' => 'Um administrador bloqueou este endereço.',
        'honeypot_ban' => 'Um cliente acessou uma das URLs isca escondidas nos seus scripts, que nenhuma pessoa segue, por isso foi bloqueado. O log do firewall mostra qual delas.',
        'probe_ban' => 'Um cliente insistiu em requisitar caminhos que scanners de vulnerabilidade testam (como /.env ou /wp-login.php) e que nenhuma rota do seu app atende, por isso foi bloqueado. O log do firewall mostra quais caminhos.',
        'stage_ban' => 'Uma etapa do pipeline de inspeção negou este endereço e pediu um bloqueio. O log do firewall mostra o motivo informado pela etapa.',
    ],
    'summary' => [
        'ban_escalated' => ':app: mais :count bloqueio se tornou permanente neste período|:app: mais :count bloqueios se tornaram permanentes neste período',
        'temporary_ban' => ':app: mais :count bloqueio temporário neste período|:app: mais :count bloqueios temporários neste período',
        'manual_ban' => ':app: mais :count bloqueio manual neste período|:app: mais :count bloqueios manuais neste período',
        'honeypot_ban' => ':app: mais :count bloqueio por URL isca neste período|:app: mais :count bloqueios por URL isca neste período',
        'probe_ban' => ':app: mais :count bloqueio por sondagem de scanner neste período|:app: mais :count bloqueios por sondagem de scanner neste período',
        'stage_ban' => ':app: mais :count bloqueio por etapa neste período|:app: mais :count bloqueios por etapa neste período',
    ],
    'summary_intro' => 'Só o primeiro alerta de cada tipo em cada período é enviado, para que uma enxurrada de bloqueios não inunde este canal. Estes foram retidos; os logs do firewall listam todos eles.',
    'test' => [
        'subject' => ':app: alerta de teste',
        'intro' => 'Os alertas do Shieldon chegam a este canal. Nada foi bloqueado.',
    ],
    'ip' => 'Endereço IP',
    'reason' => 'Motivo',
    'attempts' => 'Requisições seguidas',
    'expires' => 'Expira em',
    'never' => 'Nunca',
    'time' => 'Horário',
    'from' => 'De',
    'until' => 'Até',
    'site' => 'Site',
    // Laravel's own (no AlertComposer key): the approval_requested alert,
    // written by Shieldon\Laravel\Notifications\AlertNotifier::approval().
    'approval' => [
        'subject' => [
            'ban_ip' => ':app: um agente pede para bloquear :ip',
            'unban_ip' => ':app: um agente pede para desbloquear :ip',
            'sync_edge' => ':app: um agente pede para sincronizar os firewalls de borda',
        ],
        'intro' => 'A chave de API “:key” pediu isto pelo servidor MCP. Nada é feito até que uma pessoa aprove o pedido na página Aprovações do painel; sem decisão, ele expira.',
        'key' => 'Chave de API',
        'duration' => 'Bloquear por',
        'days' => ':count dia|:count dias',
        'hours' => ':count hora|:count horas',
        'minutes' => ':count minuto|:count minutos',
        'seconds' => ':count segundo|:count segundos',
        'permanent' => 'Permanente, até ser removido',
        'note' => 'O motivo, nas palavras do agente',
        'decide' => 'Aprovar ou rejeitar',
    ],
];
