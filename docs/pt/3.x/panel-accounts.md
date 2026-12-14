# Contas do painel

[Toda a documentação](README.md)

O painel administrativo possui contas próprias, separadas dos usuários da
sua aplicação. Esta página aborda como criá-las, fazer login, papéis e
permissões, autenticação de dois fatores, a confirmação solicitada antes
de alterações sensíveis e como permitir o acesso dos usuários da sua
própria aplicação por meio de um gate.

## Criando contas

Cada conta tem um nome de usuário, uma senha de pelo menos 12 caracteres
(com hash gerado pelo `Hash` do Laravel), um nome de exibição, um papel
e um conjunto de permissões. A primeira conta é do tipo Proprietário
(Owner) e só pode ser criada no servidor:

```bash
php artisan shieldon:admin create admin            # asks for the password twice, hidden
printf '%s\n' "$PASSWORD" | php artisan shieldon:admin create admin --password-stdin
```

| `shieldon:admin` | |
|---|---|
| `create {username} [--name=] [--role=owner] [--password-stdin]` | Cria uma conta (Proprietário, a menos que `--role` informe `admin`, `operator` ou `viewer`). |
| `password {username} [--password-stdin]` | Define uma nova senha; a conta é desconectada de todos os lugares. |
| `delete {username} [--force]` | Exclui uma conta; o último Proprietário permanece. |
| `list` | Lista as contas, seus papéis, segundo fator e último login. |
| `reset-2fa {username}` | Desativa o segundo fator de uma conta, em caso de perda do celular. |

As senhas são lidas por um prompt oculto ou pela entrada padrão, nunca
por um argumento, e nunca são exibidas ou registradas em log. Depois do
primeiro Proprietário, Proprietários adicionam as demais contas na
página Usuários do painel.

## Fazendo login

![Página de login: o logotipo do Shieldon sobre um cartão branco com o nome de usuário, a senha e o botão Entrar.](../../images/panel-login.png)

A página de login fica em `{panel.path}/login` (`/shieldon/login`). Um
login que falha informa apenas que as credenciais não conferem, exista o
nome de usuário ou não; as tentativas são limitadas por nome de usuário e
endereço e por endereço. O login gera um novo ID de sessão, mantém a
conta em uma chave de sessão própria do Shieldon (o usuário `Auth` da
sua aplicação permanece intacto) e expira após
`shieldon.panel.session_minutes` (30, `SHIELDON_PANEL_SESSION_MINUTES`)
minutos de inatividade, ou imediatamente quando a senha é alterada. O
logout é feito via POST.

Todo login, bem-sucedido ou não, é registrado no
[log de auditoria](admin-panel.md).

## Papéis e permissões

Cada permissão é uma ação em uma área do painel: `dashboard`, `rules`,
`logs`, `edge`, `edge_credentials`, `settings`, `components`, `users`,
`api_keys`, `approvals`, `audit` e `system`, com `view`, `create`,
`update`, `delete`, além de `logs:export`, `edge:sync` e `edge:test`. Um
papel marca sua predefinição; cada caixa continua editável por conta,
exceto que um Proprietário possui todas as permissões e apenas
Proprietários possuem as permissões de `users`.

| Papel | Predefinição |
|---|---|
| Proprietário (`Owner`) | Tudo, e é o único papel que gerencia contas. |
| Administrador (`Admin`) | Tudo exceto as contas (incluindo a página Sistema e o log de auditoria). |
| Operador (`Operator`) | Regras, logs, firewalls de borda, chaves de API e aprovações; visualiza o dashboard, as configurações, os componentes de regra e se as credenciais estão definidas. |
| Visualizador (`Viewer`) | Visualiza o dashboard, regras, logs, firewalls de borda, configurações, componentes de regra e aprovações, além de se as credenciais estão definidas; não altera nada. |

O servidor verifica a permissão em cada chamada de API; o painel apenas
oculta o que uma conta não pode usar. Credenciais de borda são somente
gravação: o painel informa se alguma está definida, nunca o valor dela.
O último Proprietário não pode ser excluído nem receber outro papel.

