# Honeypot

[Tất cả tài liệu](README.md)

Các trình quét thường trích xuất các endpoint API từ mã nguồn script của trang web rồi gửi yêu cầu thử chúng. Honeypot tạo sẵn một vài endpoint cho chúng tìm thấy: các URL mồi nhử trông giống như endpoint thanh toán, đơn hàng và tài khoản, được giấu trong tệp JavaScript đã build của bạn, mà không một người dùng thực nào từng truy cập. Trang này trình bày điều gì xảy ra khi một URL như vậy bị gọi, các trường hợp từ chối nhưng không cấm, cách thiết lập bẫy bằng plugin Vite, và cách duy trì hoạt động của chúng. Nếu không dùng Laravel, xem [Không dùng Laravel](without-laravel.md).

![Honeypot: shieldon:honeypot generate ghi các đường dẫn mồi nhử vào shieldon-honeypot.json; plugin Vite rải mã mồi nhử vào các chunk JavaScript đã build; trình quét yêu cầu URL mồi nhử sẽ bị từ chối và cấm, trong khi yêu cầu cross-site từ trình duyệt bị từ chối và ghi nhật ký nhưng mặc định không bị cấm.](../../images/honeypot.svg)

## Tác dụng của một bẫy

Mọi yêu cầu tới một đường dẫn bẫy, với bất kỳ phương thức nào, đều bị từ chối và địa chỉ IP đó bị cấm trong `honeypot.ban_seconds` (một ngày; đặt `0` hoặc `null` để cấm vĩnh viễn, đồng thời đẩy lệnh cấm lên [tường lửa biên](edge-firewalls.md); lệnh cấm có thời hạn chỉ lưu trong ứng dụng). Yêu cầu bị ghi nhật ký với lý do `honeypot` và phát [cảnh báo](alerts.md) với sự kiện `honeypot_ban`. Thời lượng lệnh cấm có thể thay đổi ngay khi đang chạy trên thẻ của bước này tại trang [Thành phần quy tắc](rule-components.md).

## Các lượt truy cập không bị cấm

Một số lượt truy cập sẽ bị từ chối nhưng không bị cấm, để không ai có thể lợi dụng honeypot chống lại chính khách truy cập của bạn:

- Yêu cầu từ trình duyệt không phải do script của chính trang web gọi qua fetch: chỉ những yêu cầu có `Sec-Fetch-Site` là `same-origin` (hoặc `none`), `Sec-Fetch-Dest` là `empty`, `Sec-Fetch-Mode` là `cors` (hoặc `same-origin`) và không có `Sec-Purpose` mới bị cấm. Thẻ `<img>` trên một trang web khác trỏ vào bẫy, một liên kết dẫn tới bẫy, hay `<a ping>` hoặc `<link rel=prefetch>` trong HTML do người dùng đăng lên sẽ không làm ai bị cấm. Một yêu cầu không gửi kèm bất kỳ header nào trong số này (trình quét, script tự động, client dòng lệnh) sẽ bị cấm, trừ khi nó gửi `Sec-Purpose` (tính năng prefetch hoặc prerender).

  Các header này chỉ là khai báo từ phía client: một trình quét cố tình gửi kèm `Sec-Fetch-Site: cross-site` trong mọi yêu cầu sẽ thoát khỏi lệnh cấm. Từng yêu cầu của nó tới bẫy vẫn bị từ chối và ghi nhật ký, nhưng địa chỉ IP của nó không bị cấm trên toàn trang web. Để vẫn cấm nó, hãy bật `honeypot.ban_cross_site` (tùy chọn *Ban requests made for other sites* trong bảng quản trị, mặc định tắt): khi đó yêu cầu có `Sec-Fetch-Site: cross-site` hoặc `same-site` cũng sẽ bị cấm bất kể các header khác là gì. Cái giá phải trả là nguy cơ mà chế độ mặc định ngăn chặn: bất kỳ trang web nào khách truy cập của bạn mở đều có thể nhúng đường dẫn bẫy vào thẻ `<img>` để khiến họ bị cấm. Vì bẫy được giấu trong script của bạn, một trang bên ngoài phải đọc bundle của bạn mới tìm thấy nó; xem [Cấm yêu cầu gửi từ trang khác](cross-site-bans.md).
