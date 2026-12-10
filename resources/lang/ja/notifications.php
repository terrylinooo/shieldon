<?php

declare(strict_types=1);

return [
    'subject' => [
        'ban_escalated' => ':app：:ip を無期限でブロックしました',
        'temporary_ban' => ':app：:ip を一時的にブロックしました',
        'manual_ban' => ':app：管理者が :ip をブロックしました',
    ],
    'intro' => [
        'ban_escalated' => '一時的にブロックされた訪問者が短い間隔でリクエストを送り続けたため、ブロックが無期限になりました。解除するまで続きます：php artisan shieldon:unban :ip',
        'temporary_ban' => '訪問者がフィルターに引っかかりました。ブロックが切れるか CAPTCHA を解くまで、確認ページが表示されます。',
        'manual_ban' => '管理者がこのアドレスをブロックしました。',
    ],
    'ip' => 'IP アドレス',
    'reason' => '理由',
    'attempts' => '連続リクエスト数',
    'expires' => '有効期限',
    'never' => 'なし',
    'time' => '日時',
    'site' => 'サイト',
];
