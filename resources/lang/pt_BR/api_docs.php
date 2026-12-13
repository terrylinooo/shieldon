<?php

declare(strict_types=1);

// The panel's API docs in this language: each English text of the
// OpenAPI document and the MCP catalog => its translation. A key must
// match the English exactly; see Shieldon\Laravel\Http\Panel\DocsTranslator.
return [
    'Shieldon REST API' => 'API REST do Shieldon',
    'The firewall\'s rules, logs, edge firewalls and audit log, for scripts and agents.' => 'As regras, os logs, os firewalls de borda e o log de auditoria do firewall, para scripts e agentes.',
    'Every request carries an API key made on the panel\'s API keys screen: `Authorization: Bearer shd_...`. A key holds scopes ("resource:action") its account holds itself, and is checked again on every request: it stops working when revoked, expired, used from an address outside its allow list, or when its account is deleted, and loses a scope as soon as its account does.

Errors share one shape: `{"error": {"code", "message"}}`, with `fields` on 422, `permission` on 403 and `retry_after` on 429. Each key has a rate limit a minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); past it the answer is 429 with `Retry-After`.

A ban made with a key is refused (422, `refusal` says why) for a private or reserved address, the server\'s own addresses (edge `never_block`), an allowed address or a verified search engine crawler, and past the key\'s bans an hour (429, `refusal`: `limit`). A key whose writes need a person\'s approval only reads here; its writes go through the MCP server, which holds them for approval.

Every change made with a key is recorded in the audit log under the key\'s name. Times are ISO 8601 in UTC. The examples use addresses set aside for documentation (RFC 5737, RFC 3849); a real ban made with a key refuses them as reserved.' => 'Toda requisição leva uma chave de API criada na tela Chaves de API do painel: `Authorization: Bearer shd_...`. Uma chave tem escopos ("resource:action") que a própria conta dela tem e é verificada de novo a cada requisição: ela deixa de funcionar quando é revogada, quando expira, quando é usada a partir de um endereço fora da lista de permissões dela ou quando a conta dela é excluída, e perde um escopo assim que a conta o perde.

Todos os erros têm o mesmo formato: `{"error": {"code", "message"}}`, com `fields` no 422, `permission` no 403 e `retry_after` no 429. Cada chave tem um limite de requisições por minuto (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); acima dele, a resposta é 429 com `Retry-After`.

Um bloqueio feito com uma chave é recusado (422, `refusal` diz o motivo) para um endereço privado ou reservado, os endereços do próprio servidor (`never_block` da borda), um endereço permitido ou um rastreador de buscador verificado, e acima do limite de bloqueios por hora da chave (429, `refusal`: `limit`). Uma chave cujas gravações exigem aprovação de uma pessoa só lê aqui; as gravações dela passam pelo servidor MCP, que as retém até a aprovação.

