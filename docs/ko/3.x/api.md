# REST API

[전체 문서](README.md)

`{panel.path}/api/v1`(`/shieldon/api/v1`) 경로의 REST API를 사용하면 스크립트와 에이전트가 패널의 데이터를 읽고 작업을 변경할 수 있습니다. 이 문서에서는 키 생성, API 호출 방법, 페이지 나누기와 오류 형식, 요청 제한, OpenAPI 문서, 패널 내 API 문서를 다룹니다. AI 에이전트는 같은 키를 [MCP 서버](mcp.md)에서도 사용할 수 있습니다.

## 지원 범위

API를 통해 대시보드, 규칙, 로그, 엣지 방화벽(상태, 동기화, 연결 테스트, 차단 목록), 현재 적용 중인 설정(읽기 전용), 감사 로그, [시스템 페이지](admin-panel.md)의 보고서(`GET /system`, 읽기 전용, 네트워크 점검 제외)를 읽거나 변경할 수 있습니다. 인증에는 세션 대신 API 키만 사용하므로 쿠키나 CSRF 토큰이 필요하지 않습니다.

계정, API 키, 설정, 엣지 자격 증명은 패널에서만 변경할 수 있습니다. 패널에서 설정을 변경하려면 `settings:update` 권한이 필요하며, 계정 관리, 키 생성, 엣지 자격 증명 변경, 보호 수준을 낮추는 파이프라인 변경 시에는 비밀번호(또는 코드)를 다시 확인합니다([민감한 변경 확인](panel-accounts.md) 참고). 파이프라인과 규칙 구성 요소는 아직 API에서 지원하지 않습니다.

API를 끄려면 `SHIELDON_API_ENABLED=false`(`shieldon.api.enabled`)를 설정하세요. 라우트가 캐시되어 있다면 `php artisan route:cache`를 다시 실행해야 합니다. `shieldon.api.middleware`는 키를 검사하기 전에 실행됩니다. 키는 패널 자체 계정에 속하므로 게이트 모드에서는 REST API와 API 키 페이지가 제공되지 않습니다.

## 키

![API 키 페이지: AI 에이전트 연결 및 키 만들기 버튼, 만든 사람·범위와 제한·만료·마지막 사용이 표시된 키 목록 표, MCP 서버 엔드포인트 카드.](../../images/panel-api-keys.png)

패널의 API 키 페이지(`api_keys:create` 권한 필요, 마지막 비밀번호 확인 후 15분이 지났으면 다시 확인)에서 키를 만듭니다. 이름, 만료 기간(따로 고르지 않으면 90일, `shieldon.api.key_days`, 최대 `shieldon.api.max_key_days`인 365일, 소유자만 만료 없는 키 생성 가능), 선택적으로 사용을 허용할 IP 주소 또는 CIDR 대역과 분당 요청 제한(최대 `shieldon.api.max_rate_limit`인 1,000)을 입력하고 허용할 범위를 체크합니다. 본인이 가진 권한만 체크할 수 있으며, 처음에는 조회 권한만 체크되어 있어 더 주지 않으면 읽기만 가능합니다. 에이전트용 키에는 쓰기 작업마다 사람의 승인을 받도록 설정할 수도 있습니다([AI 에이전트와 MCP](mcp.md) 참고).

키를 만들면 복사 버튼과 함께 `shd_` 뒤에 키 ID와 비밀 값이 붙은 문자열이 한 번만 표시됩니다. Shieldon은 비밀 값의 SHA-256 해시만 보관하므로 분실한 키는 다시 확인할 수 없습니다. 새 키를 만들고 기존 키는 폐기하세요. `shd_` 접두사를 통해 비밀 스캐너가 유출된 키를 탐지할 수 있습니다(`shd_[a-z0-9]{16}_[A-Za-z0-9]{40}`).

키는 절대 만든 계정의 권한을 넘을 수 없습니다. 모든 요청마다 계정의 권한을 다시 확인하므로 계정이 권한을 잃으면 키도 즉시 해당 범위를 잃습니다. 만료 없는 키는 해당 계정이 더 이상 소유자가 아니게 되는 순간 작동을 멈춥니다. 계정을 삭제하면 그 계정의 키도 함께 폐기됩니다. API 키 페이지에는 각 키의 만든 사람, 범위(계정이 일부 권한을 잃었을 때 현재 남은 범위 포함), 만료 시각, 마지막 사용(시각과 IP 주소)이 표시되며, 폐기(`api_keys:delete`)하면 즉시 작동을 멈춥니다.

키 생성, 폐기, 키로 수행한 모든 변경 사항은 해당 키의 이름과 계정 이름으로 [감사 로그](admin-panel.md)에 기록됩니다. 거부된 키(잘못된 비밀 값, 만료됨, 허용되지 않은 주소에서 요청함, 또는 계정이 더 이상 소유자가 아닌 만료 없는 키)도 마찬가지로 기록됩니다.

## API 호출하기

