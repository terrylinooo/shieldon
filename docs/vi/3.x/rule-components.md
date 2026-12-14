# Thành phần quy tắc

[Tất cả tài liệu](README.md)

Trang **Thành phần quy tắc** (Rule components) trong bảng quản trị cho phép sắp xếp thứ tự các bước kiểm tra, bật và tắt chúng, quản lý các tùy chọn của từng bước, và tạo thành phần mới mà không cần viết mã nguồn. Trang này trình bày nơi lưu trữ thứ tự, quy trình kiểm tra thứ tự đánh giá mọi thay đổi, cách tách biệt các thay đổi từ nhiều người cùng lúc, các thành phần bạn tạo ngay trên bảng quản trị, và tính năng chạy thử một yêu cầu qua quy trình kiểm tra. Để tìm hiểu bản thân các bước, xem [Cách hoạt động](how-it-works.md).

## Giao diện trang

![Trang Thành phần quy tắc: mỗi bước kiểm tra được hiển thị như một thẻ theo đúng thứ tự chạy, gồm căn cứ ra quyết định, chi phí xử lý trên mỗi yêu cầu, các tùy chọn, công tắc bật/tắt và các nút lên/xuống.](../../images/panel-components.png)

Trang này (`components:view`) liệt kê mọi bước của quy trình kiểm tra dưới dạng các thẻ theo thứ tự thực thi: bước đó quyết định dựa trên yếu tố nào và tốn chi phí gì cho mỗi yêu cầu (kiểm tra trong bộ nhớ, một lần truy vấn cơ sở dữ liệu, ghi bộ đếm hay tra cứu DNS), các tùy chọn của bước (những cấu hình trước đây nằm ở trang Cài đặt, được lưu từ thẻ với quyền `settings:update`), một công tắc bật/tắt cùng các nút di chuyển lên và xuống. Trình đọc màn hình sẽ đọc rõ từng bước di chuyển ("Request frequency moved to position 3 of 12"). Mọi thay đổi có hiệu lực từ yêu cầu tiếp theo và được ghi lại trong [nhật ký kiểm toán](admin-panel.md).

Trang này được bảo vệ bởi bốn quyền:

| Quyền hạn | Những gì được phép làm |
|---|---|
| `components:view` | Xem trang, kiểm tra thứ tự và chạy thử một yêu cầu. |
| `components:create` | Tạo mới một thành phần. |
| `components:update` | Chỉnh sửa thành phần, lưu thứ tự và trạng thái bật/tắt, và khôi phục quy trình kiểm tra về cấu hình gốc. |
| `components:delete` | Xóa một thành phần. |

![Tab About của trang Thành phần quy tắc: giải thích cách quy trình kiểm tra hoạt động, và bộ kiểm tra thứ tự phía máy chủ báo không có vấn đề nào cần sửa.](../../images/panel-components-about.png)

