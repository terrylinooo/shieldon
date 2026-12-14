# REST API

[全部文档](README.md)

位于 `{panel.path}/api/v1`（`/shieldon/api/v1`）的 REST API 允许脚本和代理读取与修改面板管理的内容。本页介绍如何创建密钥、调用 API、分页与错误格式、速率与安全限制、OpenAPI 文档以及面板内置的 API 文档。AI 代理还可以通过 [MCP 服务器](mcp.md)使用相同的密钥。

## 覆盖范围

REST API 可以读取和修改概览、规则、日志、边缘防火墙（状态、同步、连接测试、封禁列表）、当前生效的设置（只读）、审计日志以及[系统状态页面](admin-panel.md)的报告（`GET /system`，只读且不含网络检查）。它只接受 API 密钥，不使用会话：不需要 Cookie，也不需要 CSRF 令牌。

账户、API 密钥、设置和边缘凭据只能在面板中修改。在面板中修改设置需要 `settings:update` 权限；管理账户、创建密钥、修改边缘凭据以及放宽防护的检查流程变更还会要求再次输入密码（或验证码）（[sudo 模式](panel-accounts.md)）。检查流程与规则组件目前尚未纳入 REST API。

将 `SHIELDON_API_ENABLED=false`（`shieldon.api.enabled`）即可关闭 REST API；如果路由已缓存，请重新执行 `php artisan route:cache`。`shieldon.api.middleware` 会在校验密钥之前运行。由于密钥隶属于面板自身的账户，因此在 `gate` 模式下 REST API 和 API 密钥页面均不可用。

## 密钥

![API 密钥页面：连接 AI 代理或创建密钥的按钮、包含创建者、范围与限制、到期时间和上次使用时间的密钥表格，以及 MCP 服务器端点卡片。](../../images/panel-api-keys.png)

在面板的“API 密钥”页面创建密钥（`api_keys:create`；若距离上次验证已超过 15 分钟会要求再次输入密码）。设置密钥名称、有效期（默认 90 天，对应 `shieldon.api.key_days`，最长不超过 `shieldon.api.max_key_days`，即 365 天；只有所有者可以创建永不过期的密钥）、可选的允许使用该密钥的 IP 地址或 CIDR 范围、每分钟速率限制（最高不超过 `shieldon.api.max_rate_limit`，即 1,000），并勾选所需权限范围（scopes）。你只能勾选自己拥有的权限，且新建时默认只勾选查看类权限，因此除非你额外授予，否则密钥只能执行读取操作。为代理创建的密钥还可以设为需要人工审批后才能执行写入；请参阅 [AI 代理与 MCP](mcp.md)。

密钥只在创建时显示一次，并附带复制按钮：格式为 `shd_` 加上密钥的公开 ID，再接上密钥正文。Shieldon 仅保存密钥正文的 SHA-256 哈希值，因此遗失的密钥无法找回；只能新建一个并撤销旧密钥。`shd_` 前缀便于密钥扫描工具识别泄露的密钥（`shd_[a-z0-9]{16}_[A-Za-z0-9]{40}`）。

密钥的权限绝不会超过其所属账户：每次请求都会实时读取账户的权限，因此一旦账户失去某项权限，密钥也会立即失去对应的范围。当所属账户不再是所有者时，永不过期的密钥会立即失效；删除账户时，其名下所有密钥也会一并撤销。该页面会列出每个密钥及其所属账户、权限范围（当账户失去部分权限时会显示实际剩余的可用范围）、到期时间以及上次使用情况（时间与来源地址）；撤销密钥（`api_keys:delete`）会使其立即停止工作。

创建密钥、撤销密钥以及使用密钥执行的每项变更都会记入[审计日志](admin-panel.md)，同时记录密钥名称及其所属账户；被拒绝的密钥请求也会被记录（密钥正文错误、已过期、来自不允许的地址，或所属账户已不再是所有者的永不过期密钥）。

## 调用 API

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

## 分页与错误

列表接口接受 `page` 和 `per_page`（最多 100）参数，并返回 `{"data": [...], "meta": {"total", "page", "per_page", "last_page"}}`。无论何种原因，所有错误都采用统一结构：

```json
{"error": {"code": "invalid", "message": "\"nope\" is not a valid IP address.", "fields": {"ip": ["\"nope\" is not a valid IP address."]}}}
```

| `code` | 状态码 | 触发条件 |
|---|---|---|
| `unauthenticated` | 401 | 未提供密钥，或密钥被拒绝。 |
| `forbidden` | 403 | 密钥缺少响应中指明的 `permission`。 |
| `not_found` | 404 | |
| `method_not_allowed` | 405 | 附带 `Allow` 响应头，列出该路径支持的方法。 |
| `conflict` | 409 | 该地址已存在规则。 |
| `invalid` | 422 | 附带 `fields` 字段。 |
| `throttled` | 429 | 附带 `retry_after` 字段。 |
| `server_error` | 500 | 绝不向外暴露具体异常信息。 |

## 限制

- 除非单独设置了速率限制，否则每个密钥每分钟最多可发送 `shieldon.api.rate_limit`（60）次请求；响应会带有 `X-RateLimit-Limit` 和 `X-RateLimit-Remaining` 响应头。
- 任何地址如果在一分钟内发送了 20 次被拒绝的密钥请求，在当分钟剩余时间内都会被直接拒绝。
- 通过密钥发起的封禁必须遵守 MCP 服务器的[硬性限制](mcp.md)：若触发限制，会以 `invalid` 拒绝并附带说明原因的 `refusal` 字段（`reserved`、`never_block`、`allowed`、`trusted_bot`、`unchecked`）；若超过该密钥每小时允许的封禁次数（`shieldon.api.bans_per_hour`，默认 20，除非单独设置），则会以 `throttled` 拒绝并返回 `refusal: "limit"`。
- 勾选了写入需人工审批的密钥在这里只能执行读取操作：它在 REST API 中发起的写入请求都会以 `forbidden` 被拒绝，并返回 `approval_required: true`（请改用 MCP 服务器发起，或使用无需审批的密钥）。

## OpenAPI 文档

OpenAPI 3.1 文档可通过 `/shieldon/api/v1/openapi.json` 获取（需携带密钥），并保存在 [openapi.json](../../3.x/openapi.json) 中；每个接口操作都会在 `x-shieldon-permission` 中注明所需权限。

## 在面板中查看

![API 文档页面：REST API 标签页显示当前安装的基础网址、OpenAPI 下载按钮、认证请求头与分页参数。](../../images/panel-api-docs.png)

面板右上角的 **API 文档**链接（具备 `api_keys:view` 权限的账户可见）会直接在面板中展示同一份文档：其 **REST API** 标签页会显示当前安装的基础网址及 API 是否开启、认证方式、错误格式和分页参数，随后按标签分类列出每个端点所需的权限范围、请求参数、请求体与响应，以及用 `shd_YOUR_KEY` 占位的 curl 示例，并提供**下载 openapi.json** 按钮。该页面不会真正发送任何请求。页面文案会随面板语言切换，但下载的文档保持英文。面板通过当前会话从 `GET {panel.path}/api/docs/openapi.json` 读取该文档，它与 API 端点提供以及仓库中提交的文档一样由 `OpenApi::document()` 生成，并会将当前站点的 URL 设为服务器地址。**MCP** 标签页的说明请参阅 [AI 代理与 MCP](mcp.md)。

## 另请参阅

- [AI 代理与 MCP](mcp.md)：使用同一套密钥对接 AI 代理。
- [面板账户](panel-accounts.md)：密钥权限范围所依托的账户权限体系。
