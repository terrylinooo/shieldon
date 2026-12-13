<?php

declare(strict_types=1);

// The keys, in dot notation, are those of
// Shieldon\Core\Alerts\AlertComposer::MESSAGES; a test compares the English
// wording of the two. The "approval" keys are Laravel's own.
return [
    'subject' => [
        'ban_escalated' => ':app: :ip đã bị chặn vĩnh viễn',
        'temporary_ban' => ':app: :ip bị chặn tạm thời',
        'manual_ban' => ':app: :ip đã bị quản trị viên chặn',
        'honeypot_ban' => ':app: :ip truy cập URL mồi và đã bị chặn',
        'probe_ban' => ':app: :ip liên tục dò những đường dẫn mà công cụ quét hay thử và đã bị chặn',
        'stage_ban' => ':app: :ip bị một giai đoạn kiểm tra chặn',
    ],
    'intro' => [
        'ban_escalated' => 'Một khách truy cập đang bị chặn tạm thời vẫn liên tục gửi yêu cầu dồn dập, nên lệnh chặn đã chuyển thành vĩnh viễn. Lệnh chặn sẽ giữ nguyên cho đến khi bạn bỏ chặn: php artisan shieldon:unban :ip',
        'temporary_ban' => 'Một khách truy cập đã vi phạm một bộ lọc. Họ sẽ phải xác minh cho đến khi lệnh chặn hết hạn hoặc họ giải được CAPTCHA.',
        'manual_ban' => 'Một quản trị viên đã chặn địa chỉ này.',
        'honeypot_ban' => 'Một máy khách đã truy cập một trong các URL mồi giấu trong script của bạn, nơi không người thật nào đi tới, nên đã bị chặn. Nhật ký tường lửa cho biết đó là URL nào.',
        'probe_ban' => 'Một máy khách liên tục truy cập những đường dẫn mà công cụ quét lỗ hổng hay thử (như /.env hoặc /wp-login.php) và không route nào của ứng dụng trả lời, nên đã bị chặn. Nhật ký tường lửa cho biết đó là những đường dẫn nào.',
        'stage_ban' => 'Một giai đoạn trong chuỗi kiểm tra đã từ chối địa chỉ này và yêu cầu chặn. Nhật ký tường lửa ghi lý do của giai đoạn đó.',
    ],
    'summary' => [
        'ban_escalated' => ':app: thêm :count lệnh chặn được chuyển thành vĩnh viễn trong khoảng thời gian này',
        'temporary_ban' => ':app: thêm :count lệnh chặn tạm thời trong khoảng thời gian này',
        'manual_ban' => ':app: thêm :count lệnh chặn thủ công trong khoảng thời gian này',
        'honeypot_ban' => ':app: thêm :count lệnh chặn do truy cập URL mồi trong khoảng thời gian này',
        'probe_ban' => ':app: thêm :count lệnh chặn do dò quét lỗ hổng trong khoảng thời gian này',
        'stage_ban' => ':app: thêm :count lệnh chặn từ giai đoạn kiểm tra trong khoảng thời gian này',
    ],
    'summary_intro' => 'Trong mỗi khoảng thời gian, chỉ cảnh báo đầu tiên của mỗi loại được gửi đi, để một loạt lệnh chặn không làm tràn kênh này. Các cảnh báo trên đã được giữ lại; nhật ký tường lửa liệt kê đầy đủ từng lệnh chặn.',
    'test' => [
        'subject' => ':app: cảnh báo thử',
        'intro' => 'Cảnh báo của Shieldon đã tới được kênh này. Không có địa chỉ nào bị chặn.',
    ],
    'ip' => 'Địa chỉ IP',
    'reason' => 'Lý do',
    'attempts' => 'Số yêu cầu liên tiếp',
    'expires' => 'Hết hạn',
    'never' => 'Không bao giờ',
    'time' => 'Thời gian',
    'from' => 'Từ',
    'until' => 'Đến',
    'site' => 'Trang web',
    // Laravel's own (no AlertComposer key): the approval_requested alert,
    // written by Shieldon\Laravel\Notifications\AlertNotifier::approval().
    'approval' => [
        'subject' => [
            'ban_ip' => ':app: một tác nhân yêu cầu chặn :ip',
            'unban_ip' => ':app: một tác nhân yêu cầu bỏ chặn :ip',
            'sync_edge' => ':app: một tác nhân yêu cầu đồng bộ tường lửa biên',
        ],
        'intro' => 'Khóa API “:key” đã yêu cầu việc này qua máy chủ MCP. Chưa có gì được thực hiện cho đến khi có người phê duyệt trên trang Phê duyệt của bảng quản trị; nếu không ai quyết định, yêu cầu sẽ hết hạn.',
        'key' => 'Khóa API',
        'duration' => 'Thời hạn chặn',
        'days' => ':count ngày',
        'hours' => ':count giờ',
        'minutes' => ':count phút',
        'seconds' => ':count giây',
        'permanent' => 'Vĩnh viễn, cho đến khi bỏ chặn',
        'note' => 'Lý do, theo lời của tác nhân',
        'decide' => 'Phê duyệt hoặc từ chối',
    ],
];
