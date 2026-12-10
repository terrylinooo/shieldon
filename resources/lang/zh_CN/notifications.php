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
    'ip' => 'IP 地址',
    'reason' => '原因',
    'attempts' => '连续请求次数',
    'expires' => '到期时间',
    'never' => '永不',
    'time' => '时间',
    'site' => '网站',
];
