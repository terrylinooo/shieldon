<?php

declare(strict_types=1);

return [
    'Shieldon REST API' => 'Shieldon REST API',
    'The firewall\'s rules, logs, edge firewalls and audit log, for scripts and agents.' => '스크립트와 에이전트를 위한 방화벽의 규칙, 로그, 엣지 방화벽, 감사 로그 API입니다.',
    'Every request carries an API key made on the panel\'s API keys screen: `Authorization: Bearer shd_...`. A key holds scopes ("resource:action") its account holds itself, and is checked again on every request: it stops working when revoked, expired, used from an address outside its allow list, or when its account is deleted, and loses a scope as soon as its account does.

Errors share one shape: `{"error": {"code", "message"}}`, with `fields` on 422, `permission` on 403 and `retry_after` on 429. Each key has a rate limit a minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); past it the answer is 429 with `Retry-After`.

A ban made with a key is refused (422, `refusal` says why) for a private or reserved address, the server\'s own addresses (edge `never_block`), an allowed address or a verified search engine crawler, and past the key\'s bans an hour (429, `refusal`: `limit`). A key whose writes need a person\'s approval only reads here; its writes go through the MCP server, which holds them for approval.

Every change made with a key is recorded in the audit log under the key\'s name. Times are ISO 8601 in UTC. The examples use addresses set aside for documentation (RFC 5737, RFC 3849); a real ban made with a key refuses them as reserved.' => '모든 요청에는 패널의 API 키 화면에서 만든 API 키를 담아 보냅니다: `Authorization: Bearer shd_...`. 키는 키를 만든 계정이 직접 가진 범위("resource:action")만 가질 수 있으며, 요청마다 다시 검사됩니다. 키는 폐기되거나 만료되었을 때, 허용 목록에 없는 주소에서 사용되었을 때, 또는 계정이 삭제되었을 때 작동을 멈추며, 계정이 어떤 범위를 잃으면 키도 즉시 그 범위를 잃습니다.

오류는 모두 같은 형식입니다: `{"error": {"code", "message"}}`. 422에는 `fields`, 403에는 `permission`, 429에는 `retry_after`가 함께 옵니다. 키마다 분당 요청 수 제한이 있으며(`X-RateLimit-Limit`, `X-RateLimit-Remaining`), 이를 넘으면 `Retry-After`와 함께 429로 응답합니다.

키로 하는 차단은 사설 주소나 예약된 주소, 서버 자체의 주소(엣지 `never_block`), 허용된 주소, 검증된 검색 엔진 크롤러에 대해서는 거부되며(422, 이유는 `refusal`에 표시), 키의 시간당 차단 수를 넘어도 거부됩니다(429, `refusal`: `limit`). 쓰기 작업에 사람의 승인이 필요한 키는 이 API에서 읽기만 할 수 있으며, 쓰기 작업은 승인될 때까지 요청을 보류하는 MCP 서버를 통해 합니다.

