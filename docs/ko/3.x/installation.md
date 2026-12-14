# 설치

[전체 문서](README.md)

이 가이드는 Laravel 앱에 Shieldon을 설치하는 과정을 다룹니다. 패키지, 테이블, 미들웨어, 프록시 뒤의 클라이언트 주소, 큐 워커, 예약된 정리 작업, 첫 번째 관리자 패널 계정을 설정합니다. 마지막으로 실행해야 할 점검 항목과 Shieldon 업데이트 후 해야 할 작업을 안내합니다. Laravel을 사용하지 않는 사이트는 [Laravel 없이 사용하기](without-laravel.md)를 참고하세요.

## 요구 사항

- PHP 8.2 이상.
- Laravel 12 또는 13 (Laravel 13은 PHP 8.3이 필요합니다).
- 저장된 규칙, 로그 및 설정을 위한 데이터베이스: MySQL, MariaDB, PostgreSQL 또는 SQLite.
- 카운터용으로 모든 워커가 공유하는 캐시 저장소(Redis, Memcached, database; 단일 서버에서는 file). `array` 저장소는 매 요청 후 모든 데이터를 잊어버리므로 어떤 제한도 작동하지 않습니다.
- 기본 이미지 CAPTCHA 및 슬라이더 퍼즐을 위한 GD 확장. 작업 증명(proof-of-work) CAPTCHA는 아무것도 필요하지 않으며, Google reCAPTCHA 및 Cloudflare Turnstile은 각 키가 필요합니다. [CAPTCHA 드라이버](captcha.md)를 참고하세요.

선택 사항:

