# 알림

[전체 문서](README.md)

Shieldon은 IP 주소를 차단할 때 별도의 추가 패키지 없이 메일, Slack, Discord 또는 Telegram으로 알려줍니다. 이 페이지에서는 알림 경로(route) 설정, 테스트, 이벤트 선택, 폭주 방지(flood protection) 및 다른 채널로 알림을 보내는 방법을 다룹니다. Laravel 외부 환경에서는 [Laravel 없이 사용하기](without-laravel.md)를 참고하세요.

## 알림 경로 설정하기

`.env`에 원하는 알림 경로만 설정하고 나머지는 비워 둡니다:

```dotenv
SHIELDON_NOTIFY_MAIL=ops@example.com
SHIELDON_NOTIFY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
SHIELDON_NOTIFY_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
SHIELDON_NOTIFY_TELEGRAM_TOKEN=123456789:AAE...
SHIELDON_NOTIFY_TELEGRAM_CHAT_ID=-1001234567890
```

`shieldon.notifications.routes`는 각 채널을 해당 경로에 매핑하며, `mail`에는 이메일 주소 하나 또는 목록을 지정할 수 있습니다. 설정된 경로가 하나도 없으면 아무것도 전송되지 않습니다.

설정한 뒤 모든 경로로 테스트 알림을 보냅니다:

```bash
php artisan shieldon:alert-test
```

이 명령어는 큐를 거치지 않고 즉시 전송하며, 각 경로별로 발송 성공 여부나 실패 원인(예: `"Telegram answered with HTTP 400: Bad Request: chat not found"` 같은 서비스 응답이나 잘못된 설정 항목)을 출력합니다. `shieldon:doctor`도 발송 없이 경로 설정을 점검합니다.

## 이벤트

`notifications.events`는 알림을 보낼 이벤트 목록을 지정합니다:

| 이벤트 | 발생 시점 |
|---|---|
| `ban_escalated` | 임시 차단이 영구 차단으로 격상되었을 때([단계적 차단](how-it-works.md)). |
| `temporary_ban` | 챌린지를 받은 방문자가 잠시 차단되었을 때(트래픽이 많은 사이트에서는 자주 발생함). |
| `manual_ban` | 관리자가 IP 주소를 수동으로 차단했을 때. |
| `honeypot_ban` | 클라이언트가 [미끼 URL](honeypot.md)을 요청해 차단되었을 때. |
| `probe_ban` | 클라이언트가 [스캐너가 시도하는 경로](scanner-probes.md)를 계속 탐색해 차단되었을 때(공개 사이트에서는 자주 발생함). |
| `stage_ban` | [사용자 정의 스테이지](extending.md)가 방문자를 거부하고 차단을 요청했을 때. |
| `approval_requested` | API 키의 쓰기 작업이 사람의 승인을 기다릴 때([AI 에이전트와 MCP](mcp.md) 참고). |

기본값은 `ban_escalated`와 `approval_requested`입니다. 관리자 패널의 Settings 페이지에서 목록을 변경할 수 있습니다. `approval_requested`는 Laravel 통합 전용 이벤트로(Core에는 승인 기능이 없음), 서비스 프로바이더가 어떤 `SettingsSchema`가 바인딩되어 있든 설정 선택지에 이를 추가하므로 Settings 페이지와 `GET {panel}/api/settings`에서 다른 이벤트들과 함께 표시됩니다.

## 알림 전송 방식

- **큐 처리(Queued).** 알림은 큐에 적재되는 notification이므로 차단된 요청이 메일 서버나 웹훅 응답을 기다리지 않습니다. 큐 워커가 알림을 전송하며, 전송에 실패하면 잡이 실패 처리되어 워커의 `--tries` 옵션에 따라 재시도됩니다. `notifications.queue`로 커넥션과 큐를 지정하고, 웹훅은 응답을 `notifications.timeout`(5초) 동안 기다립니다.
- **폭주 방지(Flood protection).** 기본 10분(`SHIELDON_NOTIFY_THROTTLE_WINDOW`, 초 단위; `null` 또는 `0`이면 모든 알림 전송) 창(window)마다 종류별로 알림을 한 번만 보냅니다. 그 뒤의 차단 건수는 카운트만 해 두었다가 창이 끝나면 요약 메시지 하나("Shop: 37 more temporary bans during this period")로 몇 건이 있었는지 알려줍니다. 요약은 지연된(delayed) 잡이나 같은 종류의 다음 차단 중 먼저 오는 쪽이 발송합니다. `sync` 큐 커넥션에서는 지연된 잡이 없으므로 요약은 같은 종류의 다음 차단이 발생할 때까지 대기하며, `lookback`(기본값 6개 창, 1시간) 내에 다음 차단이 없으면 폐기됩니다. 카운트는 카운터 캐시 저장소(`shieldon.counters`)에 보관되므로 이를 공유하는 모든 워커와 서버가 제한을 함께 공유합니다. 창은 첫 차단 시점이 아니라 시계 정각 단위(10:00, 10:10, ...)를 따르며, 창 길이를 변경하면 대기 중이던 요약은 폐기됩니다. SQS는 잡 지연을 최대 15분까지만 지원하므로 창 길이를 그 이하로 유지하세요. `approval_requested`는 매 건마다 결정을 기다리므로 스로틀링되지 않습니다.
- **비밀 정보 보호.** 웹훅 URL과 봇 토큰은 `.env`에만 유지됩니다. 큐에 들어가는 notification에는 설정을 가리키는 포인터만 포함되므로 `jobs`나 `failed_jobs` 테이블에 비밀 정보가 절대 남지 않으며, 오류·로그·명령어 출력에도 나타나지 않습니다.
- **문구 및 로캘.** 메시지는 `shieldon.notifications.locale` 또는 앱의 현재 로캘을 따릅니다(영어, 중국어 번체, 중국어 간체, 일본어가 기본 포함되며 `--tag=shieldon-lang`으로 퍼블리시해 수정 가능). 방문자마다 로캘을 바꾸는 미들웨어가 있다면 `locale`을 직접 지정하세요. 모든 채널에서 일반 텍스트로 전송됩니다.

## Telegram

@BotFather로 봇을 만들고 그룹이나 채널에 추가(또는 봇과 대화 시작)한 뒤, 채팅방의 숫자 ID(그룹 및 채널은 `-100...`) 또는 공개 채널의 `@name`을 사용하세요. `SHIELDON_NOTIFY_TELEGRAM_API_BASE`는 자체 Bot API 서버를 가리킬 때 사용합니다. Telegram은 메시지 내 멘션 알림을 끄는 기능이 없으므로 앱 이름에 `@username`이 들어가면 해당 멤버에게 알림이 울립니다. 반면 Discord는 아무도 멘션하지 않습니다.

## 다른 채널

`notifications.notification`에 `Shieldon\Laravel\Notifications\FirewallAlert`의 서브클래스를 지정하고 해당 채널의 `to<Channel>()` 메서드를 구현한 뒤 `notifications.routes`에 경로를 추가하세요. Slack, Discord, Telegram에 전달되는 내용을 바꾸려면 `toAlert()`를 오버라이드하면 됩니다.

그 밖의 경우에는 모든 차단마다 이벤트가 디스패치되므로 이를 리스닝해 처리할 수 있습니다. [Artisan 명령어와 파사드](artisan.md) 및 [fail2ban](fail2ban.md) 예제를 참고하세요.

## 함께 보기

- [설정](configuration.md).
- [여러 서버에서 실행하기](several-servers.md): 큐 워커와 공유 카운터 저장소.