`audit:view` exibe o papel, as permissões e os endereços de login de
todas as contas (veja [Log de auditoria](admin-panel.md)), mesmo para
uma conta sem `users:view`.

![Página Usuários: a tabela de contas com o papel de cada pessoa, status da autenticação de dois fatores, último login e ações, e o cartão que define quais papéis precisam usar autenticação de dois fatores.](../../images/panel-users.png)

## Autenticação de dois fatores

![Página Conta: o resumo da conta conectada, o formulário de alteração de senha e o cartão de autenticação de dois fatores com seu status atual e botão de configuração.](../../images/panel-account.png)

Na página Conta, cada pessoa pode alterar sua senha e ativar um segundo
fator: um código TOTP de um aplicativo autenticador (RFC 6238: 30
segundos, 6 dígitos), configurado a partir de um QR code exibido na
página, além de 10 códigos de recuperação de uso único mostrados uma
única vez. Os segredos são criptografados com a chave da sua aplicação,
os códigos de recuperação são armazenados com hash e cada código é
aceito uma única vez.

Na página Usuários, um Proprietário pode exigir o segundo fator de
alguns papéis (essas contas fazem a configuração logo após a senha) e
redefinir o de outra conta. `shieldon:admin reset-2fa` faz o mesmo a
partir do servidor.

## Confirmando alterações sensíveis

Alterar contas ou permissões, credenciais de borda e segundos fatores,
criar uma chave de API e fazer uma
[alteração no pipeline que afrouxe o firewall](rule-components.md)
pedem novamente a senha (ou um código) quando ela tiver sido informada há
mais de 15 minutos. Enquanto não for informada, o servidor responde 423.
Isso vale para as contas próprias do Shieldon; no modo gate, cabe à sua
aplicação (abaixo).

## Usando os usuários da sua aplicação

Defina `SHIELDON_PANEL_AUTH=gate` (`shieldon.panel.auth`) para permitir
a entrada dos usuários autenticados da sua aplicação por meio do gate
`viewShieldon`, sem página de login ou contas próprias do Shieldon, para
single sign-on. Enquanto você não definir o gate, ele recusa todo mundo.
Defina-o no `boot()` de um service provider:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewShieldon', fn (User $user) => $user->is_admin);
```

Quem o gate deixar entrar recebe todas as permissões, exceto as de
contas. Cada permissão é concedida, a menos que você defina um gate
chamado `shieldon:<area>:<action>` para ela; apenas as permissões que
tiverem um gate seguem esse gate:

```php
Gate::define('shieldon:rules:delete', fn (User $user) => $user->is_security_lead);
```

No modo gate, o painel não pede a senha novamente antes de uma alteração
sensível (o modo sudo pertence à aplicação, assim como o segundo fator).
Para mantê-lo, proteja essas permissões com um gate que exija uma
confirmação recente pela rota `password.confirm` da sua aplicação:

```php
Gate::define('shieldon:edge_credentials:update', fn (User $user) => $user->is_admin
    && time() - session('auth.password_confirmed_at', 0) < config('auth.password_timeout', 10800));
```

Para enviar visitantes não autenticados à página de login da aplicação em
vez de um 403, adicione seu middleware de autenticação (`auth`) a
`shieldon.panel.middleware`, apenas no modo gate; no modo `shieldon`,
deixe-o de fora, ou o login da aplicação virá antes do login do próprio
painel.

O menu da conta mostra o usuário da aplicação pelo nome (`name`,
`username` ou `email`) e oferece apenas o idioma: a conta, a senha, o
segundo fator e o logout são da sua aplicação, e o painel não tem sessão
própria para encerrar. As páginas Usuários e Conta ficam desativadas. As
chaves de API, a API REST, o servidor MCP e a documentação da API
pertencem às contas próprias do painel, portanto não existem no modo
gate.

`php artisan shieldon:doctor` verifica o modo, avisa quando ainda não
existe nenhum Proprietário e falha no modo gate enquanto `viewShieldon`
estiver indefinido.

## Veja também

- [Painel administrativo](admin-panel.md).
- [Comandos Artisan](artisan.md): `shieldon:admin`.
