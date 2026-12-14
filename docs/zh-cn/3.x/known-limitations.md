# 已知限制

[全部文档](README.md)

在使用 Shieldon 3.x 之前需要了解的功能边界与设计权衡。

- **封禁按地址粒度，计数按网段粒度。** 临时封禁与封禁升级是针对单个 IP 地址生效的，而过滤器则是按 `/64` 网段（`shieldon.ipv6_prefix`）对 IPv6 客户端进行计数。在同一 `/64` 内轮换地址的客户端由于共享计数值，会立即再次触发过滤器，但每个新地址都会得到各自的临时封禁。如果把封禁也绑定到整个网段，就会误伤共用该网段的所有用户；将 `/64` 网段永久封禁作为默认行为过于激进。
- **防火墙采用故障关闭（fail-closed）策略。** 如果数据库不可用，经过中间件的请求会直接失败，而不会在未受检查的情况下放行（请参阅[安装](installation.md)）。
- **DNS 查询会阻塞 Worker。** 可信爬虫规则和 rDNS 规则在解析器返回结果前会阻塞当前 Worker。`config/shieldon.php` 中说明了用于限制其影响的配额与缓存配置；请将系统 DNS 解析器的超时时间保持在较短水平（例如在 `/etc/resolv.conf` 中设置 `options timeout:1 attempts:1`，或使用本地缓存解析器）。
- **MySQL 的 upsert 使用了 `VALUES(column)` 语法**，该语法自 MySQL 8.0.20 起已被弃用，但目前仍受支持，因此可同时兼容 MariaDB 与 MySQL 5.7。
- **在面板中构建的组件**无法读取查询字符串（query string）或请求体（`Visitor` 对象不包含这两者）。
- **流水线仅支持通过面板管理。** REST API 和 MCP 服务器目前尚不支持读取或修改流水线：请通过[规则组件](rule-components.md)页面或 `shieldon:pipeline` 命令进行管理。
- **Shieldon 绝不会修改服务器自身的防火墙。** PHP 不应以 root 权限运行，因此系统在设计上不会触碰 nftables 和 iptables。如需在 PHP 运行之前就丢弃被封禁的客户端，请使用[边缘防火墙](edge-firewalls.md)，或者在访客直连的单台服务器上使用 [fail2ban](fail2ban.md)。

## 另请参阅

- [CHANGELOG.md](../../../CHANGELOG.md)。
