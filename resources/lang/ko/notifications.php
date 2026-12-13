<?php

declare(strict_types=1);

// The keys, in dot notation, are those of
// Shieldon\Core\Alerts\AlertComposer::MESSAGES; a test compares the English
// wording of the two. The "approval" keys are Laravel's own.
return [
    'subject' => [
        'ban_escalated' => ':app: :ip 영구 차단됨',
        'temporary_ban' => ':app: :ip 임시 차단됨',
        'manual_ban' => ':app: 관리자가 :ip 차단함',
        'honeypot_ban' => ':app: 미끼 URL을 요청한 :ip 차단됨',
        'probe_ban' => ':app: 스캐너 탐색 경로를 계속 요청한 :ip 차단됨',
        'stage_ban' => ':app: 검사 단계에서 :ip 차단됨',
    ],
    'intro' => [
        'ban_escalated' => '임시 차단된 방문자가 짧은 간격으로 요청을 계속 보내 영구 차단으로 전환되었습니다. 직접 해제할 때까지 차단이 유지됩니다: php artisan shieldon:unban :ip',
        'temporary_ban' => '방문자가 필터에 걸렸습니다. 차단이 만료되거나 CAPTCHA를 통과할 때까지 챌린지 페이지가 표시됩니다.',
        'manual_ban' => '관리자가 이 주소를 차단했습니다.',
        'honeypot_ban' => '스크립트에 숨겨 둔 미끼 URL 중 하나를 요청한 클라이언트가 있어 차단했습니다. 사람은 이 URL에 접근하지 않습니다. 어떤 URL인지는 방화벽 로그에서 확인할 수 있습니다.',
        'probe_ban' => '앱의 어떤 라우트도 응답하지 않는, 취약점 스캐너가 노리는 경로(/.env, /wp-login.php 등)를 계속 요청한 클라이언트를 차단했습니다. 어떤 경로였는지는 방화벽 로그에서 확인할 수 있습니다.',
        'stage_ban' => '검사 파이프라인의 한 단계가 이 주소를 거부하고 차단을 요청했습니다. 해당 단계가 밝힌 사유는 방화벽 로그에서 확인할 수 있습니다.',
    ],
    'summary' => [
        'ban_escalated' => ':app: 이 기간에 영구 차단으로 전환된 건이 :count건 더 있습니다',
        'temporary_ban' => ':app: 이 기간에 임시 차단이 :count건 더 있습니다',
        'manual_ban' => ':app: 이 기간에 수동 차단이 :count건 더 있습니다',
        'honeypot_ban' => ':app: 이 기간에 미끼 URL로 인한 차단이 :count건 더 있습니다',
        'probe_ban' => ':app: 이 기간에 스캐너 탐색으로 인한 차단이 :count건 더 있습니다',
        'stage_ban' => ':app: 이 기간에 검사 단계에 의한 차단이 :count건 더 있습니다',
    ],
    'summary_intro' => '차단이 한꺼번에 쏟아져도 이 채널이 알림으로 넘치지 않도록, 기간마다 같은 종류의 알림은 첫 번째 것만 보냅니다. 아래는 보내지 않고 보류한 알림이며, 전체 목록은 방화벽 로그에서 확인할 수 있습니다.',
    'test' => [
        'subject' => ':app: 테스트 알림',
        'intro' => 'Shieldon 알림이 이 채널로 정상 전달됩니다. 차단된 대상은 없습니다.',
    ],
    'ip' => 'IP 주소',
    'reason' => '사유',
    'attempts' => '연속 요청 수',
    'expires' => '만료',
    'never' => '없음',
    'time' => '시각',
    'from' => '시작',
    'until' => '종료',
    'site' => '사이트',
    // Laravel's own (no AlertComposer key): the approval_requested alert,
    // written by Shieldon\Laravel\Notifications\AlertNotifier::approval().
    'approval' => [
        'subject' => [
            'ban_ip' => ':app: 에이전트가 :ip 차단을 요청했습니다',
            'unban_ip' => ':app: 에이전트가 :ip 차단 해제를 요청했습니다',
            'sync_edge' => ':app: 에이전트가 엣지 방화벽 동기화를 요청했습니다',
        ],
        'intro' => 'API 키 “:key”가 MCP 서버를 통해 이 작업을 요청했습니다. 패널의 승인 페이지에서 사람이 승인하기 전까지는 아무것도 실행되지 않으며, 결정하지 않고 두면 만료됩니다.',
        'key' => 'API 키',
        'duration' => '차단 기간',
        'days' => ':count일',
        'hours' => ':count시간',
        'minutes' => ':count분',
        'seconds' => ':count초',
        'permanent' => '영구 (해제할 때까지)',
        'note' => '에이전트가 밝힌 사유',
        'decide' => '승인 또는 거절',
    ],
];
