# Trình điều khiển CAPTCHA

[Tất cả tài liệu](README.md)

Người truy cập bị thử thách sẽ nhìn thấy một trang có CAPTCHA. Việc giải đúng
sẽ gỡ bỏ lệnh chặn tạm thời và đặt lại bộ đếm của các bộ lọc, để yêu cầu tiếp
theo đi qua. Trang này so sánh các trình điều khiển, giải thích cách các trình
điều khiển tự lưu trữ (self-hosted) quản lý token, đồng thời trình bày chi
tiết về proof of work và câu đố thanh trượt (slider puzzle): mỗi loại chứng
minh được gì, không ngăn được gì, và tiêu tốn bao nhiêu.

## Chọn trình điều khiển

`shieldon.captcha.driver` (`SHIELDON_CAPTCHA_DRIVER`) chọn loại thử thách mà
người truy cập bị thử thách phải giải; trang Cài đặt (Settings) của bảng điều
khiển có thể chuyển đổi nó trong lúc chạy. Sau khi chuyển đổi (nhất là sang
`slider`, nơi lệnh kiểm tra khóa, thư mục cache và các view), hãy chạy
`php artisan shieldon:doctor` một lần.

| Trình điều khiển | Người truy cập làm gì | Bên thứ ba |
|---|---|---|
| `image` (mặc định) | Nhập các ký tự trong một hình ảnh được vẽ bằng GD. | Không. |
| `pow` | Không làm gì: trình duyệt tính toán trong giây lát rồi tự gửi biểu mẫu. | Không. |
| `slider` | Kéo mảnh ghép vào ô trống của bức ảnh được vẽ bằng GD (hoặc dùng các phím mũi tên). | Không. |
| `recaptcha`, `recaptcha_v3` | Đánh dấu vào hộp kiểm của Google, hoặc không làm gì (v3 chấm điểm ở chế độ nền). | Google. |
| `turnstile` | Thường không cần làm gì; Cloudflare tự quyết định. | Cloudflare. |

- Các trình điều khiển `image` và `slider` cần phần mở rộng GD (`ext-gd`);
  nếu thiếu, người truy cập đầu tiên bị thử thách sẽ gặp trang lỗi.
- `recaptcha` và `recaptcha_v3` đọc `RECAPTCHA_SITE_KEY` và
  `RECAPTCHA_SECRET_KEY`; `turnstile` đọc `TURNSTILE_SITE_KEY` và
  `TURNSTILE_SECRET_KEY`. `captcha.timeout` (5 giây) là thời gian Shieldon chờ
  các dịch vụ này phản hồi.
- Với `recaptcha_v3`, một người truy cập có điểm dưới `min_score` (0.5) sẽ
  không có câu đố dự phòng và liên tục thấy thông báo "kiểm tra thất bại" cho
  đến khi hết thời gian chặn, nên đừng chỉ dựa vào nó cho những trang mà người
  dùng bắt buộc phải truy cập được.
- Các script của nhà cung cấp phải được cho phép trong
  Content-Security-Policy của bạn; các trang của Shieldon dùng nonce từ
  `Vite::useCspNonce()` nếu có.

Để thêm trình điều khiển của riêng bạn, hãy xem [Mở rộng](extending.md).

## Route thử thách

Biểu mẫu gửi tới `captcha.route.path` (`shieldon/challenge`) và đưa người
truy cập quay lại trang họ đã yêu cầu. Route này chạy bên ngoài nhóm
middleware `web`: nó không cần session hay CSRF token, và các middleware thiết
lập ngôn ngữ từ session hoặc người dùng sẽ không chạy cho nó, nên trang hiển
thị sau khi trả lời sai sẽ dùng ngôn ngữ mặc định của ứng dụng.

`captcha.route.middleware` (`throttle:10,1`, 10 lần một phút) ngăn các client
gửi ồ ạt yêu cầu xác minh tới nhà cung cấp qua route này, và cũng là thứ kìm
hãm các trình giải tự động bằng script.

## Token tự lưu trữ

Ba trình điều khiển tự lưu trữ không lưu session: biểu mẫu mang theo một
token gắn với IP của người truy cập, chỉ có giá trị cho một lần thử và được
tiêu thụ trong kho đếm. Nó được ký bằng `SHIELDON_CAPTCHA_SECRET` nếu được
thiết lập, ngược lại dùng khóa suy ra từ `APP_KEY`. Khi chạy trên nhiều máy
chủ, mỗi máy chủ cần có cùng khóa và cùng kho đếm; xem
[Chạy trên nhiều máy chủ](several-servers.md).

