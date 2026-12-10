<?php

declare(strict_types=1);

return [
    'subject' => [
        'ban_escalated' => ':app：:ip 已被永久封鎖',
        'temporary_ban' => ':app：:ip 已被暫時封鎖',
        'manual_ban' => ':app：管理員封鎖了 :ip',
    ],
    'intro' => [
        'ban_escalated' => '一個被暫時封鎖的訪客持續快速送出請求，封鎖因此轉為永久，直到你手動解除為止：php artisan shieldon:unban :ip',
        'temporary_ban' => '一個訪客觸發了過濾條件。在封鎖到期或通過驗證碼之前，都會看到驗證頁面。',
        'manual_ban' => '管理員封鎖了這個位址。',
    ],
    'ip' => 'IP 位址',
    'reason' => '原因',
    'attempts' => '連續請求次數',
    'expires' => '到期時間',
    'never' => '永不',
    'time' => '時間',
    'site' => '網站',
];
