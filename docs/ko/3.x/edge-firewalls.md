# 엣지 방화벽

[전체 문서](README.md)

누구를 차단할지는 Shieldon이 결정하고, 엣지 방화벽(Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF)은 해당 클라이언트가 서버에 도달하기 전에 차단(drop)할 수 있습니다. 이 페이지에서는 무엇이 푸시되고 무엇이 절대 푸시되지 않는지, Laravel 및 패널의 Edge firewalls 페이지에서의 설정 방법, 각 공급자의 설정과 제한 사항, 그리고 엣지 뒤에서 클라이언트의 실제 IP 주소를 읽는 방법을 다룹니다. Laravel 외부 환경은 [Laravel 없이 사용하기](without-laravel.md)를, 동기화 설계는 [EDGE.md](../../3.x/design/EDGE.md)를 참고하세요.

- [푸시되는 항목](#푸시되는-항목)
- [푸시되지 않는 항목](#푸시되지-않는-항목)
- [동기화 동작 방식](#동기화-동작-방식)
- [설정하기](#설정하기)
- [Edge firewalls 페이지](#edge-firewalls-페이지)
- [공급자](#공급자)
- [엣지 뒤의 실제 클라이언트 IP](#엣지-뒤의-실제-클라이언트-ip)

## 푸시되는 항목

- **영구 차단과 수동 차단**: 모든 수동 차단(만료 기간 유무와 무관), 영구 차단으로 격상된 임시 차단, 그리고 스테이지([허니팟](honeypot.md), [스캐너 프로브](scanner-probes.md))가 요청한 무기한 차단. 만료 기간이 있는 스테이지 차단은 푸시되지 않습니다. 엣지 목록을 빈번하게 교체하게 되고 수동 차단이 상한선을 넘어 밀려날 수 있기 때문입니다.
- **임시 차단은 애플리케이션에 남습니다.** 방화벽이 해당 방문자에게 챌린지를 제시하고 CAPTCHA를 풀면 차단이 해제되는데, 엣지에서 연결 자체를 끊어 버리면 방문자가 챌린지를 풀 수 없기 때문입니다.
- **수동 차단이 최우선이며, 그다음 최신 순으로 상한선까지**(`SHIELDON_EDGE_MAX_ENTRIES`, 1,000) 푸시되므로 자동 차단이 수동 차단의 자리를 밀어내지 않습니다. 상한선을 넘은 오래된 차단은 애플리케이션 방화벽에 남아 계속 거부됩니다. 상한선은 각 [공급자](#공급자)의 한도 이내로 유지하세요.

## 푸시되지 않는 항목

다음 주소 범위 중 하나라도 겹치는 항목은 절대 푸시되지 않습니다:

- 특수 목적 대역: 사설(private), 루프백(loopback), 링크-로컬(link-local), CGNAT, 문서용(documentation), 벤치마킹, 멀티캐스트 및 예약 대역;
- `shieldon.edge.never_block`: 서버 자체 주소, 로드 밸런서, 사무실 등 직접 지정한 주소와 대역;
- 현재 적용 중인 IP 허용 목록(설정 및 config);
- `TrustedBotRule`이 검증한 크롤러(`edge.skip_trusted_bots`, 기본값 켬).

## 동기화 동작 방식

매 실행마다 공급자의 목록을 읽어 그곳에 있어야 할 차단 목록과 비교한 뒤 차이만 반영합니다. 따라서 해제되거나 만료된 차단은 목록에서 빠지고, 실행 실패·공급자 장애·수동 편집이 있었더라도 다음 실행 때 바로잡힙니다. Shieldon은 자신이 넣지 않은 항목을 모두 제거하므로, **Shieldon 전용 목록을 따로 만들어** 하나의 WAF 규칙으로 차단하도록 구성하세요. 요청 경로에서는 이 작업이 전혀 실행되지 않으므로 공급자가 장애를 겪어도 요청이 느려지지 않습니다. 별도의 클라우드 SDK도 필요하지 않습니다.

## 설정하기

패널의 [Edge firewalls 페이지](#edge-firewalls-페이지)에서 공급자를 설정하거나(공급자 스위치 켜기, 필드 입력, "Test connection", "Sync now"), `.env`에 공급자와 자격 증명을 지정하세요:

```dotenv
SHIELDON_EDGE_DRIVERS=cloudflare           # or "cloudflare,aws" (cloudflare, aws, google or gcp, azure); empty turns the sync off
SHIELDON_EDGE_MAX_ENTRIES=1000
SHIELDON_EDGE_DRY_RUN=false

SHIELDON_EDGE_CLOUDFLARE_API_TOKEN=...
SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID=...
SHIELDON_EDGE_CLOUDFLARE_LIST_ID=...
```

다른 공급자의 키도 동일한 패턴(`SHIELDON_EDGE_AWS_*`, `SHIELDON_EDGE_GOOGLE_*`, `SHIELDON_EDGE_AZURE_*`)을 따르며 [공급자](#공급자) 섹션의 각 필드와 1:1로 대응합니다. 예를 들어 `shieldon.edge.providers.aws.region`은 `SHIELDON_EDGE_AWS_REGION`입니다. `config/shieldon.php`에 모든 키가 나열되어 있습니다. 구성할 수 없는 공급자는 문제가 된 설정 키(`shieldon.edge.providers.cloudflare.list_id`)와 함께 이름이 표시되며 나머지 공급자는 계속 동기화됩니다. `never_block`에는 IP 주소와 CIDR 대역을 지정할 수 있습니다.

설정을 확인한 다음 동기화 시 변경될 내용을 미리 확인합니다:

```bash
php artisan shieldon:doctor --edge          # asks each provider for its list
php artisan shieldon:edge-sync --dry-run    # what a sync would change
```

`--edge`는 아무것도 변경하지 않으면서 자격 증명과 권한을 검증하며, doctor는 나열된 각 공급자의 구성 가능 여부, 제외 목록, 상한선, dry run, 큐 및 마지막 실행 상태도 점검합니다.

그런 다음 모든 서버 전체에서 한 번만 실행되도록 동기화를 스케줄링합니다:

```php
// routes/console.php
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer(); // with a trusted-proxy preset
```

`onOneServer()`는 모든 서버가 공유하는 기본 캐시 저장소가 필요합니다. [여러 서버에서 실행하기](several-servers.md)를 참고하세요.

### 동기화 명령어와 큐 동기화

- `php artisan shieldon:edge-sync [--dry-run]`은 지정된 모든 공급자를 조정하고 공급자별 요약 한 줄(`+added -removed`, 보류됨, 제외됨, 상한 초과; `-v` 옵션 시 변경 목록 출력)을 출력하며, 하나라도 실패하면 종료 코드 1을 반환합니다.
- `edge.sync_on_change`(기본값 켬)가 켜져 있으면 영구 차단, 영구 차단 해제, 허용, 설정 내 허용 목록 변경(`rules.ip.allow`), 차단 격상 또는 규칙을 제거한 정리(prune) 작업이 발생할 때 `edge.delay`초(10초) 뒤에 실행되는 동기화 잡을 큐에 등록합니다. 차단이 한꺼번에 몰려도 잡은 하나만 등록됩니다. 이 잡은 재시도하지 않습니다(스케줄 실행이 결국 상태를 수렴시킴). 큐가 다운된 경우 예외 핸들러로 보고될 뿐 차단을 유발한 요청을 실패시키지는 않습니다. 반드시 큐 워커를 실행하세요. `sync` 커넥션에서는 차단을 유발한 요청이 공급자 응답까지 기다리게 됩니다.
- 명령어와 잡은 하나의 캐시 잠금(`edge.lock_store`, 30분)을 공유하므로 동시에 실행되지 않습니다(여러 서버 환경에서는 `lock_store`가 `redis`, `memcached`, `database`, `dynamodb`처럼 공유되는 저장소일 때만 보장되며, `file`과 `array`에 대해서는 `shieldon:doctor`가 경고를 띄웁니다). 이미 잠금이 잡혀 있으면 명령어는 실행을 건너뛰고(exit 0), 잡은 30초 뒤로 새 잡을 예약합니다(그사이 다른 차단으로 이미 예약된 경우가 아닐 때).
- `edge.dry_run`을 켜면 `--dry-run`과 마찬가지로 매 실행 시 변경될 내용만 보고합니다.
- 공급자 API 호출은 Laravel의 HTTP 클라이언트를 거치므로(따라서 테스트에서 `Http::fake()`가 동작함), 리다이렉트를 따라가지 않으며 `edge.timeout`초(10초) 제한을 둡니다.
- 각 실행은 기록됩니다(`shieldon_edge_syncs`, `shieldon_edge_entries`; dry run은 기록되지 않음). 패널 대시보드에는 각 공급자의 마지막 실행 결과가 표시되고, Rules 페이지의 각 영구 차단에는 엣지에 적용되었는지, 일부만 적용되었는지, 다음 동기화를 기다리는 중인지, 아니면 제외되었는지와 그 이유(제외 규칙 또는 AWS IPv6 세트가 없어 IPv6 차단을 넣지 못하는 경우 등 공급자 미지원)가 표시됩니다. `GET {panel.path}/api/edge`도 같은 정보를 반환합니다.

## Edge firewalls 페이지

![Edge firewalls 페이지: Overview 및 각 공급자 탭, Cloudflare와 AWS 동기화 상태와 보관된 주소 링크를 보여 주는 Sync status 테이블, Edge network ranges 테이블.](../../images/panel-edge.png)

패널의 **Edge firewalls** 페이지(열람은 `edge:view`, 저장은 `settings:update` 권한 필요)에서는 배포 없이 동일한 키들을 설정할 수 있습니다. 각 공급자 스위치(`edge.drivers`), `dry_run`, `sync_on_change`, `skip_trusted_bots`, `max_entries`, `never_block`, 그리고 각 공급자의 모든 필드(`edge.providers.<provider>.<field>`)가 여기에 포함됩니다. `delay`, `timeout`, `lock_store`, `queue`는 설정 파일에서만 읽습니다. Settings 페이지와 동일한 규칙이 적용됩니다:

- 여기서 저장한 값은 다음 동기화부터 배포 없이 `config/shieldon.php`와 `.env`의 값을 대체하며, "Use config value"를 누르면 저장된 값을 지우고 설정 파일 값으로 되돌립니다. 각 필드에는 값이 어디에서 왔는지 표시됩니다. `sync_on_change`가 켜져 있으면 변경 자체가 동기화를 큐에 등록합니다.
- 누락되었거나 형식이 잘못된 필드 때문에 공급자를 구성할 수 없으면 해당 필드 옆에 메시지가 표시되며 스위치를 켜는 것이 거부됩니다.
- 자격 증명(`cloudflare.api_token`, `aws.secret_access_key`, `aws.session_token`, `google.credentials`, `azure.client_secret`)은 쓰기 전용(write-only)입니다. `APP_KEY`로 암호화해서만 저장되며 브라우저로 다시 전송되거나 로그·메시지에 노출되는 일이 절대 없습니다. 설정 여부와 출처를 보려면 `edge_credentials:view` 권한이 필요하고, 변경하려면 `edge_credentials:update` 권한과 최근의 [비밀번호 확인](panel-accounts.md)이 필요합니다. 페이지에서는 Enter 또는 Replace, Clear(`.env`에 있더라도 자격 증명 비우기), Use config value를 제공합니다. Google 키는 JSON 본문 자체(직접 붙여넣기 또는 파일에서 불러오기)여야 합니다. 키 파일 경로는 `config/shieldon.php`에서만 읽으므로 패널이 서버 파일을 읽도록 만들 수는 없습니다.
- `APP_KEY`를 교체(rotate)한 뒤에는 이전 키가 `APP_PREVIOUS_KEYS`에 들어 있지 않으면 저장된 자격 증명을 복호화할 수 없습니다. 이 경우 해당 공급자에는 "stored encrypted with another key"가 보고되며 `shieldon:doctor`가 다시 입력해야 할 설정을 알려 줍니다.
- **Test connection**(`edge:test`, 분당 10회)은 스위치 켜짐 여부와 관계없이 저장된 설정으로 공급자를 구성해 목록을 읽어 오며, 보관 중인 항목 수 또는 공급자의 안전한 메시지를 보여 줍니다. **Sync now**(`edge:sync`, 분당 6회)는 차단 발생 시와 마찬가지로 즉시 동기화를 큐에 등록하므로 `dry_run`과 잠금이 그대로 적용됩니다. `sync` 커넥션에서는 페이지가 응답을 받기 전에 동기화가 실행됩니다.
- 신뢰할 수 있는 프록시 프리셋(`shieldon.trusted_proxies.preset`)은 읽기 전용으로 표시됩니다. 프로세스당 한 번 읽히며, 잘못된 엣지를 고르면 모든 방문자의 IP가 엣지 자체의 주소로 인식되기 때문입니다.

이 페이지에서 이루어진 모든 변경 사항은 [감사 로그](admin-panel.md)에 기록됩니다.

### 각 공급자가 보관하는 항목

![Cloudflare가 차단하는 주소 목록: 목록이 반영하는 동기화 시각, 주소를 차단하고 푸시하는 폼, 다음 동기화 시 제거됨으로 표시된 항목과 Rules 페이지 링크, 대기 중 및 제외된 차단 탭.](../../images/panel-edge-blocklist.png)

동기화 상태의 "View addresses"는 켜져 있는 각 공급자가 마지막 동기화 이후 보관하고 있는 항목을 보여 줍니다. 공급자 API가 아니라 기록된 동기화 데이터를 서버 측에서 검색 및 페이지네이션해 읽어 오므로 수만 개의 항목을 보유한 공급자 데이터를 한꺼번에 전송하는 일이 없습니다. 항목은 주소의 텍스트 순서대로 나열되며(고정 순서라 페이지가 안정적이지만 IPv4와 IPv6가 섞여 나옴), 검색은 주소의 일부와도 일치하고 전체 주소는 먼저 정규형으로 변환됩니다(`2001:0DB8::1`로 `2001:db8::1/128` 검색 가능). 세 개의 탭이 있습니다:

- **Held**: 페이지에 표시된 시각의 동기화 이후 공급자가 보관 중인 항목들. 각각에 대응하는 영구 차단(사유, 시작 시각, Rules 페이지 링크)과 다음 동기화 때 취할 동작(유지 또는 "Removed at next sync"와 그 이유: 더 이상 영구 차단이 아님, `never_block` 같은 제외 대상, 상한 초과)이 함께 표시됩니다.
- **Waiting**: 아직 공급자에 등록되지 않은 영구 차단.
- **Kept off**: 제외 규칙 때문에 다음 동기화에서 빠지는 영구 차단과 그 사유.

영구 차단 목록 자체가 푸시 대상의 유일한 원본(source of truth)이므로 여기서 변경하는 내용은 영구 차단 자체를 변경합니다:

- **Add address**(`edge:create`)는 Rules 페이지와 마찬가지로 주소를 무기한 차단합니다. 규칙은 단일 주소만 보관하므로 대역은 거부되며(대역을 엣지에서 빼려면 `never_block` 사용), 이미 규칙이 있는 주소는 409를 반환하므로 Rules 페이지에서 수정해야 합니다.
- **Remove**(`edge:delete`)는 단일 항목 또는 최대 100개 선택에 대해 먼저 처리 방식을 묻습니다: 차단을 해제할지(Rules 페이지와 같이 필터 카운트도 초기화됨), 아니면 사이트 차단은 유지한 채 해당 주소를 `never_block`에 추가할지 선택합니다. 후자를 선택하면 당시 적용 중이던 설정 목록 전체가 런타임 설정에 저장되므로 이후 `config/shieldon.php`의 `never_block`을 고치더라도 "Use config value"를 눌러야 반영되며, 대화 상자에서도 이를 안내합니다.

두 작업 모두 데이터베이스에 저장되고 일반 이벤트(`IpBanned`, `IpUnbanned`, `SettingsUpdated`)를 발생시키며 감사 로그에 기록되고, `sync_on_change`가 켜져 있으면 동기화를 큐에 등록합니다. 동기화가 실행되기 전까지 항목은 대기 중 또는 "Removed at next sync"로 표시됩니다. 이러한 변경은 분당 30회로 제한됩니다.

### 엣지 네트워크 범위

**Edge network ranges** 카드는 각 [신뢰할 수 있는 프록시 프리셋](#엣지-뒤의-실제-클라이언트-ip)이 신뢰하는 IP 대역을 모든 서버가 읽는 그대로(데이터베이스 사본 또는 Shieldon에 내장된 대역) 보여 줍니다. 현재 사용 중인 프리셋인지, 출처(내장됨, 특정 날짜에 새로고침됨, 특정 날짜에 관리자가 편집함 및 원본 URL), IPv4·IPv6 대역 개수, 그리고 저장된 사본을 사용할 수 없다면 그 이유까지 표시됩니다. 각 엣지 목록을 검색하고 페이지별로 볼 수 있으며, 특정 주소가 포함되는지 확인하고 데이터베이스 사본을 편집할 수 있습니다:

- **Add ranges**(`edge:create`): 공급자 목록에 적용되는 너비 제한(`0.0.0.0/0` 불가, 엣지가 보유한 대역보다 넓을 수 없음) 외에도, 엣지는 이런 대역에서 접속하지 않으며 이를 신뢰하면 누구나 자신의 클라이언트 IP를 사칭할 수 있으므로 사설·루프백·문서용·기타 특수 목적 대역은 거부됩니다. 자체 로드 밸런서는 `shieldon.trusted_proxies.proxies`에 넣으세요.
- **Remove**(`edge:delete`)는 확인을 먼저 거치며 최소 한 개의 대역은 남아야 합니다.
- **Refresh**(`edge:update`, 분당 6회)는 Cloudflare 또는 AWS의 공개 목록을 가져옵니다(Azure 파일은 매주 경로가 바뀌므로 `shieldon:edge-ranges azure --file`을 사용하세요. Google은 목록을 API로 공개하지 않습니다).
- **Reset**(`edge:update`)은 저장된 사본을 삭제해 내장 대역이 다시 적용되도록 합니다. 읽을 수 없는 손상된 사본을 포함해 사본이 저장되어 있을 때마다 제공되므로 망가진 사본을 패널에서 정리할 수 있습니다.

편집은 현재 적용 중인 대역에 대해 수행되어 전체가 날짜와 함께 저장됩니다. 새로고침(Refresh)을 하면 편집 내용을 포함해 목록 전체가 공급자의 목록으로 덮어써지며, 페이지에도 이 점이 표시됩니다. 모든 변경 사항은 데이터베이스와 설정 캐시 저장소에 기록되므로 배포 없이 1분 이내에 모든 서버가 사용하게 됩니다. 추가·제거·초기화는 분당 30회로 제한됩니다.

## 공급자

공급자 이름은 `cloudflare`, `aws`, `google`(또는 `gcp`), `azure`입니다. 각 섹션에서는 최소 권한 설정 방법, 필요한 필드, 그리고 `max_entries`를 넘지 말아야 할 한도를 설명합니다. 각 드라이버가 공급자 API와 통신하는 방식은 [EDGE.md](../../3.x/design/EDGE.md#how-each-driver-talks-to-its-provider)에 나와 있습니다.

### Cloudflare

계정 수준의 **IP list** 하나를 만들고, 클라이언트를 차단할 각 zone의 **WAF custom rule** 하나에서 이를 참조합니다.

1. 계정에서 IP 유형의 custom list(Manage Account > Configurations > Lists)를 만듭니다(예: `shieldon_bans`). 동기화가 자신이 넣지 않은 항목은 모두 삭제하므로 다른 용도로 쓰지 마세요.
2. zone에 WAF custom rule을 추가하고 표현식을 `ip.src in $shieldon_bans`, 동작을 Block으로 설정합니다([표현식에서 목록 사용](https://developers.cloudflare.com/waf/tools/lists/use-in-expressions/)).
3. 해당 계정에 대해 **Account Filter Lists Edit** 권한 하나만 부여한 API 토큰을 생성합니다([items 엔드포인트 권한](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/list/)).
4. `cloudflare_api_token`, `cloudflare_account_id`, `cloudflare_list_id`를 설정합니다(`SHIELDON_EDGE_CLOUDFLARE_*`; 두 ID는 각각 32자리 16진수이며, list ID는 대시보드에서 목록을 열었을 때의 URL이나 `GET /accounts/{account_id}/rules/lists`로 확인할 수 있습니다).

제한 사항([custom lists](https://developers.cloudflare.com/waf/tools/lists/custom-lists/), [availability](https://developers.cloudflare.com/waf/tools/lists/#availability), [Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/)):

- IP 목록은 `/8`~`/32` 범위의 IPv4 주소/대역과 `/12`~`/128` 범위의 IPv6 주소/대역을 허용하며 그보다 넓은 대역은 거부됩니다.
- 모든 custom list 합산 항목 수: Free, Pro, Business는 10,000개, Enterprise는 500,000개이며 Free 플랜은 custom list 1개만 허용됩니다. `max_entries`를 플랜 한도에서 다른 목록이 사용하는 수량을 뺀 값 이하로 설정하세요.
- 12시간 동안 항목 변경 최대 1,000,000건, 항목 변경 API 요청 최대 30,000건. 배치(batch) 하나가 요청 1회이므로 배치 크기를 크게 유지하세요. 기본값 1000과 5분 간격 실행에서는 한도에 근접할 일이 없지만 배치 크기를 1로 두면 요청 한도에 걸릴 수 있습니다.
- Cloudflare 문서에는 요청당 최대 항목 수가 명시되어 있지 않으며, 배치 크기(기본 1000, 최대 10,000)는 드라이버 자체 선택입니다.

### AWS WAF

`IPV4`용과 `IPV6`용 **IP set** 두 개(IP set 하나에는 한 가지 주소 버전만 들어감)를 만들고, web ACL의 Block 규칙에 있는 IP set reference statement에서 각각을 참조합니다. 드라이버 하나가 두 세트를 모두 관리하므로 지원 불가로 빠지는 차단이 없습니다. 한쪽 세트만 제공하면 다른 버전의 차단은 `unsupported`로 제외됩니다.

1. web ACL이 있는 리전에(CloudFront의 경우 `us-east-1`의 `CLOUDFRONT` 스코프) 예를 들어 `shieldon-v4`(IPv4)와 `shieldon-v6`(IPv6)라는 빈 IP set을 만듭니다. 다른 용도로 사용하지 마세요.
2. web ACL에 규칙을 추가합니다: 각 세트에 대한 "IP set" 일치 조건, 동작 Block(또는 두 세트를 OR 문으로 묶은 단일 규칙).
3. 아래 정책만 부여한 IAM 자격 증명을 동기화용으로 만듭니다(두 ARN은 각 IP set 페이지에 나와 있습니다):

   ```json
   {
     "Version": "2012-10-17",
     "Statement": [{
       "Effect": "Allow",
       "Action": ["wafv2:GetIPSet", "wafv2:UpdateIPSet"],
       "Resource": [
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v4/a1b2c3d4-...",
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v6/a1b2c3d4-..."
       ]
     }]
   }
   ```

   `aws_scope`가 `CLOUDFRONT`이면 세트가 글로벌이므로 ARN은 `arn:aws:wafv2:us-east-1:123456789012:global/ipset/shieldon-v4/...` 형태가 됩니다([AWS WAF V2의 작업, 리소스 및 조건 키](https://docs.aws.amazon.com/service-authorization/latest/reference/list_awswafv2.html)).
4. `aws_access_key_id`, `aws_secret_access_key`, `aws_region`, `aws_ipv4_set_name`과 `aws_ipv4_set_id`, `aws_ipv6_set_name`과 `aws_ipv6_set_id`, 그리고 `aws_scope`(기본값 `REGIONAL` 또는 `CLOUDFRONT`)를 설정합니다(`SHIELDON_EDGE_AWS_*`). 임시 자격 증명을 쓰는 경우 `aws_session_token`도 함께 설정하며, 만료되므로 동기화를 실행하는 주체가 이를 갱신해 주어야 합니다.

상용 리전 및 GovCloud(`us-gov-*`) 리전이 지원되며([AWS WAF 엔드포인트](https://docs.aws.amazon.com/general/latest/gr/waf.html)), 중국(`cn-*`) 및 격리 리전(`*-iso*-*`)은 `aws_region` 설정 오류로 거부됩니다. 주소는 CIDR 표기법(`192.0.2.44/32`)으로 전송되며 `/0`을 제외한 모든 대역이 허용됩니다.

제한 사항([AWS WAF 할당량](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)): IP set당 CIDR 표기 주소 10,000개(고정이며 드라이버가 그 이상 쓰기를 거부하므로 버전당 `max_entries`를 10,000 이하로 유지); 계정 및 리전당 기본 100개 IP set; 계정 및 리전당 Update 작업 초당 1회, Get 작업 초당 5회(기본값이자 최대치인 배치 크기 10,000으로 한도 내에 여유 있게 동작함).

### Google Cloud Armor

Cloud Armor 보안 정책 규칙은 대역을 10개까지만 담을 수 있으므로([할당량](https://docs.cloud.google.com/armor/quotas)), 차단은 하나의 deny 규칙이 참조하는 Network Security **address groups**에 저장됩니다. 그룹은 생성 시 IPv4 또는 IPv6 및 용량(capacity)이 고정되므로([개요](https://docs.cloud.google.com/armor/docs/address-groups-overview)), 드라이버는 버전별로 두 개의 그룹을 관리합니다(둘 중 하나는 생략 가능). Address group에는 **Cloud Armor Enterprise**가 필요하며 글로벌 백엔드 보안 정책에서만 작동합니다. 드라이버는 서비스 계정 키로 서명해 인증하며, 이를 위해 PHP의 openssl 확장이 필요합니다.

설정([address group 구성](https://docs.cloud.google.com/armor/docs/address-groups-using)):

1. Network Security API(`networksecurity.googleapis.com`)를 활성화합니다.
2. 그룹을 생성합니다. 예:

   ```sh
   gcloud network-security address-groups create shieldon-v4 \
       --location global --type IPv4 --capacity 10000 --purpose CLOUD_ARMOR
   gcloud network-security address-groups create shieldon-v6 \
       --location global --type IPv6 --capacity 10000 --purpose CLOUD_ARMOR
   ```

3. 백엔드 보안 정책에 deny 규칙을 추가하고 표현식을 `evaluateAddressGroup('shieldon-v4', origin.ip) || evaluateAddressGroup('shieldon-v6', origin.ip)`로 설정합니다.
4. 서비스 계정과 JSON 키를 생성한 뒤, 프로젝트에서 `networksecurity.addressGroups.get`, `networksecurity.addressGroups.update`, `networksecurity.operations.get` 권한만 가진 커스텀 역할을 부여합니다([get](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/get), [addItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/addItems), [removeItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/removeItems) 레퍼런스에 명시된 권한 및 해당 작업이 시작하는 operation 조회 권한). 미리 정의된 Compute Network Admin 역할도 작동하지만 훨씬 많은 권한을 부여합니다.
5. `google_credentials`(JSON 키 본문 또는 동기화 프로세스만 읽을 수 있는 키 파일 경로), `google_ipv4_group` 및/또는 `google_ipv6_group`, 그리고 선택적으로 `google_project_id`(기본값은 키의 `project_id`)와 `google_location`(`global`)을 설정합니다(`SHIELDON_EDGE_GOOGLE_*`).

제한 사항([할당량](https://docs.cloud.google.com/armor/quotas)): 그룹은 생성 시 지정한 용량까지(최대 IPv4 150,000개 또는 IPv6 50,000개 대역) 저장하며, 한 번의 호출로 최대 IPv4 50,000개 또는 IPv6 20,000개 대역을 변경할 수 있으므로 배치 크기(기본 1000)의 상한은 20,000입니다. 프로젝트 범위의 모든 그룹 용량 합계는 프로젝트별 및 조직별 할당량에도 산입되며, IPv6 대역 하나는 3배로 계산됩니다. `max_entries`를 그룹 용량 이하로 유지하세요. 이를 넘으면 Google이 변경을 거부하며 결과에도 그렇게 표시됩니다.

### Azure WAF

**Front Door** 또는 **Application Gateway** WAF 정책에서 `IPMatch` 조건을 가진 custom rule을 사용합니다. 드라이버는 `azure_first_priority`부터 올라가는 우선순위(기본값 90~99)로 `{prefix}1`, `{prefix}2`, ... (기본 `ShieldonBans1`, ...) 이름의 규칙을 소유하며, 정책의 다른 모든 규칙과 설정은 읽어 온 그대로 유지합니다. 규칙 하나가 최대 600개 대역을 담을 수 있으므로 필요한 만큼 여러 규칙에 나누어 저장하며 최대 `azure_max_rules`(기본값 10)개까지 사용합니다.

1. Front Door 엔드포인트 또는 Application Gateway에 연결된 WAF 정책을 생성(또는 선택)합니다. `azure_first_priority`부터 `azure_first_priority + azure_max_rules - 1`까지의 우선순위는 비워 두어야 합니다. 다른 규칙이 그중 하나를 차지하고 있으면 동기화 실행이 거부됩니다.
2. Entra ID에 앱을 등록하고 클라이언트 시크릿을 만든 뒤, 해당 정책에 한정해 서비스 주체(service principal)에 아래 권한을 가진 커스텀 역할을 부여합니다:
   - Front Door: `Microsoft.Network/frontDoorWebApplicationFirewallPolicies/read` 및 `/write`;
   - Application Gateway: `Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies/read` 및 `/write`
   ([네트워킹 권한](https://learn.microsoft.com/en-us/azure/role-based-access-control/permissions/networking)).
3. `azure_tenant_id`, `azure_client_id`, `azure_client_secret`, `azure_subscription_id`, `azure_resource_group`, `azure_policy_name`, `azure_policy_type`(기본값 `front_door` 또는 `application_gateway`)을 설정하고, 필요에 따라 `azure_rule_prefix`, `azure_first_priority`, `azure_max_rules`, `azure_values_per_rule`, `azure_match_variable`, `azure_ipv6`(아래 참조)를 설정합니다(`SHIELDON_EDGE_AZURE_*`; `.env`에서 읽는 항목 목록은 `config/shieldon.php` 참고).

규칙이 비교하는 주소:

- Front Door에는 Front Door에 연결한 주소인 `SocketAddr`와, 보통 클라이언트가 임의로 작성할 수 있는 `X-Forwarded-For`에서 가져오는 원본 클라이언트 주소인 `RemoteAddr`가 있습니다([IP 제한 규칙](https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction)). `SocketAddr`은 TCP 피어 주소로 Front Door가 `X-Azure-SocketIP`로 전달하고 `X-Forwarded-For`의 맨 오른쪽 항목으로 추가합니다. 반면 `RemoteAddr`은 `X-Azure-ClientIP`와 일치하며 Microsoft는 이에 대해 "사용자가 임의로 덮어쓸 수 있다"고 명시하고 있습니다([Front Door HTTP 헤더](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)). 드라이버는 차단된 클라이언트가 바꿀 수 없는 `SocketAddr`을 기본값으로 사용합니다. `azure_match_variable`은 Shieldon이 클라이언트 IP를 읽어 오는 헤더와 반드시 일치해야 합니다. `SocketAddr`을 쓸 때는 `X-Azure-SocketIP`(또는 `X-Forwarded-For`의 맨 오른쪽 항목)를 읽어야 하며 절대 `X-Azure-ClientIP`를 읽으면 안 됩니다. 그렇지 않으면 Shieldon은 클라이언트가 적어 보낸 주소를 차단하고 엣지 규칙은 다른 주소를 비교하게 됩니다(위조된 `X-Forwarded-For`로 다른 사람의 주소를 차단시킬 수도 있음). `azure` 신뢰할 수 있는 프록시 프리셋은 `X-Azure-SocketIP`를 읽습니다. Front Door 앞에 신뢰할 수 있는 프록시가 따로 있고 Shieldon이 그 프록시가 전달한 주소를 읽는 경우에만 `RemoteAddr`을 설정하세요.
- Application Gateway 규칙은 연결 주소인 `RemoteAddr`을 비교하며, `IPMatch`는 IPv4만 허용합니다([custom rules](https://learn.microsoft.com/en-us/azure/web-application-firewall/ag/custom-waf-rules-overview)). IPv6 차단은 `unsupported`로 제외됩니다.
- Front Door 레퍼런스에는 `IPMatch`가 IPv6를 지원하는지 명시되어 있지 않으므로 `azure_ipv6`를 설정하지 않는 한 거기서도 IPv6 차단은 제외됩니다. 거부된 쓰기 요청은 IPv4 차단 저장까지 함께 실패시키므로 설정 전에 자신의 정책에서 먼저 시험해 보세요.

제한 사항([Front Door](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-front-door-standard-and-premium-service-limits), [Application Gateway](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-application-gateway-limits)): 둘 다 정책당 사용자 정의 규칙 100개(직접 만든 다른 규칙과 공유); Front Door classic은 custom rule당, Front Door Standard/Premium은 match condition당 IP 대역 600개; Application Gateway는 match condition당 540개(CRS 3.2 또는 DRS에서는 600개). `azure_values_per_rule`의 기본값은 Front Door가 600, Application Gateway가 540(최대 600)이며, Application Gateway 우선순위는 1~100입니다. 드라이버는 `azure_max_rules × azure_values_per_rule`(기본 6,000 또는 5,400)개를 초과해 쓰는 것을 거부하므로 `max_entries`를 이 범위 이내로 유지하세요.

## 엣지 뒤의 실제 클라이언트 IP

엣지 뒤에서는 연결이 엣지 서버로부터 오므로 그대로 두면 모든 차단이 엣지의 IP 주소에 걸리게 됩니다. `SHIELDON_TRUSTED_PROXY_PRESET`(`shieldon.trusted_proxies.preset`)을 해당 엣지로 설정하면, 연결이 그 엣지의 공개 IP 대역(또는 `shieldon.trusted_proxies.proxies`에 나열된 프록시)에서 들어왔을 때만 Shieldon이 오른쪽부터 `X-Forwarded-For`를 거슬러 올라가거나 엣지의 전용 헤더에서 실제 클라이언트를 읽어 옵니다. 엣지마다 보내는 헤더가 다르므로 한 번에 하나의 프리셋만 사용할 수 있습니다.

| 프리셋 | 헤더 | 신뢰하는 대역 | 출처 |
|---|---|---|---|
| `cloudflare` | `CF-Connecting-IP` | Cloudflare IP 대역 | [HTTP 헤더](https://developers.cloudflare.com/fundamentals/reference/http-headers/), [IP list API](https://developers.cloudflare.com/api/resources/ips/methods/list/) |
| `aws` | `X-Forwarded-For` | CloudFront 오리진 연결 서버(`CLOUDFRONT_ORIGIN_FACING`) | [커스텀 오리진 동작](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/RequestAndResponseBehaviorCustomOrigin.html), [ip-ranges.json 구문](https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-syntax.html) |
| `google` (또는 `gcp`) | `X-Forwarded-For`(로드 밸런서 자체 주소 제외) | `130.211.0.0/22`, `35.191.0.0/16`, `2600:2d00:1:1::/64` | [외부 애플리케이션 로드 밸런서](https://docs.cloud.google.com/load-balancing/docs/https) |
| `azure` | `X-Azure-SocketIP` | `AzureFrontDoor.Backend` 서비스 태그 | [Front Door 헤더](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol), [오리진 보안](https://learn.microsoft.com/en-us/azure/frontdoor/origin-security), [서비스 태그 다운로드](https://www.microsoft.com/download/details.aspx?id=56519) |

- Google 로드 밸런서는 `X-Forwarded-For`에 `client, load-balancer`를 덧붙이므로, 이 프리셋은 Google 대역에서 온 홉마다 그 앞의 항목 하나를 건너뛰며, 오직 그 경우에만 건너뜁니다. 따라서 PHP 앞에 자체 리버스 프록시가 있더라도 클라이언트 IP가 밀리지 않습니다.
- `X-Azure-SocketIP`는 Front Door의 `SocketAddr` 규칙이 비교하는 주소이며, 클라이언트가 임의로 쓸 수 있는 `X-Azure-ClientIP`는 절대 읽지 않습니다.
- AWS Application Load Balancer는 공개된 고정 IP 대역이 없으므로 해당 서브넷을 `proxies`에 추가해야 합니다. CloudFront와 ALB 뒤에 있는 경우 프리셋이 둘 다 신뢰합니다.
- IP 대역 데이터는 발표 날짜와 함께 Shieldon에 내장되어 제공됩니다. `php artisan shieldon:edge-ranges [preset]`는 Cloudflare와 AWS의 목록을 가져와(또는 Microsoft가 다운로드 페이지 뒤에 게시하는 Azure 서비스 태그 파일을 `--file`로 읽어 들여) 데이터베이스(`shieldon_files` 테이블의 행)에 저장하며, 이 저장된 데이터가 내장 데이터보다 우선합니다. 모든 서버가 이 하나의 사본을 읽으므로 한 서버에서만 주간 단위로 실행하면 됩니다. 요청은 설정 캐시 저장소에서 사본을 읽으며(캐시 미스 시 테이블 조회 후 `cache_ttl`마다 한 번 갱신), 새로고침은 즉시 캐시에 기록됩니다. 장기 실행 워커(Octane 등)는 1분 동안 메모리에 유지합니다. 요청 처리 중에는 외부에서 아무것도 가져오지 않습니다. Google은 IP 대역을 문서의 글로만 안내하므로 Shieldon 릴리스에 맞춰 변경됩니다.
- 사용 중인 대역이 90일 이상 지났거나 저장된 사본을 읽거나 사용할 수 없으면 `shieldon:doctor`가 경고를 표시합니다. 패널에서도 같은 사본을 보여 주고 편집할 수 있으며([엣지 네트워크 범위](#엣지-네트워크-범위)), 이후 새로고침을 실행하면 편집 내용은 덮어써집니다.

이 설정은 Shieldon 자체의 `Visitor`에만 적용됩니다. Laravel의 `TrustProxies`와 `Request::ip()`는 그대로 두므로 앱의 나머지 부분을 위해서도 별도로 구성하세요(Cloudflare의 경우 해당 대역을 신뢰하고 `CF-Connecting-IP`를 읽거나 이를 처리하는 패키지를 사용). 엣지와 PHP 사이에 로드 밸런서가 있다면 [여러 서버에서 실행하기](several-servers.md)를 참고하세요.

## 함께 보기

- [fail2ban](fail2ban.md): 엣지 없이 직접 트래픽을 받는 단일 서버에서 차단하기.
- [EDGE.md](../../3.x/design/EDGE.md): 기여자를 위한 동기화 설계 문서.
- [Artisan 명령어](artisan.md): `shieldon:edge-sync`, `shieldon:edge-ranges`, `shieldon:doctor --edge`.
