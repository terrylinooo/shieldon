# 허니팟

[전체 문서](README.md)

스캐너는 사이트의 스크립트에서 API 엔드포인트를 추출해 요청해 봅니다. 허니팟은 스캐너가 찾아낼 수 있는 미끼를 제공합니다. 즉, 결제, 주문, 계정 엔드포인트처럼 보이지만 실제 사람은 절대 요청하지 않는 미끼 URL을 빌드된 JavaScript 안에 숨겨 둡니다. 이 페이지는 미끼 URL이 요청되었을 때 일어나는 일, 차단 없이 거부만 되는 요청, Vite 플러그인으로 트랩을 설정하는 방법, 그리고 트랩을 계속 정상 작동하게 유지하는 방법을 다룹니다. Laravel 외 환경은 [Laravel 없이 사용하기](without-laravel.md)를 참고하세요.

![허니팟: shieldon:honeypot generate가 미끼 경로를 shieldon-honeypot.json에 쓰고, Vite 플러그인이 빌드된 JavaScript 청크에 미끼 코드를 퍼뜨리며, 미끼를 요청하는 스캐너는 거부되고 차단되는 반면, 크로스 사이트 브라우저 요청은 기본적으로 거부 및 로깅만 되고 차단되지는 않습니다.](../../images/honeypot.svg)

## 트랩의 동작

어떤 메서드로든 트랩에 요청이 들어오면 거부되고 해당 주소는 `honeypot.ban_seconds`(하루; 0 또는 null이면 영구 차단이며 [에지 방화벽](edge-firewalls.md)으로도 푸시되고, 만료되는 차단은 앱에 머무름) 동안 차단됩니다. 이 요청은 `honeypot` 사유로 기록되며 `honeypot_ban`으로 [알림](alerts.md)이 전송됩니다. 차단 기간은 [규칙 컴포넌트](rule-components.md) 페이지의 해당 단계 카드에서 런타임에 변경할 수 있습니다.

## 차단되지 않는 요청

누구도 여러분의 실제 방문자에게 허니팟을 악용하지 못하도록 일부 요청은 차단 없이 거부만 됩니다.

- 사이트 자체 스크립트의 fetch가 아닌 브라우저 요청: `Sec-Fetch-Site`가 `same-origin`(또는 `none`), `Sec-Fetch-Dest`가 `empty`, `Sec-Fetch-Mode`가 `cors`(또는 `same-origin`)이면서 `Sec-Purpose`가 없는 요청만 차단됩니다. 다른 사이트에서 트랩을 가리키는 `<img>`, 트랩으로 이어지는 링크, 사용자가 게시한 HTML 안의 `<a ping>` 또는 `<link rel=prefetch>`는 누구도 차단하지 않습니다. 이러한 헤더가 전혀 없는 요청(스캐너, 스크립트, 명령줄 클라이언트)은 `Sec-Purpose`(프리페치 또는 프리렌더)를 보내지 않는 한 차단됩니다.

  헤더는 클라이언트가 보내는 값에 불과하므로 매 요청마다 `Sec-Fetch-Site: cross-site`를 보내는 스캐너는 차단을 피할 수 있습니다. 트랩에 보낸 각 요청은 여전히 거부되고 기록되지만, 사이트의 나머지 영역에 대해 주소가 차단되지는 않습니다. 그래도 차단하려면 `honeypot.ban_cross_site`(패널의 *Ban requests made for other sites*, 기본값 꺼짐)를 켜세요. 그러면 `Sec-Fetch-Site: cross-site` 또는 `same-site`라고 보낸 요청도 다른 헤더와 무관하게 차단됩니다. 대신 기본값이 막아 주던 공격 위험이 생깁니다. 즉, 방문자가 여는 어떤 페이지든 `<img>`에 트랩을 넣어 방문자를 차단시킬 수 있습니다. 물론 트랩은 스크립트 안에 숨겨져 있으므로 그런 페이지는 먼저 여러분의 번들을 읽어 트랩을 찾아야 합니다. [다른 사이트를 위해 보낸 요청 차단](cross-site-bans.md)을 참고하세요.
