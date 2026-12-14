# Tường lửa biên

[Tất cả tài liệu](README.md)

Shieldon quyết định ai bị chặn; một tường lửa biên (Cloudflare, AWS WAF,
Google Cloud Armor, Azure WAF) có thể loại bỏ các client đó trước khi chúng
chạm tới máy chủ. Trang này trình bày những gì được đẩy lên và những gì không
bao giờ được đẩy, cách thiết lập trong Laravel và trên trang Tường lửa biên
(Edge firewalls) của bảng điều khiển, cách cấu hình cùng giới hạn của từng
nhà cung cấp, và cách đọc địa chỉ thực của client phía sau một biên. Nếu
không dùng Laravel, xem [Không dùng Laravel](without-laravel.md); để xem
thiết kế của quá trình đồng bộ, xem [EDGE.md](../../3.x/design/EDGE.md).

- [Những gì được đẩy lên](#những-gì-được-đẩy-lên)
- [Những gì không bao giờ được đẩy lên](#những-gì-không-bao-giờ-được-đẩy-lên)
- [Cách đồng bộ hoạt động](#cách-đồng-bộ-hoạt-động)
- [Thiết lập](#thiết-lập)
- [Trang Tường lửa biên](#trang-tường-lửa-biên)
- [Các nhà cung cấp](#các-nhà-cung-cấp)
- [IP thực của client phía sau biên](#ip-thực-của-client-phía-sau-biên)

## Những gì được đẩy lên

- **Lệnh chặn vĩnh viễn và lệnh chặn thủ công**: mọi lệnh chặn thủ công (có
  hoặc không có thời hạn), các lệnh chặn tạm thời đã được nâng cấp thành vĩnh
  viễn, và các lệnh chặn vĩnh viễn do một tầng yêu cầu (như của
  [honeypot](honeypot.md), [thăm dò của trình quét](scanner-probes.md)). Một
  lệnh chặn có thời hạn do một tầng yêu cầu sẽ không được đẩy lên: nó sẽ gây
  xáo trộn liên tục cho danh sách ở biên và có thể đẩy các lệnh chặn thủ công
  vượt quá giới hạn số lượng.
- **Lệnh chặn tạm thời ở lại trong ứng dụng.** Tường lửa sẽ thử thách những
  người truy cập đó, và việc giải CAPTCHA sẽ gỡ bỏ lệnh chặn — điều mà một
  client bị chặn thẳng ở biên không bao giờ làm được.
- **Ưu tiên lệnh chặn thủ công trước, rồi đến các lệnh mới nhất, tối đa một
  ngưỡng giới hạn** (`SHIELDON_EDGE_MAX_ENTRIES`, 1,000), để các lệnh chặn
  tự động không bao giờ chiếm chỗ của lệnh chặn thủ công. Các lệnh chặn cũ
  hơn vượt quá ngưỡng vẫn nằm lại ở tường lửa ứng dụng và tiếp tục bị từ
  chối tại đó. Hãy giữ ngưỡng này trong giới hạn của nhà cung cấp (xem từng
  [nhà cung cấp](#các-nhà-cung-cấp)).

## Những gì không bao giờ được đẩy lên

Một mục không bao giờ được đẩy lên nếu nó trùng bất kỳ địa chỉ nào với:

- một dải địa chỉ mục đích đặc biệt: private, loopback, link-local, CGNAT,
  tài liệu (documentation), benchmark, multicast và vùng dành riêng;
- `shieldon.edge.never_block`: các địa chỉ và dải bạn liệt kê, chẳng hạn như
  địa chỉ của chính máy chủ, bộ cân bằng tải và văn phòng;
- danh sách IP cho phép (allow list) đang có hiệu lực (trong cài đặt và cấu
  hình);
- một trình thu thập dữ liệu đã được `TrustedBotRule` xác minh
  (`edge.skip_trusted_bots`, bật theo mặc định).

## Cách đồng bộ hoạt động

Mỗi lần chạy sẽ đọc danh sách của nhà cung cấp, đối chiếu với các lệnh chặn
cần có mặt tại đó rồi áp dụng phần chênh lệch, nhờ vậy các lệnh chặn đã gỡ
hoặc hết hạn sẽ rời khỏi danh sách, và một lần chạy lỗi, sự cố gián đoạn tại
nhà cung cấp hay thao tác chỉnh tay sẽ được sửa lại đúng ở lần chạy tiếp
theo. Shieldon xóa mọi mục không phải do nó đưa lên, vì vậy **hãy cấp cho
Shieldon một danh sách riêng**, được chặn bởi một quy tắc WAF. Một nhà cung
cấp gặp sự cố không bao giờ làm chậm yêu cầu: không có bước nào ở đây chạy
trên luồng xử lý yêu cầu. Không cần cài đặt cloud SDK nào.

## Thiết lập

Thiết lập các nhà cung cấp trên
[Trang Tường lửa biên](#trang-tường-lửa-biên) của bảng điều khiển (bật một
nhà cung cấp, điền các trường, bấm "Test connection", "Sync now"), hoặc khai
báo nhà cung cấp và thông tin xác thực trong `.env`:

```dotenv
SHIELDON_EDGE_DRIVERS=cloudflare           # hoặc "cloudflare,aws" (cloudflare, aws, google hoặc gcp, azure); để trống để tắt đồng bộ
SHIELDON_EDGE_MAX_ENTRIES=1000
SHIELDON_EDGE_DRY_RUN=false

SHIELDON_EDGE_CLOUDFLARE_API_TOKEN=...
SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID=...
SHIELDON_EDGE_CLOUDFLARE_LIST_ID=...
```

Các khóa của những nhà cung cấp khác tuân theo cùng quy tắc
(`SHIELDON_EDGE_AWS_*`, `SHIELDON_EDGE_GOOGLE_*`, `SHIELDON_EDGE_AZURE_*`)
và ánh xạ một-một tới các trường trong mục
[Các nhà cung cấp](#các-nhà-cung-cấp): `shieldon.edge.providers.aws.region`
chính là `SHIELDON_EDGE_AWS_REGION`. `config/shieldon.php` liệt kê mọi khóa.
Một nhà cung cấp không thể khởi tạo được sẽ được nêu tên cùng khóa cấu hình
bị lỗi (`shieldon.edge.providers.cloudflare.list_id`), và các nhà cung cấp
khác vẫn đồng bộ bình thường. `never_block` nhận các địa chỉ và dải CIDR.

Kiểm tra cấu hình, sau đó xem trước những gì một lần đồng bộ sẽ thay đổi:

```bash
php artisan shieldon:doctor --edge          # hỏi danh sách từ từng nhà cung cấp
php artisan shieldon:edge-sync --dry-run    # xem trước những gì sẽ thay đổi
```

`--edge` xác nhận thông tin xác thực và quyền hạn mà không làm thay đổi gì;
lệnh doctor cũng kiểm tra xem từng nhà cung cấp được liệt kê có khởi tạo
được không, các danh sách loại trừ, ngưỡng giới hạn, chế độ chạy thử
(dry run), hàng đợi và lần chạy cuối cùng.

Sau đó lập lịch đồng bộ, chạy một lần cho toàn bộ các máy chủ của bạn:

```php
// routes/console.php
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer(); // khi dùng thiết lập sẵn proxy tin cậy
```

`onOneServer()` yêu cầu một kho cache mặc định dùng chung giữa mọi máy chủ;
xem [Chạy trên nhiều máy chủ](several-servers.md).

### Lệnh đồng bộ và đồng bộ qua hàng đợi

- `php artisan shieldon:edge-sync [--dry-run]` đối chiếu từng nhà cung cấp
  đã liệt kê, in một dòng cho mỗi nhà cung cấp (`+added -removed`, số mục
  đang giữ, bị bỏ qua, vượt ngưỡng; thêm `-v` để liệt kê chi tiết các thay
  đổi) và thoát với mã 1 nếu có nhà cung cấp thất bại.
- Khi `edge.sync_on_change` bật (mặc định là bật), một lệnh chặn vĩnh viễn,
  gỡ chặn vĩnh viễn, thêm IP cho phép, thay đổi danh sách cho phép trong cài
  đặt (`rules.ip.allow`), nâng cấp mức chặn hoặc thao tác dọn dẹp có xóa quy
  tắc sẽ đẩy một tác vụ đồng bộ vào hàng đợi sau `edge.delay` giây (10);
  một loạt lệnh chặn dồn dập chỉ xếp hàng một job duy nhất. Job không bao
  giờ được thử lại: lịch chạy định kỳ sẽ tự hội tụ trạng thái. Một hàng đợi
  bị sập sẽ được báo cho trình xử lý ngoại lệ và không bao giờ làm lỗi yêu
  cầu vừa thực hiện chặn. Hãy chạy một queue worker: trên kết nối `sync`, yêu
  cầu thực hiện chặn sẽ phải chờ nhà cung cấp phản hồi.
- Cả lệnh CLI và job đều chiếm cùng một khóa cache (`edge.lock_store`, 30
  phút), nên chúng không bao giờ chạy đồng thời (trên nhiều máy chủ, chỉ
  đảm bảo khi `lock_store` là kho dùng chung: redis, memcached, database hoặc
  dynamodb; `shieldon:doctor` sẽ cảnh báo đối với file và array). Khi khóa
  đang bận, lệnh CLI sẽ bỏ qua lượt chạy đó (thoát 0) còn job sẽ tự xếp hàng
  một lượt mới sau 30 giây (trừ khi có lệnh chặn mới đã xếp hàng trước đó).
- `edge.dry_run` khiến mọi lần chạy chỉ báo cáo những gì nó sẽ thay đổi,
  tương tự như `--dry-run`.
- Các lời gọi tới nhà cung cấp đi qua HTTP client của Laravel (nên
  `Http::fake()` hoạt động trong bài kiểm thử), không đi theo chuyển hướng,
  trong giới hạn `edge.timeout` giây (10).
- Mỗi lần chạy đều được ghi lại (`shieldon_edge_syncs`, `shieldon_edge_entries`;
  lần chạy thử không được ghi). Bảng điều khiển hiển thị lần chạy gần nhất
  của từng nhà cung cấp, và mỗi lệnh chặn vĩnh viễn trên trang Quy tắc
  (Rules) đều cho biết nó đã ở trên biên chưa, mới có một phần, đang chờ lần
  đồng bộ tới, hay bị giữ lại bên ngoài và vì sao (do ngoại lệ, hoặc nhà
  cung cấp không thể chứa nó, chẳng hạn lệnh chặn IPv6 khi chưa có tập IPv6
  trên AWS). `GET {panel.path}/api/edge` trả về thông tin tương tự.

## Trang Tường lửa biên

![Trang Tường lửa biên: các thẻ cho Tổng quan và từng nhà cung cấp, bảng Trạng thái đồng bộ hiển thị Cloudflare và AWS đã đồng bộ cùng liên kết đến các địa chỉ đang giữ, và bảng Dải mạng biên.](../../images/panel-edge.png)

Trang **Tường lửa biên** (Edge firewalls) của bảng điều khiển (cần quyền
`edge:view` để xem, `settings:update` để lưu) cấu hình chính các khóa đó mà
không cần triển khai lại: công tắc của từng nhà cung cấp (`edge.drivers`),
`dry_run`, `sync_on_change`, `skip_trusted_bots`, `max_entries`,
`never_block`, và mọi trường của từng nhà cung cấp
(`edge.providers.<provider>.<field>`). `delay`, `timeout`, `lock_store` và
`queue` chỉ được đọc từ cấu hình. Các quy tắc tương tự như trên trang Cài đặt
đều áp dụng tại đây:

- Một giá trị được lưu tại đây sẽ thay thế giá trị trong `config/shieldon.php`
  và `.env` kể từ lần đồng bộ tiếp theo, không cần deploy; bấm "Use config
  value" sẽ xóa nó và khôi phục lại giá trị từ cấu hình. Mỗi trường đều ghi
  rõ giá trị hiện tại đến từ đâu. Khi bật `sync_on_change`, bản thân thay
  đổi này cũng tự xếp hàng một lượt đồng bộ.
- Việc bật một nhà cung cấp sẽ bị từ chối nếu không thể khởi tạo được (thiếu
  hoặc sai định dạng trường), kèm thông báo ngay cạnh trường bị lỗi.
- Các thông tin bí mật (`cloudflare.api_token`, `aws.secret_access_key`,
  `aws.session_token`, `google.credentials`, `azure.client_secret`) chỉ cho
  phép ghi (write-only): chỉ được lưu ở dạng mã hóa bằng `APP_KEY`, không
  bao giờ gửi lại về trình duyệt, không bao giờ ghi nhật ký, và không bao
  giờ xuất hiện trong thông báo. Để xem một thông tin bí mật đã được đặt hay
  chưa và đến từ đâu cần quyền `edge_credentials:view`; để thay đổi nó cần
  quyền `edge_credentials:update` và bước
  [xác nhận mật khẩu](panel-accounts.md) gần đây. Trang cung cấp các tùy
  chọn Enter hoặc Replace, Clear (xóa trắng thông tin xác thực, ngay cả khi
  `.env` có đặt), và Use config value. Khóa Google phải là chính nội dung
  JSON (dán vào hoặc nạp từ tệp); đường dẫn tới tệp khóa chỉ được đọc từ
  `config/shieldon.php`, để bảng điều khiển không thể khiến máy chủ đọc
  tệp tùy ý.
- Sau khi xoay vòng `APP_KEY`, các thông tin xác thực đã lưu không thể giải
  mã được nữa trừ khi khóa cũ có trong `APP_PREVIOUS_KEYS`: các nhà cung cấp
  đó sẽ báo lỗi "stored encrypted with another key", và `shieldon:doctor` sẽ
  chỉ rõ những cài đặt cần nhập lại.
- **Test connection** (`edge:test`, 10 lần một phút) khởi tạo nhà cung cấp
  từ các cài đặt đã lưu, bất kể nó đang bật hay tắt, rồi đọc danh sách của
  nó: trả về số lượng mục đang giữ, hoặc thông báo an toàn từ nhà cung cấp.
  **Sync now** (`edge:sync`, 6 lần một phút) xếp hàng một lượt đồng bộ ngay
  lập tức, giống như khi có lệnh chặn, nên `dry_run` và khóa vẫn áp dụng;
  trên kết nối `sync`, quá trình chạy xong trước khi trang nhận phản hồi.
- Thiết lập sẵn proxy tin cậy (`shieldon.trusted_proxies.preset`) hiển thị ở
  chế độ chỉ đọc: nó chỉ được đọc một lần cho mỗi tiến trình, và chọn sai
  biên sẽ khiến mọi người truy cập đều mang địa chỉ của chính biên đó.

Mọi thay đổi thực hiện trên trang này đều được ghi vào
[nhật ký kiểm toán](admin-panel.md).

### Những gì mỗi nhà cung cấp đang giữ

![Các địa chỉ mà Cloudflare đang chặn: thời điểm đồng bộ mà danh sách phản ánh, biểu mẫu để chặn và đẩy một địa chỉ, và các mục đang giữ được đánh dấu sẽ xóa ở lần đồng bộ tiếp theo cùng liên kết đến trang Quy tắc, cùng các thẻ cho các lệnh chặn đang chờ và bị giữ lại bên ngoài.](../../images/panel-edge-blocklist.png)

Mục "View addresses" trong trạng thái đồng bộ liệt kê, đối với mỗi nhà cung
cấp đang bật, những gì nó đang giữ sau lần đồng bộ gần nhất. Dữ liệu được
đọc từ lần đồng bộ đã ghi nhận, tìm kiếm và phân trang trên máy chủ, không
bao giờ truy vấn trực tiếp từ nhà cung cấp, nên một nhà cung cấp đang giữ
hàng chục nghìn mục không bao giờ bị đẩy về một lúc. Các mục được sắp xếp
theo thứ tự văn bản của địa chỉ (cố định để các trang ổn định, nhưng IPv4 và
IPv6 xen kẽ nhau); tìm kiếm khớp một phần của địa chỉ, và một địa chỉ đầy
đủ sẽ được chuẩn hóa trước khi tìm (`2001:0DB8::1` tìm thấy
`2001:db8::1/128`). Có ba thẻ:

- **Held**: các mục nhà cung cấp đang giữ sau lần đồng bộ có thời gian hiển
  thị trên trang, mỗi mục đi kèm lệnh chặn vĩnh viễn tương ứng (lý do, từ
  lúc nào, liên kết tới nó trên trang Quy tắc) và hành động ở lần đồng bộ
  tiếp theo: giữ lại, hoặc "Removed at next sync" kèm lý do (không còn lệnh
  chặn vĩnh viễn nữa, nằm trong danh sách loại trừ như `never_block`, hoặc
  vượt ngưỡng giới hạn).
- **Waiting**: các lệnh chặn vĩnh viễn mà nhà cung cấp chưa giữ.
- **Kept off**: các lệnh chặn vĩnh viễn bị lần đồng bộ tiếp theo bỏ qua, kèm
  lý do loại trừ.

Các lệnh chặn vĩnh viễn của bạn vẫn là nguồn duy nhất quyết định những gì
được đẩy lên, nên các thay đổi thực hiện ở đây chính là thay đổi lên chúng:

- **Add address** (`edge:create`) chặn vĩnh viễn một địa chỉ, giống như trang
  Quy tắc. Quy tắc chỉ lưu từng địa chỉ đơn lẻ nên dải địa chỉ sẽ bị từ chối
  (hãy giữ một dải khỏi biên bằng `never_block`); một địa chỉ đã có quy tắc
  sẵn sẽ trả về 409, để chỉnh sửa trên trang Quy tắc.
- **Remove** (`edge:delete`), áp dụng cho một mục hoặc tối đa 100 mục được
  chọn, sẽ hỏi trước cách xử lý: gỡ lệnh chặn (và đặt lại bộ đếm của các bộ
  lọc, như trên trang Quy tắc), hoặc giữ nguyên lệnh chặn trên trang web và
  thêm các địa chỉ đó vào `never_block`. Cài đặt lúc chạy khi đó sẽ giữ toàn
  bộ danh sách đang hiệu lực bao gồm cả phần từ cấu hình, nên một thay đổi
  sau này đối với `never_block` trong `config/shieldon.php` chỉ có tác dụng
  sau khi bấm "Use config value"; hộp thoại sẽ thông báo rõ điều này.

Cả hai thao tác đều được lưu vào cơ sở dữ liệu, phát ra các sự kiện quen
thuộc (`IpBanned`, `IpUnbanned`, `SettingsUpdated`), ghi vào nhật ký kiểm
toán, và xếp hàng đồng bộ khi `sync_on_change` bật; trước khi lượt đồng bộ
chạy xong, mục đó hiển thị là đang chờ hoặc "Removed at next sync". Các thay
đổi này bị giới hạn 30 lần mỗi phút.

### Các dải mạng biên

Thẻ **Edge network ranges** hiển thị các dải mạng mà mỗi
[thiết lập sẵn proxy tin cậy](#ip-thực-của-client-phía-sau-biên) tin tưởng,
đúng như mọi máy chủ đang đọc chúng (bản sao trong cơ sở dữ liệu, hoặc các
dải Shieldon đóng gói sẵn): cho biết đó có phải là thiết lập sẵn đang dùng
không, nguồn gốc của chúng (đóng gói sẵn, làm mới vào ngày nào, hoặc do
quản trị viên chỉnh sửa vào ngày nào, kèm URL nguồn), số lượng dải IPv4 và
IPv6, và lý do nếu bản sao đã lưu không dùng được. Danh sách của mỗi biên
có thể tìm kiếm và phân trang, kiểm tra xem một địa chỉ có nằm trong đó
không, và chỉnh sửa bản sao trong cơ sở dữ liệu:

- **Add ranges** (`edge:create`): bên cạnh độ rộng mà danh sách của nhà cung
  cấp cho phép (không nhận `0.0.0.0/0`, không rộng hơn mức biên đó có), các
  dải private, loopback, documentation hoặc mục đích đặc biệt khác đều bị từ
  chối, vì không biên nào kết nối từ đó và việc tin cậy chúng sẽ cho phép
  bất kỳ ai tự khai báo IP client của mình. Bộ cân bằng tải riêng của bạn
  thuộc về `shieldon.trusted_proxies.proxies`.
- **Remove** (`edge:delete`) hỏi xác nhận trước, và phải giữ lại ít nhất một
  dải.
- **Refresh** (`edge:update`, 6 lần một phút) tải về danh sách công bố của
  Cloudflare hoặc AWS (tệp của Azure đổi đường dẫn mỗi tuần: hãy dùng
  `shieldon:edge-ranges azure --file`; Google không công bố danh sách).
- **Reset** (`edge:update`) xóa bản sao đã lưu để các dải đóng gói sẵn được
  áp dụng lại; nút này luôn hiển thị bất cứ khi nào có bản sao được lưu, kể
  cả bản sao bị hỏng không đọc được, để có thể dọn sạch bản sao lỗi từ bảng
  điều khiển.

Mọi chỉnh sửa đều thực hiện trên bộ dải đang có hiệu lực và được lưu nguyên
bộ, ghi dấu ngày sửa. Một lần làm mới (Refresh) sẽ thay thế danh sách bằng
danh sách của nhà cung cấp, bao gồm cả các chỉnh sửa trước đó, và trang có
cảnh báo việc này. Mọi thay đổi được ghi vào cơ sở dữ liệu và kho cache cài
đặt, nên mọi máy chủ sẽ áp dụng trong vòng một phút mà không cần deploy.
Các thao tác thêm, xóa và đặt lại bị giới hạn 30 lần mỗi phút.

## Các nhà cung cấp

Tên các nhà cung cấp là `cloudflare`, `aws`, `google` (hoặc `gcp`) và
`azure`. Mỗi mục dưới đây cung cấp cách thiết lập với ít quyền nhất, các
trường cấu hình, và các giới hạn để giữ `max_entries` nằm trong mức cho
phép. Chi tiết cách mỗi trình điều khiển giao tiếp với API của nhà cung cấp
nằm trong
[EDGE.md](../../3.x/design/EDGE.md#how-each-driver-talks-to-its-provider).

### Cloudflare

Một **IP list** cấp tài khoản, được sử dụng bởi một **WAF custom rule** trên
từng zone cần loại bỏ các client.

1. Tạo một custom list kiểu IP trong tài khoản (Manage Account >
   Configurations > Lists), ví dụ `shieldon_bans`. Không dùng danh sách này
   cho mục đích nào khác: trình đồng bộ sẽ xóa mọi thứ không phải do nó đưa
   vào.
2. Thêm một WAF custom rule vào zone với biểu thức `ip.src in $shieldon_bans`,
   hành động Block
   ([sử dụng danh sách trong biểu thức](https://developers.cloudflare.com/waf/tools/lists/use-in-expressions/)).
3. Tạo một API token chỉ với một quyền **Account Filter Lists Edit** cho tài
   khoản đó
   ([quyền của các endpoint items](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/list/)).
4. Cấu hình `cloudflare_api_token`, `cloudflare_account_id` và
   `cloudflare_list_id` (`SHIELDON_EDGE_CLOUDFLARE_*`; mỗi ID dài 32 ký tự
   thập lục phân; ID danh sách nằm trong URL của danh sách trên bảng điều
   khiển Cloudflare, hoặc lấy từ `GET /accounts/{account_id}/rules/lists`).

Giới hạn ([custom lists](https://developers.cloudflare.com/waf/tools/lists/custom-lists/),
[availability](https://developers.cloudflare.com/waf/tools/lists/#availability),
[Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/)):

- Một IP list nhận địa chỉ và dải IPv4 từ /8 đến /32 và địa chỉ, dải IPv6
  từ /12 đến /128; các dải rộng hơn sẽ bị từ chối.
- Tổng số mục trên tất cả các custom list: 10,000 ở gói Free, Pro và Business,
  500,000 ở gói Enterprise; tối đa một custom list ở gói Free. Hãy đặt
  `max_entries` thấp hơn giới hạn gói của bạn trừ đi số mục các danh sách
  khác đang chứa.
- Tối đa 1,000,000 thay đổi mục, và tối đa 30,000 yêu cầu API làm thay đổi
  mục, trong 12 giờ. Mỗi lô (batch) là một yêu cầu, vì vậy hãy giữ kích
  thước lô lớn: với mặc định 1000 và chu kỳ chạy năm phút một lần thì không
  gần giới hạn nào cả, nhưng kích thước lô bằng 1 có thể chạm giới hạn số yêu
  cầu.
- Cloudflare không công bố giới hạn tối đa số mục mỗi yêu cầu; kích thước lô
  (mặc định 1000, tối đa 10,000) là lựa chọn riêng của trình điều khiển.

### AWS WAF

Hai **IP set**, một `IPV4` và một `IPV6` (một IP set chỉ chứa một phiên bản
địa chỉ), mỗi tập được tham chiếu bởi một câu lệnh tham chiếu IP set trong
một quy tắc Block của web ACL. Một trình điều khiển quản lý cả hai, nên sẽ
không có lệnh chặn nào bị báo là không hỗ trợ; nếu chỉ cung cấp một tập thì
các lệnh chặn thuộc phiên bản còn lại sẽ bị bỏ qua với trạng thái
`unsupported`.

1. Tạo các IP set trong Region của web ACL (đối với CloudFront, phạm vi
   `CLOUDFRONT` ở `us-east-1`), ví dụ `shieldon-v4` (IPv4) và `shieldon-v6`
   (IPv6), để trống. Không dùng chúng cho mục đích nào khác.
2. Thêm một quy tắc vào web ACL: khớp "IP set" trên mỗi tập, hành động Block
   (hoặc một quy tắc duy nhất dùng câu lệnh OR cho cả hai).
3. Tạo một định danh IAM cho trình đồng bộ chỉ với chính sách sau (hai ARN
   nằm trên trang của từng IP set):

   ```json
   {
     "Version": "2012-10-17",
     "Statement": [{
       "Effect": "Allow",
       "Action": ["wafv2:GetIPSet", "wafv2:UpdateIPSet"],
       "Resource": [
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v4/a1b2c3d4-...",
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v6/a1b2c3d4-..."
       ]
     }]
   }
   ```

   Khi `aws_scope` là `CLOUDFRONT`, các tập là toàn cục, nên ARN của chúng có
   dạng `arn:aws:wafv2:us-east-1:123456789012:global/ipset/shieldon-v4/...`
   ([actions, resources and condition keys for AWS WAF V2](https://docs.aws.amazon.com/service-authorization/latest/reference/list_awswafv2.html)).
4. Cấu hình `aws_access_key_id`, `aws_secret_access_key`, `aws_region`,
   `aws_ipv4_set_name` cùng `aws_ipv4_set_id`, `aws_ipv6_set_name` cùng
   `aws_ipv6_set_id`, và `aws_scope` (`REGIONAL`, mặc định, hoặc `CLOUDFRONT`)
   (`SHIELDON_EDGE_AWS_*`). Nếu dùng thông tin xác thực tạm thời, thêm cả
   `aws_session_token`; chúng có thời hạn nên tiến trình chạy đồng bộ phải
   tự làm mới chúng.

Các Region thương mại và GovCloud (`us-gov-*`) đều được hỗ trợ
([AWS WAF endpoints](https://docs.aws.amazon.com/general/latest/gr/waf.html));
các Region Trung Quốc (`cn-*`) và biệt lập (`*-iso*-*`) bị từ chối như một
lỗi cấu hình `aws_region`. Địa chỉ được gửi đi theo ký hiệu CIDR
(`192.0.2.44/32`); mọi dải trừ `/0` đều được chấp nhận.

Giới hạn ([AWS WAF quotas](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)):
10,000 địa chỉ dạng CIDR mỗi IP set (cố định; trình điều khiển từ chối ghi
nhiều hơn, nên hãy giữ `max_entries` trong mức 10,000 cho mỗi phiên bản);
mặc định 100 IP set mỗi tài khoản và Region; một lời gọi mỗi giây cho thao
tác Update và năm lần mỗi giây cho thao tác Get, tính theo mỗi tài khoản và
Region, mà kích thước lô 10,000 (mặc định và tối đa) giúp một lượt chạy nằm
gọn trong giới hạn.

### Google Cloud Armor

Một quy tắc chính sách bảo mật của Cloud Armor chỉ chứa được tối đa mười dải
([quotas](https://docs.cloud.google.com/armor/quotas)), nên các lệnh chặn
được đưa vào **nhóm địa chỉ** (address groups) của Network Security được
tham chiếu bởi một quy tắc từ chối. Mỗi nhóm cố định là IPv4 hoặc IPv6 lúc
khởi tạo, dung lượng cũng cố định
([overview](https://docs.cloud.google.com/armor/docs/address-groups-overview)),
vì vậy trình điều khiển quản lý hai nhóm, một cho mỗi phiên bản (có thể bỏ
trống một nhóm). Nhóm địa chỉ yêu cầu **Cloud Armor Enterprise** và chỉ hoạt
động với chính sách bảo mật backend toàn cục (global backend security
policies). Trình điều khiển đăng nhập bằng khóa của service account, đòi hỏi
phần mở rộng openssl của PHP.

Thiết lập ([configure address groups](https://docs.cloud.google.com/armor/docs/address-groups-using)):

1. Bật Network Security API (`networksecurity.googleapis.com`).
2. Tạo các nhóm, ví dụ:

   ```sh
   gcloud network-security address-groups create shieldon-v4 \
       --location global --type IPv4 --capacity 10000 --purpose CLOUD_ARMOR
   gcloud network-security address-groups create shieldon-v6 \
       --location global --type IPv6 --capacity 10000 --purpose CLOUD_ARMOR
   ```

3. Thêm một quy tắc từ chối vào chính sách bảo mật backend, biểu thức
   `evaluateAddressGroup('shieldon-v4', origin.ip) || evaluateAddressGroup('shieldon-v6', origin.ip)`.
4. Tạo một service account kèm khóa JSON cho nó, và cấp cho nó ở phạm vi dự
   án một vai trò tùy chỉnh chỉ gồm `networksecurity.addressGroups.get`,
   `networksecurity.addressGroups.update` và `networksecurity.operations.get`
   (các quyền mà tài liệu tham khảo
   [get](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/get),
   [addItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/addItems)
   và [removeItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/removeItems)
   nêu ra, cùng quyền đọc các tác vụ mà chúng khởi chạy). Vai trò có sẵn
   Compute Network Admin cũng hoạt động, nhưng cấp quá nhiều quyền.
5. Cấu hình `google_credentials` (chính nội dung khóa JSON, hoặc đường dẫn
   tới tệp chứa nó, chỉ tiến trình đồng bộ được đọc), `google_ipv4_group`
   và/hoặc `google_ipv6_group`, cùng tùy chọn `google_project_id` (mặc định
   lấy `project_id` trong khóa) và `google_location` (`global`)
   (`SHIELDON_EDGE_GOOGLE_*`).

Giới hạn ([quotas](https://docs.cloud.google.com/armor/quotas)): một nhóm
chứa tối đa bằng dung lượng được đặt khi tạo, tối đa 150,000 dải IPv4 hoặc
50,000 dải IPv6; một lời gọi thay đổi tối đa 50,000 dải IPv4 hoặc 20,000 dải
IPv6, nên kích thước lô (mặc định 1000) tối đa là 20,000. Dung lượng của mọi
nhóm thuộc phạm vi dự án cũng được tính vào hạn mức theo dự án và theo tổ
chức, trong đó một dải IPv6 tính gấp ba lần. Hãy giữ `max_entries` trong
dung lượng của các nhóm; nếu vượt quá, Google sẽ từ chối thay đổi và kết quả
trả về sẽ nêu rõ điều đó.

### Azure WAF

Các quy tắc tùy chỉnh với điều kiện `IPMatch` trong một chính sách WAF của
**Front Door** hoặc **Application Gateway**. Trình điều khiển sở hữu các
quy tắc có tên `{prefix}1`, `{prefix}2`, ... (mặc định `ShieldonBans1`, ...)
với độ ưu tiên từ `azure_first_priority` trở lên (mặc định 90 đến 99), và giữ
nguyên mọi quy tắc cùng cài đặt khác của chính sách đúng như lúc đọc vào.
Một quy tắc chứa tối đa 600 dải, nên các lệnh chặn được chia qua bao nhiêu
quy tắc tùy nhu cầu, tối đa `azure_max_rules` (mặc định 10).

1. Tạo (hoặc chọn) chính sách WAF gắn với endpoint Front Door hoặc
   Application Gateway. Để trống các mức ưu tiên từ `azure_first_priority`
   đến `azure_first_priority + azure_max_rules - 1`: trình đồng bộ sẽ từ
   chối chạy nếu có quy tắc khác đang giữ một mức ưu tiên trong khoảng đó.
2. Đăng ký một ứng dụng trong Entra ID, tạo client secret cho nó, và cấp cho
   service principal của nó, chỉ trên chính sách đó, một vai trò tùy chỉnh
   với quyền:
   - Front Door: `Microsoft.Network/frontDoorWebApplicationFirewallPolicies/read`
     và `/write`;
   - Application Gateway: `Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies/read`
     và `/write`
   ([networking permissions](https://learn.microsoft.com/en-us/azure/role-based-access-control/permissions/networking)).
3. Cấu hình `azure_tenant_id`, `azure_client_id`, `azure_client_secret`,
   `azure_subscription_id`, `azure_resource_group`, `azure_policy_name`,
   `azure_policy_type` (`front_door`, mặc định, hoặc `application_gateway`),
   và tùy chọn `azure_rule_prefix`, `azure_first_priority`,
   `azure_max_rules`, `azure_values_per_rule`, `azure_match_variable` và
   `azure_ipv6` (bên dưới) (`SHIELDON_EDGE_AZURE_*`; `config/shieldon.php`
   liệt kê những khóa nó đọc từ `.env`).

Địa chỉ mà quy tắc đem ra so sánh:

- Front Door có `SocketAddr`, địa chỉ đã kết nối tới Front Door, và
  `RemoteAddr`, địa chỉ gốc của client, thường lấy từ `X-Forwarded-For` vốn
  có thể bị client tự ghi vào
  ([IP restriction rules](https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction)).
  `SocketAddr` là đầu nối TCP trực tiếp, được Front Door chuyển tiếp dưới
  dạng `X-Azure-SocketIP` và nối thêm vào vị trí ngoài cùng bên phải của
  `X-Forwarded-For`; `RemoteAddr` khớp với `X-Azure-ClientIP`, thứ mà
  Microsoft nói là "có thể bị người dùng ghi đè tùy ý"
  ([Front Door HTTP headers](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)).
  Trình điều khiển dùng `SocketAddr` theo mặc định, thứ mà một client bị chặn
  không thể tự thay đổi. `azure_match_variable` phải khớp với header mà
  Shieldon dùng để đọc IP client: với `SocketAddr`, hãy đọc `X-Azure-SocketIP`
  (hoặc mục ngoài cùng bên phải của `X-Forwarded-For`), tuyệt đối không đọc
  `X-Azure-ClientIP`, nếu không Shieldon sẽ chặn địa chỉ do client tự viết
  còn quy tắc biên lại so sánh một địa chỉ khác (một `X-Forwarded-For` giả
  mạo thậm chí có thể khiến địa chỉ của người khác bị chặn). Thiết lập sẵn
  proxy tin cậy `azure` đọc `X-Azure-SocketIP`. Chỉ đặt `RemoteAddr` khi có
  một proxy tin cậy nằm phía trước Front Door và Shieldon đọc địa chỉ mà
  proxy đó chuyển tiếp.
- Các quy tắc của Application Gateway so sánh `RemoteAddr`, tức địa chỉ của
  kết nối, và `IPMatch` của nó chỉ nhận IPv4
  ([custom rules](https://learn.microsoft.com/en-us/azure/web-application-firewall/ag/custom-waf-rules-overview));
  các lệnh chặn IPv6 bị bỏ qua với trạng thái `unsupported`.
- Tài liệu tham khảo của Front Door không nói rõ `IPMatch` có nhận IPv6 hay
  không, nên các lệnh chặn IPv6 cũng bị bỏ qua ở đó trừ khi bật
  `azure_ipv6`; hãy thử nghiệm trên chính sách của bạn trước khi bật, vì một
  lần ghi bị từ chối sẽ làm dừng luôn cả các lệnh chặn IPv4.

Giới hạn ([Front Door](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-front-door-standard-and-premium-service-limits),
[Application Gateway](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-application-gateway-limits)):
100 quy tắc tùy chỉnh mỗi chính sách trên cả hai dịch vụ, dùng chung với các
quy tắc của riêng bạn; 600 dải IP mỗi quy tắc tùy chỉnh (Front Door classic)
hoặc mỗi điều kiện khớp (Front Door Standard và Premium); 540 dải IP mỗi
điều kiện khớp trên Application Gateway, 600 nếu dùng CRS 3.2 hoặc DRS.
`azure_values_per_rule` mặc định là 600 trên Front Door và 540 trên
Application Gateway (tối đa 600), và độ ưu tiên của Application Gateway chạy
từ 1 đến 100. Trình điều khiển từ chối ghi nhiều hơn
`azure_max_rules × azure_values_per_rule` mục (mặc định 6,000 hoặc 5,400);
hãy giữ `max_entries` trong giới hạn đó.

## IP thực của client phía sau biên

Phía sau một biên, kết nối đi đến từ chính biên đó: mọi lệnh chặn sẽ rơi hết
vào địa chỉ của biên. Hãy đặt `SHIELDON_TRUSTED_PROXY_PRESET`
(`shieldon.trusted_proxies.preset`) bằng tên biên, khi đó Shieldon sẽ đọc
địa chỉ client từ header của biên, và chỉ làm vậy khi kết nối thực sự đến từ
các dải IP đã công bố của biên (hoặc từ các proxy liệt kê trong
`shieldon.trusted_proxies.proxies`), lần ngược `X-Forwarded-For` từ bên phải
sang. Mỗi lúc chỉ dùng một thiết lập sẵn: mỗi biên gửi các header khác nhau.

| Thiết lập sẵn | Header | Các dải được tin cậy | Nguồn |
|---|---|---|---|
| `cloudflare` | `CF-Connecting-IP` | Các dải IP của Cloudflare | [HTTP headers](https://developers.cloudflare.com/fundamentals/reference/http-headers/), [IP list API](https://developers.cloudflare.com/api/resources/ips/methods/list/) |
| `aws` | `X-Forwarded-For` | Các máy chủ hướng về origin của CloudFront (`CLOUDFRONT_ORIGIN_FACING`) | [Custom origin behaviour](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/RequestAndResponseBehaviorCustomOrigin.html), [ip-ranges.json syntax](https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-syntax.html) |
| `google` (hoặc `gcp`) | `X-Forwarded-For`, trừ đi địa chỉ của chính bộ cân bằng tải | `130.211.0.0/22`, `35.191.0.0/16`, `2600:2d00:1:1::/64` | [External Application Load Balancer](https://docs.cloud.google.com/load-balancing/docs/https) |
| `azure` | `X-Azure-SocketIP` | thẻ dịch vụ `AzureFrontDoor.Backend` | [Front Door headers](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol), [origin security](https://learn.microsoft.com/en-us/azure/frontdoor/origin-security), [service tags download](https://www.microsoft.com/download/details.aspx?id=56519) |

- Bộ cân bằng tải của Google nối thêm `client, load-balancer` vào
  `X-Forwarded-For`, nên thiết lập sẵn này bỏ qua một mục sau mỗi chặng đến
  từ các dải của Google, và chỉ khi đó mới bỏ qua; một reverse proxy của
  riêng bạn đứng ngay trước PHP không làm lệch IP client.
- `X-Azure-SocketIP` là địa chỉ mà các quy tắc `SocketAddr` của Front Door
  đem so sánh; header `X-Azure-ClientIP` có thể bị client ghi đè không bao
  giờ được đọc.
- AWS Application Load Balancer không có dải IP công bố sẵn: hãy thêm các
  subnet của nó vào `proxies`. Khi đứng sau cả CloudFront lẫn ALB, thiết lập
  sẵn sẽ tin cậy cả hai.
- Các dải IP được đóng gói sẵn cùng Shieldon, kèm ngày phát hành của chúng.
  `php artisan shieldon:edge-ranges [preset]` tải về danh sách của Cloudflare
  và AWS (hoặc đọc tệp service tags của Azure với `--file`, vì Microsoft
  đặt tệp đó sau một trang tải xuống) rồi lưu vào cơ sở dữ liệu (một hàng
  trong bảng `shieldon_files`), bản lưu này khi đó sẽ được ưu tiên hơn dữ liệu
  đóng gói sẵn. Mọi máy chủ đều đọc chung bản sao đó, nên chỉ cần chạy lệnh
  trên một máy chủ mỗi tuần một lần. Một yêu cầu sẽ đọc bản sao từ kho cache
  cài đặt (truy vấn bảng nếu cache trượt, rồi giữ trong `cache_ttl`), và một
  lần làm mới sẽ ghi ngay vào cache; một worker chạy dài hạn giữ nó trong bộ
  nhớ tối đa một phút. Không có gì được tải từ mạng trong lúc xử lý yêu cầu.
  Google chỉ ghi tài liệu các dải IP dưới dạng văn bản, nên chúng thay đổi
  theo các bản phát hành Shieldon.
- `shieldon:doctor` cảnh báo khi các dải đang sử dụng đã cũ hơn 90 ngày hoặc
  bản sao đã lưu không thể đọc hay sử dụng được. Bảng điều khiển hiển thị
  cùng bản sao đó và cho phép chỉnh sửa ([Các dải mạng biên](#các-dải-mạng-biên));
  một lần làm mới sau đó sẽ ghi đè các chỉnh sửa đó.

Phần này chỉ áp dụng cho `Visitor` của riêng Shieldon. `TrustProxies` và
`Request::ip()` của Laravel không bị đụng tới, nên hãy cấu hình cả chúng cho
phần còn lại của ứng dụng (với Cloudflare, hãy tin cậy các dải của nó và đọc
`CF-Connecting-IP`, hoặc dùng một gói làm việc đó). Nếu có một bộ cân bằng
tải nằm giữa biên và PHP, hãy xem [Chạy trên nhiều máy chủ](several-servers.md).

## Xem thêm

- [fail2ban](fail2ban.md): chặn trên một máy chủ đơn lẻ nhận kết nối trực
  tiếp, không có biên phía trước.
- [EDGE.md](../../3.x/design/EDGE.md): thiết kế của quá trình đồng bộ, dành
  cho người đóng góp.
- [Lệnh Artisan](artisan.md): `shieldon:edge-sync`, `shieldon:edge-ranges`,
  `shieldon:doctor --edge`.
