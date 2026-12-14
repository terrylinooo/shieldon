# 여러 서버에서 실행하기

[전체 문서](README.md)

아래의 상태만 공유하면 Shieldon은 단일 서버에서와 마찬가지로 로드 밸런서 뒤의 여러 앱 서버, VM 또는 컨테이너에서도 동일하게 동작합니다. 이 페이지에서는 어떤 상태가 어디에 저장되는지, 반드시 공유해야 할 항목은 무엇인지, 공유하지 않으면 무엇이 망가지는지, 그리고 여러 서버 환경에서 큐 워커, 스케줄러, 신뢰할 수 있는 프록시를 운영하는 방법을 설명합니다.

단일 서버에서는 이 중 아무것도 신경 쓸 필요가 없습니다. 기본값으로 바로 동작하며, `php artisan shieldon:doctor`는 두 번째 서버가 합류했을 때 문제가 될 항목에 대해서만 경고를 띄울 뿐 실패 처리하지 않습니다.

## 요약

로드 밸런서 뒤에서는 모든 서버가 하나의 데이터베이스, 카운터·설정 캐시·엣지 동기화 잠금에 사용할 원자적 잠금(atomic locks) 지원 캐시 저장소(`redis`, `memcached`, `database` 또는 `dynamodb`) 하나, 그리고 동일한 `APP_KEY`를 공유해야 합니다. 그렇지 않으면 각 서버가 제각각 횟수를 세기 때문에 클라이언트가 여러 서버로 요청을 분산시켜 제한을 우회할 수 있습니다. 스케줄링된 명령어는 `->onOneServer()`로 실행하세요.

설정, 파이프라인 순서, 패널에서 만든 컴포넌트는 `settings.cache_store`에 캐시되며 변경 시 갱신됩니다. 모든 서버가 공유하는 저장소를 쓰면 바로 다음 요청부터 변경 사항이 반영되지만, 서버별 캐시(`file`, `array`)를 쓰거나 롤링 배포 중 구버전 코드가 아직 돌고 있는 동안에는 서버별로 최대 `settings.cache_ttl`만큼 반영이 지연될 수 있습니다.

## 상태별 저장 위치

| 상태 | 저장 위치 (Laravel) | 공유 방식 |
|---|---|---|
| 규칙(차단, 허용, 임시 차단 및 격상 시도 횟수) | 데이터베이스, `shieldon_rules` | 데이터베이스 |
| 로그 | 데이터베이스, `shieldon_logs` (큐 잡으로 기록) | 데이터베이스 |
| 패널에서 편집한 설정, 파이프라인 순서 및 스위치 | 데이터베이스, `shieldon_settings`, `shieldon.settings.cache_store`에 캐시됨 | 데이터베이스; 변경 사항이 모든 서버에 즉시 도달하려면 캐시 저장소 공유 필요 |
| 패널에서 만든 컴포넌트 | 데이터베이스, `shieldon_components`, 설정과 동일하게 캐시됨 | 데이터베이스; 캐시 저장소 |
| 패널 계정, 감사 로그, API 키, 승인 대기 중인 요청 | 데이터베이스, `shieldon_users`, `shieldon_audit`, `shieldon_api_keys`, `shieldon_approvals` | 데이터베이스 |
| 패널 로고, 새로고침된 엣지 대역 | 데이터베이스, `shieldon_files` (대역은 설정과 동일하게 캐시됨) | 데이터베이스 |
| 엣지 동기화 상태(마지막 실행, 보관된 항목) | 데이터베이스, `shieldon_edge_syncs`, `shieldon_edge_entries` | 데이터베이스 |
| 필터 카운터(빈도, 쿠키, 리퍼러, 다중 세션), 차단 전 누적 프로브 수, 세션 제한 풀, 사용된 CAPTCHA 토큰, 슬라이더 오답 제한, 신뢰할 수 있는 크롤러 조회 예산, 알림 스로틀 | 캐시 저장소 `shieldon.counters.cache_store` (`CounterStore`) | 캐시 저장소 |
| 신뢰할 수 있는 크롤러 및 rDNS 규칙의 DNS 응답 | 캐시 저장소 `shieldon.dns.cache_store` | 공유 불필요: 서버별 캐시는 한 번 더 조회할 뿐임 |
| 엣지 동기화 잠금 | 캐시 저장소 `shieldon.edge.lock_store` | 캐시 저장소 |
| 파이프라인 변경 및 승인 요청 관련 잠금 | 캐시 저장소 `shieldon.settings.cache_store` | 캐시 저장소 |
| 세션 ID(다중 세션 및 세션 제한 필터가 이를 기준으로 집계) | 방문자의 세션 쿠키(`APP_KEY`로 암호화됨); 카운트는 카운터 저장소에 보관 | 모든 서버에 동일한 `APP_KEY` (세션 드라이버 종류 무관) |
| CAPTCHA 토큰 | 방문자의 폼(`APP_KEY` 또는 `SHIELDON_CAPTCHA_SECRET`으로 서명됨) | 모든 서버에 동일한 키 |
| 슬라이더 배경의 축소 사본 | `shieldon.captcha.drivers.slider.cache_path`, 각 서버의 로컬 디스크 | 공유 불필요: 각 서버가 이미지를 한 번씩 디코딩함 |
| 허니팟 트랩 파일 | 앱과 함께 커밋되는 `shieldon.honeypot.file`; 해당 라우트는 라우트 캐시에 포함 | 배포: 모든 서버가 동일한 파일을 받고 이를 포함해 `route:cache` 실행 |

