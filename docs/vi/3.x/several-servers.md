# Chạy trên nhiều máy chủ

[Tất cả tài liệu](README.md)

Shieldon hoạt động giống hệt nhau trên một máy chủ cũng như trên nhiều máy
chủ ứng dụng, VM hoặc container đứng sau một bộ cân bằng tải, miễn là chúng
dùng chung các trạng thái dưới đây. Trang này liệt kê trạng thái nào nằm ở
đâu, những gì bắt buộc phải dùng chung, những gì sẽ hỏng nếu không dùng chung,
và cách chạy queue worker, bộ lập lịch cũng như proxy tin cậy trên nhiều máy
chủ.

Nếu chỉ chạy một máy chủ thì không cần làm gì trong số này: các thiết lập
mặc định đã hoạt động ổn định, và `php artisan shieldon:doctor` chỉ cảnh báo
(không bao giờ báo lỗi) về những gì sẽ hỏng khi có thêm máy chủ thứ hai.

## Tóm tắt nhanh

Phía sau một bộ cân bằng tải, mọi máy chủ phải dùng chung một cơ sở dữ liệu,
một kho cache hỗ trợ khóa nguyên tử (`redis`, `memcached`, `database` hoặc
`dynamodb`) cho bộ đếm, cache cài đặt và khóa đồng bộ biên, cùng một giá trị
`APP_KEY`. Nếu không, mỗi máy chủ sẽ tự đếm riêng và một client rải yêu cầu
qua các máy chủ có thể lách qua các giới hạn. Hãy chạy các lệnh theo lịch với
`->onOneServer()`.

Các cài đặt, thứ tự pipeline và các thành phần tạo trong bảng điều khiển được
lưu cache trong `settings.cache_store` và được làm mới khi thay đổi: với một
kho cache dùng chung cho mọi máy chủ, yêu cầu tiếp theo sẽ thấy ngay thay
đổi; với cache riêng từng máy chủ (`file`, `array`), hoặc trong lúc triển
khai cuốn chiếu (rolling deploy) vẫn còn tiến trình chạy mã cũ, một máy chủ
có thể trễ tối đa một khoảng `settings.cache_ttl`.

## Trạng thái nào nằm ở đâu

| Trạng thái | Nơi lưu (Laravel) | Được chia sẻ qua |
|---|---|---|
| Quy tắc (lệnh chặn, cho phép, chặn tạm thời và các lần thử để nâng cấp mức chặn) | cơ sở dữ liệu, `shieldon_rules` | cơ sở dữ liệu |
| Nhật ký | cơ sở dữ liệu, `shieldon_logs` (ghi bởi một job xếp hàng) | cơ sở dữ liệu |
| Cài đặt sửa trong bảng điều khiển, thứ tự pipeline và các công tắc | cơ sở dữ liệu, `shieldon_settings`, lưu cache trong `shieldon.settings.cache_store` | cơ sở dữ liệu; kho cache để thay đổi tới mọi máy chủ ngay lập tức |
| Thành phần tạo trong bảng điều khiển | cơ sở dữ liệu, `shieldon_components`, lưu cache giống như cài đặt | cơ sở dữ liệu; kho cache |
| Tài khoản bảng điều khiển, nhật ký kiểm toán, API key, yêu cầu chờ phê duyệt | cơ sở dữ liệu, `shieldon_users`, `shieldon_audit`, `shieldon_api_keys`, `shieldon_approvals` | cơ sở dữ liệu |
| Logo bảng điều khiển, các dải mạng biên đã làm mới | cơ sở dữ liệu, `shieldon_files` (các dải mạng được cache giống cài đặt) | cơ sở dữ liệu |
| Trạng thái đồng bộ biên (lần chạy cuối, các mục đang giữ) | cơ sở dữ liệu, `shieldon_edge_syncs`, `shieldon_edge_entries` | cơ sở dữ liệu |
| Bộ đếm bộ lọc (tần suất, cookie, referer, đa phiên), số lượt thăm dò đếm trước khi chặn, nhóm giới hạn phiên, token CAPTCHA đã dùng, giới hạn lần trượt của slider, hạn mức tra cứu crawler tin cậy, điều tiết cảnh báo | kho cache `shieldon.counters.cache_store` (`CounterStore`) | kho cache |
| Kết quả DNS cho các quy tắc crawler tin cậy và rDNS | kho cache `shieldon.dns.cache_store` | không cần chia sẻ: cache riêng từng máy chủ chỉ tra cứu lại |
| Khóa đồng bộ biên | kho cache `shieldon.edge.lock_store` | kho cache |
| Khóa bảo vệ khi thay đổi pipeline và yêu cầu phê duyệt | kho cache `shieldon.settings.cache_store` | kho cache |
| Session ID (các bộ lọc đa phiên và giới hạn phiên đếm theo ID này) | cookie session của người truy cập, mã hóa bằng `APP_KEY`; số đếm nằm trong kho đếm | cùng `APP_KEY` trên mọi máy chủ (bất kỳ session driver nào) |
| Token CAPTCHA | biểu mẫu của người truy cập, ký bằng `APP_KEY` (hoặc `SHIELDON_CAPTCHA_SECRET`) | cùng khóa trên mọi máy chủ |
| Bản sao thu phóng của ảnh nền slider | `shieldon.captcha.drivers.slider.cache_path`, trên đĩa riêng của từng máy chủ | không cần chia sẻ: mỗi máy chủ tự giải mã ảnh một lần |
| Tệp bẫy honeypot | `shieldon.honeypot.file`, commit cùng ứng dụng; các route của nó trong route cache | quá trình deploy: mọi máy chủ nhận cùng tệp, và chạy `route:cache` cùng với nó |