- AI 에이전트가 사용하는 [MCP 서버](mcp.md)를 위한 [laravel/mcp](https://github.com/laravel/mcp) (`^1.4`).
- 서비스 계정 키로 서명하는 Google Cloud Armor [에지 방화벽](edge-firewalls.md)을 위한 openssl 확장.

## 패키지 설치

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

`shieldon:install`은 `config/shieldon.php`와 관리자 패널의 빌드된 파일을 게시합니다. `--force`를 전달하지 않으면 이전에 게시된 설정 파일은 유지되며, 패널 파일은 항상 최신 상태로 업데이트됩니다. 터미널에서 실행하면 마이그레이션을 실행하고 첫 번째 패널 계정을 생성할지 묻습니다.

## 마이그레이션

마이그레이션은 게시되지 않습니다. `php artisan migrate`가 패키지에서 직접 마이그레이션을 실행하므로, Shieldon을 업그레이드한 후에도 `php artisan migrate`만으로 새 테이블과 컬럼을 적용할 수 있습니다.

마이그레이션을 수정하려면 첫 번째 `migrate` 전에 게시하세요.

```bash
php artisan vendor:publish --tag=shieldon-migrations
```

게시된 각 마이그레이션은 패키지의 마이그레이션 대신 실행됩니다. 첫 `migrate` 이후에 게시된 복사본은 새 타임스탬프를 가지므로 테이블을 다시 생성하려고 합니다. `shieldon.database.migrations`를 `false`로 설정하면 자체 마이그레이션을 실행하는 앱을 위해 `migrate`에서 완전히 제외됩니다.

테이블 이름은 `shieldon.database.tables`에서 지정하며, `shieldon.database.connection`(`SHIELDON_DB_CONNECTION`)은 기본 연결 외의 다른 데이터베이스 연결을 선택합니다. 마이그레이션은 실행 시점에 설정된 이름으로 테이블을 생성하므로, 이름을 변경한 뒤에는 테이블 이름을 바꾸거나 마이그레이션을 롤백한 뒤 다시 실행해야 합니다.

> **미들웨어를 활성화하기 전에 마이그레이션을 실행하세요.** 기본 단계들은 매 요청마다 Shieldon의 규칙 테이블을 읽고, 모든 요청은 설정을 필요로 합니다. 테이블이 생성되기 전이나 데이터베이스가 중단되었을 때는 미들웨어를 통과하는 요청이 검사 없이 통과하는 대신 오류를 반환하며 실패합니다(방화벽은 장애 시 차단, 즉 fail-closed 방식으로 동작합니다). `php artisan shieldon:doctor`는 테이블, 설정, 단계, 카운터 저장소, CAPTCHA 드라이버 및 패널을 점검하며, 패널의 [시스템 페이지](admin-panel.md)에서도 동일한 점검을 실행합니다.

## 라우트 보호

`shieldon` 미들웨어로 라우트를 보호하세요. 사이트 전체에 적용하려면 `bootstrap/app.php`의 `web` 그룹에서 세션 미들웨어 뒤에 추가하세요(세션 필터에 세션이 필요합니다).

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

또는 일부 라우트에만 적용할 수 있습니다.

```php
Route::middleware('shieldon')->group(function () {
    // ...
});
```

`web` 그룹에 추가하면 `routes/api.php`는 제외되며, 이는 [JavaScript 쿠키](javascript-cookie.md)를 켤 때 API 클라이언트에 필요한 동작입니다. Shieldon의 두 가지 기능은 이 미들웨어와 별개로 자체 동작합니다. [허니팟](honeypot.md)의 트랩 라우트와, 응답하는 라우트가 없는 경로를 [스캐너 프로브](scanner-probes.md) 단계가 볼 수 있게 해 주는 전역 `CatchProbes` 미들웨어입니다.

`SHIELDON_ENABLED=false`(`shieldon.enabled`)를 설정하면 미들웨어를 제거하지 않고도 방화벽을 끌 수 있습니다.

## CDN 또는 로드 밸런서 뒤에서 사용하기

CDN이나 로드 밸런서 뒤에서는 연결이 방문자가 아니라 프록시에서 들어옵니다. Shieldon에 이를 알려주지 않으면 모든 방문자가 프록시의 주소를 갖게 되어 하나의 카운터를 공유하게 되고, 잠깐 바빠져도 모든 사람이 챌린지를 받으며, 차단이 발생하면 프록시와 함께 모든 방문자가 차단됩니다. 미들웨어를 활성화하기 전에 이를 설정하세요.

- **에지 뒤**(Cloudflare, Amazon CloudFront, Google 로드 밸런서, Azure Front Door)에 있다면 `.env`에 이름을 지정하세요.

  ```bash
  SHIELDON_TRUSTED_PROXY_PRESET=cloudflare   # or aws, google, azure
  ```

  그러면 Shieldon은 연결이 해당 에지의 공개 IP 대역에서 들어온 경우에만 에지 헤더에서 클라이언트 주소를 읽습니다. 이 프리셋은 Shieldon 전용이므로, 앱의 다른 곳에서 `Request::ip()`를 사용하려면 Laravel의 `TrustProxies`도 함께 설정하세요. [에지 뒤의 실제 클라이언트 IP](edge-firewalls.md)를 참고하세요.
- **직접 운영하는 로드 밸런서나 리버스 프록시 뒤**에 있다면, 해당 프록시 주소로 Laravel의 `TrustProxies`를 구성하세요. Shieldon은 `Request::ip()`를 읽습니다. 그 앞에 에지도 함께 있는 경우 [여러 서버에서 실행하기](several-servers.md)를 참고하세요.

`php artisan shieldon:doctor`는 프리셋과 IP 대역의 최신 여부를 점검합니다.

## 큐 워커 실행

차단된 요청의 로깅과 알림 전송은 방문자가 기다리는 동안 처리되지 않고 큐 잡으로 처리되므로 큐 워커를 실행하세요.

```bash
php artisan queue:work
```

`sync` 연결에서는 결국 요청 처리 중에 작업이 수행됩니다. `shieldon.logs.queue`와 `shieldon.notifications.queue`에서 연결과 큐를 지정할 수 있습니다(`SHIELDON_QUEUE_CONNECTION`, `SHIELDON_QUEUE`). 공격이 발생하면 차단된 요청마다 잡이 하나씩 생성되므로, 다른 잡들이 그 뒤에서 대기하지 않아야 한다면 전용 큐를 지정하세요.

## 정리 작업 예약

`routes/console.php`에 `shieldon:prune`을 예약하세요. 이 명령은 만료된 규칙, 오래된 로그, 오래된 감사 로그 항목 및 오래된 승인 요청을 삭제합니다.

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

`onOneServer()`는 서버가 여러 대일 때 중요합니다. [여러 서버에서 실행하기](several-servers.md)를 참고하세요.

## 첫 번째 패널 계정 만들기

첫 번째 패널 계정은 Owner 권한이며, Artisan으로만 생성할 수 있습니다(`shieldon:install`에서도 생성을 제안합니다).

```bash
php artisan shieldon:admin create admin
```

그런 다음 `/shieldon/login`에서 로그인하세요. 다른 계정, 역할, 2단계 인증 또는 앱의 기존 사용자가 대신 로그인하도록 허용하는 방법은 [패널 계정](panel-accounts.md)을 참고하세요.

## 설정 점검

```bash
php artisan shieldon:doctor
```

doctor는 테이블, 설정, 단계, 카운터 저장소, CAPTCHA 드라이버, 알림, 에지 방화벽 및 패널을 점검하고 단일 서버에서만 동작하는 항목에 대해 경고합니다. `--edge` 옵션을 주면 각 에지 방화벽에 목록도 요청합니다. 패널의 [시스템 페이지](admin-panel.md)에서도 동일한 점검을 실행합니다.

## Shieldon (3.x) 업데이트 후

`composer update` 이후:

1. 새 테이블과 컬럼을 적용하기 위해 `php artisan migrate`를 실행합니다.
2. 패널의 빌드된 파일을 다시 게시합니다(파일이 오래되면 패널에 표시됩니다).

   ```bash
   php artisan vendor:publish --tag=shieldon-assets --force
   ```

   `php artisan shieldon:install`도 동일한 작업을 수행합니다.
3. 라우트나 설정이 캐시되어 있다면 다시 캐시합니다(`php artisan optimize`).

2.x 사이트를 이전하려면 [UPGRADE.md](../../../UPGRADE.md)를 참고하세요.

## 참고

- [작동 방식](how-it-works.md): 미들웨어가 각 요청을 처리하는 방식.
- [구성](configuration.md): `config/shieldon.php`의 모든 섹션.
- [관리자 패널](admin-panel.md): 패널이 보여 주는 내용.
