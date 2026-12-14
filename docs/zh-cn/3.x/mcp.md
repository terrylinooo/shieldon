# AI 代理与 MCP

[全部文档](README.md)

Shieldon 在 `{panel.path}/mcp`（`/shieldon/mcp`）提供一个 [MCP](https://modelcontextprotocol.io)（Model Context Protocol）服务器，让 Claude Code 等 AI 代理或其他 MCP 客户端可以查看防火墙拦截了什么以及拦截原因，并在你允许的情况下封禁、解封地址或将封禁推送到边缘防火墙。它使用 API 密钥进行认证，与 [REST API](api.md) 共用同一套密钥，且其能力不会超出密钥的权限范围。本页介绍如何开启该服务器、为代理创建密钥、可用工具、审批流程、硬性限制以及连接客户端。

## 开启服务器

该服务器基于官方的 [laravel/mcp](https://github.com/laravel/mcp) 扩展包（`^1.4`）构建，Shieldon 将其列为建议安装而非强制依赖：

```bash
composer require laravel/mcp
```

安装该扩展包后端点即会启用；如果未安装，或设置了 `SHIELDON_MCP_ENABLED=false`（`shieldon.mcp.enabled`），则根本不会注册 `/mcp` 路由。升级 Shieldon 后请运行 `php artisan migrate`：等待审批的请求存放在 `shieldon_approvals` 数据表中，密钥表也会新增两列。

路由是在路由注册阶段决定的。如果应用缓存了路由（大多数部署都会执行 `php artisan route:cache` 或 `optimize`），在安装 `laravel/mcp` 或修改 `SHIELDON_MCP_ENABLED` 后请重新执行该命令；如果配置也已缓存，请先在修改 `.env` 后运行 `php artisan config:clear`（或 `config:cache`）。面板的“API 密钥”页面和“系统状态”页面会根据已缓存的路由来报告端点状态，因此当路由尚未包含时绝不会误报为可用（会提示“缓存的路由中没有”）。

与 REST API 一样，该端点是无状态的：不使用会话、Cookie 或 CSRF 令牌，每次请求都需要携带密钥（`Authorization: Bearer shd_...`），受该密钥每分钟速率限制约束，且在 `gate` 模式下不可用（因为该模式下不存在密钥）。`shieldon.mcp.middleware` 会在校验密钥之前运行。

## 在面板中查看

面板的 **API 密钥**页面提供了一张 **连接 AI 代理（MCP）** 卡片（点击页面顶部的按钮即可跳转至此）。其中显示：

- 当前安装的端点 URL，根据面板访问地址以及 `shieldon.panel.path`（和 `shieldon.panel.domain`）拼接生成；
- 服务器当前状态：已可用、被 `SHIELDON_MCP_ENABLED=false` 关闭、等待安装 `laravel/mcp`（附带可运行的 `composer require` 命令），或缓存的路由中没有；
- 推荐的密钥配置方法（见下文）、工具列表及其所需权限范围，以及可直接复制的 Claude Code 命令和 `mcpServers` 配置块（其中以 `shd_YOUR_KEY` 占位）。

创建新密钥后，页面会立即展示已填入该新密钥的相同命令与配置块。那是唯一一次展示完整密钥的机会：Shieldon 只保存密钥的哈希值，关闭该卡片后就无法再次查看。

面板右上角 **API 文档**（`api_keys:view`）中的 **MCP** 标签页则是完整的工具参考：显示端点及其状态、传输方式（Streamable HTTP）和密钥请求头、客户端配置示例、防护措施与硬性限制、服务器提供给代理的指令，以及每个工具的名称、描述、参数（名称、类型、是否必填、说明）、所需权限范围、是否写入、`dry_run` 支持情况和审批要求。该页面直接基于服务器自身的工具定义（`Shieldon\Laravel\Enums\McpTool`，即服务器注册的工具列表）生成，因此即使尚未安装 `laravel/mcp` 也能列出全部工具与参数，并同时提示缺少的依赖。参数 Schema 生成需要 Laravel 12.41 或更高版本；在更早的 Laravel 版本上该标签页会予以说明。页面内容使用面板当前语言，而提供给代理读取的文本保持英文。

## 为代理创建密钥

与脚本一样，请在面板的 [API 密钥](api.md)页面创建密钥：

1. 以代理及其运行位置为其命名（例如“Ada 笔记本上的 Claude Code”），这样审计日志和“待审批”页面都能清楚显示是谁发起的请求。
2. 仅勾选所需工具对应的权限范围（见下文）。新建时默认只勾选查看类权限，因此除非额外授予，否则密钥只能执行读取操作。
3. 保持勾选**写入需要人工审批**（默认开启）。这样代理发起的封禁、解封和同步请求就会进入“待审批”页面，等待人工批准后才会执行。
4. 尽量将有效期设短；如果运行环境固定，填写允许使用的 IP 地址；也可以将**每小时封禁数**调低至默认上限以下。

推荐的用法是创建拥有查看权限、外加 `rules:create`（如有需要可加 `rules:delete` 或 `edge:sync`）并开启审批的密钥：代理自行调查并提出变更建议，再由人工决定是否执行。只有当你完全信任代理独立行动时，才取消勾选审批——即便如此，下文的硬性限制依然有效。

勾选了写入需人工审批的密钥在 REST API 上只能执行读取操作：审批队列属于 MCP 服务器，因此同一密钥无法绕过审批直接通过 `curl` 写入。在该处尝试写入会被返回 403 拒绝，并带有 `error.approval_required: true` 及相应说明信息。

## 工具

| 工具 | 用途 | 权限范围 |
|---|---|---|
| `get_dashboard` | 防火墙最近 24 小时及过去几天拦截了什么、有哪些规则、当前如何配置 | `dashboard:view` |
| `search_logs` | 防火墙日志，按时间倒序排列，支持按地址、动作、原因和时间分页筛选 | `logs:view` |
| `list_rules` | 已保存的放行与封禁规则，含到期时间及在边缘的状态 | `rules:view` |
| `check_ip` | 某个地址当前的状态，以及密钥是否允许封禁它 | `rules:view` |
| `explain_ip` | 某个地址为什么被拦截：匹配到的规则（操作者或过滤器、开始和结束时间）及其最近日志，并用一句话总结 | `rules:view`, `logs:view` |
| `get_edge_status` | 边缘防火墙状态、配置问题和最近同步记录（绝不包含凭据） | `edge:view` |
| `ban_ip` | 封禁尚未存在规则的地址，可指定 `seconds` 或永久封禁 | `rules:create` |
| `unban_ip` | 解除封禁，并在 `reset_counters` 不为 false 时重置过滤器计数 | `rules:delete` |
| `sync_edge` | 立即将永久封禁同步任务推入队列以同步至边缘防火墙 | `edge:sync` |

服务器只会向代理列出该密钥有权使用的工具，并在每次调用时重新校验权限范围，因为所属账户的权限可能随时缩减。这些工具底层调用面板自身的控制器与 Core Actions，因此代理读取到的内容与面板展示一致，变更也会经过完全相同的校验。

### 写入工具

每个写入工具都接受以下参数：

- `dry_run`：设为 `true` 时会返回该调用将会执行什么操作（`would`）、是否需要等待审批，以及（对于封禁）该密钥本小时内还剩多少次封禁额度，但不会做任何实际更改，也不会产生记录。
- `note`：由代理填写操作理由（最多 500 个字符），供审批人查看。

返回结果中，`status: "done"` 表示变更已完成；对于写入需要审批的密钥，则会返回 `status: "pending"` 以及请求 ID 和失效时间——此时尚未执行任何变更，代理也不应重复提交请求。

当请求被拒绝（触发硬性限制、地址已有规则、没有可解除的封禁、未开启边缘防火墙）时，会作为工具错误返回可供代理据此处理的提示信息。

## 待审批

![待审批页面：来自 AI 代理 API 密钥的待处理请求，每条包含拟议的变更、代理给出的理由、密钥名称、提出时间与来源、失效时间，以及批准和拒绝按钮。](../../images/panel-approvals.png)

面板的“待审批”页面（`approvals:view`）会列出代理提出的所有请求：用自然语言描述的变更内容、代理给出的理由、使用的密钥、提出时间与来源地址，以及请求失效时间。批准请求（需要 `approvals:update` 以及该变更自身所需的权限，因此任何人都无法批准自己本来无权执行的操作）会立即执行该变更，并以批准人的名义记入审计日志；拒绝请求则不会执行任何操作。每条请求只能处理一次。操作员和管理员预设默认具备审批权限；查看者可以查看列表。

你无需一直盯着这个页面看：每当有新请求进入时，系统都会立即向[告警渠道](alerts.md)发送通知，列出密钥、变更内容、目标地址、代理理由以及直达该页面的链接。这对应 `approval_requested` 事件，默认开启；如需关闭，可将其从 `notifications.events`（配置文件或“设置”页面）中移除。由于每条请求都在等待人工决定，这类告警不会被节流。链接基于 `app.url` 生成，因此如果应用部署在子目录下，请在其中包含该子路径。每条请求还会派发 `Shieldon\Laravel\Events\ApprovalRequested` 事件，供你自己的监听器使用。如果尚未配置任何告警渠道，系统不会发送通知，请求可能会无人察觉直至过期，因此在发放需审批的密钥前请先配置好告警渠道。

单个密钥最多同时存在 50 条等待审批的请求（批准、拒绝或过期后都会释放名额），计数在锁保护下完成，因此并发发送的请求无法绕过该上限。该锁存放在设置缓存存储（settings cache store）中，必须使用所有服务器共享的存储：redis 或 database（file 仅限单台主机使用；绝不要使用 array）。

已批准的请求在真正执行前会再次经过检查：密钥必须仍然存在、未过期且仍拥有相应权限范围，并且该变更本身依然可行（包括各项硬性限制）。若不满足条件，该请求会被标记为执行失败，不执行任何操作，并在页面上说明原因。超过 `shieldon.mcp.approval_minutes`（1440 分钟，即一天）仍未处理的请求会自动失效。`shieldon:prune` 会清理决定或失效超过 `shieldon.mcp.approval_retention_days`（30 天）的记录；审批决定本身仍保存在审计日志中。

## 硬性限制

在 MCP 服务器和 REST API 中，任何密钥、权限范围或审批都无法越过以下限制。密钥绝不允许封禁：

- 私有或保留地址段（RFC 1918、环回地址、链路本地地址、文档用地址及其他特殊用途地址段，涵盖 IPv4 和 IPv6）；
- `shieldon.edge.never_block` 中的地址：服务器自身地址、负载均衡器、办公室出口地址等；
- 已放行的地址，包括设置中的允许列表或已存在的放行规则；
- 受信任的爬虫，即经 DNS 验证的搜索引擎或社交媒体爬虫（`TrustedBotRule`），无论 `edge.skip_trusted_bots` 如何设置。

如果上述列表无法读取，在恢复可读之前，通过密钥发起的所有封禁都会被拒绝。此外，每个密钥每小时最多只能执行 `shieldon.api.bans_per_hour`（20）次封禁，或不超过该密钥单独设置的次数（0 到 1000；0 表示禁止封禁）；超出后，在该小时结束前发起的封禁都会被拒绝（REST API 会返回 429 状态码和 `Retry-After` 响应头）。`dry_run` 不计入次数。开启审批时，每次提交封禁请求就会计入次数，无论其后续是被批准、拒绝还是过期：该限制同样约束代理可以提议的封禁数量。而在面板中人工操作的管理员不受这些限制约束：他们能清楚看到自己封禁的对象。

`check_ip` 会提前告诉代理某个地址是否受保护（`never_banned_by_keys`），因此代理无需盲目尝试。

## 审计日志

通过 MCP 服务器执行的每一项变更都会作为通过密钥进行的操作记录在[审计日志](admin-panel.md)中（包含密钥的公开 ID、名称和所属账户）：包括封禁、解封或同步操作本身、每次审批请求（`approvals.request`），以及每次被硬性限制拒绝的封禁（`rules.ban_refused`）。审批决定会记录在作出决定的操作人名下（`approvals.approve`、`approvals.reject`、`approvals.approve_failed`），且由审批触发的实际变更会注明其对应的请求来源。

## 连接客户端

该端点使用 MCP 的 Streamable HTTP 传输方式。在本机之外请务必使用 HTTPS：密钥会在请求头中传输。

**Claude Code**

```bash
claude mcp add --transport http shieldon https://example.com/shieldon/mcp \
  --header "Authorization: Bearer $SHIELDON_KEY"
```

或者写入项目的 `.mcp.json`，从环境变量中读取密钥，避免将其提交到代码仓库：

```json
{
  "mcpServers": {
    "shieldon": {
      "type": "http",
      "url": "https://example.com/shieldon/mcp",
      "headers": {
        "Authorization": "Bearer ${SHIELDON_KEY}"
      }
    }
  }
}
```

**其他客户端。** 任何支持 Streamable HTTP 并能发送自定义请求头的 MCP 客户端都采用相同方式：填写上述 URL 以及 `Authorization: Bearer shd_...`。仅支持 stdio 的客户端可以通过 `mcp-remote` 等桥接工具接入（注意通过环境变量传入请求头，且冒号后不要留空格，因为部分客户端会按空格拆分参数）：

```json
{
  "mcpServers": {
    "shieldon": {
      "command": "npx",
      "args": ["mcp-remote", "https://example.com/shieldon/mcp", "--header", "Authorization:${SHIELDON_AUTH}"],
      "env": { "SHIELDON_AUTH": "Bearer shd_..." }
    }
  }
}
```

配置完成后，你就可以这样提问，例如：“203.0.113.7 昨天为什么被拦截了？”或“查看过去一小时内被拦截的请求，并为最严重的攻击者提议封禁。”开启审批时，这些封禁请求会出现在“待审批”页面等待你批准。

## 保管好密钥

- 将密钥视同密码：存放在环境变量或密钥管理服务中，绝不要放进会提交到版本库的文件里。`shd_` 前缀可帮助密钥扫描工具及时发现泄露；在“API 密钥”页面撤销后密钥会立即失效。
- 为每个代理和每台机器分别创建密钥，这样撤销其中一个时只影响该代理，审计日志也能明确区分操作来源。
- 代理会读取不可信的文本（例如日志中的请求路径、User-Agent）；开启审批后，即使日志中混入了提示词注入内容，最多也只会提交一条由人工审核的变更提议。

## 另请参阅

- [REST API](api.md)：相同的密钥体系以及通过 HTTP 调用的对应操作。
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md#panel-api-docs-and-the-mcp-catalog)：供贡献者参考的工具目录与 API 文档构建原理。
