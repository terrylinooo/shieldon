<?php

declare(strict_types=1);

// The keys, in dot notation, are those of
// Shieldon\Core\Alerts\AlertComposer::MESSAGES; a test compares the English
// wording of the two. The "approval" keys are Laravel's own.
return [
    'subject' => [
        'ban_escalated' => ':app: :ip ist jetzt dauerhaft gesperrt',
        'temporary_ban' => ':app: :ip ist vorübergehend gesperrt',
        'manual_ban' => ':app: :ip wurde von einem Administrator gesperrt',
        'honeypot_ban' => ':app: :ip hat eine Köder-URL aufgerufen und ist gesperrt',
        'probe_ban' => ':app: :ip hat wiederholt typische Scanner-Pfade abgefragt und ist gesperrt',
        'stage_ban' => ':app: :ip wurde von einer Prüfstufe gesperrt',
    ],
    'intro' => [
        'ban_escalated' => 'Ein vorübergehend gesperrter Besucher hat weiter in kurzen Abständen Anfragen gesendet, daher wurde die Sperre dauerhaft. Sie bleibt bestehen, bis Sie sie aufheben: php artisan shieldon:unban :ip',
        'temporary_ban' => 'Ein Besucher hat einen Filter ausgelöst. Er muss ein CAPTCHA lösen, bis die Sperre abläuft oder das CAPTCHA gelöst ist.',
        'manual_ban' => 'Ein Administrator hat diese Adresse gesperrt.',
        'honeypot_ban' => 'Ein Client hat eine der Köder-URLs aufgerufen, die in Ihren Skripten versteckt sind und denen kein Mensch folgt, daher wurde er gesperrt. Welche es war, steht im Firewall-Protokoll.',
        'probe_ban' => 'Ein Client hat wiederholt Pfade abgefragt, die Schwachstellenscanner ausprobieren (etwa /.env oder /wp-login.php) und die keine Route Ihrer App beantwortet, daher wurde er gesperrt. Welche Pfade es waren, steht im Firewall-Protokoll.',
        'stage_ban' => 'Eine Stufe der Prüf-Pipeline hat diese Adresse abgewiesen und eine Sperre verlangt. Den Grund der Stufe finden Sie im Firewall-Protokoll.',
    ],
    'summary' => [
        'ban_escalated' => ':app: :count weitere Sperre in diesem Zeitraum dauerhaft gemacht|:app: :count weitere Sperren in diesem Zeitraum dauerhaft gemacht',
        'temporary_ban' => ':app: :count weitere vorübergehende Sperre in diesem Zeitraum|:app: :count weitere vorübergehende Sperren in diesem Zeitraum',
        'manual_ban' => ':app: :count weitere manuelle Sperre in diesem Zeitraum|:app: :count weitere manuelle Sperren in diesem Zeitraum',
        'honeypot_ban' => ':app: :count weitere Sperre wegen Köder-URL in diesem Zeitraum|:app: :count weitere Sperren wegen Köder-URLs in diesem Zeitraum',
        'probe_ban' => ':app: :count weitere Sperre wegen Scanner-Sondierung in diesem Zeitraum|:app: :count weitere Sperren wegen Scanner-Sondierungen in diesem Zeitraum',
        'stage_ban' => ':app: :count weitere Sperre durch eine Prüfstufe in diesem Zeitraum|:app: :count weitere Sperren durch Prüfstufen in diesem Zeitraum',
    ],
    'summary_intro' => 'Pro Zeitraum wird nur die erste Warnung jeder Art gesendet, damit eine Flut von Sperren diesen Kanal nicht überschwemmt. Diese wurden zurückgehalten; die Firewall-Protokolle führen jede einzelne auf.',
    'test' => [
        'subject' => ':app: Testwarnung',
        'intro' => 'Shieldon-Warnungen erreichen diesen Kanal. Es wurde nichts gesperrt.',
    ],
    'ip' => 'IP-Adresse',
    'reason' => 'Grund',
    'attempts' => 'Anfragen in Folge',
    'expires' => 'Läuft ab',
    'never' => 'Nie',
    'time' => 'Zeit',
    'from' => 'Von',
    'until' => 'Bis',
    'site' => 'Website',
    // Laravel's own (no AlertComposer key): the approval_requested alert,
    // written by Shieldon\Laravel\Notifications\AlertNotifier::approval().
    'approval' => [
        'subject' => [
            'ban_ip' => ':app: Ein Agent möchte :ip sperren',
            'unban_ip' => ':app: Ein Agent möchte die Sperre von :ip aufheben',
            'sync_edge' => ':app: Ein Agent möchte die Edge-Firewalls synchronisieren',
        ],
        'intro' => 'Der API-Schlüssel „:key“ hat dies über den MCP-Server angefordert. Es geschieht nichts, bis eine Person die Anfrage im Panel auf der Seite „Freigaben“ freigibt; bleibt sie unentschieden, läuft sie ab.',
        'key' => 'API-Schlüssel',
        'duration' => 'Sperrdauer',
        'days' => ':count Tag|:count Tage',
        'hours' => ':count Stunde|:count Stunden',
        'minutes' => ':count Minute|:count Minuten',
        'seconds' => ':count Sekunde|:count Sekunden',
        'permanent' => 'Dauerhaft, bis zur Aufhebung',
        'note' => 'Begründung des Agenten (im Wortlaut)',
        'decide' => 'Freigeben oder ablehnen',
    ],
];
