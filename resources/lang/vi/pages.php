<?php

declare(strict_types=1);

return [
    'challenge' => [
        'title' => 'Vui lòng xác nhận bạn không phải là robot',
        'heading' => 'Phát hiện hoạt động bất thường',
        'message' => 'Chúng tôi nhận thấy hoạt động bất thường từ mạng của bạn. Vui lòng hoàn tất bước kiểm tra bên dưới để tiếp tục.',
        'submit' => 'Tiếp tục',
        'failed' => 'Kiểm tra không thành công hoặc đã hết hạn. Vui lòng thử lại.',
        'reload' => 'Đổi bài kiểm tra khác',
        // The CAPTCHA's own texts, by driver (see FormOptions). Add a
        // driver of your own under its name.
        'captcha' => [
            'noscript' => 'Bước kiểm tra này cần JavaScript. Vui lòng bật JavaScript và tải lại trang.',
            'image' => [
                'label' => 'Nhập các ký tự hiển thị trong hình',
                'alt' => 'Các ký tự bị làm méo, cần nhập vào ô bên dưới',
            ],
            'pow' => [
                'blocked' => 'Bước kiểm tra này chạy một đoạn script trong trình duyệt của bạn. Nếu thông báo này vẫn còn, JavaScript đang bị tắt hoặc bị chặn: hãy bật JavaScript và tải lại trang; còn nếu JavaScript đã bật, thiết lập bảo mật của trang web đang chặn bước kiểm tra, vui lòng liên hệ với trang web.',
                'working' => 'Đang kiểm tra trình duyệt của bạn…',
                'done' => 'Hoàn tất. Đang tiếp tục…',
                'ready' => 'Hoàn tất. Nhấn nút để tiếp tục.',
                'failed' => 'Trình duyệt của bạn không hoàn tất được bước kiểm tra. Hãy gửi biểu mẫu để thử lại với bài kiểm tra mới.',
            ],
            'slider' => [
                'blocked' => 'Bước kiểm tra này chạy một đoạn script trong trình duyệt của bạn. Nếu thông báo này vẫn còn, JavaScript đang bị tắt hoặc bị chặn: hãy bật JavaScript và tải lại trang; còn nếu JavaScript đã bật, thiết lập bảo mật của trang web đang chặn bước kiểm tra, vui lòng liên hệ với trang web.',
                'hint' => 'Kéo thanh trượt, hoặc dùng phím mũi tên rồi nhấn Enter, để đặt mảnh ghép vào đúng chỗ trống.',
                'track' => 'Kéo để ghép mảnh hình',
                'done' => 'Đang gửi câu trả lời…',
                'ready' => 'Nhấn nút để gửi câu trả lời.',
                'alt' => 'Một bức hình bị khoét mất một mảnh',
                'handle' => 'Vị trí của mảnh ghép',
                'refresh' => 'Đổi hình khác',
                'locked' => 'Bạn đã thử sai quá nhiều lần. Vui lòng chờ tối đa :minutes phút rồi tải lại trang.',
            ],
        ],
    ],
    'rejection' => [
        'title' => 'Truy cập bị từ chối',
        'heading' => 'Truy cập bị từ chối',
        'message' => 'Yêu cầu của bạn đã bị chặn bởi các quy tắc bảo mật của trang web này.',
    ],
    'queue' => [
        'title' => 'Vui lòng chờ',
        'heading' => 'Trang web đang quá tải',
        'message' => 'Hiện có quá nhiều người truy cập. Vui lòng chờ một lát rồi thử lại.',
        'position' => 'Số người đang chờ trước bạn: :position',
        'retry' => 'Thử lại',
    ],
    'wait' => 'Thời gian chờ còn khoảng :time.',
    'seconds' => ':count giây',
    'minutes' => ':count phút',
    'hours' => ':count giờ',
    'contact' => 'Bạn cho rằng đây là nhầm lẫn?',
    'contact_link' => 'Liên hệ chủ trang web',
    'reason' => 'Mã tham chiếu:',
    'json' => [
        'challenge' => 'Vui lòng xác nhận bạn không phải là robot.',
        'failed' => 'Kiểm tra không thành công. Vui lòng thử lại.',
        'deny' => 'Truy cập bị từ chối.',
        'queue' => 'Trang web đang quá tải. Vui lòng thử lại sau.',
    ],
];