- 내부 주소(루프백, 사설 IP, CGNAT). `TrustProxies`가 신뢰하지 않는 프록시 뒤에서는 모든 클라이언트가 프록시처럼 보이므로 이를 차단하면 모든 사용자가 차단됩니다. 먼저 프록시를 신뢰하도록 설정하세요. 모든 주소를 신뢰하도록 설정되어 있으면 `shieldon:doctor`가 경고합니다. 프록시 없이도 접근 가능한 서버에서 위조된 `X-Forwarded-For` 헤더로 임의의 주소를 차단시킬 수 있기 때문입니다.

## 설정 방법

1. 트랩 파일을 생성해 앱과 함께 커밋합니다.

   ```bash
   php artisan shieldon:honeypot generate            # 12 traps, the keywords in shieldon.honeypot
   php artisan shieldon:honeypot generate --count=20 --keyword=paypal --keyword=invoice
   ```

   이 명령은 `shieldon-honeypot.json`(`shieldon.honeypot.file`, `SHIELDON_HONEYPOT_FILE`)에 `/api/v2/payments/paypal/capture/8f3a1c` 또는 `/billing/invoices/2210984/pdf` 같은 경로를 기록합니다. 앱의 라우트, 패널, 챌린지 폼이 응답하는 경로는 절대 생성되지 않습니다. 기본값은 `shieldon.honeypot.count`와 `shieldon.honeypot.keywords`에 있습니다.

2. 빌드할 때 이 파일을 읽는 Vite 플러그인을 추가합니다.

   ```js
   // vite.config.js
   import honeypot from './vendor/shieldon/shieldon/resources/vite/honeypot.js';

   export default defineConfig({
       plugins: [laravel({ /* ... */ }), honeypot()],
   });
   ```

   이 플러그인은 코드 축소(minification) 이후 첫 번째, 중간, 마지막 JavaScript 청크의 시작, 중간, 끝에 트랩 이름을 담은 코드(엔드포인트 맵, 라우트 테이블, 요청 헬퍼)를 추가합니다. 이 코드는 절대 호출되지 않으며 아무것도 실행하거나 요청하지 않습니다. 소스 맵은 정확하게 유지되며 CSS나 기타 파일, 서버(SSR) 번들은 건드리지 않습니다. 빌드된 파일을 해싱하거나 목록을 만드는 플러그인(서브리소스 무결성, PWA 프리캐시 매니페스트 등)보다 앞에 두어 최종 코드를 보게 하세요. `vite dev`에서는 아무 작업도 하지 않으며 별도 패키지도 필요 없습니다.

   | 옵션 | 역할 |
   |---|---|
   | `file` | Vite 설정 디렉터리 기준의 트랩 파일 경로(`shieldon-honeypot.json`). |
   | `base` | `'/shop'`처럼 하위 디렉터리에서 서비스되는 앱의 경로로, 각 트랩 앞에 붙습니다. |
   | `positions` | 청크 내에서 코드가 들어갈 위치(`['start', 'middle', 'end']`). |
   | `chunks` | 사용할 청크를 고르는 필터. |
   | `missing` | 트랩 파일이 없을 때 동작(`'warn'`(기본값), `'error'` 또는 `'ignore'`). |
   | `enabled` | `false`로 설정하면 플러그인을 끕니다. |

3. 트랩 파일과 함께 배포합니다. 서비스 프로바이더가 각 트랩을 방화벽으로 라우팅하므로 `shieldon` 미들웨어가 `web` 그룹에만 걸려 있어도 트랩이 포착됩니다. 프로덕션에서는 `php artisan route:cache`를 실행하세요. 캐시하지 않으면 매 요청마다 트랩 파일을 읽고 라우트를 등록합니다(doctor가 경고합니다). 새 트랩 파일을 만든 뒤에는 라우트를 다시 캐시하고, Octane에서는 워커를 재시작하세요. [여러 서버](several-servers.md) 환경에서는 코드와 마찬가지로 매 배포마다 이 파일을 함께 배포합니다.

### Vite 없이 사용하기

