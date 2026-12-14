# Mở rộng

[Tất cả tài liệu](README.md)

Shieldon được thiết kế để mở rộng tại một số điểm quen thuộc. Trang này
hướng dẫn cách viết một giai đoạn (stage) của riêng bạn và mô tả nó cho bảng quản trị,
cách yêu cầu cấm từ một giai đoạn, thêm trình điều khiển CAPTCHA, thêm cài đặt
mà bảng quản trị có thể chỉnh sửa, và thay thế kho bộ đếm hoặc thông báo
cảnh báo.

## Giai đoạn của riêng bạn

Triển khai `Shieldon\Core\Inspection\Stage` và thêm lớp đó vào
`shieldon.stages`; nó được giải quyết (resolve) từ container, vì vậy hàm khởi tạo của nó
có thể yêu cầu bất cứ thứ gì Laravel khởi tạo được, và chỉ được khởi tạo khi đang bật.
Hãy triển khai thêm `Resettable` nếu giai đoạn có đếm theo từng khách truy cập, để khi vượt qua CAPTCHA
bộ đếm của nó được đặt lại từ đầu. Gán `Reason::CustomRule` cho các phán quyết của nó và ghi rõ
quy tắc nào đã khớp trong phần chi tiết: nhật ký và bảng quản trị hiển thị cả hai, còn
các lý do dựng sẵn dành cho các giai đoạn dựng sẵn.

Giai đoạn này hiển thị trên trang [Thành phần quy tắc](rule-components.md) dưới tên
lớp của nó, có thể di chuyển vị trí và bật/tắt tại đó, và không bao giờ bị đánh giá bởi
bộ kiểm tra thứ tự.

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

Trả về `null` để nhường giai đoạn tiếp theo quyết định. Khi không có giai đoạn nào quyết định,
phán quyết của pipeline là `Verdict::undecided()`, với hành động là `Allow`:
luôn kiểm tra phán quyết bằng `isAllowed()` hoặc thuộc tính `action` của nó, không bao giờ so sánh trực tiếp
với `Verdict::allow()`.

### Mô tả giai đoạn của bạn

Để cấp cho giai đoạn một tên gọi, mô tả, các tùy chọn và loại quyết định của nó,
hãy triển khai `DescribedStage` thay thế: phương thức tĩnh `describe()` của nó được đọc
mà không cần khởi tạo giai đoạn, nên một giai đoạn đang tắt không tốn chi phí nào. Giá trị `id`
là tên mà thứ tự đã lưu tham chiếu tới (bắt đầu bằng chữ cái thường, theo sau là chữ cái
thường, chữ số, `_`, `.` và `-`, tối đa 64 ký tự), vì vậy hãy giữ nguyên khi đã phát hành;
[bộ kiểm tra thứ tự](rule-components.md) đánh giá giai đoạn dựa trên
loại (`kind`), phán quyết (`verdicts`) và chi phí (`cost`) của nó.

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

`settings` liệt kê các tiền tố khóa của những cài đặt đóng vai trò là tùy chọn của nó
(thêm chúng bằng [`SettingsSchema` của riêng bạn](#cài-đặt-của-riêng-bạn)): chúng
sẽ chuyển từ trang Cài đặt sang thẻ của giai đoạn đó.

### Yêu cầu một lệnh cấm

Một giai đoạn có thể yêu cầu tường lửa cấm khách truy cập, giống như honeypot và
đầu dò quét thực hiện: trả về
`Verdict::deny($reason, ban: BanRequest::for(3600))` (hoặc
`BanRequest::forGood()`), và mô tả nó với `bans: true` để bộ kiểm tra thứ tự
cảnh báo khi nó chạy phía trên một giai đoạn cho phép khách truy cập đi qua.
`BanRequest::for(3600)->waitingFor(3, 600)` chờ đến yêu cầu thứ ba như vậy
từ địa chỉ đó trong vòng 600 giây, được đếm trong kho bộ đếm.
Địa chỉ nội bộ không bao giờ bị cấm. Lệnh cấm được
[gửi cảnh báo](alerts.md) dưới dạng `stage_ban`; lệnh cấm vĩnh viễn được đẩy lên các
[tường lửa biên](edge-firewalls.md). Ngoài Laravel, hãy truyền cho
`Firewall` một `RequestedBans`; xem
[Không dùng Laravel](without-laravel.md).

## CAPTCHA của riêng bạn

Triển khai `Shieldon\Core\Captcha\CaptchaInterface`, đăng ký nó và
chọn nó bằng `shieldon.captcha.driver`:

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

Một trình điều khiển có biểu mẫu cần CSS riêng cũng triển khai thêm `HasStyles`;
bố cục thử thách sẽ chèn chúng vào thẻ `<style>` của nó (xem
[Cấu hình](configuration.md)).

## Cài đặt của riêng bạn

Bind một `SettingsSchema` với các khóa bổ sung để làm cho tùy chọn của riêng bạn có thể chỉnh sửa
trong bảng quản trị:

```php
SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))
```

## Các kho lưu trữ và kênh khác

- Bind `Shieldon\Core\Contracts\CounterStore` của riêng bạn để lưu bộ đếm
  ở nơi khác. Các repository quy tắc, nhật ký và cài đặt được bind theo cách tương tự
  (`RuleRepository`, `LogRepository`, `SettingsRepository`), mỗi thành phần
  chỉ bind nếu chưa được bind trước đó.
- Đặt `shieldon.notifications.notification` thành một lớp con của
  `Shieldon\Laravel\Notifications\FirewallAlert` để gửi cảnh báo qua
  bất kỳ kênh thông báo nào; xem [Cảnh báo](alerts.md).

## Xem thêm

- [Cách hoạt động](how-it-works.md): pipeline mà giai đoạn của bạn tham gia.
- [Không dùng Laravel](without-laravel.md): tự xây dựng pipeline.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md): thiết kế kiến trúc, dành cho người đóng góp mã nguồn.
