<?php

declare(strict_types=1);

// The keys, in dot notation, are those of
// Shieldon\Core\Alerts\AlertComposer::MESSAGES; a test compares the English
// wording of the two. The "approval" keys are Laravel's own.
return [
    'subject' => [
        'ban_escalated' => ':app: :ip adresi artık kalıcı olarak engellendi',
        'temporary_ban' => ':app: :ip adresi bir süreliğine engellendi',
        'manual_ban' => ':app: :ip adresi bir yönetici tarafından engellendi',
        'honeypot_ban' => ':app: :ip adresi tuzak bir URL istedi ve engellendi',
        'probe_ban' => ':app: :ip adresi, tarama araçlarının denediği yolları yoklamayı sürdürdü ve engellendi',
        'stage_ban' => ':app: :ip adresi bir denetim aşaması tarafından engellendi',
    ],
    'intro' => [
        'ban_escalated' => 'Geçici olarak engellenen bir ziyaretçi art arda istek göndermeyi sürdürdü, bu yüzden engel kalıcı hale geldi. Siz kaldırana kadar sürer: php artisan shieldon:unban :ip',
        'temporary_ban' => 'Bir ziyaretçi bir filtreye takıldı. Engelin süresi dolana veya CAPTCHA\'yı çözene kadar doğrulamaya yönlendirilir.',
        'manual_ban' => 'Bir yönetici bu adresi engelledi.',
        'honeypot_ban' => 'Bir istemci, betiklerinizde gizlenen ve hiçbir insanın izlemediği tuzak URL\'lerden birini istedi, bu yüzden engellendi. Hangi URL olduğu güvenlik duvarı kayıtlarında görülebilir.',
        'probe_ban' => 'Bir istemci, güvenlik açığı tarayıcılarının denediği ve uygulamanızdaki hiçbir rotanın yanıt vermediği yolları (örneğin /.env veya /wp-login.php) istemeyi sürdürdü, bu yüzden engellendi. Hangi yollar olduğu güvenlik duvarı kayıtlarında görülebilir.',
        'stage_ban' => 'Denetim hattındaki bir aşama bu adresi reddetti ve engellenmesini istedi. Aşamanın gerekçesi güvenlik duvarı kayıtlarında görülebilir.',
    ],
    'summary' => [
        'ban_escalated' => ':app: bu dönemde :count engel daha kalıcı hale geldi',
        'temporary_ban' => ':app: bu dönemde :count geçici engel daha',
        'manual_ban' => ':app: bu dönemde elle konan :count engel daha',
        'honeypot_ban' => ':app: bu dönemde tuzak URL nedeniyle :count engel daha',
        'probe_ban' => ':app: bu dönemde tarama denemesi nedeniyle :count engel daha',
        'stage_ban' => ':app: bu dönemde denetim aşamalarından :count engel daha',
    ],
    'summary_intro' => 'Her dönemde her türden yalnızca ilk uyarı gönderilir; böylece engel yağmuru bu kanalı doldurmaz. Aşağıdakiler bekletildi; güvenlik duvarı kayıtlarında hepsi listelenir.',
    'test' => [
        'subject' => ':app: test uyarısı',
        'intro' => 'Shieldon uyarıları bu kanala ulaşıyor. Hiçbir şey engellenmedi.',
    ],
    'ip' => 'IP adresi',
    'reason' => 'Neden',
    'attempts' => 'Art arda istek',
    'expires' => 'Bitiş',
    'never' => 'Hiçbir zaman',
    'time' => 'Zaman',
    'from' => 'Başlangıç',
    'until' => 'Bitiş',
    'site' => 'Site',
    // Laravel's own (no AlertComposer key): the approval_requested alert,
    // written by Shieldon\Laravel\Notifications\AlertNotifier::approval().
    'approval' => [
        'subject' => [
            'ban_ip' => ':app: bir ajan :ip adresinin engellenmesini istiyor',
            'unban_ip' => ':app: bir ajan :ip adresinin engelinin kaldırılmasını istiyor',
            'sync_edge' => ':app: bir ajan uç güvenlik duvarlarının eşitlenmesini istiyor',
        ],
        'intro' => '“:key” API anahtarı bunu MCP sunucusu üzerinden istedi. Bir kişi panelin Onaylar sayfasında onaylayana kadar hiçbir şey yapılmaz; karara bağlanmazsa isteğin süresi dolar.',
        'key' => 'API anahtarı',
        'duration' => 'Engel süresi',
        'days' => ':count gün',
        'hours' => ':count saat',
        'minutes' => ':count dakika',
        'seconds' => ':count saniye',
        'permanent' => 'Kalıcı, kaldırılana kadar',
        'note' => 'Ajanın kendi sözleriyle gerekçesi',
        'decide' => 'Onayla veya reddet',
    ],
];