```bash
KEY=shd_...   # from the API keys page
API=https://example.com/shieldon/api/v1

# What the key may do.
curl -s "$API/key" -H "Authorization: Bearer $KEY"

# Ban an address for an hour, then lift the ban.
curl -s -X POST "$API/rules" -H "Authorization: Bearer $KEY" \
     -H 'Content-Type: application/json' \
     -d '{"ip": "203.0.113.7", "type": "deny", "seconds": 3600}'
curl -s -X DELETE "$API/rules/203.0.113.7" -H "Authorization: Bearer $KEY"

# The last day's blocked requests from an address, 50 a page.
curl -s -G "$API/logs" -H "Authorization: Bearer $KEY" \
     --data-urlencode "ip=203.0.113.7" --data-urlencode "action=deny" \
     --data-urlencode "since=$(date -u -d '1 day ago' +%FT%TZ)" -d per_page=50

# Push the bans to the edge firewalls now.
curl -s -X POST "$API/edge/sync" -H "Authorization: Bearer $KEY"

# The doctor's checks that did not pass, for monitoring (system:view).
curl -s "$API/system" -H "Authorization: Bearer $KEY" | jq '.health.checks[] | select(.status != "ok")'
```

## 페이지 나누기와 오류

목록 엔드포인트는 `page`와 `per_page`(최대 100)를 받으며 `{"data": [...], "meta": {"total", "page", "per_page", "last_page"}}` 형식으로 응답합니다. 모든 오류는 원인과 무관하게 같은 형식을 따릅니다.

```json
{"error": {"code": "invalid", "message": "\"nope\" is not a valid IP address.", "fields": {"ip": ["\"nope\" is not a valid IP address."]}}}
```

| `code` | 상태 코드 | 발생 조건 |
|---|---|---|
| `unauthenticated` | 401 | 키가 없거나 키가 거부됨. |
| `forbidden` | 403 | 키에 응답에 명시된 `permission`이 없음. |
| `not_found` | 404 | |
| `method_not_allowed` | 405 | 해당 경로가 허용하는 메서드를 담은 `Allow` 헤더와 함께 반환됨. |
| `conflict` | 409 | 해당 주소에 이미 규칙이 있음. |
| `invalid` | 422 | `fields`와 함께 반환됨. |
| `throttled` | 429 | `retry_after`와 함께 반환됨. |
| `server_error` | 500 | 예외 세부 내용은 절대 노출하지 않음. |

## 제한

- 각 키는 별도로 값을 지정하지 않은 경우 분당 `shieldon.api.rate_limit`(60)회까지 요청할 수 있으며, 응답에는 `X-RateLimit-Limit`와 `X-RateLimit-Remaining` 헤더가 포함됩니다.
- 1분 동안 거부된 키를 20회 보낸 주소는 해당 분이 끝날 때까지 요청이 거부됩니다.
- 키로 실행하는 차단에는 [MCP 서버](mcp.md)의 엄격한 제한이 똑같이 적용됩니다. 보호 대상 주소이면 `invalid`와 사유를 담은 `refusal`(`reserved`, `never_block`, `allowed`, `trusted_bot`, `unchecked`)로 거부되고, 키의 시간당 차단 수(`shieldon.api.bans_per_hour`, 기본 20회, 키별로 별도 지정 가능)를 넘으면 `refusal: "limit"`와 함께 `throttled`로 거부됩니다.
- 쓰기 작업에 사람의 승인이 필요한 키는 여기에서 읽기만 할 수 있습니다. 쓰기 작업을 시도하면 `approval_required: true`와 함께 `forbidden`을 반환합니다(MCP 서버를 통해 요청하거나 승인 없이 쓰는 키를 사용하세요).

## OpenAPI 문서

OpenAPI 3.1 문서는 `/shieldon/api/v1/openapi.json`(키 필요)에서 제공되며 [openapi.json](../../3.x/openapi.json)에 보관되어 있습니다. 각 작업에는 필요한 권한이 `x-shieldon-permission`에 명시되어 있습니다.

## 패널에서 보기

![API 문서 페이지: 이 설치의 기본 URL, OpenAPI 다운로드 버튼, 인증 헤더, 페이지 나누기 매개변수가 표시된 REST API 탭.](../../images/panel-api-docs.png)

패널 오른쪽 위의 **API 문서** 링크(`api_keys:view` 권한 필요)를 누르면 패널 안에서 같은 문서를 볼 수 있습니다. **REST API** 탭에는 현재 설치의 기본 URL과 API 활성화 여부, 인증 방법, 오류 및 페이지 형식, 태그별 모든 엔드포인트(필요한 범위, 매개변수, 요청 본문, 응답, 키 자리에 `shd_YOUR_KEY`가 들어간 curl 예시), 그리고 **openapi.json 다운로드** 버튼이 표시됩니다. 이 화면에서는 어떤 실제 요청도 보내지 않습니다. 화면 문구는 패널 언어에 맞추어 표시되며, 다운로드하는 문서 본문은 영어로 제공됩니다. 패널은 세션 인증으로 `GET {panel.path}/api/docs/openapi.json`에서 문서를 읽어 오며, 이 문서는 API 및 저장소에 커밋된 사본과 동일한 `OpenApi::document()`가 현재 설치 URL을 서버 주소로 넣어 생성합니다. **MCP** 탭에 대한 설명은 [AI 에이전트와 MCP](mcp.md)를 참고하세요.

## 참고

- [AI 에이전트와 MCP](mcp.md): AI 에이전트에서 같은 키를 사용하는 방법.
- [패널 계정](panel-accounts.md): 키의 범위가 기반하는 권한 체계.
