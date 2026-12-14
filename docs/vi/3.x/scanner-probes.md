# Probe quét lỗ hổng

[Tất cả tài liệu](README.md)

Các trình quét lỗ hổng luôn thử cùng một loạt đường dẫn trên mọi trang web: `/.env`, `/.git/config`, `/wp-login.php`, `/phpmyadmin/`, `/backup.sql`, `/vendor/phpunit/.../eval-stdin.php`, hay tên một web shell. Bước `ProbeRule` từ chối các yêu cầu này và cấm client nào tiếp tục thử. Trang này trình bày cơ chế cấm, danh mục đường dẫn, cách chọn nhóm và viết mẫu khớp, lý do route của ứng dụng luôn được ưu tiên, và cách bước kiểm tra nhìn thấy các yêu cầu không có route nào trả lời. Nếu không dùng Laravel, xem [Không dùng Laravel](without-laravel.md).

## Cách hoạt động

`ProbeRule` từ chối yêu cầu tới một đường dẫn probe, với mọi phương thức, ghi nhật ký với lý do `scan_probe`, và cấm client ngay khi nó gửi đủ `probes.ban_after` yêu cầu dạng này trong vòng `probes.ban_window` giây (mặc định 3 lần trong 10 phút) với thời hạn `probes.ban_seconds` (một ngày; đặt `0` hoặc `null` để cấm vĩnh viễn, đồng thời đẩy lên [tường lửa biên](edge-firewalls.md)). Dù thế nào thì mỗi probe đều bị từ chối: bộ đếm số lần chỉ nhằm tránh cấm nhầm một người dùng bấm vào một liên kết cũ bị hỏng, trong khi trình quét thường thử hàng chục đường dẫn.

- Bộ đếm được lưu trong kho lưu trữ bộ đếm, nên sẽ được dùng chung giữa các máy chủ khi cache store hỗ trợ dùng chung (store `array` quên sạch sau mỗi yêu cầu, nên không gì bị cấm nếu `ban_after` lớn hơn 1; lệnh doctor sẽ cảnh báo điều này).
- Cơ chế đếm cộng gộp cả cửa sổ hiện tại và cửa sổ ngay trước đó, nên trình quét cố tình giãn nhịp qua ranh giới cửa sổ thời gian vẫn bị tính đủ.
- Hệ thống đếm client IPv6 theo dải mạng của nó (`ipv6_prefix`, mặc định `/64`), giống bộ lọc tần suất; mỗi địa chỉ cụ thể chạm ngưỡng đếm sẽ bị cấm.
- Nhiều yêu cầu gửi đến cùng lúc chỉ lưu một lệnh cấm.
- Lệnh cấm được phát [cảnh báo](alerts.md) dưới sự kiện `probe_ban`, mặc định tắt trong `notifications.events` vì hoạt động dò quét là nhiễu nền thường trực trên mọi trang web công khai.

## Danh mục đường dẫn

Các đường dẫn được chia theo nhóm, lưu trong `Shieldon\Core\Probes\DefaultCatalogue` và được cập nhật theo từng phiên bản gói:

| Nhóm | Ví dụ |
|---|---|
| `dotfiles` | `.env`, `.env.*`, `.git/`, `.svn/`, `.aws/`, `.ssh/`, `.htpasswd`, `.DS_Store`, `.idea/`, ở mọi độ sâu |
| `wordpress` | `wp-login.php`, `xmlrpc.php`, `wp-config.php*`, `wp-admin/`, `wp-includes/`, `wp-content/plugins/` (không gồm `wp-content/uploads`) |
| `db_admin` | `phpmyadmin*/`, `adminer*.php` ở mọi độ sâu; `/pma/`, `/adminer/` từ thư mục gốc |
| `server_info` | `phpinfo.php`, `info.php`, `server-status` |
| `cms` | Các đường dẫn của Drupal, Joomla, Magento, TYPO3 và các CMS khác |
| `frameworks` | `_ignition/`, `telescope/`, `horizon/`, `_debugbar/`, `vendor/phpunit/`; `/actuator/` từ thư mục gốc |
| `config_files` | `config.json`, `config.php.bak`, `web.config`, `docker-compose.yml`, `composer.json` |
| `backups` | `*.sql` và các tệp nén của nó, `backup.zip`, `site.tar.gz`, `*.php.bak` và các bản sao lưu từ trình soạn thảo; `/backup/`, `/backups/` từ thư mục gốc |
| `webshells` | `shell*.php`, `c99.php`, `wso*.php`, `alfa*.php` |
| `devices` | Các đường dẫn của router, cổng VPN, Exchange, Tomcat, WebLogic và Solr |
| `php_files` | Bất kỳ URL `.php`, `.asp`, `.aspx` hoặc `.jsp` nào; mặc định tắt, dành cho ứng dụng không phục vụ các tệp loại này |