패널의 [System 페이지](admin-panel.md)에는 "Where data is kept" 아래에 이 표의 앞부분 항목들이 현재 설치 환경 기준으로 표시됩니다. 즉 카운터와 설정 캐시 저장소 및 그 드라이버, 규칙·로그·설정의 데이터베이스 커넥션과 테이블(또는 Shieldon 저장소 대신 바인딩된 클래스), 그리고 각 저장소가 모든 서버 간에 공유되는지 여부(`file`은 "one server only", `array`는 "counts nothing"으로 표시)를 확인할 수 있습니다. [REST API](api.md)에서는 `GET /system`의 `storage` 필드로 이 정보를 제공합니다.

이미지, 작업 증명(proof-of-work), 슬라이더 CAPTCHA는 세션에 아무것도 저장하지 않습니다. 토큰은 방문자 IP에 맞춰 서명되고 카운터 저장소에 사용 완료로 표시되므로, 한 서버가 발급한 토큰이 다른 서버에서도 수락되려면 모든 서버가 동일한 `APP_KEY`(또는 `shieldon.captcha.drivers` 아래의 각 드라이버 `secret`)와 동일한 카운터 저장소를 가져야 합니다. 슬라이더의 오답 횟수 제한과 토큰도 카운터 저장소에 보관되므로 저장소를 공유하는 서버 간에 함께 동작합니다. reCAPTCHA와 Turnstile은 제공업체 서버에서 검증됩니다.

CAPTCHA를 그리는 작업은 매 챌린지 페이지마다 CPU를 사용하며, 테스트 컨테이너(PHP 8.4, 커버리지 확장 없음) 실측 기준 이미지 CAPTCHA는 약 1.0 ms, 슬라이더는 약 3.6 ms(이미지 2개, 페이지 크기 약 30 KB), 작업 증명은 연산이 브라우저에서 일어나므로 서버 CPU 비용이 0입니다. 사이트 전용 슬라이더 배경 이미지는 서버마다 한 번씩 디코딩되며(12 MP PNG 기준 95~145 ms 및 83 MB), 이후에는 각 서버 로컬 디스크의 `slider.cache_path`(`storage/framework/cache/shieldon`)에서 축소된 사본을 읽어 옵니다. 자세한 내용은 [CAPTCHA 드라이버](captcha.md)를 참고하세요.

## 반드시 공유해야 하는 것