키로 한 모든 변경은 키의 이름으로 감사 로그에 기록됩니다. 시각은 UTC 기준 ISO 8601 형식입니다. 예시에서는 문서용으로 예약된 주소(RFC 5737, RFC 3849)를 사용하며, 키로 실제로 차단하려 하면 이 주소는 예약된 주소로 거부됩니다.',
    'The key in use.' => '사용 중인 키',
    'What the firewall stopped lately.' => '방화벽이 최근에 막은 요청',
    'Stored allows and bans.' => '저장된 허용과 차단',
    'Blocked and challenged requests.' => '차단되거나 챌린지를 받은 요청',
    'The edge firewalls: status, sync and blocklists.' => '엣지 방화벽: 상태, 동기화, 차단 목록',
    'The settings in force (read only; credentials never shown).' => '적용 중인 설정(읽기 전용, 자격 증명은 표시하지 않음)',
    'Who changed what.' => '누가 무엇을 변경했는지',
    'How the install is set up and whether it is healthy (read only; secrets only "set" or "not set").' => '설치 구성과 상태(읽기 전용, 비밀 값은 "설정됨" 또는 "설정 안 됨"으로만 표시)',
    'The key in use: its name, scopes and limits.' => '사용 중인 키의 이름, 범위, 제한을 반환합니다.',
    'OK.' => '성공',
    'This document.' => '이 문서를 반환합니다.',
    'The dashboard\'s figures and how the firewall is set up.' => '대시보드 수치와 방화벽 구성을 반환합니다.',
    'The stored rules, newest first; ?ip= for one address.' => '저장된 규칙을 최신순으로 반환합니다. 한 주소만 보려면 ?ip=를 사용합니다.',
    'Allow or ban an address, for good or for a number of seconds. 409 when it has a rule already.' => '주소를 영구적으로 또는 지정한 초 동안 허용하거나 차단합니다. 이미 규칙이 있으면 409를 반환합니다.',
    'An IPv4 or IPv6 address.' => 'IPv4 또는 IPv6 주소',
    'For how long; null or left out for good.' => '기간. null이거나 생략하면 영구입니다.',
    'The rule of one address.' => '한 주소의 규칙을 반환합니다.',
    'Store a rule for the address, replacing any it has.' => '주소의 규칙을 저장합니다. 기존 규칙이 있으면 대체합니다.',
    'Lift a ban or take an allow back. Lifting a ban starts the address\'s filter counts over unless reset_counters is 0.' => '차단을 해제하거나 허용을 취소합니다. 차단을 해제하면 reset_counters가 0이 아닌 한 해당 주소의 필터 집계가 초기화됩니다.',
    'Removed.' => '삭제했습니다.',
    'The log of blocked and challenged requests, newest first.' => '차단되거나 챌린지를 받은 요청의 로그를 최신순으로 반환합니다.',
    'How the edge firewalls are set up and what the last sync of each did. Never a credential.' => '엣지 방화벽의 구성과 제공업체별 마지막 동기화 결과를 반환합니다. 자격 증명은 절대 반환하지 않습니다.',
    'Queue a sync of the edge firewalls now. 422 when none is switched on.' => '엣지 방화벽 동기화를 지금 대기열에 추가합니다. 켜진 제공업체가 없으면 422를 반환합니다.',
    'Read the provider\'s list with the saved settings; nothing is changed. A failure is "ok": false with a safe message.' => '저장된 설정으로 제공업체의 목록을 읽기만 하고 아무것도 변경하지 않습니다. 실패하면 "ok": false와 안전한 메시지를 반환합니다.',
    'What the provider holds after its last sync, or the bans pending or kept off it.' => '마지막 동기화 후 제공업체에 적용된 항목, 또는 적용을 기다리거나 제외된 차단을 반환합니다.',
    'Ban an address for good; the next sync pushes it to every provider. 409 when it has a rule already.' => '주소를 영구 차단합니다. 다음 동기화 때 모든 제공업체로 전송됩니다. 이미 규칙이 있으면 409를 반환합니다.',
    'Take addresses off the edge firewalls: lift their bans, or keep the bans and list the addresses in never_block.' => '엣지 방화벽에서 주소를 삭제합니다. 차단을 해제하거나, 차단은 유지하고 주소를 never_block에 추가합니다.',
    'The settings in force, each with its value, default and whether it is stored.' => '적용 중인 설정을 각각의 값, 기본값, 저장 여부와 함께 반환합니다.',
    'The audit log, newest first.' => '감사 로그를 최신순으로 반환합니다.',
    'Part of the name an entry was recorded under, in any case.' => '항목이 기록된 이름의 일부(대소문자 무시)',
    'How the install is set up (versions, environment, the switches of config/shieldon.php with the environment variable that sets each, cached configuration and routes) and the checks of shieldon:doctor without network calls. Credentials, APP_KEY, tokens and webhook URLs are only true (set) or false (not set).' => '설치 구성(버전, 환경, config/shieldon.php의 스위치와 각각을 설정하는 환경 변수, 구성 및 라우트 캐시 여부)과 네트워크 호출 없이 실행한 shieldon:doctor 점검 결과를 반환합니다. 자격 증명, APP_KEY, 토큰, 웹훅 URL은 true(설정됨) 또는 false(설정 안 됨)로만 표시합니다.',
    'An API key: "shd_" followed by its id and secret.' => 'API 키: "shd_" 뒤에 ID와 비밀 값이 이어집니다.',
    'ISO 8601, inclusive.' => 'ISO 8601, 해당 시각 포함',
    'ISO 8601, exclusive.' => 'ISO 8601, 해당 시각 미포함',
    'No key, or a key that is unknown, revoked, expired, used from an address it does not allow, or whose account is gone.' => '키가 없거나, 알 수 없는 키이거나, 폐기 또는 만료된 키이거나, 허용하지 않은 주소에서 사용했거나, 키의 계정이 삭제된 경우입니다.',
    'The key lacks the permission (error.permission), or its account does. A key whose writes need a person\'s approval only reads here: a write it holds answers with error.approval_required true; make it through the MCP server, or with a key without approval.' => '키에 권한이 없거나(error.permission) 키의 계정에 권한이 없습니다. 쓰기 작업에 사람의 승인이 필요한 키는 이 API에서 읽기만 할 수 있습니다. 이런 키로 쓰기 요청을 보내면 error.approval_required가 true로 응답합니다. MCP 서버를 통하거나 승인이 필요 없는 키로 요청하세요.',
    'Not found.' => '찾을 수 없습니다.',
    'The address has a rule already. On /edge/blocklist the message ends "; change it on the Rules page." instead.' => '해당 주소에 이미 규칙이 있습니다. /edge/blocklist에서는 메시지가 대신 "; change it on the Rules page."로 끝납니다.',
    'The input is refused; error.fields has the messages by input, error.refusal why a ban may not be made with a key.' => '입력이 거부되었습니다. error.fields에는 입력 항목별 메시지가, error.refusal에는 키로 차단할 수 없는 이유가 담깁니다.',
    'Past the key\'s rate limit or its bans an hour (error.refusal "limit"), or too many refused keys from this address; see Retry-After.' => '키의 요청 수 제한이나 시간당 차단 수(error.refusal "limit")를 넘었거나, 이 주소에서 거부된 키가 너무 많습니다. Retry-After를 확인하세요.',
    'The key holds the permission, but its writes need a person\'s approval: on the REST API it only reads.' => '키에 권한은 있지만 쓰기 작업에 사람의 승인이 필요합니다. REST API에서는 읽기만 할 수 있습니다.',
    'Why a hard limit refused a ban.' => '고정 제한으로 차단이 거부된 이유',
    'What the row is (mcp, rest_api, debug...), or the environment variable\'s name in "variables".' => '행의 종류(mcp, rest_api, debug...) 또는 "variables"에서는 환경 변수의 이름',
    'For kind "secret", only whether it is set.' => 'kind가 "secret"이면 설정 여부만 표시합니다.',
    'The config key, such as shieldon.mcp.enabled.' => '설정 키. 예: shieldon.mcp.enabled',
    'The environment variable config/shieldon.php reads it from.' => 'config/shieldon.php가 이 값을 읽어 오는 환경 변수',
    'The panel page it can be changed on: a stage\'s options are changed on its card of the Rule components page.' => '이 값을 변경할 수 있는 패널 페이지. 단계의 옵션은 규칙 구성 요소 페이지의 해당 카드에서 변경합니다.',
    'The inspection stage whose option it is (ip, frequency...), shown on that stage\'s card of the Rule components page; null for the others.' => '이 옵션이 속한 검사 단계(ip, frequency...)로, 규칙 구성 요소 페이지의 해당 단계 카드에 표시됩니다. 그 밖의 항목은 null입니다.',
    'A value stored from the panel is in force over the configuration.' => '패널에서 저장한 값이 구성보다 우선 적용됩니다.',
    'The command that changes it.' => '이 값을 변경하는 명령',
    'Empty: it continues the check before it.' => '비어 있으면 바로 앞 점검 항목의 이어지는 내용입니다.',
    'The configuration file the variables were read from.' => '변수를 읽어 온 구성 파일',
    'The public id, after "shd_".' => '"shd_" 뒤의 공개 ID',
    'What the key was given.' => '키에 부여된 범위',
    'What it may do now: its scopes its account still holds.' => '현재 할 수 있는 작업: 키의 범위 중 계정이 아직 가진 범위',
    'Requests a minute.' => '분당 요청 수',
    'Its writes need a person\'s approval: it only reads on this API.' => '쓰기 작업에 사람의 승인이 필요합니다. 이 API에서는 읽기만 할 수 있습니다.',
    'The most bans it may make in an hour.' => '1시간에 할 수 있는 최대 차단 수',
    'Shieldon is the web application firewall of this site. Use these tools to see what it
