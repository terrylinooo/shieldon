<?php

declare(strict_types=1);

// The keys, in dot notation, are those of
// Shieldon\Core\Alerts\AlertComposer::MESSAGES; a test compares the English
// wording of the two. The "approval" keys are Laravel's own.
return [
    'subject' => [
        'ban_escalated' => ':app: :ip kini diblokir secara permanen',
        'temporary_ban' => ':app: :ip diblokir untuk sementara waktu',
        'manual_ban' => ':app: :ip diblokir oleh administrator',
        'honeypot_ban' => ':app: :ip meminta URL umpan dan diblokir',
        'probe_ban' => ':app: :ip terus mencoba jalur incaran pemindai dan diblokir',
        'stage_ban' => ':app: :ip diblokir oleh tahap pemeriksaan',
    ],
    'intro' => [
        'ban_escalated' => 'Pengunjung yang diblokir sementara terus mengirim permintaan secara beruntun, sehingga blokirnya menjadi permanen. Blokir ini berlaku sampai Anda membukanya: php artisan shieldon:unban :ip',
        'temporary_ban' => 'Seorang pengunjung memicu filter. Pengunjung tersebut diminta verifikasi sampai blokirnya berakhir atau ia menyelesaikan CAPTCHA.',
        'manual_ban' => 'Administrator memblokir alamat ini.',
        'honeypot_ban' => 'Sebuah klien meminta salah satu URL umpan yang disembunyikan di skrip Anda, yang tidak pernah dibuka manusia, sehingga klien tersebut diblokir. Log firewall menunjukkan URL mana yang diminta.',
        'probe_ban' => 'Sebuah klien terus meminta jalur yang biasa dicoba pemindai kerentanan (seperti /.env atau /wp-login.php) yang tidak dijawab route aplikasi Anda, sehingga klien tersebut diblokir. Log firewall menunjukkan jalur mana saja yang diminta.',
        'stage_ban' => 'Salah satu tahap dalam alur pemeriksaan menolak alamat ini dan meminta pemblokiran. Log firewall menunjukkan alasan dari tahap tersebut.',
    ],
    'summary' => [
        'ban_escalated' => ':app: :count blokir lagi menjadi permanen selama periode ini',
        'temporary_ban' => ':app: :count blokir sementara lainnya selama periode ini',
        'manual_ban' => ':app: :count blokir manual lainnya selama periode ini',
        'honeypot_ban' => ':app: :count blokir lainnya karena URL umpan selama periode ini',
        'probe_ban' => ':app: :count blokir lainnya karena probe pemindai selama periode ini',
        'stage_ban' => ':app: :count blokir lainnya oleh tahap pemeriksaan selama periode ini',
    ],
    'summary_intro' => 'Hanya peringatan pertama dari setiap jenis dalam satu periode yang dikirim, agar lonjakan blokir tidak membanjiri saluran ini. Peringatan berikut ditahan; log firewall mencantumkan semuanya.',
    'test' => [
        'subject' => ':app: peringatan uji',
        'intro' => 'Peringatan Shieldon berhasil sampai ke saluran ini. Tidak ada yang diblokir.',
    ],
    'ip' => 'Alamat IP',
    'reason' => 'Alasan',
    'attempts' => 'Permintaan beruntun',
    'expires' => 'Berakhir',
    'never' => 'Tidak pernah',
    'time' => 'Waktu',
    'from' => 'Dari',
    'until' => 'Sampai',
    'site' => 'Situs',
    // Laravel's own (no AlertComposer key): the approval_requested alert,
    // written by Shieldon\Laravel\Notifications\AlertNotifier::approval().
    'approval' => [
        'subject' => [
            'ban_ip' => ':app: agen meminta untuk memblokir :ip',
            'unban_ip' => ':app: agen meminta untuk membuka blokir :ip',
            'sync_edge' => ':app: agen meminta untuk menyinkronkan firewall edge',
        ],
        'intro' => 'Kunci API “:key” meminta ini melalui server MCP. Tidak ada yang dilakukan sampai seseorang menyetujuinya di halaman Persetujuan pada panel; jika tidak diputuskan, permintaan ini akan kedaluwarsa.',
        'key' => 'Kunci API',
        'duration' => 'Lama blokir',
        'days' => ':count hari',
        'hours' => ':count jam',
        'minutes' => ':count menit',
        'seconds' => ':count detik',
        'permanent' => 'Permanen, sampai blokir dibuka',
        'note' => 'Alasan, menurut agen',
        'decide' => 'Setujui atau tolak',
    ],
];
