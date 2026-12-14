# Limitaciones conocidas

[Toda la documentación](README.md)

Lo que Shieldon 3.x no hace, o hace con una contrapartida que conviene
conocer antes de depender de ello.

- **Los bloqueos son por dirección; los contadores, por red.** Los
  bloqueos temporales y la escalada se aplican por dirección IP, mientras
  que los filtros cuentan a los clientes IPv6 por `/64`
  (`shieldon.ipv6_prefix`). Un cliente que rote direcciones dentro de su
  `/64` vuelve a hacer saltar los filtros de inmediato, ya que el recuento
  es compartido, pero cada nueva dirección recibe su propio bloqueo.
  Asociar los bloqueos a la red también bloquearía a todos los que la
  comparten, y un bloqueo permanente sobre un `/64` es demasiado agresivo
  para ser el comportamiento por defecto.
- **El cortafuegos falla de forma cerrada (fail-closed).** Si la base de
  datos está caída, las peticiones que pasan por el middleware fallan en
  lugar de pasar sin comprobación (consulta
  [Instalación](installation.md)).
- **Las consultas DNS bloquean un worker.** Las reglas de rastreador de
  confianza y rDNS bloquean un worker hasta que el resolvedor responde.
  `config/shieldon.php` explica los presupuestos y las cachés que las
  acotan; mantén corto el tiempo de espera del resolvedor (por ejemplo,
  `options timeout:1 attempts:1` en `/etc/resolv.conf`, o un resolvedor
  local con caché).
- **El upsert de MySQL usa `VALUES(column)`**, obsoleto desde MySQL
  8.0.20 pero todavía admitido, para que MariaDB y MySQL 5.7 sigan
  funcionando.
- **Los componentes creados en el panel** no pueden leer la cadena de
  consulta ni el cuerpo (un `Visitor` no almacena ninguno de los dos).
- **La tubería (pipeline) es exclusiva del panel.** La API REST y el
  servidor MCP aún no leen ni modifican la tubería: usa la página
  [Componentes de reglas](rule-components.md) o `shieldon:pipeline`.
- **Shieldon nunca modifica el cortafuegos propio del servidor.** PHP no
  debe ejecutarse como root, así que nftables e iptables se dejan intactos
  por diseño. Para descartar clientes bloqueados antes de que se ejecute
  PHP, usa los [cortafuegos perimetrales](edge-firewalls.md), o
  [fail2ban](fail2ban.md) en un único servidor accesible directamente.

## Véase también

- [CHANGELOG.md](../../../CHANGELOG.md).