[Trang Hệ thống](admin-panel.md) của bảng điều khiển hiển thị các hàng đầu
tiên của bảng trên cho bản cài đặt hiện tại, dưới mục "Where data is kept":
kho cache của bộ đếm và của cài đặt kèm driver của nó, kết nối và bảng cơ
sở dữ liệu cho quy tắc, nhật ký và cài đặt, hoặc lớp được ràng buộc thay thế
cho kho của Shieldon, và cho biết từng mục có được chia sẻ giữa mọi máy chủ
hay không (`file` được đánh dấu là "one server only", `array` là "counts
nothing"). [REST API](api.md) trả về thông tin này dưới trường `storage`
trong `GET /system`.

Các CAPTCHA hình ảnh, proof-of-work và thanh trượt không lưu gì trong
session: token của chúng được ký gắn với IP của người truy cập và đánh dấu là
đã sử dụng trong kho đếm, nên một token do máy chủ này cấp chỉ được máy chủ
khác chấp nhận khi mọi máy chủ có cùng `APP_KEY` (hoặc `secret` của trình
điều khiển dưới `shieldon.captcha.drivers`) và cùng kho đếm. Giới hạn số lần
trượt và các token của slider cũng nằm trong kho đếm, nên chúng hoạt động
xuyên suốt các máy chủ dùng chung kho đó. reCAPTCHA và Turnstile được xác
minh trực tiếp với nhà cung cấp.

Việc vẽ CAPTCHA tiêu tốn CPU trên mỗi trang thử thách, đo trên container
thử nghiệm (PHP 8.4, không có phần mở rộng coverage): khoảng 1.0 ms cho
CAPTCHA hình ảnh, khoảng 3.6 ms cho thanh trượt (hai hình ảnh, trang nặng
khoảng 30 KB), và không tốn gì cho proof of work vì chi phí nằm ở trình
duyệt. Ảnh nền riêng của trang cho slider được giải mã một lần trên mỗi máy
chủ (một tệp PNG 12 MP tốn 95 đến 145 ms và 83 MB), sau đó bản sao đã thu
phóng được đọc từ `slider.cache_path` (`storage/framework/cache/shieldon`,
trên đĩa riêng của từng máy chủ). Xem [Trình điều khiển CAPTCHA](captcha.md).

## Những gì bắt buộc phải dùng chung

- **Một cơ sở dữ liệu** cho mọi máy chủ (kết nối mặc định, hoặc
  `SHIELDON_DB_CONNECTION`). Chỉ chạy migration một lần.
- **Một kho cache có khóa nguyên tử** cho bộ đếm, cache cài đặt và khóa
  đồng bộ biên: `redis`, `memcached` hoặc `database` (và `dynamodb`). Cơ chế
  [khóa nguyên tử](https://laravel.com/docs/12.x/cache#atomic-locks) của
  Laravel và `onOneServer()` yêu cầu mọi máy chủ phải kết nối tới cùng một
  máy chủ cache trung tâm. Trỏ `shieldon.counters.cache_store`,
  `shieldon.settings.cache_store` và `shieldon.edge.lock_store` về kho đó,
  hoặc để chúng là `null` và đặt nó làm kho mặc định (`CACHE_STORE`).
- **Cùng một `APP_KEY`** (và `SHIELDON_CAPTCHA_SECRET` nếu có) trên mọi máy
  chủ. Các bộ lọc phiên (`MultiSessionFilter`, `SessionLimitFilter`) đếm theo
  session ID trong cookie của người truy cập, không bao giờ đọc dữ liệu bên
  trong session, và Laravel luôn giữ một ID hợp lệ từ cookie trên bất kỳ
  máy chủ nào giải mã được nó, ngay cả khi session driver của máy chủ đó
  không chứa dữ liệu cho phiên ấy. Vì thế chúng chỉ cần kho đếm dùng chung
  và cùng một `APP_KEY`, chứ không cần session driver dùng chung hay sticky
  session; ứng dụng của bạn vẫn có thể cần session driver dùng chung cho dữ
  liệu riêng của nó. Chính khóa này cũng dùng để giải mã thông tin xác thực
  biên được lưu trong bảng điều khiển.

## Những gì sẽ hỏng nếu không dùng chung

- **Bộ đếm nằm ở kho `file` (hoặc `array`).** Mỗi máy chủ đếm riêng. Kẻ tấn
  công chia đều yêu cầu qua N máy chủ sẽ gửi được gấp N lần giới hạn trước
  khi bộ lọc kích hoạt; một token CAPTCHA đã dùng trên máy chủ này vẫn được
  chấp nhận lại trên máy chủ khác, và mỗi máy chủ tiêu riêng hạn mức tra cứu
  crawler tin cậy của mình. `array` còn tệ hơn: nó quên sạch sau mỗi yêu cầu,
  nên không có gì kích hoạt ngay cả trên một máy chủ.
- **Cài đặt lưu cache ở kho `file`.** Thay đổi thực hiện trong bảng điều
  khiển chỉ được ghi vào cache của máy chủ đã xử lý yêu cầu đó; các máy chủ
  còn lại giữ cài đặt cũ cho tới khi mục cache của chúng hết hạn
  (`shieldon.settings.cache_ttl`, mặc định một giờ). Đặt `cache_ttl` về 0 để
  đọc thẳng từ bảng trên mỗi yêu cầu, hoặc dùng kho cache chung. Các khóa bảo
  vệ quanh thao tác sửa pipeline và yêu cầu phê duyệt cũng chỉ giữ tác dụng
  trên từng máy chủ riêng lẻ.
- **Khóa đồng bộ biên nằm ở kho `file` hoặc `array`.** Hai máy chủ (hoặc
  với `array`, hai tiến trình) có thể đồng bộ cùng lúc. Trạng thái vẫn hội tụ
  về đúng, nhưng một số nhà cung cấp từ chối các thay đổi đồng thời
  (Cloudflare chỉ cho phép một thao tác hàng loạt tại một thời điểm; AWS WAF
  và Azure kiểm tra lock token).
- **Khác `APP_KEY` trên mỗi máy chủ.** Một máy chủ không giải mã được cookie
  session sẽ tạo một session mới, khiến bộ lọc đa phiên đếm thành một phiên
  khác và bộ lọc giới hạn phiên tính thêm một chỗ ngồi: người truy cập thật
  sẽ bị thử thách hoặc bị đưa vào hàng đợi chờ. Một token CAPTCHA ký trên máy
  chủ này sẽ bị từ chối trên máy chủ khác.

`php artisan shieldon:doctor` cảnh báo về từng kho lưu trữ nêu trên; nhưng
nó không thể biết liệu mọi máy chủ có cùng `APP_KEY` hay không.

## Queue worker

Nhật ký, thông báo và lượt đồng bộ biên sau khi chặn đều là các job xếp
hàng. Hãy chạy worker trên bao nhiêu máy chủ tùy thích, tất cả đều trỏ vào
cùng một kết nối hàng đợi (`redis`, `database`, `sqs`, ...): mỗi job chỉ chạy
một lần, trên bất kỳ worker nào nhận nó. `SendAlertSummaries` và
`SyncEdgeFirewall` tự giành quyền xử lý trong kho đếm và kho khóa dùng
chung, nên hai worker không bao giờ gửi trùng bản tóm tắt hay đồng bộ cùng
lúc. Trên kết nối `sync`, công việc chạy ngay trong yêu cầu trên chính máy
chủ tiếp nhận yêu cầu đó.

## Lập lịch

Chạy bộ lập lịch của Laravel (`php artisan schedule:run` mỗi phút) trên mọi
máy chủ, hoặc chỉ trên một máy chủ. Khi chạy trên nhiều máy chủ, hãy đánh
dấu các tác vụ tác động vào cơ sở dữ liệu dùng chung hoặc một nhà cung cấp
để chúng chỉ chạy một lần cho cả cụm.
[`onOneServer()`](https://laravel.com/docs/12.x/scheduling#running-tasks-on-one-server)
yêu cầu kho cache mặc định phải là `database`, `memcached`, `dynamodb` hoặc
`redis` dùng chung cho mọi máy chủ (hoặc `Schedule::useCache('redis')`):

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();
```

- `shieldon:edge-sync` tự lấy khóa đồng bộ biên, nên một lượt thứ hai lỡ
  khởi chạy vẫn tự bỏ qua (thoát 0); `onOneServer()` ngăn không cho nó khởi
  chạy ngay từ đầu.
- `shieldon:edge-ranges` lưu các dải mạng vào cơ sở dữ liệu (bảng
  `shieldon_files`), nơi mọi máy chủ đều đọc cùng một bản sao, nên chỉ cần
  một máy chủ làm mới là đủ. Mỗi máy chủ thấy bản làm mới ngay lập tức nếu
  kho cache cài đặt được dùng chung, nếu không sẽ thấy khi bản sao cache
  hiện tại hết hạn (`cache_ttl`); một worker chạy dài hạn (Octane) đọc lại
  cache tối đa mỗi phút một lần. Chỉ có `--path`, vốn ghi ra một tệp cho PHP
  thuần, là cục bộ theo từng máy chủ: hãy chạy lệnh đó trên mọi máy chủ,
  hoặc đặt thư mục trên vùng lưu trữ dùng chung.

## Proxy tin cậy phía sau bộ cân bằng tải và biên

Địa chỉ của client phải được giữ nguyên qua mọi chặng:

- **Chỉ có bộ cân bằng tải.** Cấu hình `TrustProxies` của Laravel với địa
  chỉ hoặc subnet của bộ cân bằng tải; Shieldon đọc từ `Request::ip()`.
- **Có biên (Cloudflare, CloudFront, Google, Azure Front Door) đứng trước bộ
  cân bằng tải.** Đặt `SHIELDON_TRUSTED_PROXY_PRESET` theo tên biên và liệt
  kê subnet của bộ cân bằng tải vào `shieldon.trusted_proxies.proxies`: khi
  đó Shieldon tin cậy cả các dải của biên lẫn bộ cân bằng tải của bạn, và
  lần ngược `X-Forwarded-For` từ bên phải qua cả hai lớp. Xem
  [Tường lửa biên](edge-firewalls.md).
- Hãy cấu hình `TrustProxies` cho phần còn lại của ứng dụng nữa, và chỉ cho
  phép truy cập vào các máy chủ qua bộ cân bằng tải, nếu không một client có
  thể kết nối thẳng và tự điền bất kỳ địa chỉ nào nó muốn vào các header.
- Đưa địa chỉ của các máy chủ, bộ cân bằng tải và NAT gateway vào
  `shieldon.edge.never_block` và danh sách IP cho phép, để chúng không bao
  giờ bị đẩy lên biên hoặc bị chặn.

## Khi không dùng Laravel

Các quy tắc tương tự cũng áp dụng cho một trang web PHP thuần:

- Lưu các quy tắc, nhật ký, cài đặt và trạng thái đồng bộ biên trong cùng
  một cơ sở dữ liệu thông qua các kho PDO (`PdoRuleRepository`,
  `PdoLogRepository`, `PdoSettingsRepository`, `PdoEdgeStateRepository`).
- Giữ bộ đếm trong một kho dùng chung cho mọi máy chủ: `PdoCounterStore` trên
  cùng cơ sở dữ liệu đó (có tính nguyên tử), hoặc `SimpleCacheCounterStore`
  trên một cache PSR-16 dùng chung như Redis (đọc-rồi-ghi, nên các yêu cầu
  đua tranh nhau có thể làm mất một lượt đếm). Một cache riêng từng máy chủ
  (APCu, tệp) sẽ đếm tách rời trên từng máy chủ, như đã nêu ở trên.
- Cấp cùng một khóa bí mật cho `ImageCaptcha`, `ProofOfWorkCaptcha` hoặc
  `SliderCaptcha` trên mọi máy chủ.
- Chạy `EdgeSync` và `PruneExpired` từ cron trên một máy chủ duy nhất, hoặc
  tự bao bọc chúng bằng một khóa riêng.
- `EdgeRanges::load($edge, $directory)` đọc các tệp trên đĩa cục bộ: hãy làm
  mới chúng trên mọi máy chủ (`EdgeRanges::write()`), hoặc giữ thư mục đó
  trên vùng lưu trữ dùng chung. `EdgeRanges::toArray()` và `fromArray()` cho
  phép bạn tự lưu các dải đã làm mới vào một kho lưu trữ riêng thay thế.

## Xem thêm

- [Cài đặt](installation.md).
- [Không dùng Laravel](without-laravel.md).