- Địa chỉ nội bộ (loopback, mạng riêng tư, CGNAT). Phía sau một proxy mà `TrustProxies` chưa tin cậy, mọi client đều trông giống địa chỉ của proxy; cấm nó sẽ cấm toàn bộ mọi người. Hãy cấu hình tin cậy proxy trước; `shieldon:doctor` sẽ cảnh báo nếu mọi địa chỉ đều được tin cậy, vì khi đó một header `X-Forwarded-For` giả mạo có thể khiến bất kỳ địa chỉ nào bị cấm trên máy chủ có thể truy cập trực tiếp không qua proxy.

## Thiết lập

1. Tạo tệp bẫy và commit nó cùng mã nguồn ứng dụng:

   ```bash
   php artisan shieldon:honeypot generate            # 12 traps, the keywords in shieldon.honeypot
   php artisan shieldon:honeypot generate --count=20 --keyword=paypal --keyword=invoice
   ```

   Lệnh này ghi ra `shieldon-honeypot.json` (`shieldon.honeypot.file`, `SHIELDON_HONEYPOT_FILE`) chứa các đường dẫn như `/api/v2/payments/paypal/capture/8f3a1c` hoặc `/billing/invoices/2210984/pdf`. Những đường dẫn mà một route của ứng dụng, bảng quản trị hay biểu mẫu thử thách đã sử dụng sẽ không bao giờ được sinh ra. `shieldon.honeypot.count` và `shieldon.honeypot.keywords` lưu các giá trị mặc định.

2. Thêm plugin Vite, plugin này sẽ đọc tệp khi bạn build:

   ```js
   // vite.config.js
   import honeypot from './vendor/shieldon/shieldon/resources/vite/honeypot.js';

   export default defineConfig({
       plugins: [laravel({ /* ... */ }), honeypot()],
   });
   ```

   Plugin chèn các đoạn mã có chứa tên các bẫy (bản đồ endpoint, bảng route, hàm hỗ trợ request) vào phần đầu, giữa và cuối của chunk JavaScript đầu tiên, ở giữa và cuối cùng, sau bước minify. Các đoạn mã này không bao giờ được gọi: chúng không chạy gì và không gửi yêu cầu nào. Source map vẫn giữ nguyên độ chính xác; CSS và các tệp khác không bị đụng tới, cũng như bundle phía máy chủ (SSR). Hãy khai báo plugin này trước các plugin tính mã băm hoặc liệt kê tệp đã build (như subresource integrity hay precache manifest của PWA) để chúng nhận được mã nguồn cuối cùng. Plugin không làm gì dưới `vite dev`, và không cần cài thêm gói npm nào.

   | Tùy chọn | Tác dụng |
   |---|---|
   | `file` | Đường dẫn tới tệp bẫy, tính từ thư mục chứa tệp cấu hình Vite (`shieldon-honeypot.json`). |
   | `base` | Đường dẫn gốc của ứng dụng chạy trong thư mục con, ví dụ `'/shop'`, được ghép trước mỗi bẫy. |
   | `positions` | Vị trí chèn mã trong một chunk (`['start', 'middle', 'end']`). |
   | `chunks` | Bộ lọc các chunk được chọn để chèn. |
   | `missing` | `'warn'` (mặc định), `'error'` hoặc `'ignore'` khi không tìm thấy tệp bẫy. |
   | `enabled` | Đặt `false` để tắt plugin. |

3. Triển khai ứng dụng cùng tệp bẫy. Service provider tự động định tuyến từng bẫy đi qua tường lửa, nên bẫy vẫn bị bắt ngay cả khi middleware `shieldon` chỉ gắn cho nhóm `web`. Hãy chạy `php artisan route:cache` trên môi trường production: nếu không, mỗi yêu cầu đều phải đọc tệp bẫy và đăng ký các route của nó (lệnh doctor sẽ cảnh báo). Hãy cache lại route sau khi thay tệp bẫy mới; dưới Octane, cần khởi động lại các worker. Khi chạy trên [nhiều máy chủ](several-servers.md), tệp này cần được triển khai đồng bộ cùng mã nguồn trên từng máy.

### Khi không dùng Vite

