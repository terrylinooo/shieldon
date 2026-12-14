# Cuentas del panel

[Toda la documentación](README.md)

El panel de administración tiene sus propias cuentas, independientes de los usuarios de tu aplicación. Esta página cubre cómo crearlas, el inicio de sesión, los roles y permisos, la autenticación de dos factores y la confirmación solicitada antes de cambios sensibles, así como cómo permitir el acceso a los usuarios de tu propia aplicación mediante una gate.

## Creación de cuentas

Cada cuenta tiene un nombre de usuario, una contraseña de al menos 12 caracteres (cifrada con `Hash` de Laravel), un nombre para mostrar, un rol y un conjunto de permisos. La primera cuenta es de tipo Propietario (Owner) y solo puede crearse desde el servidor:

```bash
php artisan shieldon:admin create admin            # asks for the password twice, hidden
printf '%s\n' "$PASSWORD" | php artisan shieldon:admin create admin --password-stdin
```

| `shieldon:admin` | |
|---|---|
| `create {username} [--name=] [--role=owner] [--password-stdin]` | Crea una cuenta (Propietario salvo que `--role` indique `admin`, `operator` o `viewer`). |
| `password {username} [--password-stdin]` | Establece una nueva contraseña; se cierra la sesión de la cuenta en todas partes. |
| `delete {username} [--force]` | Elimina una cuenta; el último Propietario permanece. |
| `list` | Las cuentas, sus roles, segundo factor y último inicio de sesión. |
| `reset-2fa {username}` | Desactiva el segundo factor de una cuenta, en caso de pérdida del teléfono. |

Las contraseñas se leen desde un indicador oculto o desde la entrada estándar, nunca desde un argumento, y nunca se muestran en pantalla ni se registran. Después del primer Propietario, los Propietarios añaden a los demás en la página de Usuarios del panel.

## Inicio de sesión

![La página de inicio de sesión: el logotipo de Shieldon sobre una tarjeta blanca con el nombre de usuario, la contraseña y el botón Iniciar sesión.](../../images/panel-login.png)

La página de inicio de sesión está en `{panel.path}/login` (`/shieldon/login`). Un inicio de sesión fallido solo indica que las credenciales no coinciden, exista o no el nombre de usuario; los intentos se limitan por nombre de usuario y dirección, y por dirección. Al iniciar sesión se asigna un nuevo ID a la sesión, se guarda la cuenta en una clave de sesión propia de Shieldon (el usuario `Auth` de tu aplicación no se toca) y la sesión caduca tras `shieldon.panel.session_minutes` (30, `SHIELDON_PANEL_SESSION_MINUTES`) minutos de inactividad, o de inmediato cuando cambia la contraseña. Cerrar sesión es una petición POST.

Cada inicio de sesión, fallido o no, queda guardado en el [registro de auditoría](admin-panel.md).

## Roles y permisos

Cada permiso es una acción sobre un área del panel: `dashboard`, `rules`, `logs`, `edge`, `edge_credentials`, `settings`, `components`, `users`, `api_keys`, `approvals`, `audit` y `system`, con `view`, `create`, `update`, `delete`, y `logs:export`, `edge:sync`, `edge:test`. Un rol marca su preajuste; cada casilla sigue siendo editable por cuenta, salvo que un Propietario posee todos los permisos y solo los Propietarios poseen los de `users`.

| Rol | Preajuste |
|---|---|
| Owner (Propietario) | Todo, y el único rol que gestiona cuentas. |
| Admin (Administrador) | Todo excepto las cuentas (incluidos la página del sistema y el registro de auditoría). |
| Operator (Operador) | Las reglas, registros, firewalls perimetrales, claves de API y aprobaciones; ve el panel principal, los ajustes, los componentes de reglas y si las credenciales están configuradas. |
| Viewer (Lector) | Ve el panel principal, reglas, registros, firewalls perimetrales, ajustes, componentes de reglas y aprobaciones, y si las credenciales están configuradas; no modifica nada. |

El servidor comprueba el permiso en cada llamada a la API; el panel solo oculta lo que una cuenta no puede usar. Las credenciales perimetrales son de solo escritura: el panel indica si hay una configurada, nunca cuál es. El último Propietario no puede ser eliminado ni recibir otro rol.

