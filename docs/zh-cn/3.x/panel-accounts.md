# 面板账户

[全部文档](README.md)

管理面板拥有独立于你应用自身用户的账户体系。本页介绍如何创建面板账户、登录流程、角色与权限、双因素认证、敏感操作前的二次确认，以及如何改用应用自身的用户通过 Gate 登录面板。

## 创建账户

每个面板账户都有用户名、至少 12 个字符的密码（使用 Laravel 的 `Hash` 进行哈希）、显示名称、角色以及一组权限。第一个账户必须是所有者，且只能在服务器上通过命令行创建：

```bash
php artisan shieldon:admin create admin            # asks for the password twice, hidden
printf '%s\n' "$PASSWORD" | php artisan shieldon:admin create admin --password-stdin
```

| `shieldon:admin` | |
|---|---|
| `create {username} [--name=] [--role=owner] [--password-stdin]` | 创建账户（除非 `--role` 指定为 `admin`、`operator` 或 `viewer`，否则默认为所有者）。 |
| `password {username} [--password-stdin]` | 设置新密码；该账户会在所有已登录设备上退出。 |
| `delete {username} [--force]` | 删除账户；最后一个所有者会保留。 |
| `list` | 列出所有账户及其角色、双因素认证状态和上次登录时间。 |
| `reset-2fa {username}` | 关闭某个账户的双因素认证，用于手机丢失等情况。 |

密码只通过隐藏交互提示或标准输入读取，绝不通过命令行参数传入，也绝不会回显或写入日志。创建第一个所有者之后，所有者可以在面板的“用户”页面添加其他账户。

## 登录

![登录页面：白色卡片上方为 Shieldon 标志，包含用户名、密码输入框和登录按钮。](../../images/panel-login.png)

登录页面位于 `{panel.path}/login`（`/shieldon/login`）。无论用户名是否存在，登录失败时都只会提示凭据不匹配；登录尝试会同时按“用户名 + IP 地址”和“IP 地址”进行频率限制。登录成功后会重新生成会话 ID，并将账户信息保存在 Shieldon 自己的会话键中（不会触动应用自身的 `Auth` 用户）；在空闲 `shieldon.panel.session_minutes`（默认 30 分钟，`SHIELDON_PANEL_SESSION_MINUTES`）后会话会自动过期，密码修改时也会立即失效。退出登录通过 POST 请求完成。

每次登录（无论成功与否）都会记录在[审计日志](admin-panel.md)中。

## 角色与权限

每项权限对应面板中某个区域上的一个操作：`dashboard`、`rules`、`logs`、`edge`、`edge_credentials`、`settings`、`components`、`users`、`api_keys`、`approvals`、`audit` 和 `system`，操作包括 `view`、`create`、`update`、`delete`，以及 `logs:export`、`edge:sync`、`edge:test`。选择角色会勾选其预设权限；每个账户的具体复选框仍可单独编辑，但所有者始终拥有全部权限，且只有所有者能持有 `users` 相关权限。

| 角色 | 预设权限 |
|---|---|
| 所有者（Owner） | 拥有全部权限，并且是唯一可以管理账户的角色。 |
| 管理员（Admin） | 除账户管理之外的全部权限（包括系统状态页面和审计日志）。 |
| 操作员（Operator） | 可操作规则、日志、边缘防火墙、API 密钥和待审批；可查看概览、设置、规则组件以及凭据是否已设置。 |
| 查看者（Viewer） | 可查看概览、规则、日志、边缘防火墙、设置、规则组件、待审批以及凭据是否已设置；不能做任何修改。 |

服务器会在每一次 API 调用时检查权限；面板前端只会隐藏账户无权使用的功能。边缘凭据为只写：面板只显示是否已设置，绝不显示具体内容。最后一个所有者既不能被删除，也不能被更改为其他角色。

拥有 `audit:view` 权限的账户即使没有 `users:view` 权限，也可以在审计日志中看到每个账户的角色、权限和登录 IP 地址（请参阅[审计日志](admin-panel.md)）。

