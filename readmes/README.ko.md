<h1><img src="../docs/images/logo.svg" alt="Shieldon" width="314" height="75"></h1>

<p>
  <a href="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml"><img src="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml/badge.svg?branch=3.x" alt="Build Status"></a>
  <a href="https://codecov.io/gh/terrylinooo/shieldon"><img src="https://codecov.io/gh/terrylinooo/shieldon/graph/badge.svg?token=C7uZis8Qci" alt="Code Coverage"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=alert_status" alt="Quality Gate Status"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=security_rating" alt="Security Rating"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/v/shieldon/shieldon.svg" alt="Latest Version"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/php-v/shieldon/shieldon.svg" alt="PHP Version"></a>
  <a href="https://github.com/terrylinooo/shieldon/blob/3.x/LICENSE"><img src="https://img.shields.io/packagist/l/shieldon/shieldon.svg" alt="MIT License"></a>
</p>

<p>
  <a href="../README.md">English</a> ·
  <a href="README.zh-tw.md">繁體中文</a> ·
  <a href="README.zh-cn.md">简体中文</a> ·
  <a href="README.ja.md">日本語</a> ·
  <strong>한국어</strong> ·
  <a href="README.fr.md">Français</a> ·
  <a href="README.de.md">Deutsch</a> ·
  <a href="README.es.md">Español</a> ·
  <a href="README.pt.md">Português</a> ·
  <a href="README.it.md">Italiano</a> ·
  <a href="README.ru.md">Русский</a> ·
  <a href="README.tr.md">Türkçe</a> ·
  <a href="README.vi.md">Tiếng Việt</a> ·
  <a href="README.id.md">Bahasa Indonesia</a> ·
  <a href="README.ar.md">العربية</a>
</p>

최고 수준의 Laravel 통합을 갖춘 PHP용 웹 애플리케이션 방화벽입니다.

Shieldon은 애플리케이션이 요청을 처리하기 전에 모든 요청을 먼저 검사합니다. 원하지 않는 IP 주소와 크롤러를 차단하고, DNS 조회를 통해 검색 엔진을 검증하며, 각 클라이언트의 요청 속도와 비정상적인 탐색 패턴을 집계해 스크립트로 보이는 대상에게 CAPTCHA를 표시합니다. 챌린지를 통과한 방문자는 계속 탐색할 수 있으며, 지속적으로 공격을 가하는 스크립트는 영구 차단할 수 있습니다. 내장된 관리자 패널에서는 차단 내역을 확인하고 배포 없이도 규칙과 제한치를 변경할 수 있습니다.

판정 로직은 프레임워크에 의존하지 않는 순수 PHP(`Shieldon\Core`)로 작성되어 있어 WordPress나 모든 PHP 애플리케이션에서도 실행할 수 있습니다. Laravel 환경에서는 미들웨어, 설정, 마이그레이션, Artisan 명령어, 이벤트, 알림, 큐 기반 로깅 및 관리자 패널(`Shieldon\Laravel`)을 제공합니다.

![Shieldon 관리자 패널 대시보드: 최근 7일간 거부·챌린지·대기열 처리된 요청 수, 일별 차단 요청, 활성 규칙 및 설정 현황.](../docs/images/panel-dashboard.png)

## 방어 방식

![Shieldon의 방어 계층: 요청은 먼저 차단된 클라이언트를 드롭하는 엣지 차단 목록(Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF)을 거치고, 선택적 서버 계층인 fail2ban을 통과한 뒤, PHP 앱의 방화벽 미들웨어와 검사 파이프라인에 도달해 허용, 403 거부, CAPTCHA 챌린지 또는 503 대기열을 반환합니다. 만료되는 임시 차단은 앱 내부에 유지되며, 에스컬레이션에 의한 영구 차단(기본 비활성화)과 수동 차단은 엣지로 푸시되고 fail2ban용 로그에 기록됩니다.](../docs/images/layers.svg)

