# Drivers de CAPTCHA

[Toda a documentação](README.md)

Um visitante desafiado vê uma página com um CAPTCHA. Resolvê-lo remove o
seu banimento temporário e reinicia as contagens dos filtros, para que a
próxima requisição passe. Esta página compara os drivers, explica como os
drivers auto-hospedados mantêm seus tokens e detalha a prova de trabalho e
o quebra-cabeça deslizante: o que cada um comprova, o que não impede e
quanto custa.

## Escolhendo um driver

`shieldon.captcha.driver` (`SHIELDON_CAPTCHA_DRIVER`) define o que um
visitante desafiado resolve; a página Configurações do painel pode
alterná-lo em tempo de execução. Após alternar (especialmente para
`slider`, cujas chaves, diretório de cache e views ele verifica), execute
`php artisan shieldon:doctor` uma vez.

| Driver | O que o visitante faz | Terceiros |
|---|---|---|
| `image` (padrão) | Digita os caracteres de uma imagem desenhada com GD. | Nenhum. |
| `pow` | Nada: o navegador trabalha por um instante e envia o formulário sozinho. | Nenhum. |
| `slider` | Arrasta uma peça do quebra-cabeça até a lacuna de uma imagem desenhada com GD (ou usa as teclas de seta). | Nenhum. |
| `recaptcha`, `recaptcha_v3` | Marca a caixa do Google ou nada (o v3 pontua em segundo plano). | Google. |
| `turnstile` | Normalmente nada; a Cloudflare decide. | Cloudflare. |

- Os drivers `image` e `slider` precisam da extensão GD (`ext-gd`); sem
  ela, o primeiro visitante desafiado recebe uma página de erro.
- `recaptcha` e `recaptcha_v3` leem `RECAPTCHA_SITE_KEY` e
  `RECAPTCHA_SECRET_KEY`; `turnstile` lê `TURNSTILE_SITE_KEY` e
  `TURNSTILE_SECRET_KEY`. `captcha.timeout` (5 segundos) é quanto tempo o
  Shieldon aguarda pela resposta deles.
- Com `recaptcha_v3`, um visitante com pontuação abaixo de `min_score` (0.5)
  não tem quebra-cabeça de fallback e continua vendo "the check failed" até
  o banimento expirar, portanto não dependa apenas dele para páginas que as
  pessoas precisam acessar.
- Os scripts dos provedores precisam ser permitidos pela sua
  `Content-Security-Policy`; as páginas do Shieldon usam o nonce de
  `Vite::useCspNonce()` quando houver um.

Para adicionar um driver próprio, veja
[Estendendo](extending.md).

## A rota do desafio

O formulário envia via POST para `captcha.route.path` (`shieldon/challenge`)
e envia o visitante de volta para a página solicitada. A rota é executada
fora do grupo de middleware `web`: ela não precisa de sessão nem de token
CSRF, e middlewares que definem o locale a partir da sessão ou do usuário
não rodam para ela, então uma página exibida após uma resposta errada
aparece no locale padrão da aplicação.

`captcha.route.middleware` (`throttle:10,1`, 10 por minuto) impede que
clientes inundem os provedores com requisições de verificação por essa
rota, e é o que segura um resolvedor automatizado por script.

## Tokens auto-hospedados

Os três drivers auto-hospedados não mantêm sessão: o formulário carrega um
token vinculado ao IP do visitante, válido para uma tentativa e gasto no
armazenamento de contadores. Ele é assinado com `SHIELDON_CAPTCHA_SECRET`
quando definido ou, caso contrário, com uma chave derivada de `APP_KEY`. Em
vários servidores, cada um precisa da mesma chave e do mesmo armazenamento
de contadores; veja [Executando em vários servidores](several-servers.md).

## Prova de trabalho

