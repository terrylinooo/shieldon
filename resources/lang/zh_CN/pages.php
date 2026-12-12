<?php

declare(strict_types=1);

return [
    'challenge' => [
        'title' => '请确认您是真人',
        'heading' => '检测到异常活动',
        'message' => '我们发现您的网络存在异常活动。请完成下方的验证后继续访问。',
        'submit' => '继续',
        'failed' => '验证未通过，或已过期。请重试。',
        'reload' => '换一个验证',
        // The CAPTCHA's own texts, by driver (see FormOptions). Add a
        // driver of your own under its name.
        'captcha' => [
            'noscript' => '此验证需要 JavaScript。请启用后重新加载页面。',
            'image' => [
                'label' => '请输入图片中的字符',
                'alt' => '扭曲的字符，请输入到下方的输入框',
            ],
            'pow' => [
                'blocked' => '此验证会在您的浏览器中运行一段脚本。如果这条消息一直不消失，说明 JavaScript 已关闭或被拦截：请启用后重新加载页面；如果已经启用，则是网站的安全设置拦截了验证，请联系网站。',
                'working' => '正在检查您的浏览器…',
                'done' => '完成，正在继续…',
                'ready' => '完成。请点击按钮继续。',
                'failed' => '您的浏览器无法完成此验证。请提交表单，换一个新的验证。',
            ],
            'slider' => [
                'blocked' => '此验证会在您的浏览器中运行一段脚本。如果这条消息一直不消失，说明 JavaScript 已关闭或被拦截：请启用后重新加载页面；如果已经启用，则是网站的安全设置拦截了验证，请联系网站。',
                'hint' => '拖动滑块，或用方向键移动后按 Enter，把拼图移入缺口。',
                'track' => '拖动滑块，把拼图移入缺口',
                'done' => '正在提交答案…',
                'ready' => '请点击按钮提交答案。',
                'alt' => '缺了一块拼图的图片',
                'handle' => '拼图的位置',
                'refresh' => '换一张拼图',
                'locked' => '错误次数太多。请等待最多 :minutes 分钟，再重新加载页面。',
            ],
        ],
    ],
    'rejection' => [
        'title' => '拒绝访问',
        'heading' => '拒绝访问',
        'message' => '您的请求已被本网站的安全规则拦截。',
    ],
    'queue' => [
        'title' => '请稍候',
        'heading' => '网站当前繁忙',
        'message' => '当前访问人数过多。请稍候片刻再试。',
        'position' => '排在您前面的人数：:position',
        'retry' => '重试',
    ],
    'wait' => '大约 :time后结束。',
    'seconds' => ':count 秒',
    'minutes' => ':count 分钟',
    'hours' => ':count 小时',
    'contact' => '认为这是误判吗？',
    'contact_link' => '联系网站管理员',
    'reason' => '参考代码：',
    'json' => [
        'challenge' => '请确认您是真人。',
        'failed' => '验证未通过。请重试。',
        'deny' => '拒绝访问。',
        'queue' => '网站当前繁忙。请稍后再试。',
    ],
];