blocks and why, and, when the key allows, to ban or unban an address or push the bans to
the edge firewalls.

- Read first: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Every write tool (ban_ip, unban_ip, sync_edge) takes "dry_run": true to show what it
  would do without doing it. Use it before a real call, and give a "note" saying why.
- Some keys need a person\'s approval for every write: the answer is then "pending", and
  nothing happens until someone approves it in the panel. Do not ask again.
- Some addresses can never be banned with a key: private and reserved ranges, the
  server\'s own addresses, allowed addresses and verified search engine crawlers. Each key
  also has a limit of bans an hour. A refusal says which; do not try to work around it.' => 'Shieldon은 이 사이트의 웹 애플리케이션 방화벽입니다. 이 도구로 방화벽이 무엇을 왜
차단하는지 확인하고, 키가 허용하면 주소를 차단하거나 차단을 해제하거나, 차단을 엣지
방화벽으로 전송할 수 있습니다.

- 먼저 읽기 도구를 사용하세요: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- 모든 쓰기 도구(ban_ip, unban_ip, sync_edge)는 "dry_run": true를 받으며, 이때는 실제로
  실행하지 않고 무엇을 할지 보여 줍니다. 실제로 호출하기 전에 먼저 사용하고, 이유를 적은
  "note"를 함께 보내세요.
