# 패널 계정

[전체 문서](README.md)

관리자 패널에는 앱의 일반 사용자와 분리된 자체 계정이 있습니다. 이 문서에서는 계정 생성, 로그인, 역할과 권한, 2단계 인증, 민감한 변경 전 본인 확인, 그리고 대신 앱의 자체 사용자가 게이트를 통해 들어오도록 설정하는 방법을 설명합니다.

## 계정 만들기

각 계정에는 사용자 이름, 12자 이상의 비밀번호(Laravel의 `Hash`로 해시됨), 표시 이름, 역할, 권한 집합이 있습니다. 첫 번째 계정은 소유자(Owner)이며 서버에서만 만들 수 있습니다.

```bash
php artisan shieldon:admin create admin            # asks for the password twice, hidden
printf '%s\n' "$PASSWORD" | php artisan shieldon:admin create admin --password-stdin
```

| `shieldon:admin` | |
|---|---|
| `create {username} [--name=] [--role=owner] [--password-stdin]` | 계정을 만듭니다(`--role`로 `admin`, `operator`, `viewer`를 지정하지 않으면 소유자). |
| `password {username} [--password-stdin]` | 새 비밀번호를 설정합니다. 해당 계정은 모든 곳에서 로그아웃됩니다. |
| `delete {username} [--force]` | 계정을 삭제합니다. 마지막 소유자는 삭제되지 않습니다. |
| `list` | 계정 목록, 역할, 2단계 인증 상태, 마지막 로그인을 표시합니다. |
| `reset-2fa {username}` | 계정의 2단계 인증을 끕니다(휴대폰 분실 시 사용). |

비밀번호는 입력이 숨겨진 프롬프트나 표준 입력으로만 읽으며, 명령줄 인수로는 받지 않고 화면에 출력하거나 로그에 남기지도 않습니다. 첫 번째 소유자를 만든 뒤에는 소유자가 패널의 사용자 페이지에서 다른 계정을 추가할 수 있습니다.

## 로그인

![로그인 페이지: 흰색 카드 위에 Shieldon 로고와 사용자 이름, 비밀번호 입력란 및 로그인 버튼이 배치된 화면.](../../images/panel-login.png)

로그인 페이지는 `{panel.path}/login`(`/shieldon/login`)에 있습니다. 로그인에 실패하면 사용자 이름 존재 여부와 관계없이 자격 증명이 일치하지 않는다는 메시지만 표시하며, 로그인 시도는 사용자 이름+주소 조합 및 주소별로 횟수가 제한됩니다. 로그인에 성공하면 세션에 새 ID를 발급하고, Shieldon 전용 세션 키에 계정을 보관하며(앱의 `Auth` 사용자는 건드리지 않음), `shieldon.panel.session_minutes`(기본 30분, `SHIELDON_PANEL_SESSION_MINUTES`) 동안 활동이 없거나 비밀번호가 변경되면 즉시 세션이 종료됩니다. 로그아웃은 POST 요청으로 처리됩니다.

성공과 실패를 막론하고 모든 로그인 시도는 [감사 로그](admin-panel.md)에 기록됩니다.

## 역할과 권한

각 권한은 패널의 한 영역에 대한 작업으로 정의됩니다. 영역은 `dashboard`, `rules`, `logs`, `edge`, `edge_credentials`, `settings`, `components`, `users`, `api_keys`, `approvals`, `audit`, `system`이며, 작업은 `view`, `create`, `update`, `delete`와 `logs:export`, `edge:sync`, `edge:test`가 있습니다. 역할을 고르면 해당 역할의 기본 권한이 체크되며, 소유자는 모든 권한을 갖고 `users` 권한은 소유자만 가질 수 있다는 점을 제외하면 계정별로 각 항목을 자유롭게 편집할 수 있습니다.

| 역할 | 기본 권한 |
|---|---|
| 소유자(Owner) | 모든 권한을 가지며, 계정을 관리할 수 있는 유일한 역할. |
| 관리자(Admin) | 계정 관리를 제외한 모든 권한(시스템 페이지와 감사 로그 포함). |
| 운영자(Operator) | 규칙, 로그, 엣지 방화벽, API 키, 승인 관리; 대시보드, 설정, 규칙 구성 요소, 자격 증명 설정 여부 조회. |
| 열람자(Viewer) | 대시보드, 규칙, 로그, 엣지 방화벽, 설정, 규칙 구성 요소, 승인 및 자격 증명 설정 여부 조회; 변경 권한 없음. |

서버는 모든 API 호출마다 권한을 검사하며, 패널은 해당 계정이 사용할 수 없는 기능만 숨깁니다. 엣지 자격 증명은 쓰기 전용이므로 패널에는 설정 여부만 표시되고 실제 값은 절대 표시되지 않습니다. 마지막 소유자는 삭제하거나 다른 역할로 바꿀 수 없습니다.

