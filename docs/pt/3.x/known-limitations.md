# Limitações conhecidas

[Toda a documentação](README.md)

O que o Shieldon 3.x não faz, ou faz com uma compensação que você deve
conhecer antes de depender dele.

- **Banimentos são por endereço, contagens por rede.** Banimentos
  temporários e escalonamento são por endereço IP, enquanto os filtros
  contam clientes IPv6 por `/64` (`shieldon.ipv6_prefix`). Um cliente que
  rotaciona endereços dentro do seu `/64` dispara os filtros novamente de
  imediato, já que a contagem é compartilhada, mas cada novo endereço
  recebe seu próprio banimento. Vincular banimentos à rede também baniria
  todos que a compartilham, e um banimento permanente em um `/64` é
  drástico demais para ser padrão.
- **O firewall falha fechado (fail-closed).** Se o banco de dados estiver
  fora do ar, as requisições que passam pelo middleware falham em vez de
  passar sem verificação (veja [Instalação](installation.md)).
- **Consultas DNS bloqueiam um worker.** As regras de rastreador confiável
  e rDNS bloqueiam um worker até o resolvedor responder.
  `config/shieldon.php` explica as cotas e caches que as limitam; mantenha
  o timeout do resolvedor curto (por exemplo `options timeout:1 attempts:1`
  em `/etc/resolv.conf` ou um resolvedor com cache local).
- **O upsert do MySQL usa `VALUES(column)`**, obsoleto desde o MySQL
  8.0.20 mas ainda suportado, para que MariaDB e MySQL 5.7 continuem
  funcionando.
- **Componentes criados no painel** não conseguem ler a query string nem o
  corpo da requisição (um `Visitor` não guarda nenhum dos dois).
- **O pipeline é exclusivo do painel.** A API REST e o servidor MCP ainda
  não leem nem alteram o pipeline: use a página
  [Componentes de regra](rule-components.md) ou `shieldon:pipeline`.
- **O Shieldon nunca altera o firewall do próprio servidor.** O PHP não
  deve rodar como root, portanto nftables e iptables são deixados intactos
  por design. Para descartar clientes banidos antes que o PHP rode, use os
  [firewalls de borda](edge-firewalls.md) ou o [fail2ban](fail2ban.md) em
  um único servidor acessado diretamente.

## Veja também

- [CHANGELOG.md](../../../CHANGELOG.md).
