<?php

declare(strict_types=1);

return [
    'subject' => [
        'ban_escalated' => ':app：:ip 已被永久封鎖',
        'temporary_ban' => ':app：:ip 已被暫時封鎖',
        'manual_ban' => ':app：管理員封鎖了 :ip',
        'honeypot_ban' => ':app：:ip 請求了誘餌網址，已被封鎖',
        'probe_ban' => ':app：:ip 不斷探測掃描器常試的路徑，已被封鎖',
        'stage_ban' => ':app：檢查流程的一個環節封鎖了 :ip',
    ],
    'intro' => [
        'ban_escalated' => '一個被暫時封鎖的訪客持續快速送出請求，封鎖因此轉為永久，直到你手動解除為止：php artisan shieldon:unban :ip',
        'temporary_ban' => '一個訪客觸發了過濾條件。在封鎖到期或通過驗證碼之前，都會看到驗證頁面。',
        'manual_ban' => '管理員封鎖了這個位址。',
        'honeypot_ban' => '有用戶端請求了藏在網站腳本裡的誘餌網址，真人不會點到這種網址，所以已將它封鎖。防火牆日誌記錄了是哪一個網址。',
        'probe_ban' => '有用戶端不斷請求弱點掃描器常試的路徑（例如 /.env 或 /wp-login.php），而應用程式沒有任何路由回應這些路徑，所以已將它封鎖。防火牆日誌記錄了是哪些路徑。',
        'stage_ban' => '檢查流程的一個環節拒絕了這個位址，並要求封鎖它。防火牆日誌記錄了原因。',
    ],
    'summary' => [
        'ban_escalated' => ':app：這段期間另有 :count 次封鎖轉為永久',
        'temporary_ban' => ':app：這段期間另有 :count 次暫時封鎖',
        'manual_ban' => ':app：這段期間另有 :count 次管理員封鎖',
        'honeypot_ban' => ':app：這段期間另有 :count 次誘餌網址封鎖',
        'probe_ban' => ':app：這段期間另有 :count 次弱掃探測封鎖',
        'stage_ban' => ':app：這段期間另有 :count 次由檢查環節要求的封鎖',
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
    'approval' => [
        'subject' => [
            'ban_ip' => ':app：有 agent 要求封鎖 :ip',
            'unban_ip' => ':app：有 agent 要求解除 :ip 的封鎖',
            'sync_edge' => ':app：有 agent 要求同步邊緣防火牆',
        ],
        'intro' => 'API key「:key」透過 MCP 伺服器提出這個要求。要有人在後台的「待核准」頁核准後才會執行；沒人處理就會過期。',
        'key' => 'API key',
        'duration' => '封鎖時間',
        'days' => ':count 天',
        'hours' => ':count 小時',
        'minutes' => ':count 分鐘',
        'seconds' => ':count 秒',
        'permanent' => '永久，直到解除',
        'note' => 'agent 說明的原因',
        'decide' => '核准或拒絕',
    ],
];