A prova de trabalho (`pow`) segue o espírito do
[ALTCHA](https://altcha.org/): a página publica o SHA-256 de um salt
aleatório e um número secreto, e um script no navegador testa números até
encontrá-lo, enviando então o formulário; o servidor verifica a resposta
com um único hash. O script é embutido inline na página, inclusive em
páginas HTTP; não há arquivo externo, cookie nem rastreamento.

- O que ela comprova é que o cliente executa JavaScript; queimar CPU não é
  o objetivo. Um resolvedor por script (a mesma busca em código nativo)
  paga alguns milissegundos por token, e resolver remove o desafio e
  reinicia as contagens dos filtros, portanto esse cliente é contido apenas
  pelo limite de taxa da rota do desafio (`captcha.route.middleware`, 10
  por minuto); o escalonamento também não o captura. Para deter
  scrapers, aperte esse limite de taxa ou use `image`, `turnstile` ou
  `recaptcha`.
- `max_number` define a dificuldade, o máximo de números que o navegador
  tenta (1.000 a 10.000.000). Pior caso no padrão, 250.000: cerca de 0,3
  segundo no Chrome desktop (medido), 1 a 1,5 segundo em um celular
  intermediário e cerca de 3 em um celular antigo básico (estimado); a
  média é metade disso. Dobrar `max_number` dobra todos os tempos.
- Com uma `Content-Security-Policy`, a página precisa passar o seu nonce
  (`Vite::useCspNonce()`; `FormOptions` sem Laravel) ou o script é
  bloqueado. O CAPTCHA de imagem não precisa de script. Enquanto o script
  não roda, a linha de status informa o que fazer caso não execute: ativar
  o JavaScript ou entrar em contato com o site se as configurações dele
  bloquearem a verificação.
- Após uma tentativa falha, ele aguarda o visitante pressionar o botão em
  vez de enviar o formulário sozinho. Em uma aba em segundo plano, ele
  continua trabalhando em fatias mais longas.

## Quebra-cabeça deslizante

O quebra-cabeça deslizante (`slider`) segue a interação do
[rc-slider-captcha](https://github.com/caijf/rc-slider-captcha): a GD
recorta uma lacuna em formato de peça de quebra-cabeça de uma imagem, e o
visitante arrasta a peça até ela com o mouse, o dedo ou uma caneta, ou a
move com as teclas de seta (Shift para dez pixels, Home e End) e pressiona
Enter ou o botão. Soltar trava a alça, informa que a resposta está sendo
enviada e envia o formulário um instante depois; nada parece aprovado antes
de o servidor verificar. Após uma tentativa falha, ele aguarda o botão, e a
peça ainda pode ser movida.

### O que ele não impede

Sua vantagem sobre `image` é a usabilidade em telas sensíveis ao toque,
nada mais. Tenha clareza sobre o que ele não impede:

- **Chute cego.** Um script que nunca olha para a imagem, enviando qualquer
  x ao alcance, passa em (2 × tolerance + 1) / posições das suas
  tentativas: cerca de 5% nos padrões (medido: 5,4% de 4.000 tentativas).
  O driver recusa configurações acima de 6%. Cada aprovação remove o
  desafio e reinicia as contagens.
- **Encontrar a lacuna.** Ela é claramente visível na imagem. O
  sombreamento da lacuna muda a cada renderização, o que derrota uma
  comparação por múltiplo fixo; correspondência de modelo normalizada (uma
  chamada OpenCV), detecção de bordas ou um modelo de visão ainda a
  encontram. Um chamariz mais claro de outro formato pode ser recortado à
  direita dela (nunca à esquerda, onde um visitante arrastando desde o
  início o encontraria primeiro): ele faz as pessoas olharem para o formato
  e não acrescenta nada contra máquinas, já que a lacuna mais escura ou a
  mais à esquerda continua sendo a verdadeira.
- **Arrastos falsificados.** As verificações de arrasto (pelo menos 300 ms,
  `min_duration`; uma trilha do ponteiro que não seja uma linha reta
  perfeita em velocidade uniforme) são feitas pelo navegador do visitante, e
  uma resposta por teclado não tem trilha alguma, então um bot pode enviar
  o que passar. Elas aumentam o custo de um script, nada mais.

### O limite de erros

O que segura um script é o limite de taxa da rota do desafio
(`captcha.route.middleware`, 10 por minuto) e o **limite de erros**: após
`max_misses` respostas erradas (3), um cliente, contabilizado como os
filtros o contabilizam (um endereço IPv4 ou uma rede IPv6 de `ipv6_prefix`
bits), aguarda até `miss_window` segundos (600) e seu formulário informa
quantos minutos. Cada resposta consome sua tentativa assim que chega, antes
de ser verificada, então respostas enviadas de uma vez também contam. Um
script cego passa então em cerca de uma janela em seis (medido: 15,8% de
3.000 janelas de dez minutos). Apenas respostas com um token autêntico
contam, portanto ninguém pode bloquear outro endereço. Para scrapers, use
`turnstile` ou `recaptcha`.

O custo do limite de erros: **todos atrás de um mesmo endereço formam um
único cliente.** Visitantes no NAT de uma operadora (CGNAT), em um
escritório ou no `/64` de uma escola compartilham esse limite; quando um
deles erra três vezes, todo visitante desafiado ali aguarda até dez
minutos. Os ajustes disponíveis: aumentar `max_misses`, encurtar
`miss_window`, definir `max_misses` como `0` para desativar o limite (um
script cego passa então em cerca de 5,4% das tentativas, contido apenas
pelo limite de taxa da rota) ou escolher outro driver para um site com
muitos visitantes atrás de endereços compartilhados.

### Verificando uma resposta

Apenas x é secreto, e ele nunca sai do servidor: o token carrega um HMAC
dele, e o servidor verifica o x enviado e os pixels dentro de `tolerance`
(4, de 1 a 10) a partir dele, no máximo 9 HMACs. Uma resposta por token,
certa ou errada.

### Tamanho, imagens e custo

A imagem tem dimensões `width` por `height` (320 por 160; 200 a 640 por
100 a 400 pixels) e a peça tem `piece_size` (50; 30 a 80). Cada `form()`
desenha duas imagens, embutidas como URIs `data:`. Medido no nosso
contêiner de testes (PHP 8.4, sem extensão de cobertura): cerca de 3,6 ms
de CPU contra 1,0 ms para `image`, e uma página de cerca de 30 KB (uma
imagem PNG de 256 cores de cerca de 9 KB, a peça com cerca de 2,5 KB,
codificadas em base64).

`backgrounds` aceita imagens próprias (caminhos absolutos para arquivos
JPEG, PNG, GIF ou WebP de no máximo 12 megapixels; cerca do dobro do
tamanho do quebra-cabeça é suficiente), recortadas para caber e enviadas
como JPEG quando a GD suportar. O primeiro uso de uma imagem grande a
decodifica (um PNG de 12 MP: 95 a 145 ms e 83 MB); uma cópia redimensionada
para o dobro do quebra-cabeça é mantida no processo e em `cache_path`
(`storage/framework/cache/shieldon`; `null` a mantém apenas no processo),
após o que uma página leva cerca de 6 ms no mesmo processo e 17 ms (5 MB)
em um novo.

### O diretório de cache

- Apenas páginas servidas gravam cópias: o diretório é criado pela
  primeira delas, com o modo padrão menos a umask, assim como o cache em
  arquivo do Laravel cria o seu, e cada cópia é legível apenas pelo seu
  dono. Comandos Artisan nunca gravam ali, portanto um comando executado
  como root ou usuário de deploy não deixa nada que o usuário do servidor
  web não possa usar; workers do Octane mantêm sua cópia no processo. O
  usuário do servidor web precisa conseguir gravar no diretório.
- Uma cópia só é usada se o usuário do processo leitor for o dono dela e se
  ela tiver o tamanho redimensionado; uma nova versão da imagem, ou um
  novo tamanho do quebra-cabeça, substitui a cópia antiga do arquivo.
  Cópias de imagens que você não usa mais permanecem: esvazie
  `cache_path` após alterar `backgrounds`.
- O doctor informa como qual usuário ele verificou o diretório. A página
  Sistema do painel (`GET /system`) roda como o usuário do servidor web e
  avisa quando esse usuário não consegue gravar no diretório ou não é o
  dono dele. `php artisan shieldon:doctor`, executado como usuário de
  deploy ou root, apenas observa o dono e o modo do diretório, já que um
  diretório criado pelo servidor web não lhe pertence; verifique lá ou
  execute-o como o usuário do servidor web
  (`sudo -u www-data php artisan shieldon:doctor`). Ambos avisam quando o
  diretório está ausente e não pode ser criado, e quando um layout ou view
  de desafio publicado omite os estilos do slider.

### Estilos e acessibilidade

- A imagem reduz proporcionalmente com a página; o script converte pixels
  da tela nos da imagem. Seus estilos ficam no layout de desafio do
  Shieldon, que os obtém de qualquer driver que implemente `HasStyles`; uma
  página própria precisa de `$captcha->styles()` dentro do seu `<style>`.
  Um layout publicado precisa manter `@stack('styles')`; veja
  [Configuração](configuration.md). Assim como em `pow`, uma CSP precisa
  do nonce, e a linha de status informa o que fazer quando o script é
  bloqueado.
- Acessibilidade: a alça é um `role="slider"` com seu valor, suas
  instruções de teclado são lidas quando recebe foco, e cada movimento pelo
  teclado habilita o botão do formulário. Um visitante que não consegue ver
  a imagem não consegue resolvê-lo: mantenha o link de contato da página de
  desafio (`pages.contact_url`) ou ofereça outro driver.

## Veja também

- [Como funciona](how-it-works.md): o banimento temporário que um CAPTCHA
  remove.
- [Sem Laravel](without-laravel.md): criando um driver em PHP puro.
- [Estendendo](extending.md): um driver próprio.
