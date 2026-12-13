<?php

declare(strict_types=1);

return [
    'subject' => [
        'ban_escalated' => ':app：:ip 已被永久封禁',
        'temporary_ban' => ':app：:ip 已被临时封禁',
        'manual_ban' => ':app：管理员封禁了 :ip',
        'honeypot_ban' => ':app：:ip 请求了诱饵网址，已被封禁',
        'probe_ban' => ':app：:ip 不断探测扫描器常试的路径，已被封禁',
        'stage_ban' => ':app：检查流程的一个环节封禁了 :ip',
    ],
    'intro' => [
        'ban_escalated' => '一个被临时封禁的访客持续快速发送请求，封禁因此转为永久，直到你手动解除为止：php artisan shieldon:unban :ip',
        'temporary_ban' => '一个访客触发了过滤条件。在封禁到期或通过验证码之前，都会看到验证页面。',
        'manual_ban' => '管理员封禁了这个地址。',
        'honeypot_ban' => '有客户端请求了藏在网站脚本里的诱饵网址，真人不会访问这种网址，所以已将它封禁。防火墙日志记录了是哪一个网址。',
        'probe_ban' => '有客户端不断请求漏洞扫描器常试的路径（例如 /.env 或 /wp-login.php），而应用没有任何路由响应这些路径，所以已将它封禁。防火墙日志记录了是哪些路径。',
        'stage_ban' => '检查流程的一个环节拒绝了这个地址，并要求封禁它。防火墙日志记录了原因。',
    ],
    'summary' => [
        'ban_escalated' => ':app：这段期间另有 :count 次封禁转为永久',
        'temporary_ban' => ':app：这段期间另有 :count 次临时封禁',
        'manual_ban' => ':app：这段期间另有 :count 次管理员封禁',
        'honeypot_ban' => ':app：这段期间另有 :count 次诱饵网址封禁',
        'probe_ban' => ':app：这段期间另有 :count 次扫描探测封禁',
        'stage_ban' => ':app：这段期间另有 :count 次由检查环节要求的封禁',
    ],
    'summary_intro' => '同一类通知在每段期间只发送第一条，以免大量封禁刷屏这个频道。以上是被暂缓的通知；每一次封禁都记录在防火墙的日志里。',
    'test' => [
        'subject' => ':app：测试通知',
        'intro' => 'Shieldon 的通知可以送达这个频道。没有任何地址被封禁。',
    ],
    'ip' => 'IP 地址',
    'reason' => '原因',
    'attempts' => '连续请求次数',
    'expires' => '到期时间',
    'never' => '永不',
    'time' => '时间',
    'from' => '开始',
    'until' => '结束',
    'site' => '网站',
    'approval' => [
        'subject' => [
            'ban_ip' => ':app：有 agent 请求封锁 :ip',
            'unban_ip' => ':app：有 agent 请求解除 :ip 的封锁',
            'sync_edge' => ':app：有 agent 请求同步边缘防火墙',
        ],
        'intro' => 'API key“:key”通过 MCP 服务器提出这个请求。需要有人在后台的“待审批”页批准后才会执行；无人处理就会过期。',
        'key' => 'API key',
        'duration' => '封锁时长',
        'days' => ':count 天',
        'hours' => ':count 小时',
        'minutes' => ':count 分钟',
        'seconds' => ':count 秒',
        'permanent' => '永久，直到解除',
        'note' => 'agent 说明的原因',
        'decide' => '批准或拒绝',
    ],
];
