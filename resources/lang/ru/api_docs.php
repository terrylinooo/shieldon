<?php

declare(strict_types=1);

// The panel's API docs in this language: each English text of the
// OpenAPI document and the MCP catalog => its translation. A key must
// match the English exactly; see Shieldon\Laravel\Http\Panel\DocsTranslator.
return [
    'Shieldon REST API' => 'REST API Shieldon',
    'The firewall\'s rules, logs, edge firewalls and audit log, for scripts and agents.' => 'Правила, журнал, пограничные файрволы и журнал аудита файрвола для скриптов и агентов.',
    'Every request carries an API key made on the panel\'s API keys screen: `Authorization: Bearer shd_...`. A key holds scopes ("resource:action") its account holds itself, and is checked again on every request: it stops working when revoked, expired, used from an address outside its allow list, or when its account is deleted, and loses a scope as soon as its account does.

Errors share one shape: `{"error": {"code", "message"}}`, with `fields` on 422, `permission` on 403 and `retry_after` on 429. Each key has a rate limit a minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); past it the answer is 429 with `Retry-After`.

A ban made with a key is refused (422, `refusal` says why) for a private or reserved address, the server\'s own addresses (edge `never_block`), an allowed address or a verified search engine crawler, and past the key\'s bans an hour (429, `refusal`: `limit`). A key whose writes need a person\'s approval only reads here; its writes go through the MCP server, which holds them for approval.

Every change made with a key is recorded in the audit log under the key\'s name. Times are ISO 8601 in UTC. The examples use addresses set aside for documentation (RFC 5737, RFC 3849); a real ban made with a key refuses them as reserved.' => 'Каждый запрос передаёт API-ключ, созданный на странице «API-ключи» в панели: `Authorization: Bearer shd_...`. Ключ имеет области доступа («resource:action»), которыми владеет его учётная запись, и проверяется при каждом запросе: он перестаёт работать при отзыве, истечении срока действия, использовании с адреса вне его списка разрешённых или при удалении учётной записи, а также теряет область доступа сразу после того, как её теряет учётная запись.

Все ошибки имеют единый формат: `{"error": {"code", "message"}}`, с полем `fields` при 422, `permission` при 403 и `retry_after` при 429. У каждого ключа есть лимит запросов в минуту (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); при его превышении возвращается 429 с заголовком `Retry-After`.

Блокировка через ключ отклоняется (422, причина указана в `refusal`) для частных или зарезервированных адресов, собственных адресов сервера (пограничный список `never_block`), разрешённых адресов и проверенных поисковых роботов, а также при превышении лимита блокировок в час для ключа (429, `refusal`: `limit`). Ключ, изменения которого требуют подтверждения человеком, здесь работает только на чтение; его операции записи проходят через MCP-сервер, который задерживает их до подтверждения.