Tab **About** của trang giải thích cách hoạt động của thứ tự thực thi và liệt kê những gì bộ [kiểm tra thứ tự](#kiem-tra-thu-tu) phát hiện trong thứ tự đang chỉnh sửa; tab này hiển thị một dấu chấm thông báo khi có lỗi hoặc cảnh báo.

## Nguồn gốc của thứ tự thực thi

`shieldon.stages` giữ vai trò mặc định, và trang này chỉ lưu những thay đổi bạn điều chỉnh so với mặc định đó vào ba cấu hình mà chỉ trang này mới được phép sửa (endpoint Settings từ chối chúng):

- `pipeline.order`: thứ tự các bước, chỉ được lưu khi khác với thứ tự mặc định.
- `pipeline.enabled` và `pipeline.disabled`: các bước được bật hoặc tắt so với trạng thái mặc định của chúng. Bước nào bạn chưa từng bật/tắt vẫn tiếp tục tuân theo tệp cấu hình.

Các cấu hình này được hợp nhất với tệp cấu hình trên mọi yêu cầu:

- Khi chưa lưu gì, các bước trong cấu hình chạy đúng theo thứ tự của chúng. Các bước sẵn có của Shieldon bị lược bỏ khỏi `shieldon.stages` vẫn được liệt kê trong trạng thái tắt, nằm sau bước tích hợp đứng trước nó trong thứ tự mặc định; các thành phần tạo trong bảng quản trị được đặt trước bộ lọc đầu tiên và ở trạng thái tắt.
- Thứ tự đã lưu được giữ nguyên. Một bước mới được thêm sau đó (một lớp thêm vào `shieldon.stages`, hoặc một thành phần mới) được chèn vào ngay sau bước đứng trước nó theo thứ tự mặc định; một bước không còn tồn tại sẽ bị bỏ qua và được `shieldon:doctor` cùng trang này nêu tên cho đến khi thứ tự được lưu lại.
- Một bước nằm trong `pipeline.disabled` sẽ tắt, nằm trong `pipeline.enabled` sẽ bật, và mọi bước khác sẽ bật nếu có mặt trong `shieldon.stages`. Nhờ đó, việc thêm hoặc bỏ một lớp trong `shieldon.stages` vẫn hoạt động bình thường sau khi trang đã lưu một thứ tự, trừ khi bước đó từng bị bật/tắt trực tiếp trên trang.

Một bước đang tắt sẽ không bao giờ được khởi tạo, nên hàm tạo của nó không tốn chi phí nào và các tùy chọn bị cấu hình sai cũng không thể làm lỗi yêu cầu.

### Quay lại cấu hình gốc

Trang đánh dấu mỗi công tắc đã được chỉnh sửa tại đây ("Set here"). Nút **Back to the configuration** (quyền `components:update`, có ghi nhật ký kiểm toán; API là `DELETE /shieldon/api/components/pipeline`) sẽ xóa cả ba cấu hình nói trên. Hộp thoại xác nhận sẽ cho biết có bao nhiêu thành phần được tạo tại đây sẽ bị tắt đi (một thành phần luôn ở trạng thái tắt trừ khi được bật tại đây), và thao tác này cũng bị đánh giá như một thay đổi thứ tự: việc đặt lại khiến quy tắc lưu trữ bị tắt trong khi lệnh cấm đang bật sẽ yêu cầu nhập lại mật khẩu.

`php artisan shieldon:pipeline --reset` làm điều tương tự từ máy chủ: lệnh liệt kê các bước sẽ bị tắt cùng kết quả của bộ kiểm tra thứ tự sau khi đặt lại, rồi hỏi xác nhận; khi chạy không có terminal (ví dụ trong script triển khai) cần thêm `--force`. Thao tác này cũng được ghi vào nhật ký kiểm toán. Riêng `shieldon:pipeline` không kèm cờ sẽ in ra thứ tự đang áp dụng và các bước đã bị thay đổi từ bảng quản trị; `shieldon:doctor` và [trang System](admin-panel.md) cũng hiển thị thông tin tương tự.

## Kiểm tra thứ tự

Mọi thứ tự đều được đánh giá trên máy chủ trước khi lưu (cũng như mọi thay đổi đối với một thành phần đang bật), và trang sẽ hiển thị kết quả phát hiện ngay trong lúc bạn chỉnh sửa. Một thứ tự có lỗi sẽ bị từ chối (mã 422, kèm danh sách phát hiện). Chỉ các bước tự mô tả được mình là gì ([`DescribedStage`](extending.md)) mới được đưa vào đánh giá.

Một số quy tắc áp dụng cho mọi bước, dựa trên những gì bước đó khai báo:

| Phát hiện | Mức độ | Lý do |
|---|---|---|
| Một bước có thể cho phép (`allow`) chạy bên dưới một bộ lọc | lỗi đối với các bước của Shieldon, cảnh báo đối với thành phần tùy chỉnh hoặc bước của ứng dụng | Khách truy cập được bước đó cho qua vẫn bị đếm, và có thể bị thử thách trước đó. Một thành phần tùy chỉnh có thể cố tình làm vậy (đếm tất cả mọi người, rồi cho API bỏ qua kiểm tra cookie). |
| Một bước từ chối hoặc thử thách (không phải bộ lọc, và không thể cho phép) chạy bên dưới một bộ lọc | cảnh báo | Yêu cầu bị đếm trước, và bộ lọc có thể thử thách hoặc cấm nó trước khi tới bước kia. |
| Một bước tra cứu DNS không thể cho phép chạy trước một bước từ chối ít tốn kém hơn | cảnh báo | Yêu cầu đáng lẽ đã bị từ chối ở bước rẻ hơn lại phải tốn một lần tra cứu DNS. |
| Tất cả các bước đều tắt | cảnh báo | Mọi yêu cầu đều được cho đi qua. |

Các quy tắc khác bảo vệ kỳ vọng của quản trị viên đối với các bước sẵn có của Shieldon, dựa theo mã định danh của chúng:

| Phát hiện | Mức độ | Lý do |
|---|---|---|
| Quy tắc lưu trữ (`rule_list`) chạy bên dưới một bước chặn (không phải bộ lọc), ngoại trừ quy tắc IP và bước có thể cho phép (hàng tiếp theo) | lỗi | Một địa chỉ được cho phép trên trang Rules vẫn có thể bị chặn. |
| Một bước có thể cho phép, ngoài quy tắc IP, chạy phía trên quy tắc lưu trữ | lỗi đối với trình thu thập dữ liệu đáng tin cậy, cảnh báo đối với thành phần hoặc bước của ứng dụng | Đối tượng được nó cho qua sẽ bỏ qua các lệnh cấm thủ công và tạm thời. |
| Quy tắc IP (`ip`) chạy bên dưới một bước chặn, ngoại trừ quy tắc lưu trữ | lỗi | Danh sách cho phép của nó không còn được ưu tiên nữa. |
| Quy tắc lưu trữ chạy phía trên quy tắc IP | cảnh báo | Một lệnh cấm sẽ thắng danh sách cho phép của quy tắc IP. |
| Một thành phần hoặc bước của ứng dụng có thể cho phép chạy phía trên quy tắc IP | cảnh báo | Đối tượng được nó cho qua sẽ bỏ qua danh sách từ chối IP. |
| Một bước chặn (không phải bộ lọc) và không thể cho phép, ngoài quy tắc IP, quy tắc lưu trữ và bước yêu cầu lệnh cấm, chạy phía trên trình thu thập dữ liệu đáng tin cậy | cảnh báo | Một công cụ tìm kiếm thật khớp với quy tắc đó sẽ bị chặn trước khi kịp xác minh. |
| Một bước yêu cầu lệnh cấm (honeypot, probe quét lỗ hổng) chạy phía trên một bước có thể cho phép, ngoài quy tắc IP và quy tắc lưu trữ | cảnh báo | Bất kỳ ai lẽ ra được bước kia cho phép, như trình thu thập dữ liệu đáng tin cậy, sẽ bị cấm thay vào đó. |
| Giới hạn phiên trực tuyến chạy mà không có bộ lọc tần suất ở phía trên | cảnh báo | Một bot bỏ qua cookie sẽ chiếm một suất mới trên mỗi yêu cầu. |
| Quy tắc lưu trữ đang tắt trong khi lệnh cấm tạm thời đang bật | cảnh báo | Các lệnh cấm vẫn được lưu nhưng không có gì thực thi chúng. |

Vì vậy, hãy giữ [honeypot](honeypot.md) và [probe quét lỗ hổng](scanner-probes.md) bên dưới quy tắc IP, quy tắc lưu trữ và trình thu thập dữ liệu đáng tin cậy, đúng như mặc định.

### Các thay đổi làm nới lỏng tường lửa

Bất kỳ thay đổi nào phát sinh một phát hiện làm nới lỏng tường lửa đều yêu cầu nhập lại mật khẩu giống như các thay đổi nhạy cảm khác (trả về 423 cho đến khi xác nhận): tắt toàn bộ các bước, tắt quy tắc lưu trữ trong khi lệnh cấm tạm thời đang bật, hoặc đặt một thành phần hay bước của ứng dụng có thể cho phép lên phía trên quy tắc lưu trữ hoặc quy tắc IP (bất kỳ ai được nó cho phép đi qua dựa vào header hay user agent giả mạo sẽ bỏ qua các lệnh cấm hoặc danh sách từ chối IP). Quy định này áp dụng khi lưu thứ tự, khi sửa một thành phần đang bật (chuyển từ từ chối sang cho phép) và khi đặt lại về cấu hình gốc. Đây là [khoảng thời gian xác nhận](panel-accounts.md) thông thường: trong vòng 15 phút kể từ khi nhập mật khẩu sẽ không hỏi lại, và thẻ kết quả vẫn nêu rõ thay đổi đó làm nới lỏng điểm nào.

## Lưu đồng thời

Các thay đổi đối với thứ tự và thành phần được thực hiện tuần tự dưới một khóa cache (`settings.cache_store`), và mỗi thay đổi đều được kiểm tra lại dựa trên trạng thái bên trong khóa, nên hai người cùng lưu một lúc không thể vô tình lưu kết hợp ra một trạng thái vi phạm kiểm tra; người chờ quá lâu sẽ nhận mã 409 và thử lại. Cơ chế khóa chỉ hiệu quả tương đương với cache store: một store không hỗ trợ khóa, hoặc driver `null` hay `array`, sẽ không khóa được gì giữa hai yêu cầu, còn `file` hay `apc` chỉ khóa trên một máy chủ đơn lẻ (`shieldon:doctor` sẽ cảnh báo khi có sử dụng thành phần).

Trang cũng gửi kèm phiên bản của quy trình kiểm tra mà nó đã tải (`version` trong `GET /shieldon/api/components`, là mã băm của ba cấu hình và các thành phần đã lưu) khi lưu, đặt lại hoặc sửa một thành phần: nếu người khác đã thay đổi quy trình kiểm tra trước đó, máy chủ sẽ trả về 409, trang tự tải lại dữ liệu mới, giữ nguyên chỉnh sửa của bạn khớp vào đó để bạn lưu lại. Một script gọi API của bảng quản trị có thể bỏ qua `version` để ghi đè theo lần gọi cuối cùng.

`Shieldon::updateSettings()` và `shieldon:migrate-config` ghi trực tiếp vào cấu hình mà không qua kiểm tra thứ tự và không có khóa. `updateSettings()` cũng nhận các khóa `pipeline.*`, vì vậy thứ tự ghi bằng cách đó sẽ không được kiểm tra; `migrate-config` không bao giờ ghi chúng (lệnh chỉ báo tên các lớp cần thêm vào `shieldon.stages`). Hãy quản lý thứ tự thông qua trang bảng quản trị và `shieldon:pipeline`.

## Thành phần tạo trong bảng quản trị

Với quyền `components:create`, bạn có thể tạo một thành phần không cần mã nguồn: đặt tên, mô tả mục đích, từ 1 đến 20 điều kiện, chọn yêu cầu phải thỏa mãn tất cả hay bất kỳ điều kiện nào, rồi chọn hành động cho phép, từ chối hoặc thử thách. Một điều kiện có thể đọc đường dẫn (path), phương thức (method), header (có được gửi, bằng, chứa), user agent (chứa, bằng) hoặc địa chỉ (thuộc dải IPv4 hoặc IPv6), và có thể phủ định điều kiện đó.

### Cách khớp đường dẫn

- Đường dẫn của yêu cầu được đọc theo hai cách, cả hai đều giải mã URL một lần: theo cách router của Laravel khớp nó (cắt `/` ở cuối rồi giải mã, nên `//` ở đầu, `.`, `..` và `/` đã mã hóa vẫn giữ nguyên), và dạng đã chuẩn hóa (resolved), tức đã rút gọn các ký tự đó. Do đó `/%61dmin` và `/admin/` đều là `/admin` ở cả hai cách, trong khi `/x/../admin`, `//admin` và `/admin%2F` là các route khác đối với router (route catch-all sẽ xử lý chúng) còn ở dạng chuẩn hóa thì là `/admin`. Các router khác có thể đọc đường dẫn theo cách khác; vì phán quyết cho phép đòi hỏi phải khớp cả hai cách đọc, cách này đảm bảo an toàn tối đa. Toán tử "starts with" (bắt đầu bằng) không bao giờ coi một phân đoạn rỗng là nằm dưới đường dẫn, nên `/webhooks//x` không nằm dưới `/webhooks`.
- Thành phần từ chối hoặc thử thách sẽ khớp khi các điều kiện thỏa mãn trên **một trong hai** cách đọc, nên `/x/../admin` vẫn bị chặn bởi quy tắc từ chối `/admin`; thành phần cho phép chỉ khớp khi thỏa mãn trên **cả hai** cách đọc, nên `/x/../webhooks` hay `/webhooks/../admin` không thể mượn quyền cho phép viết cho `/webhooks`. Điều kiện phủ định đường dẫn tuân theo đúng quy tắc đó: quy tắc từ chối "POST và không phải `/api`" sẽ chặn `POST /login/../api`.
- Đường dẫn của điều kiện được ghi ở dạng đã chuẩn hóa (biểu mẫu từ chối các chuỗi thoát `%`, `//`, `.`, `..` và dấu `/` ở cuối).
- "Is" (bằng) so sánh toàn bộ đường dẫn; "starts with" dừng ở ranh giới phân đoạn, nên `/webhooks` khớp với `/webhooks` và `/webhooks/github` nhưng không khớp `/webhooksevil`; ký tự `*` trong mẫu đại diện cho chuỗi ký tự bất kỳ, bao gồm cả `/`.
- Phương thức `GET` cũng khớp luôn với `HEAD`, giống cách Laravel định tuyến.

Không sử dụng biểu thức chính quy, nên điều kiện không thể bị làm chậm; một mẫu chứa tối đa 8 dấu `*` và khớp với độ phức tạp tối đa O(n·m) (tích độ dài đường dẫn và độ dài mẫu, cả hai đều có giới hạn).

### Sử dụng thành phần

Một yêu cầu bị thành phần chặn được ghi nhật ký với lý do `custom_rule` kèm tên của thành phần. Thành phần mới tạo mặc định ở trạng thái tắt: hãy thử nghiệm yêu cầu trước, sau đó mới bật lên và lưu thứ tự.

Các thành phần được lưu trong bảng `shieldon_components` (tối đa 100 thành phần) và được cache cùng các cấu hình khác (`settings.cache_store`, `settings.cache_ttl`); mỗi máy chủ chỉ khởi tạo thành phần một lần cho mỗi phiên bản của bảng, và chỉ những thành phần đang bật mới được đọc, nên trang web không dùng thành phần nào sẽ không tốn chi phí gì cho chúng.

Một dòng dữ liệu không còn hợp lệ (do chỉnh sửa thủ công trong cơ sở dữ liệu) sẽ được liệt kê trên trang kèm nguyên nhân lỗi và có thể xóa ngay tại đó. Khi đang tắt sẽ không có gì đọc tới nó; khi đang bật, mọi yêu cầu qua middleware sẽ báo lỗi 500 vì tường lửa hoạt động theo nguyên tắc đóng an toàn (fail closed) thay vì bỏ qua quy tắc, cho đến khi dòng đó bị xóa trên trang; `shieldon:doctor` cũng báo lỗi cho tới lúc đó.

Thành phần không thể đọc chuỗi truy vấn (query string) hoặc phần thân (body) của yêu cầu (đối tượng `Visitor` không chứa cả hai thứ đó). Với bất kỳ logic nào vượt quá khả năng của điều kiện, hãy viết một [bước của riêng bạn](extending.md).

## Thử nghiệm yêu cầu

Trang này cho phép chạy thử một yêu cầu mẫu (địa chỉ, phương thức, đường dẫn, user agent, header) qua thứ tự đang lưu hoặc thứ tự đang chỉnh sửa, và cho biết bước nào sẽ quyết định nó cùng lý do. Chỉ các bước kiểm tra trong bộ nhớ được chạy: quy tắc lưu trữ, trình thu thập dữ liệu đáng tin cậy, quy tắc DNS ngược và các bộ lọc đều được bỏ qua, nên việc chạy thử không đếm, không lưu và không tra cứu gì cả.

## Xem thêm

- [Cách hoạt động](how-it-works.md): các bước và phán quyết của chúng.
- [Mở rộng](extending.md): các bước của riêng bạn, cũng hiển thị trên trang này.
- [Giới hạn đã biết](known-limitations.md): REST API và máy chủ MCP hiện chưa hỗ trợ đọc hoặc thay đổi quy trình kiểm tra.
