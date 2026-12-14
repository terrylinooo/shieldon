# Shieldon 3.x 문서

일급 Laravel 통합을 지원하는 PHP용 웹 애플리케이션 방화벽인 Shieldon 3.x의 설치, 구성 및 운영 가이드입니다. [설치](installation.md)와 [작동 방식](how-it-works.md)부터 시작하세요. 나머지는 어떤 순서로 읽어도 좋습니다. 프로젝트의 첫 페이지는 [README](../../../README.md)입니다.

아래 가이드는 Shieldon을 설치하고 운영하는 사용자를 위한 것으로, 파일 이름이 소문자입니다. 기여자를 위한 설계 문서는 별도로 [design/](#기여자용)에 대문자 이름으로 위치합니다. 400줄이 넘는 가이드는 첫머리에 섹션 목록을 제공합니다.

## 시작하기

| 문서 | 다루는 내용 |
|---|---|
| [설치](installation.md) | 요구 사항, 패키지, 마이그레이션, 미들웨어, CDN 또는 로드 밸런서 뒤의 클라이언트 주소, 큐 워커, 예약된 정리 작업, 첫 번째 패널 계정, Shieldon(3.x) 업데이트. |
| [작동 방식](how-it-works.md) | 용어, 계층, 검사 파이프라인, 판정, 규칙, 필터 및 차단. |
| [구성](configuration.md) | `config/shieldon.php`의 섹션, 런타임 설정, 방문자용 페이지 및 번역. |

## 보호 기능

| 문서 | 다루는 내용 |
|---|---|
| [규칙 컴포넌트](rule-components.md) | 패널에서 단계 정렬 및 전환, 순서 검사, 코드 없이 만드는 컴포넌트, 요청 테스트. |
| [허니팟](honeypot.md) | JavaScript에 숨겨져 있어 요청하는 대상을 차단하는 미끼 URL. |
| [스캐너 프로브](scanner-probes.md) | 취약점 스캐너가 시도하는 경로를 거부하고 계속 시도하는 대상을 차단하는 기능. |
| [다른 사이트를 위해 보낸 요청 차단](cross-site-bans.md) | 브라우저가 다른 사이트를 위해 보낸 요청이 기본적으로 차단되지 않는 이유와 이를 차단하는 스위치. |
| [JavaScript 쿠키](javascript-cookie.md) | JavaScript를 실행하지 않는 클라이언트에 챌린지를 표시하고, AJAX 및 API 클라이언트가 계속 동작하도록 유지하는 방법. |
| [CAPTCHA 드라이버](captcha.md) | 이미지, 작업 증명(PoW), 슬라이더 퍼즐, reCAPTCHA, Turnstile: 각 방식이 검증하는 항목과 비용. |

## 운영

| 문서 | 다루는 내용 |
|---|---|
| [알림](alerts.md) | 메일, Slack, Discord, Telegram을 통한 차단 알림 및 플러드 방지. |
| [에지 방화벽](edge-firewalls.md) | Cloudflare, AWS WAF, Google Cloud Armor 또는 Azure WAF로 영구 차단을 푸시하고, 에지 뒤에서 클라이언트 주소를 읽는 방법. |
| [fail2ban으로 서버에서 차단하기](fail2ban.md) | 직접 연결되는 단일 서버에서 차단된 주소를 드롭하는 방법. |
| [여러 서버에서 실행하기](several-servers.md) | 각 상태가 어디에 저장되며 모든 서버가 무엇을 공유해야 하는지 설명. |
| [알려진 제한 사항](known-limitations.md) | 알아 두어야 할 트레이드오프. |

## 관리자 패널 및 자동화

| 문서 | 다루는 내용 |
|---|---|
| [관리자 패널](admin-panel.md) | 패널 페이지, 감사 로그, 시스템 페이지 및 자체 로고 설정. |
| [패널 계정](panel-accounts.md) | 계정, 역할과 권한, 2단계 인증, 앱의 기존 사용자로 로그인하도록 허용하는 방법. |
| [REST API](api.md) | API 키, 엔드포인트, 오류, 제한 및 OpenAPI 문서. |
| [openapi.json](openapi.json) | 테스트를 통해 코드와 동기화되는 REST API의 OpenAPI 3.1 문서. |
| [AI 에이전트 및 MCP](mcp.md) | MCP 서버, 도구, 승인 및 하드 리미트, 클라이언트 연결 방법. |
| [Artisan 명령 및 파사드](artisan.md) | 모든 명령, `Shieldon` 파사드 및 이벤트. |

## Laravel 외 환경

| 문서 | 다루는 내용 |
|---|---|
| [확장하기](extending.md) | 직접 만드는 단계, CAPTCHA 드라이버 및 설정. |
| [Laravel 없이 사용하기](without-laravel.md) | 일반 PHP 및 WordPress: 프런트 컨트롤러, 허니팟, 프로브, 알림 및 에지 동기화. |

## 업그레이드

[UPGRADE.md](../../../UPGRADE.md)에는 2.x에서 변경된 사항과 2.x 구성을 이전하는 방법이 정리되어 있으며, [CHANGELOG.md](../../../CHANGELOG.md)에는 릴리스별 변경 사항이 나열되어 있습니다.

## 기여자용

`design/`의 문서는 코드와 리뷰의 기준이 되는 설계 계약입니다. 일반 사용자는 읽을 필요가 없습니다.

| 문서 | 다루는 내용 |
|---|---|
| [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md) | 목표, 계층, 요청 흐름, 패턴, 디렉터리 구조, 보안 및 성능 기준선, 테스트. |
| [EDGE.md](../../3.x/design/EDGE.md) | 에지 방화벽 동기화 설계 및 각 드라이버가 공급자와 통신하는 방식. |
| [ROADMAP.md](../../3.x/design/ROADMAP.md) | 각 단계에서 구축된 내용과 앞으로의 계획. |
