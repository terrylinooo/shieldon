# Cảnh báo

[Tất cả tài liệu](README.md)

Shieldon thông báo cho bạn khi chặn một địa chỉ: qua email, trên Slack, trên
Discord hoặc trên Telegram, mà không cần cài thêm gói nào. Trang này hướng dẫn
cách thiết lập các kênh gửi (routes), kiểm tra chúng, chọn sự kiện, cơ chế
chống gửi tràn ngập, và gửi cảnh báo qua các kênh khác. Nếu không dùng
Laravel, xem [Không dùng Laravel](without-laravel.md).

## Thiết lập kênh gửi

Thiết lập các kênh bạn muốn trong `.env` và bỏ qua các kênh còn lại:

```dotenv
SHIELDON_NOTIFY_MAIL=ops@example.com
SHIELDON_NOTIFY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
SHIELDON_NOTIFY_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
SHIELDON_NOTIFY_TELEGRAM_TOKEN=123456789:AAE...
SHIELDON_NOTIFY_TELEGRAM_CHAT_ID=-1001234567890
```

`shieldon.notifications.routes` ánh xạ mỗi kênh với địa chỉ nhận của nó:
`mail` nhận một địa chỉ hoặc một danh sách địa chỉ. Không có thông báo nào
được gửi khi chưa thiết lập kênh nào.

Sau đó gửi một cảnh báo thử nghiệm tới mọi kênh đã cấu hình:

```bash
php artisan shieldon:alert-test
```

Lệnh này gửi ngay lập tức, không qua hàng đợi, và cho biết với từng kênh xem
cảnh báo đã gửi đi được hay chưa hoặc vì sao không gửi được: dịch vụ đích đã
trả lời gì ("Telegram answered with HTTP 400: Bad Request: chat not found")
hoặc thiết lập nào bị sai định dạng. `shieldon:doctor` cũng kiểm tra các kênh
này, nhưng không gửi thử.

## Sự kiện

`notifications.events` liệt kê các sự kiện sẽ kích hoạt cảnh báo:

| Sự kiện | Khi nào |
|---|---|
| `ban_escalated` | Một lệnh chặn tạm thời trở thành vĩnh viễn ([nâng cấp mức chặn](how-it-works.md)). |
| `temporary_ban` | Một người truy cập bị thử thách bị chặn tạm thời; xảy ra thường xuyên trên trang đông người dùng. |
| `manual_ban` | Quản trị viên chặn một địa chỉ. |
| `honeypot_ban` | Một client yêu cầu [URL mồi nhử](honeypot.md) và bị chặn. |
| `probe_ban` | Một client liên tục dò tìm [các đường dẫn trình quét hay thử](scanner-probes.md) và bị chặn; xảy ra thường xuyên trên bất kỳ trang công khai nào. |
| `stage_ban` | Một [tầng của riêng bạn](extending.md) từ chối người truy cập và yêu cầu chặn. |
| `approval_requested` | Một thao tác ghi của API key đang chờ người phê duyệt; xem [Tác nhân AI và MCP](mcp.md). |

Mặc định là `ban_escalated` và `approval_requested`. Trang Cài đặt (Settings)
của bảng điều khiển quản trị có thể thay đổi danh sách này.
`approval_requested` là sự kiện riêng của tích hợp Laravel (Core không có
phê duyệt): service provider tự động thêm nó vào danh sách lựa chọn bất kể
`SettingsSchema` nào đang được ràng buộc, nên trang Settings và
`GET {panel}/api/settings` đều liệt kê nó cùng với các sự kiện còn lại.

## Cách cảnh báo được gửi

- **Chạy qua hàng đợi.** Cảnh báo là các thông báo xếp hàng (queued
  notifications), nên yêu cầu bị chặn không bao giờ phải chờ máy chủ mail hay
  webhook. Một queue worker sẽ gửi chúng, và nếu gửi thất bại thì job sẽ báo
  lỗi để `--tries` của worker thử lại. `notifications.queue` chọn kết nối và
  hàng đợi, và các webhook chờ phản hồi tối đa `notifications.timeout` (5)
  giây.