- **하나의 데이터베이스**: 모든 서버가 공유합니다(기본 커넥션 또는 `SHIELDON_DB_CONNECTION`). 마이그레이션은 한 번만 실행하세요.
- **원자적 잠금을 지원하는 하나의 캐시 저장소**: 카운터, 설정 캐시, 엣지 동기화 잠금에 사용합니다(`redis`, `memcached`, `database` 또는 `dynamodb`). Laravel의 [원자적 잠금(atomic locks)](https://laravel.com/docs/12.x/cache#atomic-locks)과 `onOneServer()`는 모든 서버가 동일한 중앙 캐시 서버와 통신해야 작동합니다. `shieldon.counters.cache_store`, `shieldon.settings.cache_store`, `shieldon.edge.lock_store`를 해당 저장소로 지정하거나, `null`로 두고 기본 저장소(`CACHE_STORE`)를 그것으로 설정하세요.
- **모든 서버의 동일한 `APP_KEY`**(그리고 설정 시 `SHIELDON_CAPTCHA_SECRET`): 세션 필터(`MultiSessionFilter`, `SessionLimitFilter`)는 세션 내부 데이터가 아니라 방문자 쿠키에 담긴 세션 ID로 집계하며, Laravel은 쿠키를 복호화한 서버의 세션 드라이버에 해당 세션 데이터가 없더라도 유효한 ID를 유지합니다. 따라서 공유 세션 드라이버나 스티키 세션(sticky sessions)이 아니라 공유 카운터 저장소와 동일한 `APP_KEY`만 있으면 됩니다(물론 애플리케이션 자체 데이터를 위해 공유 세션 드라이버를 쓰고 싶다면 그대로 쓰면 됩니다). 패널에 저장된 엣지 자격 증명을 복호화하는 데에도 동일한 키가 사용됩니다.

## 공유하지 않았을 때 발생하는 문제

- **카운터가 `file`(또는 `array`) 저장소에 있는 경우.** 각 서버가 독립적으로 횟수를 셉니다. 공격자가 N대의 서버로 요청을 분산시키면 필터가 작동하기 전까지 제한의 N배만큼 요청을 보낼 수 있고, 한 서버에서 이미 쓴 CAPTCHA 토큰을 다른 서버에서 다시 쓸 수 있으며, 서버마다 신뢰할 수 있는 크롤러 조회 예산을 따로 소모합니다. `array`는 더 심해서 매 요청마다 기억을 잃어버리므로 단일 서버에서도 아무 필터가 작동하지 않습니다.
- **설정이 `file` 저장소에 캐시된 경우.** 패널에서 바꾼 설정은 해당 요청을 처리한 서버의 캐시에만 기록되고, 나머지 서버는 캐시 항목이 만료될 때까지(`shieldon.settings.cache_ttl`, 기본 1시간) 옛 설정을 유지합니다. 대신 매 요청마다 테이블을 읽도록 `cache_ttl`을 `0`으로 설정하거나 저장소를 공유하세요. 파이프라인 변경과 승인 요청 주변의 잠금도 해당 서버 한 대에서만 유효해집니다.
- **엣지 잠금이 `file` 또는 `array` 저장소에 있는 경우.** 두 서버(또는 `array`의 경우 두 프로세스)가 동시에 동기화를 실행할 수 있습니다. 결과적으로 상태는 수렴하겠지만 일부 공급자가 동시 변경을 거부합니다(Cloudflare는 한 번에 하나의 대량 작업만 허용하고, AWS WAF와 Azure는 잠금 토큰을 검사함).
- **서버마다 `APP_KEY`가 다른 경우.** 세션 쿠키를 복호화하지 못한 서버는 새 세션을 시작하며, 이로 인해 다중 세션 필터는 또 다른 세션으로, 세션 제한 필터는 또 다른 사용자로 집계해 정상 방문자가 챌린지를 받거나 대기열에 걸리게 됩니다. 한 서버에서 서명한 CAPTCHA 토큰도 다른 서버에서 거부됩니다.

`php artisan shieldon:doctor`는 위 각 저장소 설정에 대해 경고를 표시하지만, 모든 서버의 `APP_KEY`가 같은지는 확인할 수 없습니다.

## 큐 워커

로그, 알림, 차단 후 엣지 동기화는 큐 잡으로 처리됩니다. 동일한 큐 커넥션(`redis`, `database`, `sqs`, ...)을 바라보게 하여 원하는 만큼 여러 서버에서 워커를 실행하면 각 잡을 가져간 워커에서 한 번씩만 실행됩니다. `SendAlertSummaries`와 `SyncEdgeFirewall`은 공유 카운터 저장소와 잠금 저장소에서 작업을 선점하므로 두 워커가 같은 요약을 보내거나 동시에 동기화하는 일이 없습니다. `sync` 커넥션에서는 요청을 받은 서버에서 요청 처리 중에 실행됩니다.

## 스케줄링

Laravel 스케줄러(`php artisan schedule:run` 매분 실행)는 모든 서버에서 돌리거나 한 서버에서만 돌릴 수 있습니다. 여러 서버에서 실행할 때는 공유 데이터베이스나 외부 공급자에 작용하는 작업이 클러스터 전체에서 한 번만 돌도록 표시하세요. [`onOneServer()`](https://laravel.com/docs/12.x/scheduling#running-tasks-on-one-server)를 쓰려면 기본 캐시 저장소가 모든 서버가 공유하는 `database`, `memcached`, `dynamodb` 또는 `redis`여야 합니다(또는 `Schedule::useCache('redis')` 사용):

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();
```

- `shieldon:edge-sync`는 스스로도 엣지 잠금을 잡으므로 두 번째 실행이 시작되더라도 건너뛰고 종료(exit 0)하며, `onOneServer()`는 애초에 시작조차 하지 않게 막아 줍니다.
- `shieldon:edge-ranges`는 대역 정보를 데이터베이스(`shieldon_files` 테이블)에 저장해 모든 서버가 같은 사본을 읽으므로 한 서버만 새로고침해도 충분합니다. 설정 캐시 저장소가 공유되면 모든 서버가 즉시 새 사본을 보게 되고, 그렇지 않으면 캐시된 사본이 만료될 때(`cache_ttl`) 반영됩니다(Octane 같은 장기 실행 워커는 최대 1분에 한 번 캐시를 다시 읽음). 일반 PHP용으로 파일을 쓰는 `--path` 옵션만 서버별로 동작하므로, 이 옵션을 쓴다면 모든 서버에서 실행하거나 공유 스토리지에 디렉터리를 두세요.

## 로드 밸런서와 엣지 뒤의 신뢰할 수 있는 프록시

클라이언트의 실제 IP 주소는 모든 홉을 거쳐 유지되어야 합니다:

- **로드 밸런서만 있는 경우.** Laravel의 `TrustProxies`에 로드 밸런서의 주소 또는 서브넷을 설정하세요. Shieldon은 `Request::ip()`를 읽습니다.
- **로드 밸런서 앞에 엣지(Cloudflare, CloudFront, Google, Azure Front Door)가 있는 경우.** `SHIELDON_TRUSTED_PROXY_PRESET`을 해당 엣지로 설정하고 `shieldon.trusted_proxies.proxies`에 로드 밸런서의 서브넷을 나열하세요. 그러면 Shieldon은 엣지의 IP 대역과 로드 밸런서를 모두 신뢰하고 `X-Forwarded-For`를 오른쪽부터 두 구간 모두 지나쳐 읽습니다. [엣지 방화벽](edge-firewalls.md)을 참고하세요.
- 애플리케이션의 나머지 부분을 위해서도 `TrustProxies`를 설정하고, 서버가 로드 밸런서를 통해서만 접근 가능하도록 제한하세요. 그렇지 않으면 클라이언트가 직접 서버에 접속해 헤더에 임의의 주소를 적어 보낼 수 있습니다.
- 서버, 로드 밸런서, NAT 게이트웨이의 주소가 엣지에 푸시되거나 차단되지 않도록 `shieldon.edge.never_block`과 IP 허용 목록에 등록하세요.

## Laravel 없이 사용하기

일반 PHP 사이트에서도 동일한 원칙이 적용됩니다:

- 규칙, 로그, 설정, 엣지 동기화 상태는 PDO 저장소(`PdoRuleRepository`, `PdoLogRepository`, `PdoSettingsRepository`, `PdoEdgeStateRepository`)를 통해 하나의 데이터베이스에 보관하세요.
- 카운터는 모든 서버가 공유하는 저장소에 보관하세요: 동일한 데이터베이스를 쓰는 `PdoCounterStore`(원자적), 또는 Redis 같은 공유 PSR-16 캐시를 쓰는 `SimpleCacheCounterStore`(읽기 후 쓰기 방식이라 경합 요청에서 카운트가 유실될 수 있음). 서버별 캐시(APCu, 파일)는 위와 같이 각 서버마다 따로 셉니다.
- `ImageCaptcha`, `ProofOfWorkCaptcha` 또는 `SliderCaptcha`에 모든 서버에서 동일한 시크릿을 지정하세요.
- `EdgeSync`와 `PruneExpired`는 한 서버의 cron에서 실행하거나 직접 잠금을 걸고 실행하세요.
- `EdgeRanges::load($edge, $directory)`는 로컬 디스크의 파일을 읽으므로 모든 서버에서 새로고침(`EdgeRanges::write()`)하거나 디렉터리를 공유 스토리지에 두세요. 대신 `EdgeRanges::toArray()`와 `fromArray()`를 사용하면 새로고침된 대역을 자체 저장소에 보관할 수도 있습니다.

## 함께 보기

- [설치](installation.md).
- [Laravel 없이 사용하기](without-laravel.md).
