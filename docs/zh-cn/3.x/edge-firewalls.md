# 边缘防火墙

[全部文档](README.md)

Shieldon 负责判定应当封禁哪些客户端；而边缘防火墙（Cloudflare、AWS WAF、Google Cloud Armor、Azure WAF）可以在这些客户端到达服务器之前就将它们直接拦截。本页介绍哪些封禁会被推送以及哪些绝不会推送、如何在 Laravel 和控制面板的“边缘防火墙”页面进行配置、各云厂商的配置方式与配额限制，以及如何在边缘节点之后获取客户端的真实 IP 地址。如果在 Laravel 之外使用，请参阅[不使用 Laravel](without-laravel.md)；关于同步机制的设计详情，请参阅 [EDGE.md](../../3.x/design/EDGE.md)。

- [推送内容](#推送内容)
- [永不推送的内容](#永不推送的内容)
- [同步工作原理](#同步工作原理)
- [配置方式](#配置方式)
- [边缘防火墙页面](#边缘防火墙页面)
- [提供商](#提供商)
- [边缘节点后的真实客户端 IP](#边缘节点后的真实客户端-ip)

## 推送内容

- **永久封禁与手动封禁**：所有手动封禁（无论是否带有过期时间）、从临时封禁升级而来的永久封禁，以及由某阶段请求的无过期时间的永久封禁（例如[蜜罐](honeypot.md)和[扫描器探测](scanner-probes.md)触发的封禁）。由某阶段请求的带有过期时间的封禁不会被推送：否则会导致边缘列表频繁抖动，甚至可能把手动封禁挤出数量上限。
- **临时封禁保留在应用层处理。** 防火墙会对这类访客发起质询，完成验证码即可解除封禁——如果在边缘节点直接丢弃连接，客户端将永远无法看到并完成验证码。
- **优先保留手动封禁，其次是最新的封禁，直至达到上限**（`SHIELDON_EDGE_MAX_ENTRIES`，默认 1,000），从而确保自动封禁绝不会挤掉手动封禁。超出上限的较早封禁仍保留在应用防火墙中，应用层依然会拒绝它们。请将该上限保持在对应[提供商](#提供商)的配额限制之内。

## 永不推送的内容

如果某条目与以下任意地址或网段存在重叠，绝不会被推送至边缘防火墙：

- 特殊用途网段：私有地址、回环地址、链路本地地址、CGNAT、文档专用地址、基准测试地址、组播地址及保留地址空间；
- `shieldon.edge.never_block`：你列出的地址和网段，例如服务器自身地址、负载均衡器以及办公室 IP；
- 当前生效的 IP 白名单（包括面板设置和配置文件中的白名单）；
- 经 `TrustedBotRule` 验证的合法爬虫（`edge.skip_trusted_bots`，默认开启）。

## 同步工作原理

每次同步都会读取提供商当前的列表，与应封禁列表比对，并仅应用差异部分，因此解除封禁或已过期的规则会自动从边缘列表移除，而某次失败、服务商故障或人工修改导致的偏差也会在下一次同步时被自动修正。Shieldon 会移除一切不是由它写入的条目，因此**请为 Shieldon 分配一个专用的独立列表**，并由一条 WAF 规则进行拦截。边缘服务商出现故障时绝不会拖慢业务请求：此过程没有任何操作运行在请求路径上，也不依赖任何云厂商 SDK。

## 配置方式

既可以在控制面板的[边缘防火墙页面](#边缘防火墙页面)进行配置（启用提供商、填写字段、“Test connection”、“Sync now”），也可以在 `.env` 中指定提供商及其凭据：

```dotenv
SHIELDON_EDGE_DRIVERS=cloudflare           # 或 "cloudflare,aws"（支持 cloudflare、aws、google 或 gcp、azure）；留空则关闭同步
SHIELDON_EDGE_MAX_ENTRIES=1000
SHIELDON_EDGE_DRY_RUN=false

SHIELDON_EDGE_CLOUDFLARE_API_TOKEN=...
SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID=...
SHIELDON_EDGE_CLOUDFLARE_LIST_ID=...
```

其他提供商的环境变量命名遵循相同规律（`SHIELDON_EDGE_AWS_*`、`SHIELDON_EDGE_GOOGLE_*`、`SHIELDON_EDGE_AZURE_*`），与[提供商](#提供商)一节中的字段一一对应：例如 `shieldon.edge.providers.aws.region` 对应 `SHIELDON_EDGE_AWS_REGION`。`config/shieldon.php` 中列出了所有配置键。如果某个提供商无法实例化，系统会指明出错的具体配置键（例如 `shieldon.edge.providers.cloudflare.list_id`），而其他提供商仍可正常同步。`never_block` 接受单个 IP 地址和 CIDR 网段。

检查配置，然后预览同步将要进行的更改：

```bash
php artisan shieldon:doctor --edge          # 向每个提供商查询其当前列表
php artisan shieldon:edge-sync --dry-run    # 查看同步将产生的变更
```

`--edge` 可以在不修改任何内容的前提下验证凭据和权限；`doctor` 还会检查每个已启用的提供商是否能正常构建、排除项、条目上限、演练模式（dry run）、队列以及最近一次运行状态。

接着配置定时任务，所有服务器只需执行一次：

```php
// routes/console.php
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer(); // 配合可信代理预设使用
```

`onOneServer()` 需要所有服务器共享一个默认缓存存储；请参阅[多服务器运行](several-servers.md)。

### 同步命令与队列同步

- `php artisan shieldon:edge-sync [--dry-run]` 会协调所有已列出的提供商，为每个提供商输出一行摘要（`+added -removed`、保留数、排除数、超出上限数；加上 `-v` 可列出具体变更），当任意提供商失败时以退出码 1 结束。
- 在启用 `edge.sync_on_change`（默认开启）时，发生永久封禁、解除永久封禁、加入白名单、修改面板设置中的白名单（`rules.ip.allow`）、封禁升级或清理移除规则后，都会在 `edge.delay` 秒（10 秒）后将一次同步任务推入队列；短时间内爆发的多次封禁只会入队一个任务。该任务不会重试，因为定时调度会负责最终收敛。如果队列服务不可用，异常会被上报给异常处理器，但绝不会导致触发封禁的请求失败。请务必运行队列 Worker：如果使用 `sync` 队列连接，触发封禁的请求将不得不等待提供商接口响应。
- 命令行任务和队列任务共用同一个缓存锁（`edge.lock_store`，超时 30 分钟），因此绝不会同时运行（在多台服务器上，仅当 `lock_store` 为所有服务器共享的存储时有效，如 redis、memcached、database 或 dynamodb；若为 file 或 array，`shieldon:doctor` 会发出警告）。遇到锁被占用时，命令行会跳过本次运行（退出码 0），而队列任务会在 30 秒后重新入队一个新任务（除非在此期间已有封禁入队了新任务）。
- 开启 `edge.dry_run` 后，每次运行都只会报告将进行的更改，效果与 `--dry-run` 相同。
- 对各提供商的请求均通过 Laravel 的 HTTP 客户端发出（因此测试中可以使用 `Http::fake()`），不跟随重定向，超时时间为 `edge.timeout` 秒（10 秒）。
- 每次实际同步都会记录到数据库（`shieldon_edge_syncs`、`shieldon_edge_entries`；演练模式不会记录）。控制面板的仪表盘会展示每个提供商的最后一次运行情况，Rules 页面上的每条永久封禁也会标注它是否已同步到边缘、部分同步、等待下次同步，或被排除在边缘之外及原因（例如命中排除列表，或提供商不支持该地址类型，如未配置 AWS IPv6 集合时的 IPv6 封禁）。`GET {panel.path}/api/edge` 返回相同的信息。

## 边缘防火墙页面

![边缘防火墙页面：包含概览和各个提供商的标签页、显示 Cloudflare 和 AWS 已同步并附带其已封禁地址链接的同步状态表，以及边缘网络网段表。](../../images/panel-edge.png)

控制面板的 **Edge firewalls** 页面（需要 `edge:view` 权限查看，`settings:update` 权限保存）无需重新部署即可配置相同的选项：各个提供商的开关（`edge.drivers`）、`dry_run`、`sync_on_change`、`skip_trusted_bots`、`max_entries`、`never_block`，以及各个提供商的每个字段（`edge.providers.<provider>.<field>`）。`delay`、`timeout`、`lock_store` 和 `queue` 仅从配置文件读取。其规则与 Settings 页面一致：

- 在页面中保存的值将从下一次同步开始覆盖 `config/shieldon.php` 和 `.env` 中的配置，无需重新部署；点击“Use config value”则会清除数据库中的覆盖值并恢复使用配置中的值。每个字段都会标注其当前值的来源。开启 `sync_on_change` 时，保存更改本身就会触发一次同步入队。
- 如果某个提供商无法实例化（缺少字段或格式错误），系统会拒绝开启它，并在对应字段旁显示错误信息。
- 凭据字段（`cloudflare.api_token`、`aws.secret_access_key`、`aws.session_token`、`google.credentials`、`azure.client_secret`）为只写字段：仅使用 `APP_KEY` 加密后存储，绝不会回传给浏览器，也不会写入日志或任何提示消息中。查看凭据是否已设置及其来源需要 `edge_credentials:view` 权限；修改凭据需要 `edge_credentials:update` 权限及近期的[密码确认](panel-accounts.md)。页面提供“Enter or Replace”（输入或替换）、“Clear”（清空，即使 `.env` 中有配置也不再使用凭据）和“Use config value”（使用配置值）。Google 密钥必须直接填入 JSON 内容本身（粘贴或从文件加载）；密钥文件路径只能从 `config/shieldon.php` 读取，以确保控制面板无法诱导服务器读取本地文件。
- 轮换 `APP_KEY` 后，除非将旧密钥列入 `APP_PREVIOUS_KEYS`，否则已保存的凭据将无法解密：受影响的提供商会提示“stored encrypted with another key”，`shieldon:doctor` 也会列出需要重新输入的配置项。
- **Test connection**（`edge:test` 权限，每分钟限 10 次）会使用当前保存的设置构建提供商实例（无论该提供商是否已启用）并读取其列表：成功时返回当前持有的条目数，失败时返回脱敏后的安全提示信息。**Sync now**（`edge:sync` 权限，每分钟限 6 次）会像触发封禁一样立即将同步任务入队，同样受 `dry_run` 和锁的约束；在 `sync` 队列连接下会在页面收到响应前同步执行完毕。
- 可信代理预设（`shieldon.trusted_proxies.preset`）在此页面以只读方式展示：每个进程仅读取一次该配置，且配置错误的边缘预设会导致所有访客都被识别为边缘节点自身的 IP。

该页面上的所有变更都会记录在[审计日志](admin-panel.md)中。

### 各个提供商持有的地址

![Cloudflare 封禁的地址列表：显示反映当前列表的同步时间、用于封禁并推送地址的表单、标记为下次同步移除的已持有条目及前往规则页面的链接，以及等待中和已排除封禁的标签页。](../../images/panel-edge-blocklist.png)

同步状态表中的“View addresses”会针对每个已启用的提供商，展示其最近一次同步后所持有的条目。数据直接从已记录的同步结果读取，在服务端完成搜索和分页，绝不会向云提供商实时拉取，因此即使提供商持有数万条记录也不会一次性传输。条目按地址的文本顺序排列（顺序固定以保证分页稳定，但 IPv4 和 IPv6 会交错排列）；搜索支持部分地址匹配，如果输入完整地址，会先规范化格式（例如搜索 `2001:0DB8::1` 可匹配 `2001:db8::1/128`）。页面包含三个标签页：

- **Held**：截至页面所示同步时间时提供商持有的条目，每条均附带其对应的永久封禁规则（封禁原因、起始时间及 Rules 页面链接）以及下一次同步的处理方式：保留，或“Removed at next sync”并附带原因（不再存在永久封禁、命中 `never_block` 等排除规则，或超出数量上限）。
- **Waiting**：提供商尚未持有的永久封禁。
- **Kept off**：下一次同步将跳过的永久封禁，并标注命中的排除条件。

本地的永久封禁始终是同步内容的唯一数据源，因此在这里执行的操作都会直接修改本地规则：

- **Add address**（`edge:create` 权限）会与 Rules 页面一样对某个地址执行永久封禁。由于规则只存储单个 IP 地址，因此会拒绝网段输入（如需从边缘排除某个网段，请使用 `never_block`）；如果该地址已有规则则会返回 409，需要前往 Rules 页面修改。
- **Remove**（`edge:delete` 权限）支持单个或最多批量选择 100 条记录，操作前会先询问处理方式：解除封禁（并像在 Rules 页面一样重置过滤器计数），或者保留站点上的封禁但将这些地址加入 `never_block`。选择后者时，运行时配置会保存包含配置文件原有条目在内的完整生效列表，因此后续在 `config/shieldon.php` 中对 `never_block` 所做的修改，只有在面板中点击“Use config value”后才会生效；确认对话框中会明确提示这一点。

上述两项操作都会写入数据库、派发常规事件（`IpBanned`、`IpUnbanned`、`SettingsUpdated`）、记入审计日志，并在 `sync_on_change` 开启时入队一次同步；在同步完成前，对应条目会显示为等待中或“Removed at next sync”。这些变更操作每分钟限制为 30 次。

### 边缘网络网段

**Edge network ranges** 卡片展示了各个[可信代理预设](#边缘节点后的真实客户端-ip)所信任的网段，即所有服务器实际读取的数据（数据库中的副本，或 Shieldon 内置的网段）：包括当前使用的预设、来源（内置、某日刷新或某日由管理员编辑，并附带来源 URL）、IPv4 和 IPv6 网段数量，以及当存储副本无法使用时给出的原因。每个边缘的列表均支持搜索和分页、检测某个地址是否位于网段内，以及编辑数据库中的副本：

- **Add ranges**（`edge:create` 权限）：除了需符合各提供商列表的掩码宽度限制（禁止 `0.0.0.0/0` 及比边缘自身网段更宽泛的掩码）外，私有、回环、文档及其他特殊用途网段也会被拒绝，因为没有任何边缘节点会从这些地址发起连接，信任它们将导致任何人都可伪造客户端 IP。你自己的负载均衡器应当配置在 `shieldon.trusted_proxies.proxies` 中。
- **Remove**（`edge:delete` 权限）操作前会先确认，且至少必须保留一个网段。
- **Refresh**（`edge:update` 权限，每分钟限 6 次）会拉取 Cloudflare 或 AWS 公开发布的网段列表（Azure 的文件地址每周变动：请使用 `shieldon:edge-ranges azure --file`；Google 未发布机器可读的列表）。
- **Reset**（`edge:update` 权限）会删除数据库中的副本，恢复使用内置网段；只要存在数据库副本（包括无法读取的损坏副本），都会提供该按钮以便从面板中清理损坏的数据。

编辑操作基于当前生效的网段进行并整体保存，同时标记日期。刷新操作会直接用提供商的列表覆盖当前列表（包括此前的手动编辑），页面上也会对此作出提示。所有变更都会写入数据库以及设置缓存存储，因此无需重新部署，所有服务器都会在一分钟内生效。添加、移除和重置操作每分钟限制为 30 次。

## 提供商

提供商名称分别为 `cloudflare`、`aws`、`google`（或 `gcp`）和 `azure`。以下各节列出最小权限配置步骤、所需字段以及控制 `max_entries` 时需注意的限额。各驱动与提供商 API 交互的详细实现见 [EDGE.md](../../3.x/design/EDGE.md#how-each-driver-talks-to-its-provider)。

### Cloudflare

一个账号级别的 **IP list**，配合每个需要拦截客户端的域名（Zone）上的一条 **WAF custom rule** 使用。

1. 在账号下创建一个 IP 类型的自定义列表（Manage Account > Configurations > Lists），例如命名为 `shieldon_bans`。请勿将它用于任何其他用途：同步会移除所有非 Shieldon 写入的条目。
2. 为该域名添加一条 WAF 自定义规则，表达式为 `ip.src in $shieldon_bans`，动作为 Block（参见 [using lists in expressions](https://developers.cloudflare.com/waf/tools/lists/use-in-expressions/)）。
3. 创建一个仅具有该账号 **Account Filter Lists Edit** 权限的 API 令牌（参见 [permissions of the items endpoints](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/list/)）。
4. 配置 `cloudflare_api_token`、`cloudflare_account_id` 和 `cloudflare_list_id`（`SHIELDON_EDGE_CLOUDFLARE_*`；两个 ID 均为 32 位十六进制字符串；列表 ID 可在控制台的列表 URL 中或通过 `GET /accounts/{account_id}/rules/lists` 获取）。

限额说明（[custom lists](https://developers.cloudflare.com/waf/tools/lists/custom-lists/)、[availability](https://developers.cloudflare.com/waf/tools/lists/#availability)、[Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/)）：

- IP 列表支持 `/8` 到 `/32` 的 IPv4 地址和网段，以及 `/12` 到 `/128` 的 IPv6 地址和网段；更宽泛的网段会被拒绝。
- 所有自定义列表的总条目数上限：Free、Pro 和 Business 套餐为 10,000，Enterprise 套餐为 500,000；Free 套餐仅允许 1 个自定义列表。请将 `max_entries` 设为低于套餐上限减去其他列表已占用的条目数。
- 每 12 小时最多支持 1,000,000 次条目变更，以及最多 30,000 次修改条目的 API 请求。每个批次对应一次请求，因此请保持较大的批处理大小：使用默认值 1000 且每 5 分钟同步一次时，远不会触及上述限制；但如果把批处理大小设为 1，则可能触及请求次数上限。
- Cloudflare 文档未注明单次请求的最大条目数；批处理大小（默认 1000，最大 10,000）是驱动自身的设定。

### AWS WAF

两个 **IP sets**，一个 `IPV4` 和一个 `IPV6`（每个 IP set 只能存放一种地址版本），分别由 Web ACL 中 Block 规则里的 IP set 引用语句引用。一个驱动会同时管理这两个集合，以确保没有封禁被标记为不支持；如果只提供其中一个集合，另一版本的封禁会被标记为 `unsupported` 而跳过。

1. 在 Web ACL 所在的区域创建两个空 IP set（对于 CloudFront，作用域为 `CLOUDFRONT`，位于 `us-east-1`），例如 `shieldon-v4`（IPv4）和 `shieldon-v6`（IPv6）。请勿将它们用于其他用途。
2. 在 Web ACL 中添加规则：针对每个集合使用“IP set”匹配条件，动作为 Block（或用一条包含 OR 语句的规则同时匹配两个集合）。
3. 为同步创建一个 IAM 身份，仅授予以下策略（两个 ARN 可在各自 IP set 的页面找到）：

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

   当 `aws_scope` 为 `CLOUDFRONT` 时，集合为全局资源，其 ARN 格式为 `arn:aws:wafv2:us-east-1:123456789012:global/ipset/shieldon-v4/...`（参见 [actions, resources and condition keys for AWS WAF V2](https://docs.aws.amazon.com/service-authorization/latest/reference/list_awswafv2.html)）。
4. 配置 `aws_access_key_id`、`aws_secret_access_key`、`aws_region`、`aws_ipv4_set_name` 与 `aws_ipv4_set_id`、`aws_ipv6_set_name` 与 `aws_ipv6_set_id`，以及 `aws_scope`（默认为 `REGIONAL`，或设为 `CLOUDFRONT`）（`SHIELDON_EDGE_AWS_*`）。如果使用临时凭据，还需配置 `aws_session_token`；由于临时凭据会过期，运行同步的环境必须负责刷新它们。

支持商业区及 GovCloud（`us-gov-*`）区域（参见 [AWS WAF endpoints](https://docs.aws.amazon.com/general/latest/gr/waf.html)）；中国区（`cn-*`）及隔离区（`*-iso*-*`）会被作为 `aws_region` 配置错误拒绝。地址以 CIDR 表示法发送（例如 `192.0.2.44/32`）；除 `/0` 外的任意网段均可接受。

限额说明（[AWS WAF quotas](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)）：每个 IP set 固定最多容纳 10,000 个 CIDR 格式的地址（驱动拒绝写入更多条目，因此请将 `max_entries` 控制在每个版本 10,000 以内）；默认每个账号每个区域最多 100 个 IP set；每个账号每个区域对 Update 操作限制每秒 1 次调用、对 Get 操作限制每秒 5 次调用，使用默认及最大批处理大小 10,000 可以稳妥保持在该限制之内。

### Google Cloud Armor

Cloud Armor 的单条安全策略规则只能容纳 10 个网段（[quotas](https://docs.cloud.google.com/armor/quotas)），因此封禁条目会写入 Network Security 的 **address groups**，并由一条拒绝规则引用。地址组在创建时即固定为 IPv4 或 IPv6 及固定容量（[overview](https://docs.cloud.google.com/armor/docs/address-groups-overview)），因此驱动维护两个地址组，每个版本一个（也可以省略其中一个）。地址组需要 **Cloud Armor Enterprise**，且仅适用于全局后端安全策略（global backend security policies）。驱动使用服务账号的密钥进行签名认证，需要安装 PHP 的 openssl 扩展。

配置步骤（[configure address groups](https://docs.cloud.google.com/armor/docs/address-groups-using)）：

1. 启用 Network Security API（`networksecurity.googleapis.com`）。
2. 创建地址组，例如：

   ```sh
   gcloud network-security address-groups create shieldon-v4 \
       --location global --type IPv4 --capacity 10000 --purpose CLOUD_ARMOR
   gcloud network-security address-groups create shieldon-v6 \
       --location global --type IPv6 --capacity 10000 --purpose CLOUD_ARMOR
   ```

3. 在后端安全策略中添加一条拒绝规则，表达式为 `evaluateAddressGroup('shieldon-v4', origin.ip) || evaluateAddressGroup('shieldon-v6', origin.ip)`。
4. 创建一个服务账号并生成 JSON 密钥，在项目级别为其授予一个自定义角色，仅包含 `networksecurity.addressGroups.get`、`networksecurity.addressGroups.update` 和 `networksecurity.operations.get` 权限（即 [get](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/get)、[addItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/addItems) 和 [removeItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/removeItems) 文档列出的权限，加上读取它们所启动操作的权限）。预定义的 Compute Network Admin 角色同样可用，但权限范围过大。
5. 配置 `google_credentials`（JSON 密钥内容本身，或存放该密钥的文件路径，且仅限运行同步的用户可读）、`google_ipv4_group` 和/或 `google_ipv6_group`，以及可选的 `google_project_id`（默认取自密钥中的 `project_id`）和 `google_location`（默认 `global`）（`SHIELDON_EDGE_GOOGLE_*`）。

限额说明（[quotas](https://docs.cloud.google.com/armor/quotas)）：每个地址组最多容纳创建时设定的容量，上限为 150,000 个 IPv4 或 50,000 个 IPv6 网段；单次调用最多修改 50,000 个 IPv4 或 20,000 个 IPv6 网段，因此批处理大小（默认 1000）最大为 20,000。所有项目级地址组的总容量还会计入项目及组织配额，且每个 IPv6 网段按 3 倍计算。请将 `max_entries` 保持在地址组容量之内；超出时 Google 会拒绝修改并在同步结果中报错。

### Azure WAF

在 **Front Door** 或 **Application Gateway** WAF 策略中创建带有 `IPMatch` 条件的自定义规则。驱动会管理名为 `{prefix}1`、`{prefix}2`、……（默认 `ShieldonBans1`、……）、优先级从 `azure_first_priority` 递增的规则（默认 90 到 99），并完整保留策略中的其他规则和设置。每条规则最多容纳 600 个网段，因此封禁条目会按需拆分到多条规则中，最多不超过 `azure_max_rules` 条（默认 10 条）。

1. 创建（或选择）关联到 Front Door 终结点或 Application Gateway 的 WAF 策略。请确保优先级 `azure_first_priority` 到 `azure_first_priority + azure_max_rules - 1` 空闲：如果其中任意优先级已被其他规则占用，同步会拒绝运行。
2. 在 Entra ID 中注册应用，为其创建客户端密钥，并在该策略作用域下为其服务主体授予仅包含以下权限的自定义角色：
   - Front Door：`Microsoft.Network/frontDoorWebApplicationFirewallPolicies/read` 与 `/write`；
   - Application Gateway：`Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies/read` 与 `/write`
   （参见 [networking permissions](https://learn.microsoft.com/en-us/azure/role-based-access-control/permissions/networking)）。
3. 配置 `azure_tenant_id`、`azure_client_id`、`azure_client_secret`、`azure_subscription_id`、`azure_resource_group`、`azure_policy_name`、`azure_policy_type`（默认为 `front_door`，或设为 `application_gateway`），以及可选的 `azure_rule_prefix`、`azure_first_priority`、`azure_max_rules`、`azure_values_per_rule`、`azure_match_variable` 和 `azure_ipv6`（见下文）（`SHIELDON_EDGE_AZURE_*`；`config/shieldon.php` 列出了所有从 `.env` 读取的键）。

规则比对的地址字段：

- Front Door 提供 `SocketAddr`（连接到 Front Door 的地址）和 `RemoteAddr`（原始客户端地址，通常来自客户端可自行伪造的 `X-Forwarded-For`，见 [IP restriction rules](https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction)）。`SocketAddr` 是 TCP 对端地址，Front Door 会通过 `X-Azure-SocketIP` 将其传递到后端并追加为 `X-Forwarded-For` 的最右侧条目；而 `RemoteAddr` 对应 `X-Azure-ClientIP`，微软明确指出该字段“can be arbitrarily overwritten by a user（可被用户任意覆写）”（见 [Front Door HTTP headers](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)）。驱动默认使用 `SocketAddr`，这是被封禁客户端无法篡改的地址。`azure_match_variable` 必须与 Shieldon 读取客户端 IP 的请求头保持一致：使用 `SocketAddr` 时，应读取 `X-Azure-SocketIP`（或 `X-Forwarded-For` 的最右侧条目），切勿读取 `X-Azure-ClientIP`，否则会导致 Shieldon 封禁客户端伪造的地址，而边缘规则却在比对真实连接地址（伪造的 `X-Forwarded-For` 甚至可能导致他人的地址被封禁）。`azure` 可信代理预设正是读取 `X-Azure-SocketIP`。仅当 Front Door 前面还有另一层可信代理且 Shieldon 读取其转发的地址时，才应设为 `RemoteAddr`。
- Application Gateway 规则比对的是连接的对端地址 `RemoteAddr`，且其 `IPMatch` 仅支持 IPv4（[custom rules](https://learn.microsoft.com/en-us/azure/web-application-firewall/ag/custom-waf-rules-overview)）；IPv6 封禁会被标记为 `unsupported` 而跳过。
- Front Door 文档未说明 `IPMatch` 是否支持 IPv6，因此除非开启 `azure_ipv6`，否则 IPv6 封禁在 Front Door 中同样会被跳过；请在开启前先在你的策略上测试，因为一次被拒绝的写入会导致 IPv4 封禁也同步失败。

限额说明（[Front Door](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-front-door-standard-and-premium-service-limits)、[Application Gateway](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-application-gateway-limits)）：两者每个策略均支持最多 100 条自定义规则（与你自己的规则共享）；每条自定义规则（Front Door 经典版）或每个匹配条件（Front Door Standard 与 Premium）最多 600 个 IP 网段；Application Gateway 每个匹配条件最多 540 个 IP 网段，在 CRS 3.2 或 DRS 下为 600 个。`azure_values_per_rule` 在 Front Door 上默认为 600，在 Application Gateway 上默认为 540（最高 600），Application Gateway 的规则优先级范围为 1 到 100。驱动拒绝写入超过 `azure_max_rules × azure_values_per_rule` 的条目数（默认 6,000 或 5,400）；请将 `max_entries` 控制在该范围以内。

## 边缘节点后的真实客户端 IP

在边缘节点后方，直接连入服务器的 TCP 连接来自边缘节点本身：如果不做处理，所有封禁都会落在边缘节点的 IP 上。将 `SHIELDON_TRUSTED_PROXY_PRESET`（`shieldon.trusted_proxies.preset`）设为对应的边缘服务商，Shieldon 就会在连接确实来自该边缘节点公开网段（或 `shieldon.trusted_proxies.proxies` 中列出的代理）时，从边缘请求头中或从右向左遍历 `X-Forwarded-For` 读取真实客户端 IP。同一时间只能启用一个预设，因为不同边缘服务商使用的请求头不同。

| 预设 | 请求头 | 信任的网段 | 来源 |
|---|---|---|---|
| `cloudflare` | `CF-Connecting-IP` | Cloudflare 的 IP 网段 | [HTTP headers](https://developers.cloudflare.com/fundamentals/reference/http-headers/)、[IP list API](https://developers.cloudflare.com/api/resources/ips/methods/list/) |
| `aws` | `X-Forwarded-For` | CloudFront 面向源站的服务器（`CLOUDFRONT_ORIGIN_FACING`） | [Custom origin behaviour](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/RequestAndResponseBehaviorCustomOrigin.html)、[ip-ranges.json syntax](https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-syntax.html) |
| `google`（或 `gcp`） | `X-Forwarded-For`（扣除负载均衡器自身地址） | `130.211.0.0/22`、`35.191.0.0/16`、`2600:2d00:1:1::/64` | [External Application Load Balancer](https://docs.cloud.google.com/load-balancing/docs/https) |
| `azure` | `X-Azure-SocketIP` | `AzureFrontDoor.Backend` 服务标签 | [Front Door headers](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)、[origin security](https://learn.microsoft.com/en-us/azure/frontdoor/origin-security)、[service tags download](https://www.microsoft.com/download/details.aspx?id=56519) |

- Google 负载均衡器会在 `X-Forwarded-For` 末尾追加 `client, load-balancer`，因此该预设会在每次经过来自 Google 网段的跳点后跳过一个条目，且仅在该情况下跳过；位于 PHP 前方的自有反向代理不会导致客户端 IP 偏移。
- `X-Azure-SocketIP` 是 Front Door `SocketAddr` 规则所比对的地址；客户端可自由伪造的 `X-Azure-ClientIP` 绝不会被读取。
- AWS Application Load Balancer 没有公开网段：请将其子网添加到 `proxies` 中。如果同时位于 CloudFront 和 ALB 之后，预设会同时信任两者。
- 边缘网段随 Shieldon 一同发布，并附带其发布日期。`php artisan shieldon:edge-ranges [preset]` 可拉取 Cloudflare 和 AWS 的最新列表（Azure 的服务标签文件因微软将其放在下载页背后，需通过 `--file` 读取），并将其存入数据库（`shieldon_files` 表的一行记录），存入后将优先于内置数据生效。所有服务器共用同一份数据库副本，因此每周只需在一台服务器上运行一次即可。处理请求时会从设置缓存存储读取该副本（未命中时读表，之后每隔 `cache_ttl` 刷新一次），而执行刷新操作会立即写入缓存；常驻进程 Worker（如 Octane）最多每分钟从缓存重读一次。处理请求期间绝不会发起网络拉取。Google 仅以正文文本形式记录其网段，因此会随 Shieldon 版本更新而更新。
- 当当前使用的网段已超过 90 天未更新，或数据库中存储的副本无法读取或使用时，`shieldon:doctor` 会发出警告。控制面板会展示同一份副本并允许编辑（[边缘网络网段](#边缘网络网段)）；后续执行刷新会覆盖这些手动编辑。

以上配置仅作用于 Shieldon 自身的 `Visitor`。Laravel 的 `TrustProxies` 和 `Request::ip()` 不受其影响，因此仍需为应用其余部分单独配置它们（例如对于 Cloudflare，信任其网段并读取 `CF-Connecting-IP`，或使用相应扩展包）。如果边缘节点和 PHP 之间还存在负载均衡器，请参阅[多服务器运行](several-servers.md)。

## 另请参阅

- [fail2ban](fail2ban.md)：在无边缘节点、由访客直连的单台服务器上进行封禁。
- [EDGE.md](../../3.x/design/EDGE.md)：供贡献者参考的同步设计文档。
- [Artisan 命令](artisan.md)：`shieldon:edge-sync`、`shieldon:edge-ranges`、`shieldon:doctor --edge`。