Каждое изменение, выполненное с ключом, записывается в журнал аудита под именем этого ключа. Время указывается в формате ISO 8601 (UTC). В примерах используются адреса, выделенные для документации (RFC 5737, RFC 3849); реальная блокировка через ключ отклонит их как зарезервированные.',
    'The key in use.' => 'Используемый ключ.',
    'What the firewall stopped lately.' => 'Что файрвол остановил за последнее время.',
    'Stored allows and bans.' => 'Сохранённые разрешения и блокировки.',
    'Blocked and challenged requests.' => 'Заблокированные и отправленные на проверку запросы.',
    'The edge firewalls: status, sync and blocklists.' => 'Пограничные файрволы: состояние, синхронизация и списки блокировок.',
    'The settings in force (read only; credentials never shown).' => 'Действующие настройки (только для чтения; учётные данные никогда не показываются).',
    'Who changed what.' => 'Кто что изменил.',
    'How the install is set up and whether it is healthy (read only; secrets only "set" or "not set").' => 'Как настроена установка и всё ли с ней в порядке (только для чтения; для секретов показывается только «задано» или «не задано»).',
    'The key in use: its name, scopes and limits.' => 'Используемый ключ: имя, области доступа и лимиты.',
    'OK.' => 'ОК.',
    'This document.' => 'Этот документ.',
    'The dashboard\'s figures and how the firewall is set up.' => 'Показатели сводки и конфигурация файрвола.',
    'The stored rules, newest first; ?ip= for one address.' => 'Сохранённые правила, сначала новые; ?ip= для одного адреса.',
    'Allow or ban an address, for good or for a number of seconds. 409 when it has a rule already.' => 'Разрешить или заблокировать адрес навсегда или на указанное число секунд. 409, если для адреса уже есть правило.',
    'An IPv4 or IPv6 address.' => 'Адрес IPv4 или IPv6.',
    'For how long; null or left out for good.' => 'На какой срок; null или не указано — навсегда.',
    'The rule of one address.' => 'Правило для одного адреса.',
    'Store a rule for the address, replacing any it has.' => 'Сохранить правило для адреса, заменив существующее.',
    'Lift a ban or take an allow back. Lifting a ban starts the address\'s filter counts over unless reset_counters is 0.' => 'Снять блокировку или отменить разрешение. Снятие блокировки обнуляет счётчики фильтров адреса, если reset_counters не равен 0.',
    'Removed.' => 'Удалено.',
    'The log of blocked and challenged requests, newest first.' => 'Журнал заблокированных и отправленных на проверку запросов, сначала новые.',
    'How the edge firewalls are set up and what the last sync of each did. Never a credential.' => 'Как настроены пограничные файрволы и что сделала последняя синхронизация каждого из них. Без учётных данных.',
    'Queue a sync of the edge firewalls now. 422 when none is switched on.' => 'Поставить синхронизацию пограничных файрволов в очередь сейчас. 422, если ни один не включён.',
    'Read the provider\'s list with the saved settings; nothing is changed. A failure is "ok": false with a safe message.' => 'Прочитать список провайдера с сохранёнными настройками; ничего не меняется. При ошибке возвращается "ok": false с безопасным сообщением.',
    'What the provider holds after its last sync, or the bans pending or kept off it.' => 'Что находится у провайдера после последней синхронизации, а также блокировки, ожидающие передачи или исключённые из неё.',
    'Ban an address for good; the next sync pushes it to every provider. 409 when it has a rule already.' => 'Заблокировать адрес навсегда; следующая синхронизация передаст его всем провайдерам. 409, если для адреса уже есть правило.',
    'Take addresses off the edge firewalls: lift their bans, or keep the bans and list the addresses in never_block.' => 'Убрать адреса из пограничных файрволов: снять их блокировки или оставить блокировки и добавить адреса в never_block.',
    'The settings in force, each with its value, default and whether it is stored.' => 'Действующие настройки: текущее значение, значение по умолчанию и признак сохранения в панели.',
    'The audit log, newest first.' => 'Журнал аудита, сначала новые записи.',
    'Part of the name an entry was recorded under, in any case.' => 'Часть имени, под которым записана запись, без учёта регистра.',
    'How the install is set up (versions, environment, the switches of config/shieldon.php with the environment variable that sets each, cached configuration and routes) and the checks of shieldon:doctor without network calls. Credentials, APP_KEY, tokens and webhook URLs are only true (set) or false (not set).' => 'Как настроена установка (версии, окружение, переключатели из config/shieldon.php с задающими их переменными окружения, кеширование конфигурации и маршрутов) и результаты проверок shieldon:doctor без сетевых запросов. Для учётных данных, APP_KEY, токенов и URL веб-хуков возвращается только true (задано) или false (не задано).',
    'An API key: "shd_" followed by its id and secret.' => 'API-ключ: «shd_», за которым следуют идентификатор и секрет.',
    'ISO 8601, inclusive.' => 'ISO 8601, включительно.',
    'ISO 8601, exclusive.' => 'ISO 8601, исключительно.',
    'No key, or a key that is unknown, revoked, expired, used from an address it does not allow, or whose account is gone.' => 'Ключ отсутствует, неизвестен, отозван, истёк, используется с неразрешённого адреса или его учётная запись удалена.',
    'The key lacks the permission (error.permission), or its account does. A key whose writes need a person\'s approval only reads here: a write it holds answers with error.approval_required true; make it through the MCP server, or with a key without approval.' => 'У ключа или его учётной записи нет нужного разрешения (error.permission). Ключ, изменения которого требуют подтверждения человеком, здесь работает только на чтение: разрешённая ему запись вернёт error.approval_required: true — выполните её через MCP-сервер или ключом без подтверждения.',
    'Not found.' => 'Не найдено.',
    'The address has a rule already. On /edge/blocklist the message ends "; change it on the Rules page." instead.' => 'Для этого адреса уже есть правило. На /edge/blocklist сообщение вместо этого заканчивается на "; change it on the Rules page.".',
    'The input is refused; error.fields has the messages by input, error.refusal why a ban may not be made with a key.' => 'Входные данные отклонены; error.fields содержит сообщения по полям, а error.refusal — причину, по которой блокировка через ключ невозможна.',
    'Past the key\'s rate limit or its bans an hour (error.refusal "limit"), or too many refused keys from this address; see Retry-After.' => 'Превышен лимит запросов ключа или его лимит блокировок в час (error.refusal "limit"), либо слишком много отклонённых ключей с этого адреса; см. Retry-After.',
    'The key holds the permission, but its writes need a person\'s approval: on the REST API it only reads.' => 'У ключа есть разрешение, но его изменения требуют подтверждения человеком: в REST API он работает только на чтение.',
    'Why a hard limit refused a ban.' => 'Почему жёсткое ограничение отклонило блокировку.',
    'What the row is (mcp, rest_api, debug...), or the environment variable\'s name in "variables".' => 'Назначение строки (mcp, rest_api, debug...) или имя переменной окружения в «variables».',
    'For kind "secret", only whether it is set.' => 'Для типа «secret» — только признак того, задано ли значение.',
    'The config key, such as shieldon.mcp.enabled.' => 'Ключ конфигурации, например shieldon.mcp.enabled.',
    'The environment variable config/shieldon.php reads it from.' => 'Переменная окружения, из которой его читает config/shieldon.php.',
    'The panel page it can be changed on: a stage\'s options are changed on its card of the Rule components page.' => 'Страница панели, на которой это можно изменить: параметры этапа меняются в его карточке на странице «Компоненты правил».',
    'The inspection stage whose option it is (ip, frequency...), shown on that stage\'s card of the Rule components page; null for the others.' => 'Этап проверки, к которому относится параметр (ip, frequency...), отображаемый в его карточке на странице «Компоненты правил»; null для остальных.',
    'A value stored from the panel is in force over the configuration.' => 'Значение, сохранённое в панели, действует поверх конфигурации.',
    'The command that changes it.' => 'Команда, которая это меняет.',
    'Empty: it continues the check before it.' => 'Пусто: продолжает предыдущую проверку.',
    'The configuration file the variables were read from.' => 'Файл конфигурации, из которого прочитаны переменные.',
    'The public id, after "shd_".' => 'Публичный идентификатор после «shd_».',
    'What the key was given.' => 'Области доступа, выданные ключу.',
    'What it may do now: its scopes its account still holds.' => 'Что ключ может делать сейчас: те из его областей доступа, которые всё ещё есть у учётной записи.',
    'Requests a minute.' => 'Запросов в минуту.',
    'Its writes need a person\'s approval: it only reads on this API.' => 'Изменения требуют подтверждения человеком: в этом API ключ работает только на чтение.',
    'The most bans it may make in an hour.' => 'Максимальное число блокировок в час.',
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
  also has a limit of bans an hour. A refusal says which; do not try to work around it.' => 'Shieldon — файрвол веб-приложений этого сайта. Используйте эти инструменты, чтобы видеть,
