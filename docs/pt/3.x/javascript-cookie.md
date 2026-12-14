# O cookie JavaScript

[Toda a documentação](README.md)

`CookieFilter` desafia clientes que não executam JavaScript. Esta página
aborda como ativá-lo, o script que define o cookie, quais requisições o
carregam (AJAX, aplicações de página única, outros hosts, clientes de API)
e o que o filtro não impede. Ele fica desativado por padrão.

## Como ativar

1. Descomente `Filters\CookieFilter::class` em `stages` em
   `config/shieldon.php` (ou ative-o na página
   [Componentes de regra](rule-components.md) do painel).
2. Coloque o componente no `<head>` do layout usado por todas as páginas
   protegidas, antes de `@vite` e dos seus próprios scripts:

   ```blade
   <x-shieldon::cookie-script />
   {{-- With a Content-Security-Policy nonce: --}}
   <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />
   ```

   Ele imprime um único script inline, que define o cookie por 30 dias:

   ```html
   <script>document.cookie="ssjd=1; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>
   ```

O navegador passa então a enviar o cookie em toda requisição para o mesmo
host, incluindo chamadas `fetch` e XHR da página, para que elas passem.
Uma requisição sem ele é contabilizada por cliente: `filters.cookie.limit`
delas (5) dentro de `filters.cookie.window` segundos (uma hora) passam,
já que uma primeira visita ainda não tem o cookie; a próxima é desafiada,
e o cliente é banido como qualquer outro visitante desafiado.

## AJAX e APIs

O que importa é se o cliente executou o script, e não se a requisição é
AJAX:

| Requisição | Tem o cookie? |
|---|---|
| `fetch` / XHR / Inertia / Livewire de uma página que imprimiu o script | Sim, no mesmo host. |
| Uma aplicação de página única cujo HTML não é renderizado pelo Laravel, no mesmo host | Somente se a própria aplicação definir o cookie (abaixo). |
| Um front-end em outro host (`app.example.com` chamando `api.example.com`) | Não: o cookie é definido apenas para o host da página. |
| curl, aplicativos móveis, webhooks, outros servidores, clientes de API | Não. |

Clientes sem o cookie são desafiados após `limit` requisições; um que peça
JSON recebe um 403 `{"message", "action": "challenge"}`, que um cliente de
API não consegue resolver. Portanto, mantenha rotas para esses clientes
fora do middleware `shieldon`: anexá-lo ao grupo `web` já deixa
`routes/api.php` de fora. Os estágios se aplicam a toda rota em que o
middleware é executado, portanto o filtro não pode ser desativado apenas
para algumas rotas.

## Um front-end não renderizado pelo Blade

Um front-end não renderizado pelo Blade define o mesmo cookie antes da sua
primeira requisição, com o nome e o valor de `filters.cookie.name` e
`.value`:

```js
document.cookie = 'ssjd=1; path=/; max-age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
```

## O que ele não impede

O cookie não carrega nenhum segredo e não pode ser `HttpOnly`, já que o
JavaScript o grava. Um bot que o defina manualmente passa: o filtro apenas
elimina clientes que não executam script algum, e o filtro de frequência
continua contabilizando todos.

Sem Laravel, imprima `$cookieFilter->script($nonce)` em vez do componente.

## Veja também

- [Como funciona](how-it-works.md): os outros filtros.
- [Drivers de CAPTCHA](captcha.md): o que um cliente desafiado vê.