Toda alteração feita com uma chave é registrada no log de auditoria com o nome da chave. Os horários estão em ISO 8601, em UTC. Os exemplos usam endereços reservados para documentação (RFC 5737, RFC 3849); um bloqueio real feito com uma chave os recusa por serem reservados.',
    'The key in use.' => 'A chave em uso.',
    'What the firewall stopped lately.' => 'O que o firewall barrou recentemente.',
    'Stored allows and bans.' => 'Permissões e bloqueios guardados.',
    'Blocked and challenged requests.' => 'Requisições bloqueadas e desafiadas.',
    'The edge firewalls: status, sync and blocklists.' => 'Os firewalls de borda: status, sincronização e listas de bloqueio.',
    'The settings in force (read only; credentials never shown).' => 'As configurações em vigor (somente leitura; credenciais nunca são exibidas).',
    'Who changed what.' => 'Quem alterou o quê.',
    'How the install is set up and whether it is healthy (read only; secrets only "set" or "not set").' => 'Como a instalação está configurada e se está saudável (somente leitura; segredos aparecem só como "set" ou "not set").',
    'The key in use: its name, scopes and limits.' => 'A chave em uso: nome, escopos e limites.',
    'OK.' => 'OK.',
    'This document.' => 'Este documento.',
    'The dashboard\'s figures and how the firewall is set up.' => 'Os números da visão geral e como o firewall está configurado.',
    'The stored rules, newest first; ?ip= for one address.' => 'As regras guardadas, das mais recentes para as mais antigas; ?ip= para um endereço.',
    'Allow or ban an address, for good or for a number of seconds. 409 when it has a rule already.' => 'Permite ou bloqueia um endereço, permanentemente ou por um número de segundos. 409 quando ele já tem uma regra.',
    'An IPv4 or IPv6 address.' => 'Um endereço IPv4 ou IPv6.',
    'For how long; null or left out for good.' => 'Por quanto tempo; null ou omitido: para sempre.',
    'The rule of one address.' => 'A regra de um endereço.',
    'Store a rule for the address, replacing any it has.' => 'Guarda uma regra para o endereço, substituindo a que ele tiver.',
    'Lift a ban or take an allow back. Lifting a ban starts the address\'s filter counts over unless reset_counters is 0.' => 'Remove um bloqueio ou retira uma permissão. Remover um bloqueio zera as contagens de filtro do endereço, a menos que reset_counters seja 0.',
    'Removed.' => 'Removido.',
    'The log of blocked and challenged requests, newest first.' => 'O log de requisições bloqueadas e desafiadas, das mais recentes para as mais antigas.',
    'How the edge firewalls are set up and what the last sync of each did. Never a credential.' => 'Como os firewalls de borda estão configurados e o que a última sincronização de cada um fez. Nunca uma credencial.',
    'Queue a sync of the edge firewalls now. 422 when none is switched on.' => 'Coloca agora na fila uma sincronização dos firewalls de borda. 422 quando nenhum está ativado.',
    'Read the provider\'s list with the saved settings; nothing is changed. A failure is "ok": false with a safe message.' => 'Lê a lista do provedor com as configurações salvas; nada é alterado. Uma falha vem como "ok": false, com uma mensagem segura.',
    'What the provider holds after its last sync, or the bans pending or kept off it.' => 'O que o provedor tem após a última sincronização, ou os bloqueios pendentes ou mantidos fora dele.',
    'Ban an address for good; the next sync pushes it to every provider. 409 when it has a rule already.' => 'Bloqueia um endereço permanentemente; a próxima sincronização o envia a todos os provedores. 409 quando ele já tem uma regra.',
    'Take addresses off the edge firewalls: lift their bans, or keep the bans and list the addresses in never_block.' => 'Retira endereços dos firewalls de borda: remove os bloqueios deles, ou mantém os bloqueios e inclui os endereços em never_block.',
    'The settings in force, each with its value, default and whether it is stored.' => 'As configurações em vigor, cada uma com o valor, o padrão e se está guardada.',
    'The audit log, newest first.' => 'O log de auditoria, das entradas mais recentes para as mais antigas.',
    'Part of the name an entry was recorded under, in any case.' => 'Parte do nome com que uma entrada foi registrada, sem diferenciar maiúsculas de minúsculas.',
    'How the install is set up (versions, environment, the switches of config/shieldon.php with the environment variable that sets each, cached configuration and routes) and the checks of shieldon:doctor without network calls. Credentials, APP_KEY, tokens and webhook URLs are only true (set) or false (not set).' => 'Como a instalação está configurada (versões, ambiente, as opções de config/shieldon.php com a variável de ambiente que define cada uma, configuração e rotas em cache) e as verificações de shieldon:doctor sem chamadas de rede. Credenciais, APP_KEY, tokens e URLs de webhook aparecem só como true (definido) ou false (não definido).',
    'An API key: "shd_" followed by its id and secret.' => 'Uma chave de API: "shd_" seguido do id e do segredo dela.',
    'ISO 8601, inclusive.' => 'ISO 8601, inclusivo.',
    'ISO 8601, exclusive.' => 'ISO 8601, exclusivo.',
    'No key, or a key that is unknown, revoked, expired, used from an address it does not allow, or whose account is gone.' => 'Sem chave, ou com uma chave desconhecida, revogada, expirada, usada a partir de um endereço que ela não permite ou cuja conta não existe mais.',
    'The key lacks the permission (error.permission), or its account does. A key whose writes need a person\'s approval only reads here: a write it holds answers with error.approval_required true; make it through the MCP server, or with a key without approval.' => 'Falta a permissão à chave (error.permission) ou à conta dela. Uma chave cujas gravações exigem aprovação de uma pessoa só lê aqui: uma gravação retida por ela responde com error.approval_required true; faça-a pelo servidor MCP ou com uma chave sem aprovação.',
    'Not found.' => 'Não encontrado.',
    'The address has a rule already. On /edge/blocklist the message ends "; change it on the Rules page." instead.' => 'O endereço já tem uma regra. Em /edge/blocklist, a mensagem termina com "; change it on the Rules page." no lugar.',
    'The input is refused; error.fields has the messages by input, error.refusal why a ban may not be made with a key.' => 'A entrada foi recusada; error.fields traz as mensagens por campo, e error.refusal, por que um bloqueio não pode ser feito com uma chave.',
    'Past the key\'s rate limit or its bans an hour (error.refusal "limit"), or too many refused keys from this address; see Retry-After.' => 'Acima do limite de requisições da chave ou do limite de bloqueios por hora dela (error.refusal "limit"), ou chaves recusadas demais vindas deste endereço; veja Retry-After.',
    'The key holds the permission, but its writes need a person\'s approval: on the REST API it only reads.' => 'A chave tem a permissão, mas as gravações dela exigem aprovação de uma pessoa: na API REST, ela só lê.',
    'Why a hard limit refused a ban.' => 'Por que um limite fixo recusou um bloqueio.',
    'What the row is (mcp, rest_api, debug...), or the environment variable\'s name in "variables".' => 'O que a linha é (mcp, rest_api, debug...), ou o nome da variável de ambiente em "variables".',
    'For kind "secret", only whether it is set.' => 'Para o tipo "secret", só se está definido.',
    'The config key, such as shieldon.mcp.enabled.' => 'A chave de configuração, como shieldon.mcp.enabled.',
    'The environment variable config/shieldon.php reads it from.' => 'A variável de ambiente de onde config/shieldon.php a lê.',
    'The panel page it can be changed on: a stage\'s options are changed on its card of the Rule components page.' => 'A página do painel onde pode ser alterada: as opções de uma etapa são alteradas no card dela na página Componentes de regras.',
    'The inspection stage whose option it is (ip, frequency...), shown on that stage\'s card of the Rule components page; null for the others.' => 'A etapa de inspeção a que a opção pertence (ip, frequency...), exibida no card dessa etapa na página Componentes de regras; null para as demais.',
    'A value stored from the panel is in force over the configuration.' => 'Um valor guardado pelo painel prevalece sobre a configuração.',
    'The command that changes it.' => 'O comando que a altera.',
    'Empty: it continues the check before it.' => 'Vazio: continua a verificação anterior.',
    'The configuration file the variables were read from.' => 'O arquivo de configuração de onde as variáveis foram lidas.',
    'The public id, after "shd_".' => 'O id público, depois de "shd_".',
    'What the key was given.' => 'O que foi concedido à chave.',
    'What it may do now: its scopes its account still holds.' => 'O que ela pode fazer agora: os escopos dela que a conta ainda tem.',
    'Requests a minute.' => 'Requisições por minuto.',
    'Its writes need a person\'s approval: it only reads on this API.' => 'As gravações dela exigem aprovação de uma pessoa: nesta API, ela só lê.',
    'The most bans it may make in an hour.' => 'O máximo de bloqueios que ela pode fazer em uma hora.',
    'Shieldon is the web application firewall of this site. Use these tools to see what it
