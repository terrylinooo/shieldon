# Cookie JavaScript

[Tất cả tài liệu](README.md)

`CookieFilter` thử thách các client không chạy JavaScript. Trang này trình bày
cách bật bộ lọc, đoạn script thiết lập cookie, những yêu cầu nào mang theo
cookie (AJAX, ứng dụng trang đơn, host khác, API client) và những gì bộ lọc
không ngăn chặn được. Bộ lọc này tắt theo mặc định.

## Bật bộ lọc

1. Bỏ ghi chú `Filters\CookieFilter::class` trong `stages` của
   `config/shieldon.php` (hoặc bật nó trên trang
   [Thành phần quy tắc](rule-components.md) của bảng điều khiển).
2. Đặt component vào trong thẻ `<head>` của layout mà mọi trang được bảo vệ
   sử dụng, trước `@vite` và các script của riêng bạn:

   ```blade
   <x-shieldon::cookie-script />
   {{-- Kèm Content-Security-Policy nonce: --}}
   <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />
   ```

   Component in ra một script nội tuyến, thiết lập cookie trong 30 ngày:

   ```html
   <script>document.cookie="ssjd=1; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>
   ```

Sau đó, trình duyệt sẽ gửi cookie này cùng với mọi yêu cầu tới cùng host, bao
gồm cả các lời gọi `fetch` và XHR từ trang, nên chúng sẽ đi qua bình thường.
Một yêu cầu không có cookie được đếm theo từng client: tối đa
`filters.cookie.limit` lần (5) trong vòng `filters.cookie.window` giây (một
giờ) sẽ được cho qua, vì lượt truy cập đầu tiên chưa có cookie; lần tiếp theo
sẽ bị thử thách, và client bị chặn giống như mọi người truy cập bị thử thách
khác.

## AJAX và API

Điều quyết định là client có chạy script hay không, chứ không phải yêu cầu có
phải là AJAX hay không:

| Yêu cầu | Có cookie không? |
|---|---|
| `fetch` / XHR / Inertia / Livewire từ một trang đã in script | Có, trên cùng host. |
| Ứng dụng trang đơn (SPA) có HTML không do Laravel kết xuất, trên cùng host | Chỉ khi ứng dụng tự thiết lập cookie (bên dưới). |
| Giao diện front-end trên một host khác (`app.example.com` gọi `api.example.com`) | Không: cookie chỉ được thiết lập cho host của trang. |
| curl, ứng dụng di động, webhook, máy chủ khác, API client | Không. |

Các client không có cookie sẽ bị thử thách sau `limit` yêu cầu; một client
yêu cầu JSON sẽ nhận về mã 403 `{"message", "action": "challenge"}`, điều mà
một API client không thể giải quyết. Vì vậy, hãy đặt các route dành cho những
client như vậy ra ngoài middleware `shieldon`: việc gắn nó vào nhóm `web` vốn đã
không bao gồm `routes/api.php`. Các tầng được áp dụng cho mọi route mà
middleware chạy qua, nên không thể chỉ tắt bộ lọc cho một số route nhất định.

## Giao diện front-end không kết xuất bằng Blade

Một giao diện front-end không được kết xuất bởi Blade cần tự thiết lập cùng
cookie đó trước yêu cầu đầu tiên, với tên và giá trị của `filters.cookie.name`
và `.value`:

```js
document.cookie = 'ssjd=1; path=/; max-age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
```

## Những gì bộ lọc không ngăn được

Cookie không mang bí mật nào và không thể đặt `HttpOnly`, vì JavaScript là
bên ghi nó. Một con bot tự thiết lập cookie thủ công vẫn sẽ vượt qua: bộ lọc
này chỉ loại bỏ các client hoàn toàn không chạy script, và bộ lọc tần suất vẫn
tiếp tục đếm tất cả mọi người.

Khi không dùng Laravel, hãy in `$cookieFilter->script($nonce)` thay cho
component.

## Xem thêm

- [Cách hoạt động](how-it-works.md): các bộ lọc khác.
- [Trình điều khiển CAPTCHA](captcha.md): những gì một client bị thử thách nhìn thấy.
