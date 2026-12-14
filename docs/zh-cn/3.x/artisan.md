# Artisan 命令与门面

[全部文档](README.md)

管理面板能做的所有事情，也都可以直接在服务器上完成。本页列出 Shieldon 的 Artisan 命令、供你自己在代码中使用的 `Shieldon` 门面（Facade），以及 Shieldon 派发的事件。

## 命令

| 命令 | |
|---|---|
| `shieldon:install [--force]` | 发布配置文件和面板文件；提示是否运行数据库迁移以及创建第一个所有者账户。`--force` 会覆盖之前发布过的配置文件。 |
| `shieldon:admin {task} [username]` | 管理面板账户：`create`、`password`、`delete`、`list`、`reset-2fa`。请参阅[面板账户](panel-accounts.md)。 |
| `shieldon:doctor [--edge]` | 检查安装配置状态；`--edge` 还会向每个边缘防火墙服务商拉取其列表。面板的系统状态页面运行相同的检查。 |
| `shieldon:ban {ip} [--seconds=]` | 封禁某个地址，可设为永久或临时封禁。验证码无法解除该封禁。 |
| `shieldon:unban {ip} [--keep-counters]` | 解除封禁并重置该地址的计数（`--keep-counters` 会保留计数，因此仍超出限制的客户端会继续被要求验证）。 |
| `shieldon:list [--type=] [--limit=] [--page=]` | 按最新优先列出已保存的放行与封禁规则（`--type`：`allow`、`deny` 或 `temporary_deny`；每页 50 条）。 |
| `shieldon:prune [--log-days=] [--audit-days=]` | 删除过期规则、旧防火墙日志、旧审计日志条目以及旧的审批请求；建议每日定时运行。 |
| `shieldon:migrate-config {path} [--dry-run]` | 将 2.x 版本的 `config.json` 转换为新版设置。请参阅 [UPGRADE.md](../../../UPGRADE.md)。 |
| `shieldon:honeypot [generate\|list\|check] [--count=] [--keyword=*] [--force] [--json]` | 生成蜜罐陷阱文件、列出陷阱（`--json`：输出路径列表，供不使用 Vite 的构建流程使用），或检查是否没有任何路由会响应陷阱路径。请参阅[蜜罐](honeypot.md)。 |
| `shieldon:pipeline [--reset] [--force]` | 打印当前生效的检查顺序以及在“规则组件”页面切换过的阶段；`--reset` 在确认后将其恢复为 `shieldon.stages` 的配置（无终端交互时可使用 `--force`）。请参阅[规则组件](rule-components.md)。 |
| `shieldon:alert-test` | 向每个告警渠道发送测试告警并报告每个渠道的结果。请参阅[告警](alerts.md)。 |
| `shieldon:edge-sync [--dry-run]` | 将永久封禁推送至边缘防火墙；建议定期调度执行。请参阅[边缘防火墙](edge-firewalls.md)。 |
| `shieldon:edge-ranges [preset] [--file=] [--path=]` | 为受信任代理预设刷新边缘网络公布的 IP 范围，并存入所有服务器共享的数据库中；建议每周定时运行。`--file` 用于读取从服务商下载的文件（如 Azure 的服务标记文件）；`--path` 则改为将文件写入指定目录，供纯 PHP 环境使用。 |

`shieldon:admin`、`shieldon:ban`、`shieldon:unban` 和 `shieldon:pipeline --reset` 的操作都会记录在[审计日志](admin-panel.md)中。

## 门面

在代码中执行相同的操作：

```php
use Shieldon\Laravel\Facades\Shieldon;

Shieldon::ban('203.0.113.7');              // for good
Shieldon::ban('203.0.113.8', seconds: 3600);
Shieldon::allow('198.51.100.1');           // skips every later stage
Shieldon::unban('203.0.113.7');
Shieldon::rule('203.0.113.8');             // the stored rule, or null
Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
```

门面还提供 `unban($ip, resetCounters: false)`、用于带有效期放行的 `allow($ip, seconds: ...)`、`revokeAllow($ip)`、`resetCounters($ip)`、`settings()`（当前生效的设置）、`updateSettings($values, forget: [...])`（将指定配置键恢复为配置文件中的值）以及 `prune($logDays)`。

`updateSettings()` 会直接写入设置，不会对 `pipeline.*` 键执行[顺序检查](rule-components.md)；请仅通过管理面板和 `shieldon:pipeline` 修改检查顺序。

## 事件

每个动作都会通过 Laravel 的事件分发器派发事件（`Shieldon\Core\Events\IpBanned`、`VisitorBlocked`、`BanEscalated`、`CaptchaPassed` 等），你可以像监听其他事件一样监听它们。[fail2ban](fail2ban.md) 中展示了记录每次永久封禁的监听器示例。AI 代理发起审批请求时会派发 `Shieldon\Laravel\Events\ApprovalRequested`。

## 另请参阅

- [安装](installation.md)：需要运行与定时调度的命令。
- [扩展](extending.md)。
