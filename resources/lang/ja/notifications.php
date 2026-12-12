<?php

declare(strict_types=1);

return [
    'subject' => [
        'ban_escalated' => ':app：:ip を無期限でブロックしました',
        'temporary_ban' => ':app：:ip を一時的にブロックしました',
        'manual_ban' => ':app：管理者が :ip をブロックしました',
        'honeypot_ban' => ':app：:ip がおとり URL にアクセスしたためブロックしました',
        'stage_ban' => ':app：検査の段階の一つが :ip をブロックしました',
    ],
    'intro' => [
        'ban_escalated' => '一時的にブロックされた訪問者が短い間隔でリクエストを送り続けたため、ブロックが無期限になりました。解除するまで続きます：php artisan shieldon:unban :ip',
        'temporary_ban' => '訪問者がフィルターに引っかかりました。ブロックが切れるか CAPTCHA を解くまで、確認ページが表示されます。',
        'manual_ban' => '管理者がこのアドレスをブロックしました。',
        'honeypot_ban' => 'サイトのスクリプトに隠したおとり URL へのリクエストがありました。人がたどることのない URL のため、このクライアントをブロックしました。どの URL だったかはファイアウォールのログで確認できます。',
        'stage_ban' => '検査パイプラインの段階の一つがこのアドレスを拒否し、ブロックを求めました。理由はファイアウォールのログで確認できます。',
    ],
    'summary' => [
        'ban_escalated' => ':app：この期間に、ほかに :count 件のブロックが無期限になりました',
        'temporary_ban' => ':app：この期間に、ほかに :count 件の一時的なブロックがありました',
        'manual_ban' => ':app：この期間に、ほかに :count 件の管理者によるブロックがありました',
        'honeypot_ban' => ':app：この期間に、ほかに :count 件のおとり URL によるブロックがありました',
        'stage_ban' => ':app：この期間に、ほかに :count 件の検査段階によるブロックがありました',
    ],
    'summary_intro' => '大量のブロックでこのチャンネルが埋まらないよう、同じ種類の通知は期間ごとに最初の 1 件だけを送ります。上記は送信を控えた分で、すべてのブロックはファイアウォールのログに記録されています。',
    'test' => [
        'subject' => ':app：テスト通知',
        'intro' => 'Shieldon の通知はこのチャンネルに届きます。ブロックされたアドレスはありません。',
    ],
    'ip' => 'IP アドレス',
    'reason' => '理由',
    'attempts' => '連続リクエスト数',
    'expires' => '有効期限',
    'never' => 'なし',
    'time' => '日時',
    'from' => '開始',
    'until' => '終了',
    'site' => 'サイト',
    'approval' => [
        'subject' => [
            'ban_ip' => ':app: エージェントが :ip のブロックを求めています',
            'unban_ip' => ':app: エージェントが :ip のブロック解除を求めています',
            'sync_edge' => ':app: エージェントがエッジファイアウォールの同期を求めています',
        ],
        'intro' => 'API キー「:key」が MCP サーバー経由でこれを求めました。管理画面の「承認待ち」で誰かが承認するまで何も実行されません。決まらないまま置くと期限切れになります。',
        'key' => 'API キー',
        'duration' => 'ブロック期間',
        'days' => ':count 日',
        'hours' => ':count 時間',
        'minutes' => ':count 分',
        'seconds' => ':count 秒',
        'permanent' => '解除するまで無期限',
        'note' => 'エージェントが述べた理由',
        'decide' => '承認または却下',
    ],
];
