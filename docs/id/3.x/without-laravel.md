# Tanpa Laravel

[Semua dokumentasi](README.md)

`Shieldon\Core` hanya membutuhkan PHP dan antarmuka PSR, sehingga Shieldon juga dapat berjalan di WordPress maupun aplikasi PHP mana pun. Anda merangkai sendiri tahap pemeriksaan, store, dan `Firewall`, lalu menindaklanjuti putusannya. Halaman ini menampilkan contoh front controller PHP biasa, kemudian menambahkan honeypot, probe pemindai, peringatan blokir, sinkronisasi firewall edge, dan pembacaan IP klien asli di balik edge, lalu ditutup dengan catatan untuk WordPress.

- [Front controller](#front-controller)
- [Honeypot](#honeypot)
- [Probe pemindai](#probe-pemindai)
- [Peringatan](#peringatan)
- [Firewall edge](#firewall-edge)
- [WordPress](#wordpress)

## Front controller

Sebuah front controller PHP biasa dengan store di SQLite:

```php
use Shieldon\Core\Enums\ChallengeOutcome;
use Shieldon\Core\Actions\ResolveChallenge;
use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Captcha\ImageCaptcha;
use Shieldon\Core\Clock\SystemClock;
use Shieldon\Core\Firewall;
use Shieldon\Core\Http\VisitorFactory;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Rules\UserAgentRule;
use Shieldon\Core\Rules\TemporaryBans;
use Shieldon\Core\Storage\Pdo\Database;
use Shieldon\Core\Storage\Pdo\PdoCounterStore;
use Shieldon\Core\Storage\Pdo\PdoRuleRepository;
use Shieldon\Core\Storage\Pdo\PdoSchema;

require __DIR__.'/vendor/autoload.php';

$config = require __DIR__.'/../app-config.php'; // your own settings, outside the web root

$db = new Database(new PDO('sqlite:/var/lib/myapp/shieldon.sqlite'));
// Once, when installing, and again after an upgrade (it adds what is missing): (new PdoSchema($db))->create();

$clock = new SystemClock;
$rules = new PdoRuleRepository($db, $clock);
$counters = new PdoCounterStore($db, $clock);

$pipeline = new InspectionPipeline([
    new IpRule(allow: $config['ip_allow']), // e.g. ['127.0.0.1', '203.0.113.7']
    new RuleListRule($rules, $clock),
    new UserAgentRule(deny: ['Ahrefs', 'MJ12bot']),
    new FrequencyFilter($counters, $clock, perSecond: 5, perMinute: 60),
]);

$firewall = new Firewall($pipeline, temporaryBans: new TemporaryBans($rules, $clock, seconds: 3600));

session_start();
// List your load balancer or CDN here, or the client IP is REMOTE_ADDR.
$visitor = (new VisitorFactory(trustedProxies: []))->fromGlobals();
$verdict = $firewall->inspect($visitor);

if ($verdict->action === Action::Challenge) {
    // A random secret of at least 16 bytes. Or ProofOfWorkCaptcha or
    // SliderCaptcha, with the same arguments. A driver that implements
    // HasStyles (the slider) needs $captcha->styles() in a <style> in
    // the page's <head>, with the CSP nonce if there is one.
    $captcha = new ImageCaptcha($config['captcha_secret'], $counters, $clock);
    $retry = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['shieldon_challenge']);

    if ($retry) {
        $outcome = (new ResolveChallenge($rules, $pipeline))($visitor, $captcha, $_POST);

        if ($outcome === ChallengeOutcome::Passed) {
            header('Location: '.$_SERVER['REQUEST_URI'], true, 303);
            exit;
        }
    }

    http_response_code(403);
    echo '<form method="post"><input type="hidden" name="shieldon_challenge" value="1">',
        // Also: the CSP nonce, and texts by driver ("image.label",
        // "pow.working", "noscript"; see FormOptions) instead of English.
        $captcha->form($visitor, new FormOptions('en', retry: $retry)),
        '<button>Continue</button></form>';
    exit;
}

if (! $verdict->isAllowed()) {
    $retryAfter = $verdict->visibleContext()['retry_after'] ?? null;

    if ($retryAfter !== null) {
        header('Retry-After: '.$retryAfter);
    }

    http_response_code($verdict->action === Action::Queue ? 503 : 403);
    exit('Access denied.');
}

// ... your application
```

### Catatan

- Store PDO bekerja dengan MySQL, MariaDB, PostgreSQL, dan SQLite; koneksinya harus melempar exception saat terjadi galat (perilaku default sejak PHP 8). Awalan tabel adalah argumen kedua dari `Database` (`shieldon_` secara default).
- Dengan cache PSR-16, gunakan `SimpleCacheCounterStore` untuk penghitung sebagai gantinya. `VisitorFactory::fromServerRequest()` membangun pengunjung dari permintaan PSR-7, dan `Psr18FormPoster` memungkinkan reCAPTCHA dan Turnstile memverifikasi melalui klien PSR-18 mana pun.
- Teruskan event dispatcher PSR-14 ke `Firewall` dan berbagai action untuk mencatat pengunjung yang diblokir atau mengirim peringatan (lihat [Peringatan](#peringatan)). `Shieldon\Core\Dispatch\EventDispatcher` adalah implementasi minimal jika platform Anda belum memilikinya. Store di `Shieldon\Core\Storage` menyertakan `PdoLogRepository` untuk log.
- Jadwalkan `PruneExpired` (aturan kedaluwarsa dan log lama) serta `PdoCounterStore::prune()` (penghitung kedaluwarsa) daripada menjalankannya di setiap permintaan, cukup pada satu server.
- Pada beberapa server, bagikan database dan counter store; lihat [Berjalan di beberapa server](several-servers.md).
- Uji putusan dengan `$verdict->isAllowed()`; lihat [Pengembangan lanjutan](extending.md) untuk alasannya.
- Dengan filter cookie JavaScript, cetak `$cookieFilter->script($nonce)` di `<head>` halaman Anda; lihat [Cookie JavaScript](javascript-cookie.md).

## Honeypot

Buat file perangkap sekali saja dengan `TrapGenerator` dan simpan dengan `TrapFile`, tempatkan `HoneypotRule` di pipeline di bawah aturan IP dan aturan tersimpan, lalu berikan `RequestedBans` ke `Firewall` untuk menyimpan blokir yang diminta tahap ini (sebagai argumen bernama: argumen tersebut adalah yang terakhir). Router Anda harus mengirimkan jalur setiap perangkap ke firewall (metode HTTP apa pun), dan proses build Anda harus menyertakan jalur-jalur tersebut ke dalam skrip Anda (`TrapFile::load()?->traps`, daftar objek `Trap` yang properti `path`-nya adalah URL-nya; bernilai `null` jika file tidak ada atau tidak dapat digunakan):

```php
use Shieldon\Core\Honeypot\TrapFile;
use Shieldon\Core\Honeypot\TrapGenerator;
use Shieldon\Core\Inspection\Rules\HoneypotRule;
use Shieldon\Core\Rules\RequestedBans;

$traps = new TrapFile(__DIR__.'/../shieldon-honeypot.json');
// Once: $traps->write((new TrapGenerator)->generate(12)); // the default keywords

$pipeline = new InspectionPipeline([
    new IpRule(allow: $config['ip_allow']),
    new RuleListRule($rules, $clock),
    // null bans for good. No crawler is spared: pass crawlers (TrustedBot::defaults())
    // only with a TrustedBotRule above that denies impostors.
    new HoneypotRule($traps, banSeconds: 86400),
    // ...
]);

$firewall = new Firewall(
    $pipeline,
    temporaryBans: new TemporaryBans($rules, $clock, seconds: 3600),
    requestedBans: new RequestedBans($rules, $clock),
);
```

Tahap apa pun milik Anda sendiri dapat meminta pemblokiran dengan cara yang sama: kembalikan `Verdict::deny($reason, ban: BanRequest::for(3600))` (atau `BanRequest::forGood()`), dan deskripsikan dengan `bans: true` agar pemeriksaan urutan memberi peringatan bila dijalankan di atas tahap yang meloloskan pengunjung. `BanRequest::for(3600)->waitingFor(3, 600)` menunggu permintaan ketiga semacam itu dari alamat yang sama dalam 600 detik; `RequestedBans` menghitungnya di counter store yang Anda berikan, dan langsung memblokir pada permintaan pertama jika tidak diberi counter store.

## Probe pemindai

`DefaultCatalogue::groups()` adalah katalog bawaan tanpa grup yang nonaktif secara default (`php_files`); teruskan nama-nama grup yang ingin dikecualikan sebagai gantinya, atau tambahkan grup Anda sendiri. `ProbeRule` hanya memeriksa permintaan yang mencapainya, jadi jalankan firewall di setiap permintaan, atau setidaknya pada permintaan yang dijawab router Anda dengan 404. Teruskan sebuah `AppRoutes` (satu metode: rute yang menjawab jalur pengunjung, atau `null`) agar rute aplikasi Anda lebih diprioritaskan daripada pola probe; `StaticAppRoutes` menerima daftar jalur yang ditulis sebagai pola. Simpan jalur milik aplikasi Anda sendiri di sana dan gunakan `exceptions` milik katalog untuk hal lain (halaman yang disajikan langsung oleh web server, tautan lama yang tetap dipertahankan); permintaan akan lolos melalui salah satu dari keduanya:

```php
use Shieldon\Core\Inspection\Rules\ProbeRule;
use Shieldon\Core\Probes\DefaultCatalogue;
use Shieldon\Core\Probes\ProbeCatalogue;
use Shieldon\Core\Probes\StaticAppRoutes;
use Shieldon\Core\Rules\RequestedBans;

$probes = new ProbeCatalogue(
    // The groups in the order they are tried, your own patterns first.
    ['custom' => ['/old-admin/'], ...DefaultCatalogue::groups([DefaultCatalogue::PHP_FILES, 'devices'])],
    exceptions: ['/blog/wp-content/'],
);

$pipeline = new InspectionPipeline([
    new IpRule(allow: $config['ip_allow']),
    new RuleListRule($rules, $clock),
    // A ban of a day at the third probe within 10 minutes; banCrossSite: true
    // also bans what a browser requested for another site.
    new ProbeRule($probes, banSeconds: 86400, banAfter: 3, banWindow: 600, routes: new StaticAppRoutes(['/info.php', '/admin/'])),
    // ...
]);

$firewall = new Firewall(
    $pipeline,
    // The counter store counts the probes before the ban, an IPv6 client by its /64.
    requestedBans: new RequestedBans($rules, $clock, $counters, ipv6Prefix: 64),
);
```


## Peringatan

Core mengirim peringatan blokir ke webhook Slack atau Discord dan ke obrolan Telegram melalui klien HTTP PSR-18 mana pun, misalnya `composer require guzzlehttp/guzzle` (Guzzle juga menyertakan factory PSR-17) atau `symfony/http-client` bersama `nyholm/psr7`. Hubungkan ke event milik firewall:

```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Alerts\AlertChannels;
use Shieldon\Core\Alerts\AlertComposer;
use Shieldon\Core\Alerts\AlertThrottle;
use Shieldon\Core\Alerts\Psr18WebhookPoster;
use Shieldon\Core\Alerts\SendBanAlerts;
use Shieldon\Core\Dispatch\EventDispatcher;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Events\VisitorBlocked;

// A short timeout: the request that caused the ban waits for the channels.
// No redirects: a webhook never redirects, and following one would post
// the alert to another host.
$factory = new HttpFactory;
$poster = new Psr18WebhookPoster(new Client(['timeout' => 3, 'allow_redirects' => false]), $factory, $factory);

// Only the channels you configured: an empty or missing setting leaves its
// channel out. A malformed one (a token with a typo) costs its own channel,
// logged, not the request. Telegram needs both its token and the chat id.
$channels = AlertChannels::fromSettings($poster, [
    'slack_webhook_url' => getenv('SHIELDON_SLACK_WEBHOOK_URL') ?: null,
    'discord_webhook_url' => getenv('SHIELDON_DISCORD_WEBHOOK_URL') ?: null,
    'telegram_bot_token' => getenv('SHIELDON_TELEGRAM_BOT_TOKEN') ?: null,
    'telegram_chat_id' => getenv('SHIELDON_TELEGRAM_CHAT_ID') ?: null,
]);

$alerts = SendBanAlerts::throttled(
    $channels,
    // One alert per kind every 10 minutes, then "N more bans during this period".
    new AlertThrottle($counters, $clock, window: 600),
    new AlertComposer(site: 'example.com', timezone: 'Asia/Taipei'),
    kinds: [AlertKind::BanEscalated, AlertKind::TemporaryBan, AlertKind::ManualBan],
);

// The alerts' listeners and your own, such as a log of blocked visitors.
$logBlocked = fn (VisitorBlocked $event) => error_log('Shieldon blocked '.$event->visitor->ip);
$events = new EventDispatcher($alerts->listeners(), [VisitorBlocked::class => [$logBlocked]]);

$firewall = new Firewall($pipeline, $events, new TemporaryBans($rules, $clock, seconds: 3600));
$ban = new BanIp($rules, $clock, $events); // manual bans alert too
```

- Simpan URL webhook dan token bot di konfigurasi Anda, di luar web root: semuanya adalah rahasia. Nilai-nilai tersebut tidak pernah muncul dalam exception atau log yang dihasilkan pengirim, maupun dalam output `var_dump()` atau `print_r()`, dan `serialize()` ditolak oleh pengirim. Pengirim menyimpannya dalam `Shieldon\Core\Alerts\Secret` yang menerapkan perlindungan ini; pengirim buatan Anda sendiri dapat menyimpan rahasianya dengan cara yang sama.
- Konstruktor pengirim melempar `InvalidAlertSetting` (subkelas `InvalidArgumentException` yang properti `key`-nya menyebut pengaturannya, misalnya `telegram_bot_token`) apabila URL, token, atau chat id tidak valid (URL `http://`, URL berisi nama pengguna atau kata sandi, token salah ketik). `AlertChannels::fromSettings()` menangkapnya: saluran tersebut dilewati, galatnya dikirim ke log galat PHP (atau ke argumen ketiganya, sebuah closure `report`), dan saluran lain serta permintaan tetap berjalan. Pengaturan yang kosong atau tidak ada akan mengabaikan salurannya tanpa suara; saluran Telegram yang hanya diisi salah satu dari dua pengaturannya akan dilaporkan. Kunci lain diabaikan, sehingga Anda dapat meneruskan seluruh array konfigurasi Anda, dan `telegram_api_base` mengarahkan Telegram ke server Bot API atau proxy Anda sendiri. Untuk saluran buatan Anda sendiri, `AlertChannels::build()` menerima satu closure per saluran berdasarkan namanya, dan menangani galat dengan cara yang sama. Nama saluran tidak boleh kosong, berupa angka, atau diawali `@`; `build()` melewati saluran semacam itu dengan cara yang sama.
- `AlertComposer` (zona waktu tidak dikenal), `AlertThrottle` (`window` atau `lookback` di bawah satu, `lookback` di atas 1000, `window` dikali `lookback + 1` lebih lama dari 366 hari, `scope` tidak valid), dan `SendBanAlerts` (jenis tidak dikenal) juga sengaja melempar `InvalidAlertSetting` agar kesalahan ketik tidak pernah diganti diam-diam. Anda membangunnya di setiap permintaan, sehingga nilai yang salah di sana akan menggagalkan setiap permintaan: teruskan konstanta seperti di atas, dan jika nilainya berasal dari pengaturan pengguna Anda, validasi terlebih dahulu, atau bangun di dalam `try` lalu fallback ke nilai default.
- `kinds` secara default hanya memicu blokir permanen (`BanEscalated`), seperti di 2.x. Parameternya menerima kasus `AlertKind` maupun nilainya berupa string yang digunakan `config/shieldon.php` (`'ban_escalated'`, `'temporary_ban'`, `'manual_ban'`, `'honeypot_ban'`, `'probe_ban'`, `'stage_ban'`), sehingga file konfigurasi dapat menuliskannya sebagai string.
- `SendBanAlerts::unthrottled($channels, kinds: [AlertKind::ManualBan])` mengirim peringatan setiap pemblokiran selagi permintaan menunggu, sehingga gelombang pemblokiran dapat memperlambat situs dan membanjiri saluran. Gunakan hanya untuk jenis yang tidak dapat dipicu oleh lonjakan permintaan, seperti `ManualBan` saja.
- Dengan pembatas (throttle), satu pemblokiran mengirim paling banyak dua pesan per saluran (ringkasan jendela sebelumnya, lalu peringatannya sendiri), sehingga permintaan yang memicunya menunggu paling lama sekitar 2 × jumlah saluran × timeout klien. Pertahankan timeout tetap singkat, atau kirim peringatan setelah respons keluar (di bawah). Jika tidak ada saluran yang dikonfigurasi, peringatan tidak melakukan apa pun dan tidak menyentuh store.
- Pembatas menghitung di dalam `CounterStore`, sehingga setiap worker PHP yang membaginya ikut berbagi batasnya. Jendela waktu bersifat tetap dan mengikuti jam (10:00, 10:10, ...), bukan dimulai dari blokir pertama, sehingga dua peringatan di kedua sisi batas jendela dapat muncul berselang kurang dari satu detik. Hitungan disimpan per durasi jendela, sehingga saat Anda mengubah `window`, ringkasan yang masih menunggu di durasi lama akan dibuang. Dua listener pada satu store juga berbagi hitungan sehingga hanya satu yang akan mengirim peringatan: beri setiap `AlertThrottle` `scope`-nya sendiri, misalnya `scope: 'security'`. Ringkasan suatu jendela dikirim bersama peringatan pertama di jendela berikutnya; agar tetap terkirim meskipun tidak ada blokir berikutnya, panggil `$alerts->flush()` dari tugas terjadwal setidaknya sekali per jendela. Bangun `SendBanAlerts` pada tugas terjadwal tersebut persis seperti di permintaan, dengan store, `window`, `scope`, dan `kinds` yang sama, misalnya dari satu file bootstrap bersama: hitungan diberi kunci berdasarkan scope dan jendela, sehingga tugas yang dibangun secara berbeda tidak akan menemukan apa pun dan ringkasan akan hilang begitu saja. Ringkasan menunggu selama enam jendela (satu jam) untuk itu; atur `lookback` pada `AlertThrottle` agar menyimpannya lebih lama. Dengan `PdoCounterStore`, hanya satu worker yang mengirim peringatan pertama suatu jendela beserta setiap ringkasannya; dengan `SimpleCacheCounterStore`, yang membaca lalu menulis, sesekali dua worker bisa sama-sama mengirim satu peringatan, dan hitungan bisa sedikit kurang. Jika store gagal, tidak ada peringatan yang dikirim (mengirim tanpa hitungan berisiko membanjiri saluran); kegagalannya dicatat ke log.
- Tidak ada percobaan ulang (retry). Pembatas menghitung peringatan sebelum dikirim, jadi ketika peringatan pertama suatu jendela gagal dikirim, ringkasannya tetap mengatakan "N more", dan ringkasan yang gagal tidak dikirim ulang. Kegagalannya dicatat ke log, dan log firewall tetap mencatat setiap pemblokiran.
- Saluran yang gagal tidak menghentikan saluran lain, dan tidak ada exception yang dilempar ke permintaan: kegagalan masuk ke log galat PHP, atau ke closure `report` yang Anda teruskan (`fn (Throwable $e, string $channel) => ...`; store pembatas dan penulis pesan melapor sebagai `@throttle` dan `@writer`, itulah sebabnya nama saluran tidak boleh diawali `@`). Kegagalan menyebut nama saluran dan jawaban layanan ("Shieldon could not send an alert through ops: Telegram answered with HTTP 400: Bad Request: chat not found"). Log galat hanya mengutip pesan milik Core sendiri; untuk hal lain, seperti exception klien HTTP dari pengirim buatan Anda sendiri yang mungkin mengutip URL, log hanya menyebut nama kelasnya saja. Dengan logger PSR-3, teruskan closure yang mencatat teks aman yang sama, `Shieldon\Core\Alerts\AlertLog::describe($e)`, alih-alih `$e->getMessage()`: `fn (Throwable $e, string $channel) => $logger->warning('Shieldon alert failed through {channel}: {error}', ['channel' => $channel, 'error' => AlertLog::describe($e)])`.
- Untuk menguji saluran, kirim pesan uji: `$channels->send((new AlertComposer)->test(new DateTimeImmutable))` mengembalikan kegagalan tiap saluran, atau `null` bila berhasil terkirim.
- Argumen `url` milik `AlertComposer` menambahkan alamat situs Anda ke baris "Site" ("Shop (https://shop.example)"), namun tidak ke baris subjek.
- Untuk menyusun redaksi peringatan sesuai keinginan Anda, teruskan `messages` ke `AlertComposer`, dengan kunci seperti pada `AlertComposer::MESSAGES` (`subject.ban_escalated`, `intro.temporary_ban`, `reason`, ...), atau closure yang mengembalikannya dan hanya dipanggil saat peringatan ditulis; atau implementasikan `Shieldon\Core\Contracts\AlertWriter`.
- Pesan dikirim sebagai teks biasa di mana saja: Slack menerimanya sebagai blok teks biasa, Discord dengan Markdown-nya di-escape, Telegram tanpa pemformatan, sehingga tanda `*` atau `_` pada nama situs Anda tampil apa adanya.
- Untuk layanan lain, implementasikan `Shieldon\Core\Contracts\AlertSender` lalu tambahkan ke `AlertChannels`. Untuk mengirim melalui klien HTTP lain, implementasikan `Shieldon\Core\Contracts\WebhookPoster`.
- `TelegramBotSender` menerima server Bot API atau proxy Anda sendiri sebagai argumen keempatnya, `apiBase`. Letakkan kredensial proxy di dalam klien HTTP, bukan di dalam URL, karena pengirim akan menolaknya jika URL berisi kredensial.
- Discord tidak pernah me-mention siapa pun, apa pun isi teksnya. Telegram tidak memiliki sakelar semacam itu: `@username` di dalam nama situs atau pesan buatan Anda sendiri akan memberi notifikasi kepada anggota obrolan tersebut.

### Mengirim peringatan setelah respons

Agar pengunjung sama sekali tidak menunggu pengiriman ke saluran peringatan, tahan event pemblokiran dengan `DeferredAlerts` lalu kirim peringatannya setelah respons dikirim keluar. Di bawah PHP-FPM, `fastcgi_finish_request()` menyelesaikan respons terlebih dahulu; worker tetap sibuk sampai peringatan selesai dikirim, sehingga timeout klien tetap penting:

```php
use Shieldon\Core\Alerts\DeferredAlerts;

$deferred = new DeferredAlerts($alerts);
$events = new EventDispatcher($deferred->listeners(), [VisitorBlocked::class => [$logBlocked]]);

register_shutdown_function(function () use ($deferred): void {
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }

    $deferred->send();
});
```

Fungsi shutdown tetap berjalan setelah `exit`, sehingga halaman blokir dari firewall tetap terkirim lebih dulu.

## Firewall edge

Blokir permanen dapat dikirim ke daftar IP Cloudflare, IP sets AWS WAF, address groups Google Cloud Armor, atau custom rules Azure WAF (Front Door atau Application Gateway), sehingga klien-klien tersebut langsung dijatuhkan di edge sebelum mencapai server Anda. `EdgeSync` melakukan rekonsiliasi: setiap kali dijalankan, ia membaca daftar di edge, membandingkannya dengan blokir permanen yang aktif, lalu menerapkan selisihnya, sehingga blokir yang dicabut atau kedaluwarsa keluar dari daftar, dan eksekusi yang gagal atau suntingan manual diperbaiki pada eksekusi berikutnya. Berikan Shieldon daftar miliknya sendiri yang diblokir oleh satu aturan WAF; [Firewall edge](edge-firewalls.md) menjelaskan penyiapan tiap penyedia, kunci pengaturannya (`aws_*`, `google_*`, `azure_*` di samping `cloudflare_*` di bawah), izin minimal yang diberikan, dan batasannya, sementara [EDGE.md](../../3.x/design/EDGE.md) menjelaskan desainnya. Tidak diperlukan cloud SDK. Jalankan lewat cron, misalnya setiap lima menit, dengan `$config` dan `$rules` yang sama seperti front controller Anda:

<!-- tests/Core/PlainPhpEdgeTest.php runs this example. -->
```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Edge\EdgeProviders;
use Shieldon\Core\Edge\EdgeSafety;
use Shieldon\Core\Edge\EdgeSync;
use Shieldon\Core\Edge\Psr18EdgeHttp;

$factory = new HttpFactory;
$http = new Psr18EdgeHttp(new Client(['timeout' => 10, 'allow_redirects' => false]), $factory, $factory);

$sync = new EdgeSync(
    new DesiredBlocklist(
        $rules,
        // Never pushed: your own servers and load balancers, and the list IpRule allows.
        new EdgeSafety(neverBlock: ['198.51.100.10', '2001:db8::10'], allowed: $config['ip_allow']),
        maxEntries: 5000, // the most recent bans first; keep it within your plan's list limit
    ),
    EdgeProviders::fromSettings($http, [
        'cloudflare_api_token' => getenv('SHIELDON_CLOUDFLARE_API_TOKEN') ?: null,
        'cloudflare_account_id' => getenv('SHIELDON_CLOUDFLARE_ACCOUNT_ID') ?: null,
        'cloudflare_list_id' => getenv('SHIELDON_CLOUDFLARE_LIST_ID') ?: null,
    ]),
);

// php shieldon-edge.php --dry-run shows the difference and changes nothing.
foreach ($sync->run(dryRun: in_array('--dry-run', $argv, true)) as $result) {
    echo $result->summary(), PHP_EOL;
}
```

- Hanya blokir permanen yang dikirim: blokir manual, blokir yang dieskalasi, dan blokir tanpa kedaluwarsa yang diminta oleh suatu tahap (`DesiredBlocklist::pushes()`); blokir sementara tetap ditangani firewall yang akan dicabut oleh CAPTCHA, demikian pula blokir suatu tahap yang memiliki masa berlaku, seperti blokir satu hari dari honeypot. Alamat privat, loopback, dokumentasi, dan keperluan khusus lainnya tidak pernah dikirim, maupun alamat apa pun di `neverBlock` atau `allowed`; teruskan `isTrustedBot: $trustedBotRule->isVerified(...)` agar crawler tepercaya juga tidak masuk ke daftar.
- `run()` tidak pernah melempar exception: hasil setiap penyedia menjelaskan apa yang berubah dan—jika gagal—alasannya, dengan kredensial disensor. Tidak ada satu pun proses ini yang berjalan di jalur permintaan, sehingga gangguan di edge tidak pernah memperlambat situs Anda.
- Jalankan satu sinkronisasi pada satu waktu untuk setiap daftar.

### IP klien asli di balik edge

Di balik edge, bangun objek pengunjung dengan `VisitorFactory::forEdge(TrustedEdge::Cloudflare, proxies: [...])` (atau `Aws`, `Google`, `Azure`) alih-alih trusted proxies di atas. Metode ini hanya membaca header milik edge ketika koneksi benar-benar berasal dari rentang yang diterbitkan edge atau proxy yang Anda daftarkan; lihat [Firewall edge](edge-firewalls.md) untuk header dan rentang tiap preset. Rentang bawaan sudah disertakan bersama Shieldon. Untuk menggunakan yang lebih baru, teruskan `EdgeRanges::load($edge, $directory)` sebagai argumen `ranges`-nya, yang dibaca dari file yang telah diperbarui; `EdgeRanges::write()` menulis file tersebut (secara atomik), demikian juga `php artisan shieldon:edge-ranges --path=<dir>` jika Laravel tersedia. File disimpan per server: perbarui di masing-masing server, atau simpan direktorinya di penyimpanan bersama ([Berjalan di beberapa server](several-servers.md)).

## WordPress

Jalankan kode yang sama dari must-use plugin (`wp-content/mu-plugins/shieldon.php`), sehingga berjalan sebelum plugin dan tema lainnya. Bangun koneksi `PDO` dari `DB_HOST`, `DB_NAME`, `DB_USER`, dan `DB_PASSWORD`, teruskan `$wpdb->prefix.'shieldon_'` sebagai awalan tabel, buat tabel saat aktivasi plugin, dan kecualikan `wp-admin` serta `wp-cron.php` jika halaman login Anda tidak boleh pernah ditantang. Gunakan `wp_die()` beserta kode status alih-alih `exit` untuk menampilkan halaman sesuai gaya situs. Untuk peringatan, teruskan nama situs, zona waktu, dan terjemahan ke `AlertComposer`. WordPress menyimpan nama situs dalam format HTML-escaped ("Terry&#039;s Blog"), sedangkan peringatan adalah teks biasa, jadi decode terlebih dahulu. Firewall berjalan sebelum `init`, yaitu saat WordPress 6.7 dan yang lebih baru memperingatkan soal memuat terjemahan dan mungkin belum menyediakannya, jadi teruskan terjemahan sebagai closure yang dipanggil saat peringatan ditulis, dan biarkan berbahasa Inggris hingga `init` selesai dijalankan:

```php
new AlertComposer(
    wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
    wp_timezone(),
    fn (): array => did_action('init') === 0 ? [] : [
        'subject.ban_escalated' => __(':app: :ip is now banned for good', 'my-plugin'),
        'subject.temporary_ban' => __(':app: :ip is banned for a while', 'my-plugin'),
        // ...
    ],
);
```

Blokir yang dibuat firewall saat memeriksa permintaan terjadi sebelum `init`, sehingga peringatannya berbahasa Inggris; blokir manual dari layar admin Anda dan ringkasan yang dikirim dari WP-Cron akan diterjemahkan.

### Ringkasan peringatan dari WP-Cron

Panggil `$alerts->flush()` dari event WP-Cron dengan interval kustom yang tidak lebih lama dari jendela pembatas (throttle window), dengan `$alerts` yang dibangun menggunakan kode yang sama seperti saat tampilan halaman (store, `window`, `scope`, dan `kinds` yang sama). WP-Cron berjalan ketika ada kunjungan halaman, sehingga pada situs yang sepi, ringkasan dapat datang terlambat; ringkasan yang menunggu lebih lama dari `lookback` milik pembatas (satu jam secara default) akan dibuang, jadi naikkan nilainya, atau jalankan `wp-cron.php` dari cron sistem jika situs Anda bisa melewati waktu selama itu tanpa satu pun kunjungan.

## Lihat juga

- [Cara kerjanya](how-it-works.md): tahap pemeriksaan dan putusan.
- [Pengembangan lanjutan](extending.md): tahap pemeriksaan Anda sendiri.
- [Berjalan di beberapa server](several-servers.md).
