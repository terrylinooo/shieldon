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
        // The CAPTCHA's own texts, by driver (see FormOptions). Add a
        // driver of your own under its name.
        'captcha' => [
            'noscript' => '這項驗證需要 JavaScript。請開啟後重新載入頁面。',
            'image' => [
                'label' => '請輸入圖片中的字元',
                'alt' => '扭曲的字元，請輸入到下方的欄位',
            ],
            'pow' => [
                'blocked' => '這項驗證會在您的瀏覽器執行一段程式。如果這段訊息一直沒有消失，表示 JavaScript 已關閉或被擋住：請開啟後重新載入頁面；如果已經開啟，就是網站的安全設定擋住了驗證，請與網站聯絡。',
                'working' => '正在檢查您的瀏覽器…',
                'done' => '完成，正在繼續…',
                'ready' => '完成。請按下按鈕繼續。',
                'failed' => '您的瀏覽器無法完成這項驗證。請送出表單，換一個新的驗證。',
            ],
            'slider' => [
                'blocked' => '這項驗證會在您的瀏覽器執行一段程式。如果這段訊息一直沒有消失，表示 JavaScript 已關閉或被擋住：請開啟後重新載入頁面；如果已經開啟，就是網站的安全設定擋住了驗證，請與網站聯絡。',
                'hint' => '拖動滑桿，或用方向鍵移動後按 Enter，把拼圖移進缺口。',
                'track' => '拖動滑桿，把拼圖移進缺口',
                'done' => '正在送出答案…',
                'ready' => '請按下按鈕送出答案。',
                'alt' => '缺了一塊拼圖的圖片',
                'handle' => '拼圖的位置',
                'refresh' => '換一張拼圖',
                'locked' => '錯誤次數太多。請等候最多 :minutes 分鐘，再重新載入頁面。',
            ],
        ],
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
