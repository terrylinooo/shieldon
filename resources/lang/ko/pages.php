<?php

declare(strict_types=1);

return [
    'challenge' => [
        'title' => '사람인지 확인해 주세요',
        'heading' => '비정상적인 활동이 감지되었습니다',
        'message' => '사용 중인 네트워크에서 비정상적인 활동이 감지되었습니다. 계속하려면 아래 확인 절차를 완료해 주세요.',
        'submit' => '계속',
        'failed' => '확인에 실패했거나 확인 시간이 만료되었습니다. 다시 시도해 주세요.',
        'reload' => '새 문제 받기',
        // The CAPTCHA's own texts, by driver (see FormOptions). Add a
        // driver of your own under its name.
        'captcha' => [
            'noscript' => '이 확인 절차에는 JavaScript가 필요합니다. JavaScript를 켠 뒤 페이지를 새로고침해 주세요.',
            'image' => [
                'label' => '이미지에 보이는 문자를 입력하세요',
                'alt' => '아래 입력란에 입력할 왜곡된 문자',
            ],
            'pow' => [
                'blocked' => '이 확인 절차는 브라우저에서 스크립트를 실행합니다. 이 메시지가 계속 보인다면 JavaScript가 꺼져 있거나 차단된 것입니다. JavaScript를 켠 뒤 페이지를 새로고침해 주세요. 이미 켜져 있다면 사이트의 보안 설정이 확인 절차를 막고 있는 것이니 사이트에 문의해 주세요.',
                'working' => '브라우저를 확인하는 중…',
                'done' => '완료되었습니다. 계속 진행하는 중…',
                'ready' => '완료되었습니다. 버튼을 눌러 계속하세요.',
                'failed' => '브라우저에서 확인을 마치지 못했습니다. 양식을 제출하면 새 확인을 시도합니다.',
            ],
            'slider' => [
                'blocked' => '이 확인 절차는 브라우저에서 스크립트를 실행합니다. 이 메시지가 계속 보인다면 JavaScript가 꺼져 있거나 차단된 것입니다. JavaScript를 켠 뒤 페이지를 새로고침해 주세요. 이미 켜져 있다면 사이트의 보안 설정이 확인 절차를 막고 있는 것이니 사이트에 문의해 주세요.',
                'hint' => '슬라이더를 드래그하거나 화살표 키로 움직인 뒤 Enter 키를 눌러 조각을 빈칸에 맞추세요.',
                'track' => '드래그해서 조각 맞추기',
                'done' => '답을 보내는 중…',
                'ready' => '버튼을 눌러 답을 보내세요.',
                'alt' => '조각 하나가 잘려 나간 그림',
                'handle' => '조각 위치',
                'refresh' => '새 퍼즐 받기',
                'locked' => '틀린 횟수가 너무 많습니다. 최대 :minutes분 기다린 뒤 페이지를 새로고침해 주세요.',
            ],
        ],
    ],
    'rejection' => [
        'title' => '접근이 거부되었습니다',
        'heading' => '접근이 거부되었습니다',
        'message' => '이 사이트의 보안 규칙에 따라 요청이 차단되었습니다.',
    ],
    'queue' => [
        'title' => '잠시 기다려 주세요',
        'heading' => '지금은 접속자가 많습니다',
        'message' => '현재 방문자가 너무 많습니다. 잠시 후 다시 시도해 주세요.',
        'position' => '내 앞의 대기자 수: :position명',
        'retry' => '다시 시도',
    ],
    'wait' => '약 :time 후에 끝납니다.',
    'seconds' => ':count초',
    'minutes' => ':count분',
    'hours' => ':count시간',
    'contact' => '잘못된 조치라고 생각되시나요?',
    'contact_link' => '사이트 관리자에게 문의하기',
    'reason' => '참조 코드:',
    'json' => [
        'challenge' => '사람인지 확인해 주세요.',
        'failed' => '확인에 실패했습니다. 다시 시도해 주세요.',
        'deny' => '접근이 거부되었습니다.',
        'queue' => '지금은 접속자가 많습니다. 잠시 후 다시 시도해 주세요.',
    ],
];
