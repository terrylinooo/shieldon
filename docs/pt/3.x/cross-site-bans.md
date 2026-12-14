# Banir requisições feitas para outros sites

[Toda a documentação](README.md)

O [honeypot](honeypot.md) e as [sondas de scanner](scanner-probes.md)
banem um cliente por requisitar uma URL que nenhum visitante do seu site
pede. Esta página explica por que uma requisição que um navegador fez para
outro site é negada, mas não é banida por padrão, o que a opção que também
bane essas requisições captura e qual é o custo disso.

## O risco

Ambas as URLs são públicas, então qualquer pessoa pode colocar uma em uma
página: um `<img src="https://your-site/.env">` em um fórum faz o navegador
de cada leitor requisitá-la, a partir do endereço do próprio leitor. Banir
essas requisições permitiria que qualquer página banisse os seus visitantes.

## O que os navegadores enviam

Os navegadores informam de onde vem uma requisição em `Sec-Fetch-Site`:

| Valor | Requisição |
|---|---|
| `same-origin` | Das suas próprias páginas. |
| `none` | Um endereço digitado ou um favorito. |
| `same-site` | De outra origem do mesmo site (um subdomínio irmão). |
| `cross-site` | De qualquer outro site. |

Por padrão, uma requisição feita para outro site ou origem (`cross-site` ou
`same-site`) é negada e registrada no log, mas não bane ninguém. Cada
estágio tem uma opção para banir essas também: `honeypot.ban_cross_site` e
`probes.ban_cross_site` (*Banir requisições feitas para outros sites* no
cartão do estágio na página [Componentes de regra](rule-components.md)),
ambas desativadas por padrão.

## A opção

- **Desativada** (padrão): ninguém consegue fazer seus visitantes serem
  banidos incorporando a URL. Porém, o cabeçalho é a palavra do cliente,
  então um scanner que envia `Sec-Fetch-Site: cross-site` em toda
  requisição é negado todas as vezes e nunca é banido.
- **Ativada**: esses scanners são banidos, assim como qualquer visitante
  cujo navegador tenha sido levado por uma página a requisitar a URL (uma
  imagem, um ping de link, um prefetch, um link seguido), em qualquer site,
  enquanto essa página estiver no ar.

A opção captura apenas um scanner ingênuo que forja `cross-site`. Um que
envia o que um endereço digitado envia (`Sec-Fetch-Site: none` com
`Sec-Fetch-Dest: document`) é negado e registrado no log todas as vezes,
mas nunca é banido, qualquer que seja o estado da opção: uma pessoa colando
a URL envia os mesmos cabeçalhos.

## Por que existem duas opções

As opções são separadas porque os riscos também são. Um caminho de sonda é
conhecido por todos, então qualquer página pode incorporar um. Uma
armadilha de honeypot fica oculta nos seus scripts, e uma página precisa
ler o seu bundle primeiro para encontrar uma; ativar a opção do honeypot
custa menos. Deixe a opção das sondas desativada, a menos que esses
scanners incomodem mais do que esse risco.

Um navegador antigo demais para enviar `Sec-Fetch-*` (Safari anterior a
2023) é banido de qualquer maneira, como um scanner.

## Veja também

- [Honeypot](honeypot.md): os outros acessos que o honeypot nega sem banir.
- [Sondas de scanner](scanner-probes.md).