blocks and why, and, when the key allows, to ban or unban an address or push the bans to
the edge firewalls.

- Read first: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Every write tool (ban_ip, unban_ip, sync_edge) takes "dry_run": true to show what it
  would do without doing it. Use it before a real call, and give a "note" saying why.
- Some keys need a person\'s approval for every write: the answer is then "pending", and
  nothing happens until someone approves it in the panel. Do not ask again.
- Some addresses can never be banned with a key: private and reserved ranges, the
  server\'s own addresses, allowed addresses and verified search engine crawlers. Each key
  also has a limit of bans an hour. A refusal says which; do not try to work around it.' => 'O Shieldon é o firewall de aplicação web deste site. Use estas ferramentas para ver o que ele
bloqueia e por quê e, quando a chave permitir, para bloquear ou desbloquear um endereço ou enviar os
bloqueios aos firewalls de borda.

- Consulte primeiro: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Toda ferramenta de gravação (ban_ip, unban_ip, sync_edge) aceita "dry_run": true para mostrar o que
  faria sem fazer. Use-o antes de uma chamada real e informe uma "note" explicando o motivo.
- Algumas chaves exigem aprovação de uma pessoa para toda gravação: a resposta é então "pending", e
  nada acontece até alguém aprovar no painel. Não peça de novo.