`php artisan shieldon:honeypot list --json`은 경로를 JSON 목록으로 출력하므로, 사용하는 빌드 도구가 원하는 방식(스크립트를 읽는 스캐너가 엔드포인트로 인식할 문자열 형태)으로 스크립트에 넣을 수 있습니다. 파일은 일반 JSON이므로 수동으로 경로를 편집할 수도 있습니다(더 이상 읽을 수 없으면 `shieldon:doctor`가 알려 줍니다).

### Ziggy 및 Wayfinder

트랩 라우트에는 이름이 없으므로 Ziggy의 `@routes`와 Wayfinder의 이름 있는 라우트 목록에는 절대 포함되지 않으며, 대신 라우트 기본값 `_shieldon_trap`으로 표시됩니다. 사용 중인 도구가 모든 라우트 경로를 나열한다면 해당 기본값이 있는 라우트는 제외하세요. 또한 Wayfinder는 컨트롤러별로 액션 파일을 생성하므로 `HoneypotController` 파일에 트랩 경로가 드러나는 이름으로 들어갑니다. 이를(또는 `Shieldon` 네임스페이스의 배럴 파일을) 절대 임포트하지 말거나 `php artisan wayfinder:generate` 후 `resources/js/actions/Shieldon`을 삭제하세요.

## 트랩 관리

`shieldon:honeypot list`는 트랩 목록을 보여 주고, `shieldon:honeypot check`는 이후 추가된 앱의 라우트가 트랩 경로에 응답하는 경우 실패하며, `shieldon:doctor`는 트랩 개수를 알려 주거나 허니팟이 설정되지 않았음을 표시합니다. 트랩을 교체하려면 `generate --force`를 실행하고 프런트엔드를 다시 빌드한 뒤 둘 다 함께 배포하세요. 단계 자체는 다음 요청부터 새롭거나 수정된 트랩 파일을 읽지만, 라우트 캐시를 사용 중이면 `php artisan route:cache`를 다시 실행할 때까지(Octane에서는 워커 재시작 포함) 캐시된 트랩 라우트가 유지됩니다.

Laravel은 대소문자를 구분해 라우트를 매칭하므로 `/api/v2/...` 트랩에 대한 `/API/V2/...` 요청은 `shieldon` 미들웨어가 모든 요청에서 실행되는 경우에만 방화벽에 도달하고, 그 외에는 알 수 없는 경로와 마찬가지로 404가 됩니다. 단계가 꺼져 있는 동안에도 라우트는 등록되어 있으며 404를 응답합니다.

## 순서상의 위치

`HoneypotRule`은 `shieldon.stages`에 포함되어 있으며 기본적으로 켜져 있습니다. 트랩 파일이 없으면 요청당 `stat()` 1회 외에는 아무것도 하지 않습니다. 기본값처럼 IP 규칙, 저장된 규칙, 신뢰할 수 있는 크롤러 아래에 두세요(그렇지 않으면 [순서 검사](rule-components.md)가 경고합니다). 이렇게 해야 허용된 주소와, 스크립트를 렌더링하고 발견한 URL을 따라갈 수 있는 신뢰할 수 있는 크롤러가 이 단계를 건너뜁니다.

신뢰할 수 있는 크롤러의 사용자 에이전트를 사칭했지만(조회 예산을 소진했거나 DNS 장애로) 검증하지 못한 클라이언트는 최대 10분 동안만 차단됩니다. 해당 단계가 꺼져 있거나, 허니팟보다 아래에 있거나, `deny_impostors`가 `false`이면 검증이 이루어지지 않으므로 일반 클라이언트와 동일하게 차단됩니다. 이미 임시 차단을 받은 방문자는 다른 페이지와 마찬가지로 트랩에서도 챌린지 페이지를 보게 됩니다(차단 조치는 임시 차단 이후에 적용됩니다). 자체 모니터링 도구와 보안 스캐너를 사이트에 실행하기 전에는 먼저 허용 목록에 추가하세요.

## 참고

- [스캐너 프로브](scanner-probes.md): 방문자가 요청하지 않는 URL로 차단하는 또 다른 단계.
- [다른 사이트를 위해 보낸 요청 차단](cross-site-bans.md).
- [Artisan 명령](artisan.md): `shieldon:honeypot`.
