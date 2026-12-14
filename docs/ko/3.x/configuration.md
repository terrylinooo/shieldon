# 구성

[전체 문서](README.md)

Shieldon은 `config/shieldon.php`에서 구성하며, 많은 옵션을 관리자 패널에서 런타임에 변경할 수도 있습니다. 이 페이지는 설정 파일의 각 섹션을 해당 설명 페이지에 연결하고, 패널에서 변경할 수 있는 옵션과 저장된 값이 캐시되는 방식을 설명하며, 방문자용 페이지와 번역을 다룹니다.

## config/shieldon.php

모든 설정은 `config/shieldon.php`에 있으며 섹션별로 문서화되어 있습니다(`php artisan shieldon:install`로 게시).

| 섹션 | 포함하는 내용 |
|---|---|
| `enabled` | 미들웨어를 제거하지 않고 방화벽 끄기(`SHIELDON_ENABLED`). |
| `stages` | 실행할 규칙 및 필터 목록(순서대로). 자체 클래스를 추가할 수 있습니다. [작동 방식](how-it-works.md)을 참고하세요. |
| `rules`, `filters`, `ipv6_prefix` | 각 단계의 목록 및 제한값. |
| `bans` | 임시 차단 기간 및 차단 격상. [차단](how-it-works.md)을 참고하세요. |
| `honeypot`, `probes` | 허니팟의 트랩 파일과 차단, 스캐너 프로브의 카탈로그, 그룹, 패턴, 예외 및 차단. [허니팟](honeypot.md) 및 [스캐너 프로브](scanner-probes.md)를 참고하세요. |
| `captcha` | CAPTCHA 드라이버(`image`, `pow`, `slider`, `recaptcha`, `recaptcha_v3`, `turnstile`), 키 및 챌린지 라우트. [CAPTCHA 드라이버](captcha.md)를 참고하세요. |
| `pages` | 실수로 차단된 사용자를 위한 문의 링크, 페이지에 사유를 표시할지 여부. [아래](#페이지와-번역)를 참고하세요. |
| `panel` | 관리자 패널 경로, 도메인, 미들웨어, 로그인 모드, 유휴 타임아웃, 대시보드 표시 일수 및 로고. [관리자 패널](admin-panel.md) 및 [패널 계정](panel-accounts.md)을 참고하세요. |
| `api`, `mcp` | REST API의 키와 제한, MCP 서버의 스위치와 승인. [REST API](api.md) 및 [AI 에이전트 및 MCP](mcp.md)를 참고하세요. |
| `settings` | 런타임 설정 캐시 방식. [아래](#런타임-설정)를 참고하세요. |
| `logs`, `audit` | 로그 보존 기간 및 큐, 감사 로그 보존 기간. |
| `notifications` | 알림을 보낼 대상(메일, Slack, Discord, Telegram 또는 모든 알림 채널) 및 빈도. [알림](alerts.md)을 참고하세요. |
| `edge`, `trusted_proxies` | 에지 방화벽 및 자격 증명, 에지 뒤에서 클라이언트 주소 읽기. [에지 방화벽](edge-firewalls.md)을 참고하세요. |
| `database`, `counters`, `dns` | 데이터베이스 연결 및 테이블 이름, 카운터와 DNS 응답용 캐시 저장소. [여러 서버에서 실행하기](several-servers.md)를 참고하세요. |

패널의 [시스템 페이지](admin-panel.md)에는 파일이 읽는 모든 환경 변수가 해당 설정 키 및 현재 적용 중인 값과 함께 나열됩니다.

## 런타임 설정

많은 옵션은 관리자 패널이나 `Shieldon::updateSettings()`를 통해 런타임에도 변경할 수 있습니다. 규칙 목록, 필터 제한값 및 시간 창, 차단 및 차단 격상, CAPTCHA 드라이버, 페이지 옵션, 로그 보존 기간, 알림 이벤트, 허니팟과 스캐너 프로브 옵션, 파이프라인 순서와 스위치, 에지 방화벽이 이에 해당합니다(`Shieldon\Core\Settings\SettingsSchema`에 키 목록이 있습니다). 저장된 값은 초기화("Use config value")할 때까지 설정 파일의 값을 대체합니다. 단계 목록, 연결 및 라우트는 설정 파일에서만 읽으며, 에지 방화벽을 제외한 모든 자격 증명도 마찬가지입니다.

![Settings 페이지: 자체 로고 업로드, 그리고 각각 설정 파일 값을 함께 보여 주는 CAPTCHA 드라이버, 로그 보존, 알림 이벤트 및 방문자 페이지의 런타임 설정.](../../images/panel-settings.png)

단계별 옵션은 Settings 페이지가 아니라 [규칙 컴포넌트](rule-components.md) 페이지의 각 카드에 있으며, 에지 방화벽 옵션은 [에지 방화벽](edge-firewalls.md) 페이지에 있습니다.

저장된 설정은 설정 테이블에서 한 번 읽어 `settings.cache_store`(기본 저장소를 쓰려면 `null`)에 `settings.cache_ttl`초(1시간; 0이면 매 요청마다 테이블을 읽음) 동안 캐시합니다. 설정이 변경되면 즉시 새 설정을 캐시에 쓰므로, 같은 저장소를 공유하는 서버들은 다음 요청부터 변경 내용을 보게 됩니다. 공유되지 않는 저장소(`file`)를 쓰면 다른 서버들은 캐시가 만료될 때 변경 사항을 보게 됩니다. Octane 환경에서는 워커가 재시작될 때까지 시작 시점의 설정을 유지합니다.

단계 구성과 무관하게 `shieldon` 미들웨어를 통과하는 모든 요청은 이 설정을 필요로 합니다. 따라서 설정 테이블이 생성되기 전이나, 캐시가 만료되었는데 데이터베이스가 중단된 동안에는 요청이 검사 없이 통과하는 대신 실패합니다. 수동으로 수정하여 형식에 맞지 않게 된 저장 값도 마찬가지입니다. `enabled`를 `false`로 설정하면 설정을 읽지 않고 Shieldon을 건너뜁니다.

## 페이지와 번역

챌린지, 거부 및 대기열 페이지는 영어, 중국어 번체, 중국어 간체, 일본어 번역을 제공하는 Blade 뷰입니다. 수정하려면 게시하세요.

```bash
php artisan vendor:publish --tag=shieldon-views
php artisan vendor:publish --tag=shieldon-lang
```

게시된 `layout.blade.php`는 `<style>` 안에 `@stack('styles')`를 유지해야 합니다. 챌린지 페이지가 드라이버의 스타일(슬라이더 퍼즐이나 `HasStyles`를 구현한 자체 드라이버의 스타일)을 그곳에 푸시하기 때문입니다. 슬라이더 드라이버가 추가되기 전에 게시한 레이아웃에는 이 구문이 없어 퍼즐이 스타일 없이 표시되므로 다시 게시하거나 해당 줄을 추가하세요. 슬라이더가 드라이버로 선택되어 있는데 게시된 레이아웃에 스택이 없거나 게시된 챌린지 뷰에 `@push('styles')` 블록이 없으면 `php artisan shieldon:doctor`가 경고합니다.

`pages.contact_url`(`SHIELDON_CONTACT_URL`)은 실수로 차단된 사람을 위한 링크를 추가합니다. `http(s)` 또는 `mailto` URL이나 경로만 허용되며, 그 외의 값은 제외되고 로그에 기록됩니다. `pages.show_reason`은 페이지와 JSON 응답에 `minutely_limit` 같은 사유 코드를 추가합니다. [판정](how-it-works.md)을 참고하세요.

## 참고

- [설치](installation.md).
- [Artisan 명령 및 파사드](artisan.md): `Shieldon::updateSettings()`.
- [확장하기](extending.md): 자체 설정 추가하기.
