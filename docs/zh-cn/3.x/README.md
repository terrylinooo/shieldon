# Shieldon 3.x 文档

本指南介绍如何安装、配置和运行 Shieldon 3.x——一款面向 PHP、并与 Laravel 深度集成的 Web 应用防火墙。建议先从[安装](installation.md)和[工作原理](how-it-works.md)开始阅读，其余文档可按任意顺序查阅。项目主页见 [README](../../../README.md)。

以下指南面向安装和运行 Shieldon 的用户，文件名均采用小写字母。面向贡献者的设计文档单独存放在 [design/](#供贡献者参考) 目录中，文件名采用大写字母。篇幅超过 400 行的指南会在开头列出章节目录。

## 快速入门

| 文档 | 内容概要 |
|---|---|
| [安装](installation.md) | 环境要求、安装包、数据库迁移、中间件、CDN 或负载均衡器后的客户端地址、队列工作进程、定时清理任务、首个管理面板账号以及更新 Shieldon（3.x）。 |
| [工作原理](how-it-works.md) | 核心术语、防御层级、检查管道、裁决结果、规则、过滤器与封禁机制。 |
| [配置](configuration.md) | `config/shieldon.php` 的各个配置段、运行时设置，以及访客可见页面及其多语言翻译。 |

## 防护机制

| 文档 | 内容概要 |
|---|---|
| [规则组件](rule-components.md) | 在管理面板中调整检查阶段的顺序与开关、顺序检查、无需编写代码即可创建的组件，以及试运行请求测试。 |
| [蜜罐](honeypot.md) | 隐藏在 JavaScript 中的诱饵 URL，一旦被请求即封禁请求方。 |
| [扫描器探测](scanner-probes.md) | 拒绝漏洞扫描器尝试访问的路径，并封禁持续试探的客户端。 |
| [封禁跨站发起的请求](cross-site-bans.md) | 为何默认不封禁浏览器为其他站点发起的请求，以及开启封禁的开关配置。 |
| [JavaScript Cookie](javascript-cookie.md) | 对未执行 JavaScript 的客户端发起质询，同时保持 AJAX 和 API 客户端正常运行。 |
| [验证码驱动](captcha.md) | 图片验证码、工作量证明、滑块拼图、reCAPTCHA 与 Turnstile：各自验证的内容及成本。 |

## 运维与部署

| 文档 | 内容概要 |
|---|---|
| [告警通知](alerts.md) | 通过邮件、Slack、Discord 和 Telegram 发送封禁告警，以及泛洪防护。 |
| [边缘防火墙](edge-firewalls.md) | 将永久封禁推送至 Cloudflare、AWS WAF、Google Cloud Armor 或 Azure WAF，以及在边缘节点后读取真实客户端地址。 |
| [使用 fail2ban 在服务器层封堵](fail2ban.md) | 在直接面向公网的单台服务器上丢弃被封禁地址的流量。 |
| [多服务器部署](several-servers.md) | 各类状态信息的存放位置，以及所有服务器之间必须共享的数据。 |
| [已知限制](known-limitations.md) | 使用前需要了解的权衡与限制。 |

## 管理面板与自动化

| 文档 | 内容概要 |
|---|---|
| [管理面板](admin-panel.md) | 管理面板的各个页面、审计日志、系统状态页以及自定义 Logo。 |
| [面板账号](panel-accounts.md) | 账号、角色与权限、双因素认证，以及允许应用自身用户登录面板。 |
| [REST API](api.md) | API 密钥、接口端点、错误响应、速率限制以及 OpenAPI 文档。 |
| [openapi.json](openapi.json) | REST API 的 OpenAPI 3.1 规范文档，通过自动化测试与代码保持同步。 |
| [AI 代理与 MCP](mcp.md) | MCP 服务器、可用工具、审批机制与硬性限制，以及如何连接客户端。 |
| [Artisan 命令与 Facade](artisan.md) | 全部 Artisan 命令、`Shieldon` Facade 以及相关事件。 |

## 在 Laravel 之外使用

| 文档 | 内容概要 |
|---|---|
| [扩展开发](extending.md) | 自定义检查阶段、验证码驱动及配置项。 |
| [非 Laravel 环境](without-laravel.md) | 原生 PHP 与 WordPress：前端控制器、蜜罐、扫描器探测、告警及边缘同步。 |

## 升级指南

[UPGRADE.md](../../../UPGRADE.md) 列出了相比 2.x 的变更内容以及从 2.x 迁移的步骤；[CHANGELOG.md](../../../CHANGELOG.md) 记录了每个版本的更新详情。

## 供贡献者参考

`design/` 目录中的文档是代码实现与代码评审所遵循的设计契约，普通用户无需阅读。

| 文档 | 内容概要 |
|---|---|
| [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md) | 设计目标、架构分层、请求流转、设计模式、目录结构、安全与性能基线以及测试规范。 |
| [EDGE.md](../../3.x/design/EDGE.md) | 边缘防火墙同步机制的设计，以及各驱动如何与对应服务商通信。 |
| [ROADMAP.md](../../3.x/design/ROADMAP.md) | 各阶段已完成的功能以及后续规划。 |