Một mẫu khớp là một từ thông thường (`backups`, `adminer`, `actuator`) chỉ khớp tính từ thư mục gốc, nên `/settings/backups` vẫn thuộc về bạn.

## Chọn nhóm và mẫu khớp

Trong `config/shieldon.php`:

| Khóa | Nội dung lưu trữ |
|---|---|
| `probes.catalogue` | `DefaultCatalogue::GROUPS`. Hãy giữ nguyên để các bản cập nhật bổ sung những đường dẫn mới mà trình quét vừa sử dụng; thay thế nếu bạn muốn duy trì một danh sách hoàn toàn riêng. |
| `probes.extra` | Các nhóm của riêng bạn, hoặc các mẫu bổ sung thêm vào một nhóm cùng tên. |
| `probes.disabled_groups` | Các nhóm bị tắt. |
| `probes.enabled_groups` | Các nhóm trong `DefaultCatalogue::OFF` được bật lên. |
| `probes.patterns` | Các mẫu khớp của riêng bạn. |
| `probes.exceptions` | Các đường dẫn không bao giờ bị coi là probe: những đường dẫn mà trang web phục vụ không qua route, hoặc từng phục vụ trước đây (một trang web đã chuyển khỏi WordPress vẫn giữ các liên kết cũ tới `/wp-content/...`). |
| `probes.ban_seconds`, `ban_after`, `ban_window` | Cấu hình lệnh cấm. |
| `probes.ban_cross_site` | Có cấm cả yêu cầu tạo từ một trang web khác hay không; xem [Các lượt truy cập không bị cấm](#cac-luot-truy-cap-khong-bi-cam). |
| `probes.catch_unrouted` | Có chạy middleware toàn cục `CatchProbes` hay không; xem [bên dưới](#tiep-nhan-probe-khong-co-route). |

`DefaultCatalogue::OFF` liệt kê các nhóm mặc định tắt trừ khi bạn tự bật (`php_files`), và hai cài đặt bật/tắt nhóm chỉ lưu phần thay đổi của bạn so với danh sách đó. Một nhóm mới được thêm ở phiên bản sau sẽ tự động bật, trừ khi bản phát hành xếp nó vào `OFF` vì nó có thể trùng với đường dẫn của một ứng dụng thông thường; trong mọi trường hợp, các lựa chọn bạn đã lưu vẫn được giữ nguyên.

Trên trang [Thành phần quy tắc](rule-components.md) của bảng quản trị, thẻ của bước này cho phép bật/tắt từng nhóm, nhập mẫu khớp và ngoại lệ của riêng bạn, đặt thông số lệnh cấm, xem danh sách mẫu của từng nhóm và kiểm tra thử một đường dẫn với các tùy chọn đang lưu, hiển thị kèm route nào đang trả lời đường dẫn đó nếu có (và route đó có chỉ thực hiện tra cứu đường dẫn hay không, xem bên dưới); thẻ cũng báo rõ khi bước đang tắt, lúc đó nó không từ chối gì cả. Cấu hình trên bảng quản trị ghi đè lên tệp cấu hình, giống như mọi nơi khác.

## Viết mẫu khớp

Mẫu khớp được viết theo đúng quy ước của danh mục, không sử dụng biểu thức chính quy:

| Mẫu | Khớp với |
|---|---|
| `/wp-login.php` | Đúng đường dẫn đó, tính từ gốc. |
| `/wp-admin/` | Có `/` ở cuối: đường dẫn đó và mọi thứ bên dưới nó. |
| `/*.sql` | `*` đại diện cho chuỗi ký tự bất kỳ trong phạm vi một phân đoạn. |
| `**/.env` | Phân đoạn đầu tiên `**` khớp ở mọi độ sâu: `/.env`, `/api/.env` và `/laravel/core/.env` đều khớp. |

Không phân biệt chữ hoa chữ thường. Một mẫu cần ít nhất 3 ký tự ngoài `*` và `/`, và tối đa 8 dấu sao, để không mẫu nào có thể bao trùm mọi đường dẫn. Một mẫu không thể kết thúc một phân đoạn bằng dấu chấm, vì không đường dẫn nào sau chuẩn hóa giữ lại ký tự đó.

Các đường dẫn được so sánh sau khi giải mã URL và chuẩn hóa, đọc `\` thành `/`, cắt từng phân đoạn tại byte NUL và loại bỏ dấu chấm cùng khoảng trắng ở cuối, nhờ vậy `/%2eenv`, `//.env`, `/x/../.env`, `/.ENV` và `/.env.` đều trở thành `/.env`.

## Route của ứng dụng luôn được ưu tiên

Một đường dẫn có route của ứng dụng trả lời không bao giờ bị coi là probe, bất kể các mẫu quy định gì: một ứng dụng có phục vụ `/info.php` vẫn giữ nguyên được trang đó.

- Các route khớp mọi thứ không được tính là bảo vệ đường dẫn: route `fallback`, route catch-all (chỉ gồm tham số mà một tham số nhận cả `/`, như `/{any}` với `->where('any', '.*')` hoặc `->where('page', '.+\.html')`) và các route bẫy của honeypot.
- Một route tra cứu đường dẫn chỉ được tính khi nó thực sự phục vụ đường dẫn đó, và ngừng được tính khi nó trả về 404: đó là route chỉ gồm tham số (`/{user}/{repo}`, `/{slug}`), hoặc một tiền tố kèm tham số nhận `/` (`storage/{path}`, vốn phục vụ đĩa cục bộ, hay `/docs/{path}`). Do đó `/{slug}` giữ lại `/backup` nếu thực sự có trang đó và từ chối nếu không có, còn `/storage/exports/data.sql` vẫn tải về được khi tệp đang tồn tại. Cơ chế này áp dụng cả khi middleware `shieldon` gắn trên route đó hoặc chạy toàn cục: tường lửa cho yêu cầu đi qua, route trả về 404, và chỉ riêng bước probe kiểm tra lại một lần nữa (không bước nào khác đếm yêu cầu hai lần), trừ khi trước đó một bước đã cho phép yêu cầu đi thẳng qua (danh sách cho phép IP hoặc trình thu thập dữ liệu đáng tin cậy).
- Việc xác định một tham số có nhận `/` hay không được thực hiện bằng cách khớp biểu thức của nó với các đường dẫn mẫu, nên một biểu thức quá đặc biệt có thể bị sót; hãy thêm một phân đoạn cố định cho route đó, hoặc liệt kê đường dẫn của nó vào mục ngoại lệ.
- Quá trình tra cứu sử dụng scheme và host mà ứng dụng nhìn thấy (route theo tên miền, route `https`, host được proxy tin cậy chuyển tiếp) và không bao giờ gắn model (route model binding), nên yêu cầu đang xử lý vẫn giữ nguyên các model của nó.
- Một đường dẫn mà route chỉ trả lời cho các phương thức HTTP khác (trả về 405) cũng không bị bắt.

`shieldon:doctor` liệt kê các đường dẫn trong danh mục mà những route cố định của bạn đang trả lời, giúp bạn biết route đó là cố ý (hãy thêm đường dẫn vào `probes.exceptions` để xác nhận) hay đang vô tình phơi bày thứ không nên công khai.

### Ứng dụng một trang (SPA) và route catch-all

Một ứng dụng một trang (SPA) hoặc một route catch-all đưa mọi đường dẫn về một handler duy nhất, nên không đường dẫn probe nào được bước kiểm tra coi là "của bạn", và nó sẽ từ chối từng đường dẫn đó trước khi handler chạy. Mỗi yêu cầu đi qua route đó đều đọc cấu hình và đối chiếu đường dẫn với danh mục (cả hai đều được biên dịch một lần trên mỗi container) trước khi handler thực thi. Nếu giao diện front-end của bạn định tuyến tới một đường dẫn trùng với danh mục (như trang `/backups`, màn hình `/adminer`), hãy thêm nó vào `probes.exceptions` hoặc tắt nhóm tương ứng; công cụ kiểm tra trên bảng quản trị sẽ chỉ ra mẫu nào đang khớp đường dẫn đó.

## Tiếp nhận probe không có route

![Cách một probe quét lỗ hổng đi tới tường lửa: các lỗi 404 không có route được middleware toàn cục CatchProbes bắt lại, các route catch-all như fallback hoặc /{any} với where('any', '.*') bị chặn ngay tại sự kiện RouteMatched trước khi handler chạy, các route tra cứu chỉ được kiểm tra khi chúng trả về 404 (chạy lại riêng bước probe nếu tường lửa đã chạy trước đó), và các route cố định của ứng dụng luôn được ưu tiên.](../../images/probes.svg)

Hầu hết các probe không khớp với route nào, nên middleware `shieldon` — vốn chỉ chạy trên các route — không bao giờ nhìn thấy chúng. Service provider tự động gắn `CatchProbes` vào cuối danh sách middleware toàn cục (`probes.catch_unrouted`, mặc định bật), và lắng nghe sự kiện `RouteMatched` của router:

- Khi router chọn route `fallback` hoặc một route catch-all cho một probe, tường lửa sẽ phản hồi ngay trước khi handler của route chạy, khiến handler không bao giờ nhận được yêu cầu đó.
- Ngược lại, middleware cho yêu cầu đi qua và chỉ hành động nếu kết quả là 404. Khi đó nó biên dịch danh mục (một lần cho mỗi container: trên từng yêu cầu dưới Octane cũng vậy, giống quy trình kiểm tra) và nếu đúng là probe, chạy tường lửa cho yêu cầu đó.

Một yêu cầu được route cố định của bạn xử lý, bao gồm cả trang chủ, chỉ tốn một lần đọc mã trạng thái HTTP và không làm gì thêm; tường lửa chỉ chạy đúng một lần trên mỗi yêu cầu bất kể cả hai được đặt ở đâu. Một yêu cầu có header Host bị Symfony từ chối (không phải tên host hợp lệ, hoặc không thuộc danh sách host tin cậy của bạn) vẫn bị kiểm tra và ghi nhật ký; không route nào của bạn được tính là đang phục vụ nó.

Lệnh doctor sẽ cảnh báo khi không có cơ chế nào đưa các yêu cầu loại này tới bước kiểm tra: `CatchProbes` bị gỡ khỏi middleware toàn cục, hoặc `catch_unrouted` bị tắt trong khi middleware `shieldon` chưa gắn toàn cục. Một trang được cache phía trước ứng dụng (CDN, hoặc tệp tĩnh do máy chủ web trực tiếp phục vụ) sẽ không bao giờ chạm tới PHP; điều tương tự cũng xảy ra với probe bị chính máy chủ web chặn trước, chẳng hạn `/.git/config` khi có quy tắc máy chủ cấm các dotfile.

## Các lượt truy cập không bị cấm

Các trường hợp còn lại hoạt động giống như ở [honeypot](honeypot.md):

- Địa chỉ nội bộ bị từ chối nhưng không bao giờ bị cấm.
- Lệnh cấm thủ công vẫn giữ nguyên như ban đầu.
- Client mạo nhận user agent của trình thu thập dữ liệu đáng tin cậy mà không xác minh được sẽ bị cấm tối đa 10 phút.
- Yêu cầu từ trình duyệt được gửi cho một trang web khác (như thẻ `<img>` trên trang của ai đó trỏ tới `/.env`) bị từ chối nhưng không bị cấm trừ khi bạn bật `probes.ban_cross_site`; xem [Cấm yêu cầu gửi từ trang khác](cross-site-bans.md) để biết công tắc này bắt được gì và bỏ qua gì.

Hãy giữ bước này bên dưới quy tắc IP, quy tắc lưu trữ và trình thu thập dữ liệu đáng tin cậy, đúng như mặc định; thêm các công cụ quét bảo mật của chính bạn vào danh sách cho phép trước khi hướng chúng vào trang web.

## Xem thêm

- [Honeypot](honeypot.md).
- [Cấm yêu cầu gửi từ trang khác](cross-site-bans.md).
- [Thành phần quy tắc](rule-components.md): thẻ của bước kiểm tra và công cụ thử đường dẫn của nó.
