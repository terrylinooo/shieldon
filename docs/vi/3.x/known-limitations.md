# Các hạn chế đã biết

[Tất cả tài liệu](README.md)

Những gì Shieldon 3.x không làm, hoặc thực hiện với sự đánh đổi mà bạn nên
biết trước khi phụ thuộc vào nó.

- **Lệnh chặn tính theo từng địa chỉ, bộ đếm tính theo mạng.** Các lệnh chặn
  tạm thời và cơ chế nâng cấp mức chặn áp dụng cho từng địa chỉ IP, trong khi
  các bộ lọc đếm các client IPv6 theo từng `/64` (`shieldon.ipv6_prefix`).
  Một client xoay vòng địa chỉ bên trong dải `/64` của nó sẽ kích hoạt lại
  bộ lọc ngay lập tức vì bộ đếm được dùng chung, nhưng mỗi địa chỉ mới lại
  nhận một lệnh chặn riêng. Việc gắn lệnh chặn theo cả mạng sẽ chặn lây tất
  cả những người dùng chung mạng đó, và một lệnh chặn vĩnh viễn trên cả `/64`
  là quá nặng tay để làm mặc định.
- **Tường lửa đóng khi gặp lỗi (fail closed).** Nếu cơ sở dữ liệu bị sập,
  các yêu cầu đi qua middleware sẽ báo lỗi thay vì đi qua mà không được kiểm
  tra (xem [Cài đặt](installation.md)).
- **Tra cứu DNS làm chặn worker.** Các quy tắc crawler tin cậy và rDNS sẽ
  chặn một worker cho tới khi bộ phân giải DNS trả lời.
  `config/shieldon.php` giải thích các hạn mức và bộ nhớ đệm giúp giới hạn
  chúng; hãy giữ thời gian chờ của bộ phân giải ngắn (ví dụ
  `options timeout:1 attempts:1` trong `/etc/resolv.conf`, hoặc dùng bộ phân
  giải có bộ nhớ đệm cục bộ).
- **Lệnh upsert của MySQL dùng `VALUES(column)`**, vốn bị đánh dấu lỗi thời
  từ MySQL 8.0.20 nhưng vẫn được hỗ trợ, để MariaDB và MySQL 5.7 tiếp tục
  hoạt động.
- **Các thành phần tạo trong bảng điều khiển** không thể đọc chuỗi truy vấn
  (query string) hay nội dung thân yêu cầu (một `Visitor` không chứa cả hai
  thứ đó).
- **Pipeline chỉ quản lý qua bảng điều khiển.** REST API và máy chủ MCP hiện
  chưa đọc hay thay đổi pipeline: hãy dùng trang
  [Thành phần quy tắc](rule-components.md) hoặc lệnh `shieldon:pipeline`.
- **Shieldon không bao giờ thay đổi tường lửa riêng của máy chủ.** PHP không
  được phép chạy với quyền root, nên nftables và iptables được giữ nguyên theo
  thiết kế. Để loại bỏ các client bị chặn trước khi PHP chạy, hãy dùng
  [tường lửa biên](edge-firewalls.md), hoặc [fail2ban](fail2ban.md) trên một
  máy chủ đơn lẻ nhận truy cập trực tiếp.

## Xem thêm

- [CHANGELOG.md](../../../CHANGELOG.md).
