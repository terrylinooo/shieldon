# Pengembangan lanjutan

[Semua dokumentasi](README.md)

Shieldon dirancang agar dapat diperluas pada beberapa titik yang jelas. Halaman ini membahas cara menulis tahap pemeriksaan Anda sendiri dan mendeskripsikannya untuk panel, meminta pemblokiran dari suatu tahap, menambahkan driver CAPTCHA, menambahkan pengaturan yang dapat diubah di panel, serta mengganti store penghitung atau notifikasi peringatan.

## Tahap pemeriksaan Anda sendiri

Implementasikan `Shieldon\Core\Inspection\Stage` lalu tambahkan kelas tersebut ke `shieldon.stages`; kelas ini di-resolve dari container, sehingga konstruktornya dapat meminta apa pun yang dapat dibangun Laravel, dan hanya dibuat saat diaktifkan. Implementasikan juga `Resettable` jika tahap tersebut menghitung per pengunjung, agar CAPTCHA yang berhasil diselesaikan memulai ulang hitungannya. Berikan putusannya `Reason::CustomRule` dan jelaskan aturan mana yang cocok pada detailnya: log dan panel akan menampilkan keduanya, sementara alasan bawaan tetap dikhususkan untuk tahap bawaan.

Tahap ini akan muncul di halaman [Komponen aturan](rule-components.md) dengan nama kelasnya, dapat dipindahkan serta dinonaktifkan di sana, dan tidak pernah dinilai oleh pemeriksaan urutan.

```php
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

final class BlockWpLoginProbes implements Stage
{
    public function inspect(Visitor $visitor): ?Verdict
    {
        return str_starts_with($visitor->path, '/wp-login.php')
            ? Verdict::deny(Reason::CustomRule, 'probe for WordPress')
            : null;
    }
}
```

Kembalikan `null` untuk membiarkan tahap berikutnya yang memutuskan. Jika tidak ada tahap yang memutuskan, putusan pipeline adalah `Verdict::undecided()`, yang tindakannya adalah `Allow`: uji suatu putusan dengan `isAllowed()` atau properti `action`-nya, jangan pernah membandingkannya dengan `Verdict::allow()`.

### Mendeskripsikan tahap Anda

Untuk memberinya nama, deskripsi, opsi, dan jenis putusannya, implementasikan `DescribedStage` sebagai gantinya: metode statis `describe()` dibaca tanpa membangun objek tahapnya, sehingga tahap yang nonaktif tidak memakan biaya apa pun. ID-nya adalah pengenal yang digunakan dalam urutan tersimpan (huruf kecil di awal, diikuti huruf kecil, angka, `_`, `.`, dan `-`, maksimal 64 karakter), jadi pertahankan ID tersebut setelah dirilis; [pemeriksaan urutan](rule-components.md) menilai tahap berdasarkan jenis, putusan, dan biayanya.

```php
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

final class BlockCountries implements DescribedStage
{
    public function __construct(private GeoIp $geo) {}

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'app.countries',
            name: 'Countries',
            description: 'Denies requests from the blocked countries. One GeoIP lookup in memory.',
            kind: StageKind::Rule,
            verdicts: [Action::Deny],
            cost: StageCost::Memory,
            settings: ['app.countries.'],
            translations: ['zh_TW' => ['name' => '國家']],
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        $country = $this->geo->country($visitor->ip);

        return in_array($country, $this->geo->blocked(), true)
            ? Verdict::deny(Reason::CustomRule, 'country '.$country)
            : null;
    }
}
```

`settings` mencantumkan awalan kunci dari pengaturan yang menjadi opsinya (tambahkan dengan [`SettingsSchema` Anda sendiri](#pengaturan-anda-sendiri)): opsi tersebut akan berpindah dari halaman Pengaturan ke kartu tahap ini.

### Meminta pemblokiran

Sebuah tahap dapat meminta firewall untuk memblokir pengunjung, seperti yang dilakukan honeypot dan probe pemindai: kembalikan `Verdict::deny($reason, ban: BanRequest::for(3600))` (atau `BanRequest::forGood()`), dan deskripsikan tahap dengan `bans: true` agar pemeriksaan urutan memberi peringatan apabila dijalankan di atas tahap yang meloloskan pengunjung. `BanRequest::for(3600)->waitingFor(3, 600)` menunggu permintaan ketiga semacam itu dari alamat tersebut dalam 600 detik, yang dihitung di store penghitung. Alamat internal tidak pernah diblokir. Pemblokiran ini memicu [peringatan](alerts.md) sebagai `stage_ban`; pemblokiran permanen dikirim ke [firewall edge](edge-firewalls.md). Di luar Laravel, berikan `RequestedBans` ke `Firewall`; lihat [Tanpa Laravel](without-laravel.md).

## CAPTCHA Anda sendiri

Implementasikan `Shieldon\Core\Captcha\CaptchaInterface`, daftarkan, lalu pilih melalui `shieldon.captcha.driver`:

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

Driver yang formulirnya memerlukan gaya CSS juga mengimplementasikan `HasStyles`; tata letak tantangan akan menyisipkan gaya tersebut ke dalam tag `<style>`-nya (lihat [Konfigurasi](configuration.md)).

## Pengaturan Anda sendiri

Ikat (bind) sebuah `SettingsSchema` dengan kunci tambahan agar opsi Anda sendiri dapat diubah di dalam panel:

```php
SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))
```

## Store dan saluran lainnya

- Ikat `Shieldon\Core\Contracts\CounterStore` Anda sendiri untuk menyimpan penghitung di tempat lain. Repositori aturan, log, dan pengaturan diikat dengan cara yang sama (`RuleRepository`, `LogRepository`, `SettingsRepository`), masing-masing hanya jika belum terikat sebelumnya.
- Atur `shieldon.notifications.notification` ke subkelas `Shieldon\Laravel\Notifications\FirewallAlert` untuk mengirim peringatan melalui saluran notifikasi apa pun; lihat [Peringatan](alerts.md).

## Lihat juga

- [Cara kerjanya](how-it-works.md): pipeline yang diikuti tahap Anda.
- [Tanpa Laravel](without-laravel.md): membangun pipeline sendiri.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md): desain arsitektur, bagi kontributor.
