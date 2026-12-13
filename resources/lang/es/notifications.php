<?php

declare(strict_types=1);

// The keys, in dot notation, are those of
// Shieldon\Core\Alerts\AlertComposer::MESSAGES; a test compares the English
// wording of the two. The "approval" keys are Laravel's own.
return [
    'subject' => [
        'ban_escalated' => ':app: :ip queda bloqueada de forma permanente',
        'temporary_ban' => ':app: :ip queda bloqueada temporalmente',
        'manual_ban' => ':app: un administrador ha bloqueado :ip',
        'honeypot_ban' => ':app: :ip ha solicitado una URL señuelo y queda bloqueada',
        'probe_ban' => ':app: :ip ha sondeado repetidamente rutas típicas de escáneres y queda bloqueada',
        'stage_ban' => ':app: una etapa de inspección ha bloqueado :ip',
    ],
    'intro' => [
        'ban_escalated' => 'Un visitante bloqueado temporalmente siguió enviando solicitudes en rápida sucesión, así que el bloqueo ha pasado a ser permanente. Se mantendrá hasta que usted lo levante: php artisan shieldon:unban :ip',
        'temporary_ban' => 'Un visitante ha activado un filtro. Se le pedirá un CAPTCHA hasta que caduque el bloqueo o lo resuelva.',
        'manual_ban' => 'Un administrador ha bloqueado esta dirección.',
        'honeypot_ban' => 'Un cliente ha solicitado una de las URL señuelo ocultas en sus scripts, que ninguna persona sigue, así que ha quedado bloqueado. El registro del firewall indica cuál.',
        'probe_ban' => 'Un cliente ha solicitado repetidamente rutas que prueban los escáneres de vulnerabilidades (como /.env o /wp-login.php) y que ninguna ruta de su aplicación atiende, así que ha quedado bloqueado. El registro del firewall indica qué rutas.',
        'stage_ban' => 'Una etapa de la cadena de inspección ha denegado esta dirección y ha solicitado un bloqueo. El registro del firewall indica el motivo de la etapa.',
    ],
    'summary' => [
        'ban_escalated' => ':app: :count bloqueo más ha pasado a ser permanente en este periodo|:app: :count bloqueos más han pasado a ser permanentes en este periodo',
        'temporary_ban' => ':app: :count bloqueo temporal más en este periodo|:app: :count bloqueos temporales más en este periodo',
        'manual_ban' => ':app: :count bloqueo manual más en este periodo|:app: :count bloqueos manuales más en este periodo',
        'honeypot_ban' => ':app: :count bloqueo más por URL señuelo en este periodo|:app: :count bloqueos más por URL señuelo en este periodo',
        'probe_ban' => ':app: :count bloqueo más por sondeos de escáneres en este periodo|:app: :count bloqueos más por sondeos de escáneres en este periodo',
        'stage_ban' => ':app: :count bloqueo más por una etapa en este periodo|:app: :count bloqueos más por etapas en este periodo',
    ],
    'summary_intro' => 'Solo se envía la primera alerta de cada tipo en cada periodo, para que una avalancha de bloqueos no inunde este canal. Los siguientes no se notificaron; los registros del firewall los recogen todos.',
    'test' => [
        'subject' => ':app: alerta de prueba',
        'intro' => 'Las alertas de Shieldon llegan a este canal. No se ha bloqueado nada.',
    ],
    'ip' => 'Dirección IP',
    'reason' => 'Motivo',
    'attempts' => 'Solicitudes seguidas',
    'expires' => 'Caduca',
    'never' => 'Nunca',
    'time' => 'Hora',
    'from' => 'Desde',
    'until' => 'Hasta',
    'site' => 'Sitio',
    // Laravel's own (no AlertComposer key): the approval_requested alert,
    // written by Shieldon\Laravel\Notifications\AlertNotifier::approval().
    'approval' => [
        'subject' => [
            'ban_ip' => ':app: un agente solicita bloquear :ip',
            'unban_ip' => ':app: un agente solicita levantar el bloqueo de :ip',
            'sync_edge' => ':app: un agente solicita sincronizar los firewalls perimetrales',
        ],
        'intro' => 'La clave de API «:key» lo ha solicitado a través del servidor MCP. No se hará nada hasta que una persona lo apruebe en la página Aprobaciones del panel; si nadie decide, caducará.',
        'key' => 'Clave de API',
        'duration' => 'Bloquear durante',
        'days' => ':count día|:count días',
        'hours' => ':count hora|:count horas',
        'minutes' => ':count minuto|:count minutos',
        'seconds' => ':count segundo|:count segundos',
        'permanent' => 'Permanente, hasta que se levante',
        'note' => 'Motivo, en palabras del agente',
        'decide' => 'Aprobar o rechazar',
    ],
];