## Proof of work

Proof of work (`pow`) hoạt động theo tinh thần của
[ALTCHA](https://altcha.org/): trang công bố mã băm SHA-256 của một salt ngẫu
nhiên và một con số bí mật, rồi một đoạn script trong trình duyệt thử các số
cho đến khi tìm ra nó, sau đó gửi biểu mẫu; máy chủ kiểm tra đáp án bằng một
phép băm. Đoạn script được nhúng trực tiếp trong trang, kể cả trên các trang
HTTP; không có tệp bên ngoài, cookie hay theo dõi nào.

- Điều nó chứng minh là client có chạy JavaScript; việc đốt CPU không phải
  mục đích chính. Một trình giải bằng script (chạy cùng phép tìm kiếm bằng mã
  máy) chỉ tốn vài mili-giây cho mỗi token, và khi giải xong nó gỡ thử thách
  rồi đặt lại bộ đếm của các bộ lọc, nên một client như vậy chỉ bị kìm lại
  bởi giới hạn tốc độ của route thử thách (`captcha.route.middleware`, 10 lần
  một phút); cơ chế nâng cấp mức chặn cũng không bắt được nó. Để ngăn
  scraper, hãy siết chặt giới hạn đó hoặc dùng `image`, `turnstile` hay
  `recaptcha`.
- `max_number` thiết lập độ khó, tức số lượng con số tối đa mà trình duyệt sẽ
  thử (từ 1,000 đến 10,000,000). Trường hợp xấu nhất ở mức mặc định 250,000:
  khoảng 0.3 giây trên Chrome máy tính để bàn (đo thực tế), 1 đến 1.5 giây
  trên điện thoại tầm trung và khoảng 3 giây trên điện thoại cấu hình thấp
  đời cũ (ước tính); trung bình bằng một nửa thời gian đó. Tăng gấp đôi
  `max_number` sẽ làm thời gian tăng gấp đôi.
- Khi có Content-Security-Policy, trang phải truyền nonce của nó
  (`Vite::useCspNonce()`; `FormOptions` nếu không dùng Laravel) nếu không
  script sẽ bị chặn. CAPTCHA hình ảnh không cần script. Trước khi script chạy,
  dòng trạng thái sẽ cho biết cần làm gì nếu nó không chạy được: bật
  JavaScript, hoặc liên hệ với trang web nếu cài đặt của trang đang chặn bước
  kiểm tra.
- Sau một lần thử thất bại, nó sẽ đợi người truy cập nhấn nút thay vì tự gửi
  biểu mẫu. Trong một tab chạy nền, nó vẫn tiếp tục tính toán với các lát
  thời gian dài hơn.

## Câu đố thanh trượt

Câu đố thanh trượt (`slider`) theo cơ chế tương tác của
[rc-slider-captcha](https://github.com/caijf/rc-slider-captcha): GD cắt một
ô trống hình mảnh ghép ra khỏi bức ảnh, và người truy cập kéo mảnh ghép vào
đó bằng chuột, ngón tay hoặc bút, hoặc di chuyển bằng các phím mũi tên (giữ
Shift để dịch mười pixel, dùng Home và End) rồi nhấn Enter hoặc bấm nút. Khi
thả tay, tay kéo bị khóa lại, hiện thông báo đang gửi đáp án và gửi biểu mẫu
ngay sau đó; không có dấu hiệu nào cho thấy đã qua hay chưa trước khi máy chủ
kiểm tra xong. Sau một lần thử thất bại, nó đợi người dùng bấm nút, và mảnh
ghép vẫn có thể di chuyển được.

### Những gì nó không ngăn được

Ưu điểm của nó so với `image` chỉ là trải nghiệm trên màn hình cảm ứng, không
hơn. Hãy nắm rõ những gì nó không ngăn chặn được:

- **Đoán mù.** Một script không hề nhìn vào bức ảnh, cứ gửi đại một tọa độ x
  trong phạm vi hợp lệ, sẽ vượt qua với tỷ lệ (2 × tolerance + 1) / số vị
  trí: khoảng 5% ở mức mặc định (đo thực tế: 5.4% trên 4,000 lần thử). Trình
  điều khiển từ chối các cài đặt trên 6%. Mỗi lần qua sẽ gỡ thử thách và đặt
  lại bộ đếm.
- **Tìm ô trống.** Ô trống hiện rõ mồn một trên bức ảnh. Độ đổ bóng của ô
  trống thay đổi theo mỗi lần vẽ, giúp chống lại phép so sánh hệ số cố định;
  tuy nhiên chuẩn hóa khớp mẫu (một lời gọi OpenCV), phát hiện cạnh hoặc mô
  hình thị giác vẫn tìm ra nó. Một ô mồi nhạt hơn có hình dạng khác có thể
  được cắt ở bên phải nó (không bao giờ ở bên trái, nơi người truy cập kéo
  từ đầu sẽ chạm phải trước): điều này buộc con người nhìn vào hình dạng chứ
  không thêm tác dụng gì trước máy móc, vì ô tối nhất hoặc ô ngoài cùng bên
  trái vẫn là ô thật.
- **Giả mạo thao tác kéo.** Các kiểm tra thao tác kéo (tối thiểu 300 ms,
  `min_duration`; vệt con trỏ không phải đường thẳng tắp với tốc độ đều) đều
  do trình duyệt của người truy cập tạo ra, và câu trả lời bằng bàn phím thậm
  chí không có vệt nào, nên bot có thể gửi bất cứ dữ liệu nào đạt yêu cầu.
  Chúng chỉ làm tăng chi phí viết script, không hơn.

### Giới hạn số lần trượt

Thứ giữ chân một script lại là giới hạn tốc độ của route thử thách
(`captcha.route.middleware`, 10 lần một phút) và **giới hạn số lần trượt**
(miss limit): sau `max_misses` lần trả lời sai (3), một client — được đếm
theo cách các bộ lọc đếm (một địa chỉ IPv4, hoặc một mạng IPv6 gồm
`ipv6_prefix` bit) — phải chờ tối đa `miss_window` giây (600) và biểu mẫu sẽ
hiển thị số phút phải đợi. Mỗi câu trả lời tiêu tốn một lượt ngay khi đến
nơi, trước khi được kiểm tra, nên các câu trả lời gửi đồng loạt cũng bị tính.
Khi đó một script đoán mù chỉ vượt qua khoảng một cửa sổ trong sáu cửa sổ (đo
thực tế: 15.8% trong 3,000 cửa sổ mười phút). Chỉ những câu trả lời có token
xác thực mới bị tính, nên không ai có thể khóa địa chỉ của người khác. Đối
với scraper, hãy dùng `turnstile` hoặc `recaptcha`.

Cái giá của giới hạn số lần trượt: **mọi người phía sau cùng một địa chỉ đều
được tính là một client.** Người truy cập dùng chung NAT của nhà mạng (CGNAT),
trong một văn phòng hoặc trên một dải `/64` của trường học sẽ dùng chung giới
hạn đó; khi một người trượt ba lần, mọi người truy cập bị thử thách tại đó
đều phải đợi tối đa mười phút. Các nút điều chỉnh: tăng `max_misses`, rút ngắn
`miss_window`, đặt `max_misses` về `0` để tắt giới hạn này (khi đó một script
đoán mù vượt qua khoảng 5.4% số lần thử, chỉ bị kìm bởi giới hạn tốc độ của
route), hoặc chọn trình điều khiển khác nếu trang web có nhiều người dùng sau
các địa chỉ dùng chung.

### Kiểm tra câu trả lời

Chỉ có x là bí mật, và nó không bao giờ rời khỏi máy chủ: token mang theo một
HMAC của nó, và máy chủ kiểm tra giá trị x được gửi lên cùng các pixel trong
phạm vi `tolerance` (4, từ 1 đến 10) quanh nó, tối đa 9 phép HMAC. Mỗi token
chỉ dùng cho một câu trả lời, dù đúng hay sai.

### Kích thước, hình ảnh và chi phí

Bức ảnh có kích thước `width` nhân `height` (320 nhân 160; 200 đến 640 nhân
100 đến 400 pixel) và mảnh ghép có kích thước `piece_size` (50; 30 đến 80).
Mỗi lần gọi `form()` vẽ hai hình ảnh, được nhúng nội tuyến dưới dạng URI
`data:`. Đo trên container thử nghiệm của chúng tôi (PHP 8.4, không có phần
mở rộng coverage): khoảng 3.6 ms CPU so với 1.0 ms của `image`, và trang nặng
khoảng 30 KB (ảnh PNG 256 màu khoảng 9 KB, mảnh ghép khoảng 2.5 KB, mã hóa
base64).

`backgrounds` nhận các hình ảnh của riêng bạn (đường dẫn tuyệt đối tới các
tệp JPEG, PNG, GIF hoặc WebP tối đa 12 megapixel; kích thước khoảng gấp đôi
câu đố là quá đủ), được cắt vừa khung và gửi dưới dạng JPEG nếu GD hỗ trợ.
Lần đầu sử dụng một ảnh lớn sẽ giải mã nó (một tệp PNG 12 MP: 95 đến 145 ms
và 83 MB); một bản sao thu phóng bằng hai lần câu đố được giữ trong tiến trình
và trong `cache_path` (`storage/framework/cache/shieldon`; đặt `null` sẽ chỉ
giữ trong tiến trình), sau đó mỗi trang chỉ tốn khoảng 6 ms trong cùng tiến
trình và 17 ms (5 MB) trong một tiến trình mới.

### Thư mục cache

- Chỉ các trang được phục vụ mới ghi bản sao: thư mục được tạo bởi trang đầu
  tiên, với quyền mặc định trừ đi umask giống cách cache tệp của Laravel tự
  tạo, và mỗi bản sao chỉ có chủ sở hữu đọc được. Các lệnh Artisan không bao
  giờ ghi vào đó, nên lệnh chạy với quyền root hay người dùng deploy sẽ không
  để lại thứ gì mà người dùng máy chủ web không dùng được; các worker Octane
  giữ bản sao trong tiến trình. Người dùng máy chủ web phải có quyền ghi vào
  thư mục này.
- Một bản sao chỉ được dùng nếu người dùng của tiến trình đang đọc là chủ sở
  hữu của nó và nó có đúng kích thước đã thu phóng; một phiên bản mới của bức
  ảnh, hoặc kích thước câu đố mới, sẽ thay thế bản sao cũ của tệp. Các bản
  sao của những ảnh bạn không còn dùng vẫn nằm lại: hãy làm trống `cache_path`
  sau khi thay đổi `backgrounds`.
- Lệnh doctor cho biết nó đã kiểm tra thư mục dưới quyền người dùng nào. Trang
  Hệ thống (System) của bảng điều khiển (`GET /system`) chạy với quyền người
  dùng máy chủ web và cảnh báo khi người dùng đó không thể ghi vào thư mục
  hoặc không sở hữu nó. `php artisan shieldon:doctor`, khi chạy dưới quyền
  người dùng deploy hoặc root, chỉ ghi nhận chủ sở hữu và quyền hạn của thư
  mục, vì thư mục do máy chủ web tạo ra không thuộc về nó; hãy kiểm tra trên
  bảng điều khiển, hoặc chạy lệnh dưới quyền người dùng máy chủ web
  (`sudo -u www-data php artisan shieldon:doctor`). Cả hai đều cảnh báo khi
  thư mục bị thiếu và không thể tạo, cũng như khi một layout hoặc view thử
  thách đã publish bị thiếu phần style của slider.

### Giao diện và khả năng tiếp cận

- Bức ảnh tự thu nhỏ theo trang; script chuyển đổi pixel trên màn hình thành
  pixel của bức ảnh. Các style của nó nằm trong layout thử thách của
  Shieldon, vốn lấy style từ bất kỳ trình điều khiển nào triển khai `HasStyles`;
  nếu dùng trang của riêng bạn, cần đưa `$captcha->styles()` vào thẻ `<style>`.
  Một layout đã publish phải giữ lại `@stack('styles')`; xem
  [Cấu hình](configuration.md). Cũng như `pow`, một CSP cần có nonce, và dòng
  trạng thái sẽ hướng dẫn cần làm gì khi script bị chặn.
- Khả năng tiếp cận (Accessibility): tay kéo mang thuộc tính `role="slider"`
  kèm giá trị của nó, hướng dẫn bàn phím được đọc lên khi nó nhận tiêu điểm,
  và mỗi lần di chuyển bằng bàn phím đều bật nút gửi của biểu mẫu. Người truy
  cập không thể nhìn thấy bức ảnh sẽ không thể giải câu đố: hãy giữ lại liên
  kết liên hệ trên trang thử thách (`pages.contact_url`), hoặc cung cấp một
  trình điều khiển khác.

## Xem thêm

- [Cách hoạt động](how-it-works.md): lệnh chặn tạm thời mà CAPTCHA gỡ bỏ.
- [Không dùng Laravel](without-laravel.md): tự xây dựng trình điều khiển bằng
  PHP thuần.
- [Mở rộng](extending.md): trình điều khiển của riêng bạn.