- Alguns endereços nunca podem ser bloqueados com uma chave: faixas privadas e reservadas, os
  endereços do próprio servidor, endereços permitidos e rastreadores de buscadores verificados. Cada chave
  também tem um limite de bloqueios por hora. A recusa diz qual é o caso; não tente contorná-la.',
    'Get the dashboard' => 'Obter a visão geral',
    'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.' => 'Quanto o firewall bloqueou no último dia e nos últimos dias, as regras que ele tem e como está configurado (se está ativado, etapas, CAPTCHA, duração do bloqueio). Exige dashboard:view.',
    'Search the firewall log' => 'Pesquisar o log do firewall',
    'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.' => 'O que o firewall fez com os visitantes, dos mais recentes para os mais antigos: o endereço, a ação (deny, challenge, queue), o motivo, a requisição e quando, com filtros e paginação. Exige logs:view.',
    'Only this IP address.' => 'Só este endereço IP.',
    'Only this action.' => 'Só esta ação.',
    'Only this reason.' => 'Só este motivo.',
    'From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.' => 'A partir deste horário ISO 8601, como 2026-12-01T00:00:00Z.',
    'Before this ISO 8601 time.' => 'Antes deste horário ISO 8601.',
    'The page, from 1.' => 'A página, a partir de 1.',
    'Entries a page, 25 by default.' => 'Entradas por página, 25 por padrão.',
    'List the rules' => 'Listar as regras',
    'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.' => 'As regras guardadas, das mais recentes para as mais antigas: permissões, bloqueios e os bloqueios temporários do firewall, cada um com o motivo, a validade e a situação nos firewalls de borda. Exige rules:view.',
    'Only the rule of this IP address.' => 'Só a regra deste endereço IP.',
    'Only rules of this type.' => 'Só regras deste tipo.',
    'Rules a page, 25 by default.' => 'Regras por página, 25 por padrão.',
    'Check an IP address' => 'Verificar um endereço IP',
    'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.' => 'A situação de um endereço IP: permitido, bloqueado, bloqueado temporariamente pelo firewall ou sem regra; e se uma chave pode bloqueá-lo (faixas privadas e reservadas, os endereços do próprio servidor, endereços permitidos e rastreadores verificados nunca podem). Exige rules:view.',
    'The IPv4 or IPv6 address.' => 'O endereço IPv4 ou IPv6.',
    'Explain why an IP address is blocked' => 'Explicar por que um endereço IP está bloqueado',
    'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.' => 'Por que um endereço IP foi bloqueado: a regra dele (um bloqueio feito por uma pessoa, ou o bloqueio temporário do próprio firewall e o filtro que o aplicou), desde quando e até quando, e as entradas de log mais recentes dele, resumidas em uma frase. Exige rules:view e logs:view.',
    'Get the edge firewalls\' status' => 'Obter o status dos firewalls de borda',
    'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.' => 'Os firewalls de borda (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) para onde os bloqueios permanentes são enviados: quais estão ativados, se estão só em simulação (dry run), problemas de configuração e o que a última sincronização de cada um adicionou, removeu e deixou de fora. Nunca uma credencial. Exige edge:view.',
    'Ban an IP address' => 'Bloquear um endereço IP',
    'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.' => 'Bloqueia um endereço IP: toda requisição vinda dele é recusada, por "seconds" segundos ou permanentemente, e o bloqueio é enviado aos firewalls de borda. Só para um endereço ainda sem regra. Nunca uma faixa privada ou reservada, os endereços do próprio servidor, um endereço permitido ou um rastreador verificado, e só um número limitado de bloqueios por hora por chave. Teste antes com dry_run. Com uma chave cujas gravações exigem aprovação, aguarda até uma pessoa aprovar. Exige rules:create.',
    'How long the ban lasts; leave it out for good.' => 'Quanto tempo dura o bloqueio; omita para bloquear permanentemente.',
    'Why: shown to the person who approves it.' => 'O motivo: exibido para a pessoa que vai aprovar.',
    'Only say what would happen.' => 'Só informar o que aconteceria.',
    'Lift the ban of an IP address' => 'Desbloquear um endereço IP',
    'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.' => 'Remove o bloqueio de um endereço IP, feito por uma pessoa ou pelo próprio firewall, e zera as contagens de filtro dele, a menos que reset_counters seja false. Teste antes com dry_run. Com uma chave cujas gravações exigem aprovação, aguarda até uma pessoa aprovar. Exige rules:delete.',
    'Start the filters\' counts for it over (the default), so it is not challenged again at once.' => 'Zera as contagens dos filtros para ele (o padrão), para que não seja desafiado de novo na hora.',
    'Sync the edge firewalls' => 'Sincronizar os firewalls de borda',
    'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.' => 'Coloca agora na fila uma sincronização dos bloqueios permanentes com os firewalls de borda, como faz o botão Sincronizar do painel, a menos que já haja uma na fila. Teste antes com dry_run. Com uma chave cujas gravações exigem aprovação, aguarda até uma pessoa aprovar. Exige edge:sync.',
    'Where each kind of data is kept (counters, rules, logs, settings): its store or connection, driver and table, or the class the app bound in its place, and whether every server sees the same data.' => 'Onde cada tipo de dado fica (contadores, regras, logs, configurações): o store ou a conexão, o driver e a tabela, ou a classe que o app registrou no lugar, e se todos os servidores veem os mesmos dados.',
    'The firewall is switched on (shieldon.enabled).' => 'O firewall está ativado (shieldon.enabled).',
    'The inspection stages switched on, in the order they run: a stage by its class name, a component built in the panel as component:<id>.' => 'As etapas de inspeção ativadas, na ordem em que rodam: uma etapa pelo nome da classe, um componente criado no painel como component:<id>.',
    'How long a challenged visitor stays banned; null when the challenge lasts only as long as the window that tripped.' => 'Por quanto tempo um visitante desafiado fica bloqueado; null quando o desafio dura só o tempo da janela que o disparou.',
    'Repeated attempts while banned turn a temporary ban into a permanent one.' => 'Tentativas repetidas durante o bloqueio transformam um bloqueio temporário em permanente.',
    'Blocked and challenged requests are logged (shieldon.logs.enabled).' => 'As requisições bloqueadas e desafiadas são registradas em log (shieldon.logs.enabled).',
    'The providers switched on (edge.drivers).' => 'Os provedores ativados (edge.drivers).',
    'A sync only logs what it would change.' => 'Uma sincronização só registra em log o que alteraria.',
    'The most bans pushed, the most recent first.' => 'O máximo de bloqueios enviados, os mais recentes primeiro.',
    'Why a provider cannot be used, by its name.' => 'Por que um provedor não pode ser usado, pelo nome dele.',
    'The last sync of each provider; null when they cannot be read.' => 'A última sincronização de cada provedor; null quando não podem ser lidas.',
    'The trusted proxy preset (shieldon.trusted_proxies.preset).' => 'A predefinição de proxy confiável (shieldon.trusted_proxies.preset).',
    'Entries held, bans pending and kept off, and held entries the next sync takes off.' => 'Entradas na borda, bloqueios pendentes e mantidos fora, e as entradas na borda que a próxima sincronização vai retirar.',
    'Bans past max_entries, which are not pushed.' => 'Bloqueios acima de max_entries, que não são enviados.',
    'A sync is queued and has not started.' => 'Uma sincronização está na fila e ainda não começou.',
    'Bans left out, by why.' => 'Bloqueios deixados de fora, por motivo.',
    'Entries the provider holds after the sync; null when its list could not be read.' => 'Entradas que o provedor tem após a sincronização; null quando a lista dele não pôde ser lida.',
    'Why the sync failed; null when it succeeded.' => 'Por que a sincronização falhou; null quando deu certo.',
    'The provider\'s last sync; null before the first.' => 'A última sincronização do provedor; null antes da primeira.',
    'With keep_ban false: the addresses whose bans were lifted.' => 'Com keep_ban false: os endereços cujos bloqueios foram removidos.',
    'With keep_ban false: the addresses that had no ban.' => 'Com keep_ban false: os endereços que não tinham bloqueio.',
    'With keep_ban true: the addresses added to never_block.' => 'Com keep_ban true: os endereços adicionados a never_block.',
    'With keep_ban true: never_block as it is now.' => 'Com keep_ban true: never_block como está agora.',
    'Active rules by type.' => 'Regras ativas por tipo.',
    'Logged requests of the last 24 hours by action.' => 'Requisições registradas nas últimas 24 horas, por ação.',
    'Logged requests of the last "days" days by action.' => 'Requisições registradas nos últimos "days" dias, por ação.',
    'Until it expires; null when it never does.' => 'Até quando vale; null quando nunca expira.',
    'Requests the address kept sending while banned.' => 'Requisições que o endereço continuou enviando enquanto estava bloqueado.',
    'Where the rule stands at the edge firewalls; null for a rule never pushed. Only in the list.' => 'A situação da regra nos firewalls de borda; null para uma regra nunca enviada. Só na lista.',
    'Held by every provider, by some, kept off all of them, or not pushed yet.' => 'Presente em todos os provedores, em alguns, mantida fora de todos ou ainda não enviada.',
    'Why it is kept off a provider.' => 'Por que ela é mantida fora de um provedor.',
    'Where it stands with each provider, by its name.' => 'A situação em cada provedor, pelo nome dele.',
    'The entry as the provider holds it.' => 'A entrada como o provedor a tem.',
    'Held and kept by the next sync, held and taken off by it, added by it, or kept off.' => 'Presente e mantida pela próxima sincronização, presente e retirada por ela, adicionada por ela ou mantida fora.',
    'Why it is kept off or taken off.' => 'Por que ela é mantida fora ou retirada.',
    'The ban it stands for; null when there is none.' => 'O bloqueio que ela representa; null quando não há nenhum.',
    'The values it takes, when it takes only some.' => 'Os valores que aceita, quando aceita apenas alguns.',
    'Values it is likely to take; others are accepted.' => 'Valores prováveis; outros também são aceitos.',
    'The value in force.' => 'O valor em vigor.',
    'The value config/shieldon.php gives it, which forgetting the stored value brings back.' => 'O valor que config/shieldon.php define, restaurado quando o valor guardado é descartado.',
    'The provider\'s list was read.' => 'A lista do provedor foi lida.',
    'It could not be read.' => 'Não foi possível lê-la.',
    'With keep_ban false: the bans lifted.' => 'Com keep_ban false: os bloqueios removidos.',
    'With keep_ban true: the addresses kept off the edge.' => 'Com keep_ban true: os endereços mantidos fora da borda.',
    'For a credential, whose value and default are always null: whether one is in force.' => 'Para uma credencial, cujo valor e padrão são sempre null: se há uma em vigor.',
    'For a credential: whether config/shieldon.php gives one.' => 'Para uma credencial: se config/shieldon.php define uma.',
];
