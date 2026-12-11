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
    'summary' => [
        'ban_escalated' => ':app：這段期間另有 :count 次封鎖轉為永久',
        'temporary_ban' => ':app：這段期間另有 :count 次暫時封鎖',
        'manual_ban' => ':app：這段期間另有 :count 次管理員封鎖',
    ],
    'summary_intro' => '同一類通知在每段期間只會送出第一則，以免大量封鎖洗版這個頻道。以上是被暫緩的通知；每一筆封鎖都記錄在防火牆的日誌裡。',
    'test' => [
        'subject' => ':app：測試通知',
        'intro' => 'Shieldon 的通知可以送到這個頻道。沒有任何位址被封鎖。',
    ],
    'ip' => 'IP 位址',
    'reason' => '原因',
    'attempts' => '連續請求次數',
    'expires' => '到期時間',
    'never' => '永不',
    'time' => '時間',
    'from' => '起始',
    'until' => '結束',
    'site' => '網站',
];