`audit:view` 권한이 있으면 `users:view` 권한이 없더라도 모든 계정의 역할, 권한, 로그인 IP 주소를 볼 수 있습니다([감사 로그](admin-panel.md) 참고).

![사용자 페이지: 각 사용자의 역할, 2단계 인증 상태, 마지막 로그인, 작업 버튼이 있는 계정 목록 표와 2단계 인증을 필수로 지정할 역할을 고르는 카드.](../../images/panel-users.png)

## 2단계 인증

![계정 페이지: 로그인한 계정의 요약 정보, 비밀번호 변경 폼, 현재 상태와 설정 버튼이 있는 2단계 인증 카드.](../../images/panel-account.png)

계정 페이지에서 각 사용자는 비밀번호를 변경하고 2단계 인증을 켤 수 있습니다. 인증 앱의 TOTP 코드(RFC 6238: 30초, 6자리)를 페이지에 그려진 QR 코드로 설정하며, 한 번만 표시되는 10개의 일회용 복구 코드가 함께 제공됩니다. 비밀 키는 앱 키로 암호화되고, 복구 코드는 해시되어 저장되며, 각 코드는 한 번만 사용할 수 있습니다.

소유자는 사용자 페이지에서 특정 역할에 2단계 인증을 필수로 지정할 수 있으며(해당 역할의 계정은 비밀번호 입력 직후 2단계 인증을 설정해야 함), 다른 계정의 2단계 인증을 초기화할 수도 있습니다. 서버에서는 `shieldon:admin reset-2fa`로 같은 작업을 할 수 있습니다.

## 민감한 변경 확인

계정 또는 권한 변경, 엣지 자격 증명 및 2단계 인증 변경, API 키 생성, 그리고 [보호 수준을 낮추는 파이프라인 변경](rule-components.md)을 할 때 마지막 비밀번호(또는 코드) 입력으로부터 15분이 지났다면 비밀번호(또는 코드)를 다시 묻습니다. 확인을 마치기 전까지 서버는 423 응답을 반환합니다. 이 동작은 Shieldon 자체 계정을 사용할 때 적용되며, 게이트 모드에서는 앱의 방식을 따릅니다(아래 참고).

## 앱의 사용자 대신 사용하기

`SHIELDON_PANEL_AUTH=gate`(`shieldon.panel.auth`)를 설정하면 Shieldon 자체 로그인 페이지나 계정 없이 앱에 로그인한 사용자가 `viewShieldon` 게이트를 통해 패널에 들어오게 하여 단일 로그인(SSO)을 구성할 수 있습니다. 게이트를 정의하기 전까지는 모든 사용자의 접근이 거부됩니다. 서비스 프로바이더의 `boot()`에서 게이트를 정의하세요.

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewShieldon', fn (User $user) => $user->is_admin);
```

게이트가 통과시킨 사용자는 계정 관리 권한을 제외한 모든 권한을 갖습니다. 각 권한에 대해 `shieldon:<area>:<action>` 이름의 게이트를 정의하지 않는 한 기본적으로 허용되며, 게이트를 정의한 권한만 해당 게이트의 판단을 따릅니다.

```php
Gate::define('shieldon:rules:delete', fn (User $user) => $user->is_security_lead);
```

게이트 모드에서는 민감한 변경 전에 패널이 비밀번호를 다시 묻지 않습니다(2단계 인증과 마찬가지로 sudo 모드도 앱이 담당합니다). 확인 절차를 유지하려면 앱의 `password.confirm` 라우트를 통해 최근에 비밀번호를 확인했는지 검사하는 게이트로 해당 권한을 제한하세요.

```php
Gate::define('shieldon:edge_credentials:update', fn (User $user) => $user->is_admin
    && time() - session('auth.password_confirmed_at', 0) < config('auth.password_timeout', 10800));
```

게스트에게 403 대신 앱의 로그인 페이지를 보여 주려면 게이트 모드에 한해 `shieldon.panel.middleware`에 인증 미들웨어(`auth`)를 추가하세요. `shieldon` 모드에서는 추가하지 말아야 합니다. 그렇지 않으면 패널 로그인 화면보다 앱의 로그인 화면이 먼저 나옵니다.

계정 메뉴에는 앱 사용자의 이름(`name`, `username` 또는 `email`)이 표시되며 언어 변경만 제공됩니다. 계정, 비밀번호, 2단계 인증, 로그아웃은 앱에서 관리하며 패널에는 종료할 자체 세션이 없습니다. 사용자 페이지와 계정 페이지는 꺼집니다. API 키, REST API, MCP 서버, API 문서는 패널 자체 계정에 속하므로 게이트 모드에서는 제공되지 않습니다.

`php artisan shieldon:doctor`는 인증 모드를 확인하여 `shieldon` 모드에서 소유자가 아직 없으면 경고를 표시하고, 게이트 모드에서 `viewShieldon`이 정의되지 않았으면 실패를 보고합니다.

## 참고

- [관리자 패널](admin-panel.md)
- [Artisan 명령어와 파사드](artisan.md): `shieldon:admin`