- 일부 키는 모든 쓰기 작업에 사람의 승인이 필요합니다. 이때 응답은 "pending"이며,
  누군가 패널에서 승인할 때까지 아무 일도 일어나지 않습니다. 다시 요청하지 마세요.
- 일부 주소는 키로 절대 차단할 수 없습니다: 사설 및 예약 대역, 서버 자체의 주소, 허용된
  주소, 검증된 검색 엔진 크롤러. 키마다 시간당 차단 수 제한도 있습니다. 거부 응답에
  이유가 나오니, 우회하려 하지 마세요.',
    'Get the dashboard' => '대시보드 조회',
    'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.' => '최근 하루와 최근 며칠 동안 방화벽이 차단한 양, 보유한 규칙, 방화벽 구성(스위치, 단계, CAPTCHA, 차단 기간)을 반환합니다. dashboard:view가 필요합니다.',
    'Search the firewall log' => '방화벽 로그 검색',
    'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.' => '방화벽이 방문자에게 한 조치를 최신순으로 반환합니다. 주소, 조치(deny, challenge, queue), 사유, 요청, 시각을 필터와 페이지 단위로 조회합니다. logs:view가 필요합니다.',
    'Only this IP address.' => '이 IP 주소만',
    'Only this action.' => '이 조치만',
    'Only this reason.' => '이 사유만',
    'From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.' => '이 ISO 8601 시각부터. 예: 2026-12-01T00:00:00Z',
    'Before this ISO 8601 time.' => '이 ISO 8601 시각 이전',
    'The page, from 1.' => '페이지 번호(1부터)',
    'Entries a page, 25 by default.' => '페이지당 항목 수. 기본값은 25입니다.',
    'List the rules' => '규칙 목록 조회',
    'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.' => '저장된 규칙(허용, 차단, 방화벽의 임시 차단)을 최신순으로 반환합니다. 각 규칙의 사유, 만료 시각, 엣지 방화벽 적용 상태가 포함됩니다. rules:view가 필요합니다.',
    'Only the rule of this IP address.' => '이 IP 주소의 규칙만',
    'Only rules of this type.' => '이 유형의 규칙만',
    'Rules a page, 25 by default.' => '페이지당 규칙 수. 기본값은 25입니다.',
    'Check an IP address' => 'IP 주소 확인',
    'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.' => 'IP 주소의 현재 상태(허용, 차단, 방화벽에 의한 임시 차단, 규칙 없음)와, 키로 그 주소를 차단할 수 있는지 여부를 반환합니다(사설 및 예약 대역, 서버 자체의 주소, 허용된 주소, 검증된 크롤러는 차단할 수 없음). rules:view가 필요합니다.',
    'The IPv4 or IPv6 address.' => 'IPv4 또는 IPv6 주소',
    'Explain why an IP address is blocked' => 'IP 주소가 차단된 이유 설명',
    'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.' => 'IP 주소가 차단된 이유를 반환합니다. 적용된 규칙(사람이 한 차단, 또는 방화벽 자체의 임시 차단과 이를 건 필터), 차단 시작 및 종료 시각, 해당 주소의 최근 로그 항목을 한 문장으로 요약해 줍니다. rules:view와 logs:view가 필요합니다.',
    'Get the edge firewalls\' status' => '엣지 방화벽 상태 조회',
    'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.' => '영구 차단을 전송하는 엣지 방화벽(Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF)의 상태를 반환합니다. 어떤 제공업체가 켜져 있는지, 테스트 실행(dry run)만 하는지, 설정상의 문제, 제공업체별 마지막 동기화에서 추가, 삭제, 제외한 항목이 포함됩니다. 자격 증명은 절대 반환하지 않습니다. edge:view가 필요합니다.',
    'Ban an IP address' => 'IP 주소 차단',
    'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.' => 'IP 주소를 차단합니다. 해당 주소의 모든 요청을 "seconds" 동안 또는 영구적으로 거부하며, 차단은 엣지 방화벽으로 전송됩니다. 아직 규칙이 없는 주소만 차단할 수 있습니다. 사설 및 예약 대역, 서버 자체의 주소, 허용된 주소, 검증된 크롤러는 차단할 수 없으며, 키마다 시간당 차단 수가 제한됩니다. 먼저 dry_run으로 시험해 보세요. 쓰기 작업에 승인이 필요한 키라면 사람이 승인할 때까지 대기합니다. rules:create가 필요합니다.',
    'How long the ban lasts; leave it out for good.' => '차단 기간. 생략하면 영구입니다.',
    'Why: shown to the person who approves it.' => '사유. 승인하는 사람에게 표시됩니다.',
    'Only say what would happen.' => '실행하지 않고 결과만 알려 줍니다.',
    'Lift the ban of an IP address' => 'IP 주소 차단 해제',
    'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.' => 'IP 주소의 차단(사람이 한 차단이든 방화벽 자체의 차단이든)을 해제하고, reset_counters가 false가 아닌 한 필터 집계를 초기화합니다. 먼저 dry_run으로 시험해 보세요. 쓰기 작업에 승인이 필요한 키라면 사람이 승인할 때까지 대기합니다. rules:delete가 필요합니다.',
    'Start the filters\' counts for it over (the default), so it is not challenged again at once.' => '해당 주소의 필터 집계를 초기화해(기본값) 바로 다시 챌린지를 받지 않게 합니다.',
    'Sync the edge firewalls' => '엣지 방화벽 동기화',
    'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.' => '패널의 동기화 버튼처럼 영구 차단을 엣지 방화벽으로 보내는 동기화를 지금 대기열에 추가합니다. 이미 대기열에 있으면 추가하지 않습니다. 먼저 dry_run으로 시험해 보세요. 쓰기 작업에 승인이 필요한 키라면 사람이 승인할 때까지 대기합니다. edge:sync가 필요합니다.',
    'Where each kind of data is kept (counters, rules, logs, settings): its store or connection, driver and table, or the class the app bound in its place, and whether every server sees the same data.' => '데이터 종류(카운터, 규칙, 로그, 설정)별 저장 위치: 저장소 또는 연결, 드라이버, 테이블, 또는 앱이 대신 바인딩한 클래스와, 모든 서버가 같은 데이터를 보는지 여부',
    'The firewall is switched on (shieldon.enabled).' => '방화벽이 켜져 있습니다(shieldon.enabled).',
    'The inspection stages switched on, in the order they run: a stage by its class name, a component built in the panel as component:<id>.' => '켜진 검사 단계를 실행 순서대로 나열합니다. 단계는 클래스 이름으로, 패널에서 만든 구성 요소는 component:<id>로 표시합니다.',
    'How long a challenged visitor stays banned; null when the challenge lasts only as long as the window that tripped.' => '챌린지를 받은 방문자가 차단되는 기간. 챌린지가 한도에 걸린 집계 구간 동안만 유지되면 null입니다.',
    'Repeated attempts while banned turn a temporary ban into a permanent one.' => '차단 중에 반복해서 시도하면 임시 차단이 영구 차단으로 전환됩니다.',
    'Blocked and challenged requests are logged (shieldon.logs.enabled).' => '차단되거나 챌린지를 받은 요청을 로그에 기록합니다(shieldon.logs.enabled).',
    'The providers switched on (edge.drivers).' => '켜진 제공업체(edge.drivers)',
    'A sync only logs what it would change.' => '동기화 시 변경될 내용을 로그에만 기록합니다.',
    'The most bans pushed, the most recent first.' => '전송하는 최대 차단 수. 가장 최근 차단부터 전송합니다.',
    'Why a provider cannot be used, by its name.' => '제공업체를 사용할 수 없는 이유(제공업체 이름별)',
    'The last sync of each provider; null when they cannot be read.' => '제공업체별 마지막 동기화. 읽을 수 없으면 null입니다.',
    'The trusted proxy preset (shieldon.trusted_proxies.preset).' => '신뢰할 수 있는 프록시 프리셋(shieldon.trusted_proxies.preset)',
    'Entries held, bans pending and kept off, and held entries the next sync takes off.' => '적용 중인 항목, 대기 중이거나 제외된 차단, 그리고 다음 동기화에서 삭제될 적용 중인 항목의 수',
    'Bans past max_entries, which are not pushed.' => 'max_entries를 넘어 전송되지 않는 차단',
    'A sync is queued and has not started.' => '동기화가 대기열에 있으며 아직 시작되지 않았습니다.',
    'Bans left out, by why.' => '제외된 차단(이유별)',
    'Entries the provider holds after the sync; null when its list could not be read.' => '동기화 후 제공업체에 적용된 항목. 목록을 읽을 수 없으면 null입니다.',
    'Why the sync failed; null when it succeeded.' => '동기화가 실패한 이유. 성공했으면 null입니다.',
    'The provider\'s last sync; null before the first.' => '제공업체의 마지막 동기화. 첫 동기화 전에는 null입니다.',
    'With keep_ban false: the addresses whose bans were lifted.' => 'keep_ban이 false일 때: 차단을 해제한 주소',
    'With keep_ban false: the addresses that had no ban.' => 'keep_ban이 false일 때: 차단이 없던 주소',
    'With keep_ban true: the addresses added to never_block.' => 'keep_ban이 true일 때: never_block에 추가한 주소',
    'With keep_ban true: never_block as it is now.' => 'keep_ban이 true일 때: 현재의 never_block',
    'Active rules by type.' => '유형별 활성 규칙',
    'Logged requests of the last 24 hours by action.' => '최근 24시간 동안 기록된 요청(조치별)',
    'Logged requests of the last "days" days by action.' => '최근 "days"일 동안 기록된 요청(조치별)',
    'Until it expires; null when it never does.' => '만료 시각. 만료되지 않으면 null입니다.',
    'Requests the address kept sending while banned.' => '차단된 동안 해당 주소가 계속 보낸 요청 수',
    'Where the rule stands at the edge firewalls; null for a rule never pushed. Only in the list.' => '엣지 방화벽에서의 규칙 상태. 한 번도 전송되지 않은 규칙은 null입니다. 목록에만 포함됩니다.',
    'Held by every provider, by some, kept off all of them, or not pushed yet.' => '모든 제공업체에 적용됨, 일부에 적용됨, 모두에서 제외됨, 또는 아직 전송 안 됨',
    'Why it is kept off a provider.' => '제공업체에서 제외된 이유',
    'Where it stands with each provider, by its name.' => '제공업체 이름별 상태',
    'The entry as the provider holds it.' => '제공업체에 적용된 그대로의 항목',
    'Held and kept by the next sync, held and taken off by it, added by it, or kept off.' => '적용 중이며 다음 동기화에서 유지됨, 적용 중이며 다음 동기화에서 삭제됨, 다음 동기화에서 추가됨, 또는 제외됨',
    'Why it is kept off or taken off.' => '제외되거나 삭제되는 이유',
    'The ban it stands for; null when there is none.' => '이 항목에 해당하는 차단. 없으면 null입니다.',
    'The values it takes, when it takes only some.' => '일부 값만 받을 때, 받을 수 있는 값',
    'Values it is likely to take; others are accepted.' => '자주 쓰이는 값. 다른 값도 받습니다.',
    'The value in force.' => '적용 중인 값',
    'The value config/shieldon.php gives it, which forgetting the stored value brings back.' => 'config/shieldon.php가 지정한 값. 저장된 값을 버리면 이 값으로 돌아갑니다.',
    'The provider\'s list was read.' => '제공업체의 목록을 읽었습니다.',
    'It could not be read.' => '목록을 읽을 수 없습니다.',
    'With keep_ban false: the bans lifted.' => 'keep_ban이 false일 때: 해제한 차단',
    'With keep_ban true: the addresses kept off the edge.' => 'keep_ban이 true일 때: 엣지에서 제외한 주소',
    'For a credential, whose value and default are always null: whether one is in force.' => '값과 기본값이 항상 null인 자격 증명의 경우, 적용 중인 값이 있는지 여부',
    'For a credential: whether config/shieldon.php gives one.' => '자격 증명의 경우, config/shieldon.php에 값이 있는지 여부',
];
