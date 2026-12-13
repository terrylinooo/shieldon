<?php

declare(strict_types=1);

return [
    'challenge' => [
        'title' => 'Lütfen insan olduğunuzu doğrulayın',
        'heading' => 'Olağan dışı etkinlik algılandı',
        'message' => 'Ağınızdan olağan dışı bir etkinlik fark ettik. Devam etmek için lütfen aşağıdaki doğrulamayı tamamlayın.',
        'submit' => 'Devam et',
        'failed' => 'Doğrulama başarısız oldu veya süresi doldu. Lütfen tekrar deneyin.',
        'reload' => 'Yeni doğrulama al',
        // The CAPTCHA's own texts, by driver (see FormOptions). Add a
        // driver of your own under its name.
        'captcha' => [
            'noscript' => 'Bu doğrulama için JavaScript gerekir. Lütfen JavaScript\'i açıp sayfayı yeniden yükleyin.',
            'image' => [
                'label' => 'Görseldeki karakterleri yazın',
                'alt' => 'Aşağıdaki alana yazılacak bozulmuş karakterler',
            ],
            'pow' => [
                'blocked' => 'Bu doğrulama, tarayıcınızda bir betik çalıştırır. Bu mesaj kaybolmuyorsa JavaScript kapalı veya engellenmiş demektir: JavaScript\'i açıp sayfayı yeniden yükleyin. JavaScript zaten açıksa sitenin güvenlik ayarları doğrulamayı engelliyor olabilir; lütfen siteyle iletişime geçin.',
                'working' => 'Tarayıcınız kontrol ediliyor…',
                'done' => 'Tamamlandı. Devam ediliyor…',
                'ready' => 'Tamamlandı. Devam etmek için düğmeye basın.',
                'failed' => 'Tarayıcınız doğrulamayı tamamlayamadı. Yeni bir doğrulama için formu gönderin.',
            ],
            'slider' => [
                'blocked' => 'Bu doğrulama, tarayıcınızda bir betik çalıştırır. Bu mesaj kaybolmuyorsa JavaScript kapalı veya engellenmiş demektir: JavaScript\'i açıp sayfayı yeniden yükleyin. JavaScript zaten açıksa sitenin güvenlik ayarları doğrulamayı engelliyor olabilir; lütfen siteyle iletişime geçin.',
                'hint' => 'Parçayı boşluğa yerleştirmek için kaydırıcıyı sürükleyin ya da ok tuşlarıyla hareket ettirip Enter tuşuna basın.',
                'track' => 'Parçayı yerleştirmek için sürükleyin',
                'done' => 'Yanıtınız gönderiliyor…',
                'ready' => 'Yanıtınızı göndermek için düğmeye basın.',
                'alt' => 'Bir parçası kesilmiş bir resim',
                'handle' => 'Parçanın konumu',
                'refresh' => 'Yeni bulmaca al',
                'locked' => 'Çok fazla yanlış deneme. Lütfen en fazla :minutes dakika bekleyin, ardından sayfayı yeniden yükleyin.',
            ],
        ],
    ],
    'rejection' => [
        'title' => 'Erişim reddedildi',
        'heading' => 'Erişim reddedildi',
        'message' => 'İsteğiniz bu sitenin güvenlik kuralları tarafından engellendi.',
    ],
    'queue' => [
        'title' => 'Lütfen bekleyin',
        'heading' => 'Bu site şu anda yoğun',
        'message' => 'Şu anda siteyi çok fazla kişi ziyaret ediyor. Lütfen biraz bekleyip tekrar deneyin.',
        'position' => 'Önünüzdeki ziyaretçi sayısı: :position',
        'retry' => 'Tekrar dene',
    ],
    'wait' => 'Yaklaşık :time içinde sona erecek.',
    'seconds' => ':count saniye',
    'minutes' => ':count dakika',
    'hours' => ':count saat',
    'contact' => 'Bunun bir hata olduğunu mu düşünüyorsunuz?',
    'contact_link' => 'Site sahibiyle iletişime geçin',
    'reason' => 'Başvuru kodu:',
    'json' => [
        'challenge' => 'Lütfen insan olduğunuzu doğrulayın.',
        'failed' => 'Doğrulama başarısız oldu. Lütfen tekrar deneyin.',
        'deny' => 'Erişim reddedildi.',
        'queue' => 'Bu site şu anda yoğun. Lütfen daha sonra tekrar deneyin.',
    ],
];
