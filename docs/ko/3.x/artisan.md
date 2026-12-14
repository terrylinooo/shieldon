# Artisan 명령어와 파사드

[전체 문서](README.md)

패널에서 할 수 있는 모든 작업은 서버에서도 실행할 수 있습니다. 이 문서에서는 Shieldon의 Artisan 명령어, 애플리케이션 코드에서 쓰는 `Shieldon` 파사드, 그리고 Shieldon이 디스패치하는 이벤트를 안내합니다.

## 명령어

| 명령어 | 설명 |
|---|---|
| `shieldon:install [--force]` | 설정 파일과 패널 파일을 게시합니다. 마이그레이션 실행과 첫 번째 소유자 계정 생성을 안내합니다. `--force`는 이전에 게시한 설정 파일을 덮어씁니다. |
| `shieldon:admin {task} [username]` | 패널 계정을 관리합니다(`create`, `password`, `delete`, `list`, `reset-2fa`). [패널 계정](panel-accounts.md)을 참고하세요. |
| `shieldon:doctor [--edge]` | 설정 상태를 점검합니다. `--edge`를 붙이면 각 엣지 제공업체에도 목록을 요청해 확인합니다. 패널의 시스템 페이지에서도 같은 점검을 실행합니다. |
| `shieldon:ban {ip} [--seconds=]` | IP 주소를 영구 또는 일정 기간 차단합니다. 이 차단은 CAPTCHA로 해제할 수 없습니다. |
| `shieldon:unban {ip} [--keep-counters]` | 차단을 해제하고 해당 주소의 집계를 초기화합니다(`--keep-counters`를 붙이면 집계를 유지하므로, 여전히 한도를 넘은 클라이언트는 계속 챌린지를 받습니다). |
| `shieldon:list [--type=] [--limit=] [--page=]` | 저장된 허용 및 차단 목록을 최신순으로 출력합니다(`--type`: `allow`, `deny`, `temporary_deny`, 페이지당 50건). |
| `shieldon:prune [--log-days=] [--audit-days=]` | 만료된 규칙, 오래된 로그, 오래된 감사 로그 항목, 오래된 승인 요청을 삭제합니다. 매일 실행하도록 예약하세요. |
| `shieldon:migrate-config {path} [--dry-run]` | 2.x의 `config.json`을 3.x 설정으로 변환합니다. [UPGRADE.md](../../../UPGRADE.md)를 참고하세요. |
| `shieldon:honeypot [generate\|list\|check] [--count=] [--keyword=*] [--force] [--json]` | 허니팟 함정 파일을 생성하거나, 함정 목록을 출력하거나(`--json`: Vite 없이 빌드할 때 쓰는 경로 목록), 어떤 라우트도 함정 경로에 응답하지 않는지 검사합니다. [허니팟](honeypot.md)을 참고하세요. |
| `shieldon:pipeline [--reset] [--force]` | 현재 적용 중인 검사 순서와 규칙 구성 요소 페이지에서 전환한 단계를 출력합니다. `--reset`은 확인 후(`--force`는 터미널 확인 없이) `shieldon.stages` 값으로 되돌립니다. [규칙 구성 요소](rule-components.md)를 참고하세요. |
| `shieldon:alert-test` | 설정된 모든 알림 경로로 테스트 알림을 보내고 각 결과를 보고합니다. [알림](alerts.md)을 참고하세요. |
| `shieldon:edge-sync [--dry-run]` | 영구 차단을 엣지 방화벽으로 전송합니다. 정기적으로 실행되도록 예약하세요. [엣지 방화벽](edge-firewalls.md)을 참고하세요. |
| `shieldon:edge-ranges [preset] [--file=] [--path=]` | 신뢰할 수 있는 프록시 프리셋에 쓰는 엣지의 게시된 IP 대역을 갱신해 모든 서버가 읽는 데이터베이스에 저장합니다. 매주 실행되도록 예약하세요. `--file`은 제공업체에서 내려받은 파일(예: Azure 서비스 태그)을 읽고, `--path`는 일반 PHP 환경을 위해 디렉터리에 파일로 저장합니다. |

`shieldon:admin`, `shieldon:ban`, `shieldon:unban`, `shieldon:pipeline --reset`의 실행 내역은 [감사 로그](admin-panel.md)에 기록됩니다.

## 파사드

코드에서도 동일한 작업을 수행할 수 있습니다.

```php
use Shieldon\Laravel\Facades\Shieldon;

Shieldon::ban('203.0.113.7');              // for good
Shieldon::ban('203.0.113.8', seconds: 3600);
Shieldon::allow('198.51.100.1');           // skips every later stage
Shieldon::unban('203.0.113.7');
Shieldon::rule('203.0.113.8');             // the stored rule, or null
Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
```

파사드는 또한 `unban($ip, resetCounters: false)`, 만료 시간이 있는 허용 규칙을 만드는 `allow($ip, seconds: ...)`, `revokeAllow($ip)`, `resetCounters($ip)`, 현재 적용 중인 설정을 반환하는 `settings()`, 키를 설정 파일의 값으로 되돌리는 `updateSettings($values, forget: [...])`, 그리고 `prune($logDays)`를 제공합니다.

`updateSettings()`는 `pipeline.*` 키에 대한 [순서 검사](rule-components.md) 없이 설정을 바로 저장하므로, 검사 순서는 패널이나 `shieldon:pipeline`으로 관리하세요.

## 이벤트

모든 작업은 Laravel의 이벤트 디스패처를 통해 이벤트(`Shieldon\Core\Events\IpBanned`, `VisitorBlocked`, `BanEscalated`, `CaptchaPassed` 등)를 디스패치하므로 다른 이벤트와 같은 방식으로 리스너를 등록할 수 있습니다. [fail2ban으로 서버에서 차단하기](fail2ban.md)에서는 각 영구 차단을 로그로 남기는 리스너 예시를 확인할 수 있습니다. 에이전트의 승인 요청이 들어오면 `Shieldon\Laravel\Events\ApprovalRequested`가 디스패치됩니다.

## 참고

- [설치](installation.md): 실행 및 예약할 명령어 목록.
- [확장하기](extending.md)