- **Chống gửi tràn ngập.** Một cảnh báo cho mỗi loại sự kiện trong mỗi cửa sổ
  thời gian, mặc định 10 phút (`SHIELDON_NOTIFY_THROTTLE_WINDOW`, tính bằng
  giây; `null` hoặc `0` sẽ gửi mọi cảnh báo). Các lệnh chặn sau đó trong cùng
  cửa sổ sẽ được đếm lại, và khi cửa sổ kết thúc, một bản tóm tắt duy nhất sẽ
  báo có bao nhiêu lệnh chặn đã diễn ra ("Shop: 37 more temporary bans during
  this period"). Một job trì hoãn sẽ gửi bản tóm tắt này, hoặc lệnh chặn tiếp
  theo thuộc loại đó sẽ gửi nó, tùy điều kiện nào đến trước. Trên kết nối
  hàng đợi `sync` không có job trì hoãn: bản tóm tắt đợi đến lệnh chặn tiếp
  theo cùng loại, và sẽ bị bỏ qua nếu không có lệnh chặn nào xảy ra trong
  khoảng `lookback` (mặc định sáu cửa sổ, tức một giờ). Bộ đếm nằm trong kho
  cache của bộ đếm (`shieldon.counters`), nên mọi worker và máy chủ dùng chung
  kho này đều chia sẻ chung giới hạn. Các cửa sổ chạy theo đồng hồ (10:00,
  10:10, ...), không tính từ lệnh chặn đầu tiên; thay đổi độ dài cửa sổ sẽ bỏ
  các bản tóm tắt đang chờ. Trên SQS, vốn chỉ trì hoãn job được tối đa 15
  phút, hãy giữ độ dài cửa sổ ngắn trong giới hạn đó. `approval_requested`
  không bị điều tiết tần suất, vì mỗi yêu cầu đều đang chờ quyết định.
- **Bí mật.** Các URL webhook và bot token luôn nằm trong `.env`. Thông báo
  được xếp hàng chỉ mang theo con trỏ tới cấu hình, nên chúng không bao giờ
  lọt vào bảng `jobs` hoặc `failed_jobs`, và không bao giờ xuất hiện trong
  thông báo lỗi, nhật ký hay đầu ra của lệnh.
- **Câu chữ.** Nội dung tin nhắn sử dụng `shieldon.notifications.locale`,
  hoặc ngôn ngữ hiện tại của ứng dụng (đi kèm sẵn tiếng Anh, tiếng Trung phồn
  thể, tiếng Trung giản thể và tiếng Nhật; publish bằng `--tag=shieldon-lang`
  để chỉnh sửa). Hãy thiết lập `locale` nếu có middleware chuyển đổi ngôn ngữ
  theo từng người truy cập. Tất cả các kênh đều nhận tin nhắn dạng văn bản thuần.

## Telegram

Tạo một bot bằng @BotFather, thêm bot vào nhóm hoặc kênh (hoặc bắt đầu trò
chuyện với bot), và dùng ID dạng số của cuộc trò chuyện (`-100...` cho nhóm
và kênh) hoặc `@name` của kênh công khai.
`SHIELDON_NOTIFY_TELEGRAM_API_BASE` trỏ tới máy chủ Bot API của riêng bạn.
Telegram không có tùy chọn tắt việc ping khi nhắc tên, nên một `@username`
trong tên ứng dụng của bạn sẽ gửi thông báo tới thành viên đó; Discord thì
không ping ai cả.

## Các kênh khác

Thiết lập `notifications.notification` thành một lớp con của
`Shieldon\Laravel\Notifications\FirewallAlert` có phương thức `to<Channel>()`
của bạn và thêm kênh nhận của nó vào `notifications.routes`. Để thay đổi nội
dung gửi tới Slack, Discord và Telegram, hãy ghi đè phương thức `toAlert()`.

Với mọi nhu cầu khác, mỗi lệnh chặn đều phát ra một sự kiện để bạn lắng nghe;
xem [Lệnh Artisan và facade](artisan.md) và ví dụ [fail2ban](fail2ban.md).

## Xem thêm

- [Cấu hình](configuration.md).
- [Chạy trên nhiều máy chủ](several-servers.md): các queue worker và kho đếm
  dùng chung.