`php artisan shieldon:honeypot list --json` in ra danh sách đường dẫn ở dạng JSON để quy trình build của bạn tự đưa vào script theo cách bạn muốn: dưới dạng những chuỗi mà bất kỳ trình quét nào đọc script cũng sẽ nhận nhầm là các endpoint. Bản thân tệp này là JSON thuần túy, nên bạn cũng có thể tự sửa các đường dẫn bằng tay (`shieldon:doctor` sẽ báo nếu tệp không còn đọc được).

### Ziggy và Wayfinder

Các route bẫy không có tên (unnamed), nên `@routes` của Ziggy và tính năng route có tên của Wayfinder không bao giờ liệt kê chúng ra trang web; thay vào đó chúng được đánh dấu bằng route default `_shieldon_trap`. Nếu có công cụ nào của bạn liệt kê đường dẫn của mọi route, hãy loại bỏ các route mang thuộc tính default đó. Wayfinder cũng tạo ra một tệp action cho mỗi controller, trong đó tệp của `HoneypotController` chứa các đường dẫn bẫy dưới một cái tên rất dễ lộ: tuyệt đối không import tệp đó (cũng như tệp barrel của namespace `Shieldon`), hoặc xóa `resources/js/actions/Shieldon` sau khi chạy `php artisan wayfinder:generate`.

## Quản lý các bẫy

`shieldon:honeypot list` hiển thị danh sách các bẫy; `shieldon:honeypot check` báo lỗi nếu có route nào của ứng dụng trùng với một bẫy kể từ khi tạo; `shieldon:doctor` cho biết hiện có bao nhiêu bẫy, hoặc báo honeypot chưa được thiết lập. Để xoay vòng bộ bẫy mới, hãy chạy `generate --force`, build lại giao diện front-end và triển khai cả hai cùng lúc. Bước kiểm tra đọc tệp bẫy mới hoặc vừa sửa ngay ở yêu cầu tiếp theo, nhưng nếu route đang được cache thì các route bẫy vẫn là bản cũ cho đến khi bạn chạy lại `php artisan route:cache` (và khởi động lại worker của Octane).

Laravel khớp route có phân biệt chữ hoa chữ thường, nên yêu cầu `/API/V2/...` tới một bẫy `/api/v2/...` chỉ đi qua tường lửa khi middleware `shieldon` chạy trên mọi yêu cầu; nếu không nó sẽ trả về 404 như mọi đường dẫn không tồn tại khác. Các route bẫy vẫn được đăng ký ngay cả khi bước kiểm tra đang tắt, và khi đó sẽ trả về 404.

## Vị trí trong thứ tự kiểm tra

`HoneypotRule` nằm sẵn trong `shieldon.stages` và bật mặc định; khi không có tệp bẫy, nó không làm gì ngoài một lệnh `stat()` trên mỗi yêu cầu. Hãy giữ nó bên dưới quy tắc IP, quy tắc lưu trữ và trình thu thập dữ liệu đáng tin cậy, đúng như mặc định (nếu không, bộ [kiểm tra thứ tự](rule-components.md) sẽ cảnh báo): nhờ vậy địa chỉ được cho phép và trình thu thập dữ liệu đáng tin cậy — vốn có khả năng render script và lần theo URL tìm thấy — sẽ bỏ qua bước này.

Một client mạo nhận user agent của trình thu thập dữ liệu mà bước trình thu thập dữ liệu đáng tin cậy không thể xác minh (do hết ngân sách tra cứu hoặc DNS lỗi) sẽ bị cấm tối đa 10 phút; nếu bước đó tắt, nằm bên dưới honeypot hoặc đặt `deny_impostors` là `false`, thì không có gì kiểm tra danh tính đó và nó bị cấm như mọi client khác. Khách truy cập vốn đang trong thời gian cấm tạm thời sẽ nhận trang thử thách khi vào bẫy giống như trên mọi trang khác: lệnh cấm của honeypot chỉ áp dụng sau lệnh cấm tạm thời. Hãy thêm các hệ thống giám sát và công cụ quét bảo mật của chính bạn vào danh sách cho phép trước khi chạy kiểm tra trang web.

## Xem thêm

- [Probe quét lỗ hổng](scanner-probes.md): bước còn lại chuyên cấm theo các URL mà không người dùng nào truy cập.
- [Cấm yêu cầu gửi từ trang khác](cross-site-bans.md).
- [Lệnh Artisan](artisan.md): `shieldon:honeypot`.
