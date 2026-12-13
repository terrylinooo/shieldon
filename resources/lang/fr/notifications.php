<?php

declare(strict_types=1);

// The keys, in dot notation, are those of
// Shieldon\Core\Alerts\AlertComposer::MESSAGES; a test compares the English
// wording of the two. The "approval" keys are Laravel's own.
return [
    'subject' => [
        'ban_escalated' => ':app : :ip est désormais bannie définitivement',
        'temporary_ban' => ':app : :ip est bannie temporairement',
        'manual_ban' => ':app : :ip a été bannie par un administrateur',
        'honeypot_ban' => ':app : :ip a demandé une URL leurre et est bannie',
        'probe_ban' => ':app : :ip a multiplié les sondes de scanners et est bannie',
        'stage_ban' => ':app : :ip est bannie par une étape d\'inspection',
    ],
    'intro' => [
        'ban_escalated' => 'Un visiteur banni temporairement a continué d\'envoyer des requêtes à un rythme rapide ; le bannissement est donc devenu permanent. Il reste actif jusqu\'à ce que vous le leviez : php artisan shieldon:unban :ip',
        'temporary_ban' => 'Un visiteur a déclenché un filtre. Il est soumis à un défi jusqu\'à l\'expiration du bannissement ou la résolution du CAPTCHA.',
        'manual_ban' => 'Un administrateur a banni cette adresse.',
        'honeypot_ban' => 'Un client a demandé l\'une des URL leurres cachées dans vos scripts, qu\'aucune personne ne suit ; il a donc été banni. Le journal du pare-feu indique laquelle.',
        'probe_ban' => 'Un client a continué de demander des chemins testés par les scanners de vulnérabilités (tels que /.env ou /wp-login.php) auxquels aucune route de votre application ne répond ; il a donc été banni. Le journal du pare-feu indique ces chemins.',
        'stage_ban' => 'Une étape du pipeline d\'inspection a refusé cette adresse et demandé un bannissement. Le journal du pare-feu indique le motif de l\'étape.',
    ],
    'summary' => [
        'ban_escalated' => ':app : :count autre bannissement rendu permanent au cours de cette période|:app : :count autres bannissements rendus permanents au cours de cette période',
        'temporary_ban' => ':app : :count autre bannissement temporaire au cours de cette période|:app : :count autres bannissements temporaires au cours de cette période',
        'manual_ban' => ':app : :count autre bannissement manuel au cours de cette période|:app : :count autres bannissements manuels au cours de cette période',
        'honeypot_ban' => ':app : :count autre bannissement par URL leurre au cours de cette période|:app : :count autres bannissements par URL leurre au cours de cette période',
        'probe_ban' => ':app : :count autre bannissement pour sonde de scanner au cours de cette période|:app : :count autres bannissements pour sonde de scanner au cours de cette période',
        'stage_ban' => ':app : :count autre bannissement par étape d\'inspection au cours de cette période|:app : :count autres bannissements par étape d\'inspection au cours de cette période',
    ],
    'summary_intro' => 'Seule la première alerte d\'un même type par période est envoyée, afin qu\'un afflux de bannissements ne sature pas ce canal. Celles-ci ont été retenues ; les journaux du pare-feu les répertorient toutes.',
    'test' => [
        'subject' => ':app : alerte de test',
        'intro' => 'Les alertes Shieldon parviennent bien à ce canal. Aucune adresse n\'a été bannie.',
    ],
    'ip' => 'Adresse IP',
    'reason' => 'Motif',
    'attempts' => 'Requêtes consécutives',
    'expires' => 'Expire',
    'never' => 'Jamais',
    'time' => 'Date et heure',
    'from' => 'De',
    'until' => 'Jusqu\'à',
    'site' => 'Site',
    // Laravel's own (no AlertComposer key): the approval_requested alert,
    // written by Shieldon\Laravel\Notifications\AlertNotifier::approval().
    'approval' => [
        'subject' => [
            'ban_ip' => ':app : un agent demande de bannir :ip',
            'unban_ip' => ':app : un agent demande de lever le bannissement de :ip',
            'sync_edge' => ':app : un agent demande de synchroniser les pare-feu périphériques',
        ],
        'intro' => 'La clé API « :key » en a fait la demande via le serveur MCP. Rien n\'est exécuté tant qu\'une personne ne l\'approuve pas sur la page Approbations du panneau ; sans décision, la demande expire.',
        'key' => 'Clé API',
        'duration' => 'Durée du bannissement',
        'days' => ':count jour|:count jours',
        'hours' => ':count heure|:count heures',
        'minutes' => ':count minute|:count minutes',
        'seconds' => ':count seconde|:count secondes',
        'permanent' => 'Permanent, jusqu\'à sa levée',
        'note' => 'Motif indiqué par l\'agent',
        'decide' => 'Approuver ou rejeter',
    ],
];
