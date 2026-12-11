<?php

declare(strict_types=1);

return [
    'subject' => [
        'ban_escalated' => ':app：:ip 已被永久封禁',
        'temporary_ban' => ':app：:ip 已被临时封禁',
        'manual_ban' => ':app：管理员封禁了 :ip',
    ],
    'intro' => [
        'ban_escalated' => '一个被临时封禁的访客持续快速发送请求，封禁因此转为永久，直到你手动解除为止：php artisan shieldon:unban :ip',
        'temporary_ban' => '一个访客触发了过滤条件。在封禁到期或通过验证码之前，都会看到验证页面。',
        'manual_ban' => '管理员封禁了这个地址。',
    ],
    'summary' => [
        'ban_escalated' => ':app：这段期间另有 :count 次封禁转为永久',
        'temporary_ban' => ':app：这段期间另有 :count 次临时封禁',
        'manual_ban' => ':app：这段期间另有 :count 次管理员封禁',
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
];