`audit:view` muestra el rol, los permisos y las direcciones de inicio de sesión de cada cuenta (consulta [Registro de auditoría](admin-panel.md)), incluso a una cuenta sin `users:view`.

![La página de Usuarios: la tabla de cuentas con el rol de cada persona, el estado de autenticación de dos factores, el último inicio de sesión y las acciones, y la tarjeta para elegir qué roles deben usar autenticación de dos factores.](../../images/panel-users.png)

## Autenticación de dos factores

![La página de Cuenta: el resumen de la cuenta con sesión iniciada, el formulario de cambio de contraseña y la tarjeta de autenticación de dos factores con su estado actual y botón de configuración.](../../images/panel-account.png)

En la página de Cuenta cada persona puede cambiar su contraseña y activar un segundo factor: un código TOTP de una aplicación autenticadora (RFC 6238: 30 segundos, 6 dígitos), configurado desde un código QR dibujado en la página, más 10 códigos de recuperación de un solo uso mostrados una vez. Los secretos se cifran con la clave de tu aplicación, los códigos de recuperación se almacenan con hash y cada código se acepta una sola vez.

En la página de Usuarios un Propietario puede exigir un segundo factor a determinados roles (esas cuentas lo configuran justo después de su contraseña) y restablecer el de otra cuenta. `shieldon:admin reset-2fa` hace lo mismo desde el servidor.

## Confirmación de cambios sensibles

Modificar cuentas o permisos, credenciales perimetrales y segundos factores, crear una clave de API y un [cambio en el pipeline que relaje el firewall](rule-components.md) solicitan de nuevo la contraseña (o un código) cuando se introdujo por última vez hace más de 15 minutos. Hasta que se introduzca, el servidor responde 423. Esto aplica con las cuentas propias de Shieldon; en modo gate depende de tu aplicación (abajo).

## Usar los usuarios de tu aplicación en su lugar

Establece `SHIELDON_PANEL_AUTH=gate` (`shieldon.panel.auth`) para dejar entrar a los usuarios con sesión iniciada de tu aplicación a través de la gate `viewShieldon`, sin página de inicio de sesión ni cuentas propias de Shieldon, para inicio de sesión único. Hasta que definas la gate, rechaza a todo el mundo. Defínela en el método `boot()` de un proveedor de servicios:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewShieldon', fn (User $user) => $user->is_admin);
```

Quien sea admitido por la gate posee todos los permisos salvo los de cuentas. Cada permiso se concede a menos que definas una gate llamada `shieldon:<area>:<action>` para él; solo los permisos con una gate la siguen:

```php
Gate::define('shieldon:rules:delete', fn (User $user) => $user->is_security_lead);
```

En modo gate el panel no vuelve a pedir la contraseña antes de un cambio sensible (el modo sudo es el de la aplicación, al igual que el segundo factor). Para conservarlo, protege esos permisos con una gate que exija una confirmación reciente a través de la ruta `password.confirm` de tu aplicación:

```php
Gate::define('shieldon:edge_credentials:update', fn (User $user) => $user->is_admin
    && time() - session('auth.password_confirmed_at', 0) < config('auth.password_timeout', 10800));
```

Para enviar a los invitados a la página de inicio de sesión de la aplicación en lugar de un 403, añade tu middleware de autenticación (`auth`) a `shieldon.panel.middleware`, únicamente en modo gate; en modo `shieldon` déjalo fuera, o el inicio de sesión de la aplicación aparecerá antes que el del propio panel.

El menú de la cuenta muestra al usuario de la aplicación por su nombre (su `name`, `username` o `email`) y solo ofrece el idioma: la cuenta, su contraseña, el segundo factor y el cierre de sesión pertenecen a tu aplicación, y el panel no tiene sesión propia que cerrar. Las páginas de Usuarios y Cuenta están desactivadas. Las claves de API, la API REST, el servidor MCP y la documentación de API pertenecen a las cuentas propias del panel, por lo que no existen en modo gate.

`php artisan shieldon:doctor` comprueba el modo, advierte cuando todavía no existe ningún Propietario y falla en modo gate mientras `viewShieldon` no esté definida.

## Véase también

- [Panel de administración](admin-panel.md).
- [Comandos Artisan](artisan.md): `shieldon:admin`.