что и почему он блокирует, а когда позволяет ключ — блокировать и разблокировать адреса
или передавать блокировки в пограничные файрволы.

- Сначала читайте: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Каждый инструмент записи (ban_ip, unban_ip, sync_edge) принимает "dry_run": true, чтобы показать,
  что он сделает, без выполнения. Используйте его перед реальным вызовом и указывайте "note" с причиной.
- Некоторые ключи требуют подтверждения человеком для каждой записи: тогда ответ — "pending", и
  ничего не происходит, пока кто-нибудь не подтвердит запрос в панели. Не повторяйте запрос.
- Некоторые адреса нельзя заблокировать ключом: частные и зарезервированные диапазоны,
  собственные адреса сервера, разрешённые адреса и проверенные поисковые роботы. У каждого ключа
  также есть лимит блокировок в час. В отказе указана причина — не пытайтесь обойти её.',
    'Get the dashboard' => 'Получить сводку',
    'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.' => 'Сколько запросов файрвол заблокировал за последние сутки и за последние дни, какие правила в нём хранятся и как он настроен (переключатель, этапы, CAPTCHA, срок блокировки). Требуется dashboard:view.',
    'Search the firewall log' => 'Поиск по журналу файрвола',
    'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.' => 'Что файрвол сделал с посетителями, сначала новые записи: адрес, действие (deny, challenge, queue), причина, запрос и время, с фильтрами и постраничным выводом. Требуется logs:view.',
    'Only this IP address.' => 'Только этот IP-адрес.',
    'Only this action.' => 'Только это действие.',
    'Only this reason.' => 'Только эта причина.',
    'From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.' => 'Начиная с этого времени в формате ISO 8601, например 2026-12-01T00:00:00Z.',
    'Before this ISO 8601 time.' => 'До этого времени в формате ISO 8601.',
    'The page, from 1.' => 'Номер страницы, начиная с 1.',
    'Entries a page, 25 by default.' => 'Записей на странице, по умолчанию 25.',
    'List the rules' => 'Список правил',
    'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.' => 'Сохранённые правила, сначала новые: разрешения, блокировки и временные блокировки файрвола, каждое с причиной, сроком действия и состоянием в пограничных файрволах. Требуется rules:view.',
    'Only the rule of this IP address.' => 'Только правило для этого IP-адреса.',
    'Only rules of this type.' => 'Только правила этого типа.',
    'Rules a page, 25 by default.' => 'Правил на странице, по умолчанию 25.',
    'Check an IP address' => 'Проверить IP-адрес',
    'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.' => 'Положение IP-адреса: разрешён, заблокирован, временно заблокирован файрволом или без правила; а также может ли ключ вообще его заблокировать (частные и зарезервированные диапазоны, собственные адреса сервера, разрешённые адреса и проверенные роботы не блокируются никогда). Требуется rules:view.',
    'The IPv4 or IPv6 address.' => 'Адрес IPv4 или IPv6.',
    'Explain why an IP address is blocked' => 'Объяснить, почему IP-адрес заблокирован',
    'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.' => 'Почему IP-адрес заблокирован: его правило (ручная блокировка или временная блокировка файрвола с указанием фильтра), с какого и до какого времени, а также последние записи журнала по нему в одном предложении. Требуются rules:view и logs:view.',
    'Get the edge firewalls\' status' => 'Получить состояние пограничных файрволов',
    'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.' => 'Пограничные файрволы (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF), в которые передаются постоянные блокировки: какие включены, работают ли в пробном режиме (dry run), проблемы с настройкой и что последняя синхронизация каждого добавила, удалила и исключила. Без учётных данных. Требуется edge:view.',
    'Ban an IP address' => 'Заблокировать IP-адрес',
    'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.' => 'Заблокировать IP-адрес: все запросы с него отклоняются на «seconds» секунд или навсегда, а блокировка передаётся в пограничные файрволы. Только для адреса без существующего правила. Нельзя блокировать частные и зарезервированные диапазоны, собственные адреса сервера, разрешённые адреса и проверенных роботов; действует лимит блокировок в час на ключ. Сначала проверьте с dry_run. Если ключ требует подтверждения, запрос будет ждать подтверждения человеком. Требуется rules:create.',
    'How long the ban lasts; leave it out for good.' => 'Длительность блокировки; не указывайте, чтобы заблокировать навсегда.',
    'Why: shown to the person who approves it.' => 'Причина: показывается тому, кто подтверждает запрос.',
    'Only say what would happen.' => 'Только показать, что произойдёт.',
    'Lift the ban of an IP address' => 'Снять блокировку с IP-адреса',
    'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.' => 'Снять блокировку с IP-адреса (ручную или поставленную файрволом) и обнулить его счётчики фильтров, если reset_counters не равен false. Сначала проверьте с dry_run. Если ключ требует подтверждения, запрос будет ждать подтверждения человеком. Требуется rules:delete.',
    'Start the filters\' counts for it over (the default), so it is not challenged again at once.' => 'Обнулить счётчики фильтров для адреса (по умолчанию), чтобы его сразу не отправило на проверку снова.',
    'Sync the edge firewalls' => 'Синхронизировать пограничные файрволы',
    'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.' => 'Поставить синхронизацию постоянных блокировок с пограничными файрволами в очередь сейчас, как кнопка «Синхронизировать» в панели, если она ещё не в очереди. Сначала проверьте с dry_run. Если ключ требует подтверждения, запрос будет ждать подтверждения человеком. Требуется edge:sync.',
    'Where each kind of data is kept (counters, rules, logs, settings): its store or connection, driver and table, or the class the app bound in its place, and whether every server sees the same data.' => 'Где хранится каждый вид данных (счётчики, правила, журнал, настройки): хранилище или подключение, драйвер и таблица либо собственный класс приложения, привязанный вместо него, а также видят ли все серверы одни и те же данные.',
    'The firewall is switched on (shieldon.enabled).' => 'Файрвол включён (shieldon.enabled).',
    'The inspection stages switched on, in the order they run: a stage by its class name, a component built in the panel as component:<id>.' => 'Включённые этапы проверки в порядке выполнения: этап по имени класса, компонент, созданный в панели — как component:<id>.',
    'How long a challenged visitor stays banned; null when the challenge lasts only as long as the window that tripped.' => 'Как долго посетитель, отправленный на проверку, остаётся заблокированным; null, если проверка длится только пока активно сработавшее окно.',
    'Repeated attempts while banned turn a temporary ban into a permanent one.' => 'Повторные попытки во время блокировки переводят временную блокировку в постоянную.',
    'Blocked and challenged requests are logged (shieldon.logs.enabled).' => 'Заблокированные и отправленные на проверку запросы записываются в журнал (shieldon.logs.enabled).',
    'The providers switched on (edge.drivers).' => 'Включённые провайдеры (edge.drivers).',
    'A sync only logs what it would change.' => 'Синхронизация только записывает в журнал, что изменила бы.',
    'The most bans pushed, the most recent first.' => 'Максимальное число передаваемых блокировок, начиная с самых новых.',
    'Why a provider cannot be used, by its name.' => 'Почему провайдер нельзя использовать, по его имени.',
    'The last sync of each provider; null when they cannot be read.' => 'Последняя синхронизация каждого провайдера; null, если состояние не удалось прочитать.',
    'The trusted proxy preset (shieldon.trusted_proxies.preset).' => 'Пресет доверенного прокси (shieldon.trusted_proxies.preset).',
    'Entries held, bans pending and kept off, and held entries the next sync takes off.' => 'Записи у провайдера, ожидающие и исключённые блокировки, а также записи, которые следующая синхронизация удалит.',
    'Bans past max_entries, which are not pushed.' => 'Блокировки сверх max_entries, которые не передаются.',
    'A sync is queued and has not started.' => 'Синхронизация стоит в очереди и ещё не началась.',
    'Bans left out, by why.' => 'Исключённые блокировки, с группировкой по причине.',
    'Entries the provider holds after the sync; null when its list could not be read.' => 'Записи, находящиеся у провайдера после синхронизации; null, если его список не удалось прочитать.',
    'Why the sync failed; null when it succeeded.' => 'Причина ошибки синхронизации; null при успехе.',
    'The provider\'s last sync; null before the first.' => 'Последняя синхронизация провайдера; null до первой синхронизации.',
    'With keep_ban false: the addresses whose bans were lifted.' => 'При keep_ban: false — адреса, с которых снята блокировка.',
    'With keep_ban false: the addresses that had no ban.' => 'При keep_ban: false — адреса, у которых не было блокировки.',
    'With keep_ban true: the addresses added to never_block.' => 'При keep_ban: true — адреса, добавленные в never_block.',
    'With keep_ban true: never_block as it is now.' => 'При keep_ban: true — текущий список never_block.',
    'Active rules by type.' => 'Действующие правила по типу.',
    'Logged requests of the last 24 hours by action.' => 'Записанные в журнал запросы за последние 24 часа по действию.',
    'Logged requests of the last "days" days by action.' => 'Записанные в журнал запросы за последние «days» дней по действию.',
    'Until it expires; null when it never does.' => 'До какого времени действует; null, если бессрочно.',
    'Requests the address kept sending while banned.' => 'Запросы, которые адрес продолжал отправлять во время блокировки.',
    'Where the rule stands at the edge firewalls; null for a rule never pushed. Only in the list.' => 'Состояние правила в пограничных файрволах; null для правил, которые никогда не передаются. Только в списке.',
    'Held by every provider, by some, kept off all of them, or not pushed yet.' => 'Есть у всех провайдеров, у части из них, исключено у всех или ещё не передано.',
    'Why it is kept off a provider.' => 'Почему не передаётся провайдеру.',
    'Where it stands with each provider, by its name.' => 'Состояние у каждого провайдера, по его имени.',
    'The entry as the provider holds it.' => 'Запись в том виде, как она хранится у провайдера.',
    'Held and kept by the next sync, held and taken off by it, added by it, or kept off.' => 'В списке и сохранится при следующей синхронизации, в списке и будет удалено, будет добавлено или исключено.',
    'Why it is kept off or taken off.' => 'Почему исключено или будет удалено.',
    'The ban it stands for; null when there is none.' => 'Соответствующая блокировка; null, если её нет.',
    'The values it takes, when it takes only some.' => 'Допустимые значения, если их набор ограничен.',
    'Values it is likely to take; others are accepted.' => 'Типичные значения; допускаются и другие.',
    'The value in force.' => 'Действующее значение.',
    'The value config/shieldon.php gives it, which forgetting the stored value brings back.' => 'Значение из config/shieldon.php, которое вернётся после сброса сохранённого значения.',
    'The provider\'s list was read.' => 'Список провайдера прочитан.',
    'It could not be read.' => 'Не удалось прочитать список.',
    'With keep_ban false: the bans lifted.' => 'При keep_ban: false — снятые блокировки.',
    'With keep_ban true: the addresses kept off the edge.' => 'При keep_ban: true — адреса, исключённые с границы.',
    'For a credential, whose value and default are always null: whether one is in force.' => 'Для учётных данных, чьи value и default всегда null: задано ли действующее значение.',
    'For a credential: whether config/shieldon.php gives one.' => 'Для учётных данных: задано ли значение в config/shieldon.php.',
];