모든 요청은 애플리케이션 내부의 단계별 파이프라인을 거칩니다. 규칙(Rules)은 요청의 외형적 속성을 기준으로 판정하고, 필터(Filters)는 클라이언트의 행동 패턴을 기준으로 판정합니다. 의심스러운 클라이언트에게는 CAPTCHA와 임시 차단이 적용되며, 계속해서 위협 행위를 반복하면 영구 차단됩니다. 영구 차단은 엣지 방화벽으로 전파되어 해당 클라이언트가 서버에 도달하기 전에 차단됩니다. 앞단에 엣지가 없는 단일 서버 환경에서는 [fail2ban](https://terrylinooo.github.io/shieldon/ko/3.x/fail2ban.html)이 서버 자체 방화벽에서 대신 차단할 수 있습니다. 자세한 내용은 [동작 방식](https://terrylinooo.github.io/shieldon/ko/3.x/how-it-works.html)을 참고하세요.

## 주요 기능

- **[규칙](https://terrylinooo.github.io/shieldon/ko/3.x/how-it-works.html)**: IP 허용 및 차단 목록, 저장된 차단 내역, User-Agent, 헤더, 역방향 DNS 검사.
- **[신뢰할 수 있는 크롤러](https://terrylinooo.github.io/shieldon/ko/3.x/how-it-works.html)**: DNS 검증을 통해 Google, Bing 등을 인증하며 사칭 봇은 거부.
- **[행동 필터](https://terrylinooo.github.io/shieldon/ko/3.x/how-it-works.html)**: 요청 빈도, JavaScript 쿠키, Referer, 클라이언트당 세션 수, 동시 접속자 수 제어.
- **[CAPTCHA](https://terrylinooo.github.io/shieldon/ko/3.x/captcha.html)**: 외부 서비스가 필요 없는 이미지, 작업 증명(Proof of Work), 슬라이더 퍼즐 또는 reCAPTCHA 및 Turnstile 지원.
- **[허니팟](https://terrylinooo.github.io/shieldon/ko/3.x/honeypot.html)**: JavaScript에 숨겨진 미끼 URL을 요청하는 스캐너를 자동 차단.
- **[스캐너 프로브](https://terrylinooo.github.io/shieldon/ko/3.x/scanner-probes.html)**: `/.env`, `/wp-login.php` 등 스캐너가 탐색하는 경로를 거부하고 반복 시도하는 스캐너를 차단.
- **[규칙 구성 요소](https://terrylinooo.github.io/shieldon/ko/3.x/rule-components.html)**: 패널에서 검사 단계의 순서를 변경하거나 활성화/비활성화하고 사용자 정의 규칙을 생성.
- **[엣지 방화벽](https://terrylinooo.github.io/shieldon/ko/3.x/edge-firewalls.html)**: 영구 차단 목록을 Cloudflare, AWS WAF, Google Cloud Armor 또는 Azure WAF로 푸시.
- **[알림](https://terrylinooo.github.io/shieldon/ko/3.x/alerts.html)**: 폭주 방지(flood protection)가 적용된 이메일, Slack, Discord, Telegram 알림.
- **[관리자 패널](https://terrylinooo.github.io/shieldon/ko/3.x/admin-panel.html)**: 대시보드, 규칙, 로그, 설정, 감사 로그, 상태 점검과 함께 [계정, 역할 및 2단계 인증](https://terrylinooo.github.io/shieldon/ko/3.x/panel-accounts.html) 제공.
- **[REST API](https://terrylinooo.github.io/shieldon/ko/3.x/api.html)** 및 **[MCP 서버](https://terrylinooo.github.io/shieldon/ko/3.x/mcp.html)**: 스크립트와 AI 에이전트가 API 키를 사용해 연동하며, 에이전트용 승인 절차와 엄격한 제한 정책을 지원.
- **[다중 서버 운영](https://terrylinooo.github.io/shieldon/ko/3.x/several-servers.html)**: 공유 저장소와 단일 예약 동기화로 서버별 개별 상태 없이 운영.
- **[Laravel 외 환경](https://terrylinooo.github.io/shieldon/ko/3.x/without-laravel.html)**: 순수 PHP 또는 WordPress에서도 동일한 방화벽을 사용.

## 요구 사항

- PHP 8.2 이상.
- Laravel 통합 사용 시 Laravel 12 또는 13 (Laravel 13은 PHP 8.3 이상 필요).
- 데이터베이스(MySQL, MariaDB, PostgreSQL 또는 SQLite) 및 모든 워커가 카운터를 공유할 수 있는 캐시 저장소(Redis, Memcached 또는 데이터베이스, 단일 서버의 경우 파일 저장소).
- 기본 이미지 CAPTCHA 사용을 위한 GD 확장 모듈.

자세한 내용은 [설치 가이드](https://terrylinooo.github.io/shieldon/ko/3.x/installation.html)를 확인하세요.

## 빠른 시작

패키지를 설치하고 파일을 퍼블리시한 뒤 테이블을 생성합니다:

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

미들웨어를 활성화하기 전에 먼저 마이그레이션을 실행하세요. 방화벽은 매 요청마다 테이블을 읽으며, 테이블이 없으면 안전을 위해 요청을 차단(fail closed)합니다. 그런 다음 `bootstrap/app.php`의 `web` 미들웨어 그룹에 미들웨어를 추가하여 사이트 전체를 보호합니다:

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

CDN 또는 로드 밸런서 뒤에서 실행 중인 경우 먼저 Shieldon에 프록시 설정을 알려야 합니다(Cloudflare 같은 엣지 서비스는 `SHIELDON_TRUSTED_PROXY_PRESET`, 로드 밸런서는 Laravel의 `TrustProxies` 사용). 그렇지 않으면 모든 방문자가 프록시 IP로 인식되어 프록시 자체가 차단될 수 있습니다. 자세한 내용은 [설치 가이드](https://terrylinooo.github.io/shieldon/ko/3.x/installation.html)를 참고하세요.

차단된 요청은 큐 작업(queued job)을 통해 기록되므로 큐 워커를 실행하세요:

```bash
php artisan queue:work
```

그리고 `routes/console.php`에서 정리 작업을 스케줄링합니다:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

첫 번째 관리자 패널 계정을 생성하고 설정을 점검한 뒤 `/shieldon/login`에서 로그인합니다:

```bash
php artisan shieldon:admin create admin
php artisan shieldon:doctor
```

각 단계의 전체 설명은 [설치 가이드](https://terrylinooo.github.io/shieldon/ko/3.x/installation.html)에서 확인할 수 있습니다.

## 문서

[문서 색인](https://terrylinooo.github.io/shieldon/ko/3.x/)에서는 각 문서의 설명과 기여자를 위한 설계 문서를 안내합니다.

- **시작하기:** [설치](https://terrylinooo.github.io/shieldon/ko/3.x/installation.html),
  [동작 방식](https://terrylinooo.github.io/shieldon/ko/3.x/how-it-works.html),
  [설정](https://terrylinooo.github.io/shieldon/ko/3.x/configuration.html).
- **보안 기능:** [규칙 구성 요소](https://terrylinooo.github.io/shieldon/ko/3.x/rule-components.html),
  [허니팟](https://terrylinooo.github.io/shieldon/ko/3.x/honeypot.html),
  [스캐너 프로브](https://terrylinooo.github.io/shieldon/ko/3.x/scanner-probes.html),
  [다른 사이트 대상 요청 차단](https://terrylinooo.github.io/shieldon/ko/3.x/cross-site-bans.html),
  [JavaScript 쿠키](https://terrylinooo.github.io/shieldon/ko/3.x/javascript-cookie.html),
  [CAPTCHA 드라이버](https://terrylinooo.github.io/shieldon/ko/3.x/captcha.html).
- **운영:** [알림](https://terrylinooo.github.io/shieldon/ko/3.x/alerts.html),
  [엣지 방화벽](https://terrylinooo.github.io/shieldon/ko/3.x/edge-firewalls.html),
  [fail2ban으로 서버에서 차단](https://terrylinooo.github.io/shieldon/ko/3.x/fail2ban.html),
  [다중 서버 환경에서 실행](https://terrylinooo.github.io/shieldon/ko/3.x/several-servers.html),
  [알려진 제한 사항](https://terrylinooo.github.io/shieldon/ko/3.x/known-limitations.html).
- **관리자 패널 및 자동화:** [관리자 패널](https://terrylinooo.github.io/shieldon/ko/3.x/admin-panel.html),
  [패널 계정](https://terrylinooo.github.io/shieldon/ko/3.x/panel-accounts.html),
  [REST API](https://terrylinooo.github.io/shieldon/ko/3.x/api.html), [AI 에이전트 및 MCP](https://terrylinooo.github.io/shieldon/ko/3.x/mcp.html),
  [Artisan 명령어 및 퍼사드](https://terrylinooo.github.io/shieldon/ko/3.x/artisan.html).
- **Laravel 외 환경:** [확장하기](https://terrylinooo.github.io/shieldon/ko/3.x/extending.html),
  [Laravel 없이 사용하기](https://terrylinooo.github.io/shieldon/ko/3.x/without-laravel.html).

## 2.x에서 업그레이드

3.0은 전면 재작성된 버전입니다. [UPGRADE.md](../UPGRADE.md)에서 변경된 사항과 `php artisan shieldon:migrate-config`로 시작하는 2.x 환경의 마이그레이션 방법을 확인할 수 있습니다. 릴리스별 변경 사항은 [CHANGELOG.md](../CHANGELOG.md)에 정리되어 있습니다.

## 다른 언어 버전

Shieldon의 코어는 다른 세 가지 언어로도 포팅되어 있으며, 각각 독립된 패키지와 범용 미들웨어, 문서를 제공합니다.

- **Python**: [shieldon.py](https://github.com/terrylinooo/shieldon.py) · [문서](https://terrylinooo.github.io/shieldon.py/ko/) (ASGI, WSGI)
- **JavaScript / TypeScript**: [shieldon.js](https://github.com/terrylinooo/shieldon.js) · [문서](https://terrylinooo.github.io/shieldon.js/ko/) (Node.js, Express, connect)
- **Go**: [shieldon.go](https://github.com/terrylinooo/shieldon.go) · [문서](https://terrylinooo.github.io/shieldon.go/ko/) (net/http)

## 제작자

**Terry Lin** 제작 — [terryl.in](https://terryl.in) · [Blog (한국어)](https://terryl.in/ko/blog) · [X (@terrylinooo)](https://x.com/terrylinooo) · [PCDIY](https://pcdiy.com/ko/)

## 라이선스

MIT
