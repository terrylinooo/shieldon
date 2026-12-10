<?php

declare(strict_types=1);

return [
    'challenge' => [
        'title' => '請確認您是真人',
        'heading' => '偵測到異常的活動',
        'message' => '我們發現您的網路有異常的活動。請完成下方的驗證後繼續瀏覽。',
        'submit' => '繼續',
        'failed' => '驗證沒有通過，或已經逾時。請再試一次。',
        'reload' => '換一個驗證',
        'image_label' => '請輸入圖片中的字元',
        'image_alt' => '扭曲的字元，請輸入到下方的欄位',
        'noscript' => '這項驗證需要 JavaScript。請開啟後重新載入頁面。',
    ],
    'rejection' => [
        'title' => '拒絕存取',
        'heading' => '拒絕存取',
        'message' => '您的請求已被本網站的安全規則封鎖。',
    ],
    'queue' => [
        'title' => '請稍候',
        'heading' => '網站目前忙碌中',
        'message' => '目前瀏覽的人數過多。請稍候片刻再試一次。',
        'position' => '排在您前面的人數：:position',
        'retry' => '再試一次',
    ],
    'wait' => '大約 :time後結束。',
    'seconds' => ':count 秒',
    'minutes' => ':count 分鐘',
    'hours' => ':count 小時',
    'contact' => '認為這是誤判嗎？',
    'contact_link' => '聯絡網站管理者',
    'reason' => '參考代碼：',
    'json' => [
        'challenge' => '請確認您是真人。',
        'failed' => '驗證沒有通過。請再試一次。',
        'deny' => '拒絕存取。',
        'queue' => '網站目前忙碌中。請稍後再試。',
    ],
];
