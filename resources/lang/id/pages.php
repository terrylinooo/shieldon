<?php

declare(strict_types=1);

return [
    'challenge' => [
        'title' => 'Mohon pastikan Anda manusia',
        'heading' => 'Aktivitas tidak biasa terdeteksi',
        'message' => 'Kami mendeteksi aktivitas tidak biasa dari jaringan Anda. Silakan selesaikan verifikasi di bawah ini untuk melanjutkan.',
        'submit' => 'Lanjutkan',
        'failed' => 'Verifikasi gagal atau sudah kedaluwarsa. Silakan coba lagi.',
        'reload' => 'Minta verifikasi baru',
        // The CAPTCHA's own texts, by driver (see FormOptions). Add a
        // driver of your own under its name.
        'captcha' => [
            'noscript' => 'Verifikasi ini memerlukan JavaScript. Silakan aktifkan JavaScript, lalu muat ulang halaman.',
            'image' => [
                'label' => 'Ketik karakter yang ditampilkan pada gambar',
                'alt' => 'Karakter yang terdistorsi untuk diketik di kolom di bawah',
            ],
            'pow' => [
                'blocked' => 'Verifikasi ini menjalankan skrip di browser Anda. Jika pesan ini tidak hilang, berarti JavaScript nonaktif atau diblokir: aktifkan JavaScript, lalu muat ulang halaman. Jika JavaScript sudah aktif, pengaturan keamanan situs ini memblokir verifikasi; silakan hubungi pengelola situs.',
                'working' => 'Memeriksa browser Anda…',
                'done' => 'Selesai. Melanjutkan…',
                'ready' => 'Selesai. Tekan tombol untuk melanjutkan.',
                'failed' => 'Browser Anda tidak dapat menyelesaikan verifikasi. Kirim formulir untuk mencoba verifikasi baru.',
            ],
            'slider' => [
                'blocked' => 'Verifikasi ini menjalankan skrip di browser Anda. Jika pesan ini tidak hilang, berarti JavaScript nonaktif atau diblokir: aktifkan JavaScript, lalu muat ulang halaman. Jika JavaScript sudah aktif, pengaturan keamanan situs ini memblokir verifikasi; silakan hubungi pengelola situs.',
                'hint' => 'Geser penggeser, atau pindahkan dengan tombol panah lalu tekan Enter, agar kepingan pas dengan celahnya.',
                'track' => 'Geser untuk memasang kepingan',
                'done' => 'Mengirim jawaban Anda…',
                'ready' => 'Tekan tombol untuk mengirim jawaban Anda.',
                'alt' => 'Gambar dengan satu kepingan yang terpotong',
                'handle' => 'Posisi kepingan',
                'refresh' => 'Minta puzzle baru',
                'locked' => 'Terlalu banyak percobaan yang salah. Silakan tunggu paling lama :minutes menit, lalu muat ulang halaman.',
            ],
        ],
    ],
    'rejection' => [
        'title' => 'Akses ditolak',
        'heading' => 'Akses ditolak',
        'message' => 'Permintaan Anda diblokir oleh aturan keamanan situs ini.',
    ],
    'queue' => [
        'title' => 'Mohon tunggu',
        'heading' => 'Situs ini sedang sibuk',
        'message' => 'Saat ini terlalu banyak pengunjung. Silakan tunggu sebentar, lalu coba lagi.',
        'position' => 'Pengunjung di depan Anda: :position',
        'retry' => 'Coba lagi',
    ],
    'wait' => 'Akan selesai dalam sekitar :time.',
    'seconds' => ':count detik',
    'minutes' => ':count menit',
    'hours' => ':count jam',
    'contact' => 'Merasa ini sebuah kesalahan?',
    'contact_link' => 'Hubungi pemilik situs',
    'reason' => 'Referensi:',
    'json' => [
        'challenge' => 'Mohon pastikan Anda manusia.',
        'failed' => 'Verifikasi gagal. Silakan coba lagi.',
        'deny' => 'Akses ditolak.',
        'queue' => 'Situs ini sedang sibuk. Silakan coba lagi nanti.',
    ],
];