![用户页面：账户列表显示每个人的角色、双因素认证状态、上次登录时间和可执行操作，以及用于设置哪些角色必须启用双因素认证的卡片。](../../images/panel-users.png)

## 双因素认证

![账户页面：当前登录账户的摘要信息、修改密码表单以及显示当前状态和设置按钮的双因素认证卡片。](../../images/panel-account.png)

在“账户”页面，每个人都可以修改自己的密码并开启双因素认证：来自验证器应用的 TOTP 验证码（RFC 6238：30 秒刷新，6 位数字），通过页面生成的二维码完成绑定，同时会生成 10 个仅显示一次的一次性恢复码。TOTP 密钥会使用你的应用密钥加密保存，恢复码以哈希形式存储，且每个验证码只能使用一次。

所有者可以在“用户”页面要求指定角色必须开启双因素认证（对应账户在输入密码后必须立即完成设置），也可以重置其他账户的双因素认证。在服务器上执行 `shieldon:admin reset-2fa` 具有相同效果。

## 确认敏感变更

修改账户或权限、修改边缘凭据或双因素认证设置、创建 API 密钥，以及执行[会放宽防火墙限制的检查流程变更](rule-components.md)时，如果距离上次验证密码（或验证码）已超过 15 分钟，系统会要求再次输入密码（或验证码）。在完成确认之前，服务器会返回 423 状态码。该机制适用于 Shieldon 自身的账户体系；在 `gate` 模式下则由你自己的应用负责（见下文）。

## 改用应用自身的用户

设置 `SHIELDON_PANEL_AUTH=gate`（`shieldon.panel.auth`）即可让你应用中已登录的用户通过 `viewShieldon` Gate 直接进入面板，不再使用 Shieldon 自己的登录页面和面板账户，从而实现单点登录。在定义该 Gate 之前，系统会拒绝所有人的访问。请在服务提供者的 `boot()` 方法中定义它：

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewShieldon', fn (User $user) => $user->is_admin);
```

通过该 Gate 的用户默认拥有除账户管理以外的所有权限。除非你为某项权限定义了名为 `shieldon:<area>:<action>` 的 Gate，否则该权限默认授予；只有定义了对应 Gate 的权限才会按其结果控制：

```php
Gate::define('shieldon:rules:delete', fn (User $user) => $user->is_security_lead);
```

在 `gate` 模式下，面板不会在敏感变更前再次询问密码（sudo 模式与双因素认证一样由应用自行负责）。如果你希望保留这一保护，可以通过 Gate 要求用户近期曾通过应用的 `password.confirm` 路由确认过密码：

```php
Gate::define('shieldon:edge_credentials:update', fn (User $user) => $user->is_admin
    && time() - session('auth.password_confirmed_at', 0) < config('auth.password_timeout', 10800));
```

如果希望未登录的访客被重定向到应用自己的登录页面而不是收到 403，请将你的认证中间件（`auth`）添加到 `shieldon.panel.middleware` 中——但仅限在 `gate` 模式下这样做；在 `shieldon` 模式下请勿添加，否则应用的登录页会挡在面板自身的登录页前面。

此时账户菜单会显示应用用户的名称（取其 `name`、`username` 或 `email`）并仅提供语言选择：账户本身、密码、双因素认证和退出登录均由应用管理，面板自身没有可退出的独立会话。“用户”和“账户”页面会关闭。由于 API 密钥、REST API、MCP 服务器和 API 文档均从属于面板自身的账户体系，因此在 `gate` 模式下这些功能均不可用。

`php artisan shieldon:doctor` 会检查当前认证模式：当尚无所有者账户时会发出警告，而在 `gate` 模式下未定义 `viewShieldon` 时则会报错失败。

## 另请参阅

- [管理面板](admin-panel.md)。
- [Artisan 命令与门面](artisan.md)：`shieldon:admin`。
