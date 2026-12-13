<?php

declare(strict_types=1);

// The panel's API docs in this language: each English text of the
// OpenAPI document and the MCP catalog => its translation. A key must
// match the English exactly; see Shieldon\Laravel\Http\Panel\DocsTranslator.
return [
    'Shieldon REST API' => 'Shieldon REST API',
    'The firewall\'s rules, logs, edge firewalls and audit log, for scripts and agents.' => 'Betikler ve ajanlar için güvenlik duvarının kuralları, kayıtları, uç güvenlik duvarları ve denetim kaydı.',
    'Every request carries an API key made on the panel\'s API keys screen: `Authorization: Bearer shd_...`. A key holds scopes ("resource:action") its account holds itself, and is checked again on every request: it stops working when revoked, expired, used from an address outside its allow list, or when its account is deleted, and loses a scope as soon as its account does.

Errors share one shape: `{"error": {"code", "message"}}`, with `fields` on 422, `permission` on 403 and `retry_after` on 429. Each key has a rate limit a minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); past it the answer is 429 with `Retry-After`.

A ban made with a key is refused (422, `refusal` says why) for a private or reserved address, the server\'s own addresses (edge `never_block`), an allowed address or a verified search engine crawler, and past the key\'s bans an hour (429, `refusal`: `limit`). A key whose writes need a person\'s approval only reads here; its writes go through the MCP server, which holds them for approval.

Every change made with a key is recorded in the audit log under the key\'s name. Times are ISO 8601 in UTC. The examples use addresses set aside for documentation (RFC 5737, RFC 3849); a real ban made with a key refuses them as reserved.' => 'Her istek, panelin API anahtarları ekranında oluşturulan bir API anahtarı taşır: `Authorization: Bearer shd_...`. Bir anahtar, hesabının sahip olduğu kapsamları ("resource:action") taşır ve her istekte yeniden denetlenir: iptal edildiğinde, süresi dolduğunda, izin listesindeki adresler dışından kullanıldığında veya hesabı silindiğinde çalışmayı durdurur; hesabı bir kapsamı kaybettiğinde anahtar da o kapsamı hemen kaybeder.

Hatalar tek bir biçimi paylaşır: `{"error": {"code", "message"}}`; 422 yanıtında `fields`, 403 yanıtında `permission` ve 429 yanıtında `retry_after` eklenir. Her anahtarın dakika başına bir istek sınırı vardır (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); bu sınır aşıldığında `Retry-After` başlığıyla 429 döndürülür.

Bir anahtarla yapılan engelleme, özel veya ayrılmış bir adres, sunucunun kendi adresleri (uç `never_block`), izin verilmiş bir adres veya doğrulanmış bir arama motoru botu için reddedilir (422, `refusal` nedenini belirtir); anahtarın saat başına engel sınırı aşıldığında da reddedilir (429, `refusal`: `limit`). Yazma işlemleri bir kişinin onayını gerektiren bir anahtar burada yalnızca okuma yapar; yazma işlemleri, bunları onay için bekleten MCP sunucusu üzerinden yapılır.

Bir anahtarla yapılan her değişiklik, denetim kaydına o anahtarın adıyla işlenir. Zamanlar UTC olarak ISO 8601 biçimindedir. Örneklerde belgeleme için ayrılmış adresler (RFC 5737, RFC 3849) kullanılır; bir anahtarla yapılan gerçek bir engelleme bunları ayrılmış adres olarak reddeder.',
    'The key in use.' => 'Kullanılan anahtar.',
    'What the firewall stopped lately.' => 'Güvenlik duvarının son zamanlarda durdurdukları.',
    'Stored allows and bans.' => 'Kayıtlı izinler ve engeller.',
    'Blocked and challenged requests.' => 'Engellenen ve doğrulamaya yönlendirilen istekler.',
    'The edge firewalls: status, sync and blocklists.' => 'Uç güvenlik duvarları: durum, eşitleme ve engelleme listeleri.',
    'The settings in force (read only; credentials never shown).' => 'Geçerli ayarlar (salt okunur; kimlik bilgileri asla gösterilmez).',
    'Who changed what.' => 'Kimin neyi değiştirdiği.',
    'How the install is set up and whether it is healthy (read only; secrets only "set" or "not set").' => 'Kurulumun nasıl yapılandırıldığı ve sağlıklı olup olmadığı (salt okunur; gizli bilgiler yalnızca "set" veya "not set").',
    'The key in use: its name, scopes and limits.' => 'Kullanılan anahtar: adı, kapsamları ve sınırları.',
    'OK.' => 'Tamam.',
    'This document.' => 'Bu belge.',
    'The dashboard\'s figures and how the firewall is set up.' => 'Panodaki veriler ve güvenlik duvarının nasıl yapılandırıldığı.',
    'The stored rules, newest first; ?ip= for one address.' => 'Kayıtlı kurallar, en yenisi en üstte; tek bir adres için ?ip=.',
    'Allow or ban an address, for good or for a number of seconds. 409 when it has a rule already.' => 'Bir adrese kalıcı olarak veya belirtilen saniye boyunca izin verin ya da engelleyin. Adresin zaten bir kuralı varsa 409 döner.',
    'An IPv4 or IPv6 address.' => 'Bir IPv4 veya IPv6 adresi.',
    'For how long; null or left out for good.' => 'Ne kadar süreyle; kalıcı olması için null verin veya boş bırakın.',
    'The rule of one address.' => 'Tek bir adresin kuralı.',
    'Store a rule for the address, replacing any it has.' => 'Adres için bir kural kaydeder ve varsa mevcut kuralının yerine koyar.',
    'Lift a ban or take an allow back. Lifting a ban starts the address\'s filter counts over unless reset_counters is 0.' => 'Bir engeli kaldırır veya bir izni geri alır. Bir engeli kaldırmak, reset_counters 0 olmadığı sürece adresin filtre sayaçlarını sıfırlar.',
    'Removed.' => 'Kaldırıldı.',
    'The log of blocked and challenged requests, newest first.' => 'Engellenen ve doğrulamaya yönlendirilen isteklerin kaydı, en yenisi en üstte.',
    'How the edge firewalls are set up and what the last sync of each did. Never a credential.' => 'Uç güvenlik duvarlarının nasıl yapılandırıldığı ve her birinin son eşitlemesinde ne yaptığı. Hiçbir zaman kimlik bilgisi içermez.',
    'Queue a sync of the edge firewalls now. 422 when none is switched on.' => 'Uç güvenlik duvarları için şimdi bir eşitlemeyi kuyruğa alır. Hiçbiri açık değilse 422 döner.',
    'Read the provider\'s list with the saved settings; nothing is changed. A failure is "ok": false with a safe message.' => 'Kayıtlı ayarlarla sağlayıcının listesini okur; hiçbir şey değiştirilmez. Hata durumunda güvenli bir mesajla "ok": false döner.',
    'What the provider holds after its last sync, or the bans pending or kept off it.' => 'Sağlayıcının son eşitlemeden sonra tuttukları ya da onu bekleyen veya ondan uzak tutulan engeller.',
    'Ban an address for good; the next sync pushes it to every provider. 409 when it has a rule already.' => 'Bir adresi kalıcı olarak engeller; sonraki eşitleme bunu tüm sağlayıcılara gönderir. Adresin zaten bir kuralı varsa 409 döner.',
    'Take addresses off the edge firewalls: lift their bans, or keep the bans and list the addresses in never_block.' => 'Adresleri uç güvenlik duvarlarından kaldırır: engellerini kaldırır ya da engelleri koruyup adresleri never_block listesine ekler.',
    'The settings in force, each with its value, default and whether it is stored.' => 'Geçerli ayarlar; her birinin değeri, varsayılanı ve panelde kayıtlı olup olmadığıyla birlikte.',
    'The audit log, newest first.' => 'Denetim kaydı, en yenisi en üstte.',
    'Part of the name an entry was recorded under, in any case.' => 'Bir girdinin kaydedildiği adın bir kısmı; büyük/küçük harf farkı gözetilmez.',
    'How the install is set up (versions, environment, the switches of config/shieldon.php with the environment variable that sets each, cached configuration and routes) and the checks of shieldon:doctor without network calls. Credentials, APP_KEY, tokens and webhook URLs are only true (set) or false (not set).' => 'Kurulumun nasıl yapılandırıldığı (sürümler, ortam, config/shieldon.php içindeki anahtarlar ve her birini belirleyen ortam değişkeni, önbelleğe alınmış yapılandırma ve rotalar) ile ağ çağrısı yapılmadan shieldon:doctor kontrolleri. Kimlik bilgileri, APP_KEY, token\'lar ve webhook URL\'leri yalnızca true (ayarlı) veya false (ayarlı değil) olarak gösterilir.',
    'An API key: "shd_" followed by its id and secret.' => 'Bir API anahtarı: "shd_" ön eki, ardından kimliği ve gizli anahtarı.',
    'ISO 8601, inclusive.' => 'ISO 8601, dahil.',
    'ISO 8601, exclusive.' => 'ISO 8601, hariç.',
    'No key, or a key that is unknown, revoked, expired, used from an address it does not allow, or whose account is gone.' => 'Anahtar yok ya da anahtar bilinmiyor, iptal edilmiş, süresi dolmuş, izin vermediği bir adresten kullanılmış veya hesabı silinmiş.',
    'The key lacks the permission (error.permission), or its account does. A key whose writes need a person\'s approval only reads here: a write it holds answers with error.approval_required true; make it through the MCP server, or with a key without approval.' => 'Anahtarın veya hesabının ilgili izni yok (error.permission). Yazma işlemleri bir kişinin onayını gerektiren bir anahtar burada yalnızca okuma yapar: sahip olduğu bir yazma işlemi error.approval_required true yanıtını döndürür; işlemi MCP sunucusu üzerinden veya onay gerektirmeyen bir anahtarla yapın.',
    'Not found.' => 'Bulunamadı.',
    'The address has a rule already. On /edge/blocklist the message ends "; change it on the Rules page." instead.' => 'Adresin zaten bir kuralı var. /edge/blocklist üzerinde mesaj bunun yerine "; change it on the Rules page." ile biter.',
    'The input is refused; error.fields has the messages by input, error.refusal why a ban may not be made with a key.' => 'Girdi reddedildi; error.fields alana göre mesajları, error.refusal ise bir anahtarla neden engelleme yapılamadığını içerir.',
    'Past the key\'s rate limit or its bans an hour (error.refusal "limit"), or too many refused keys from this address; see Retry-After.' => 'Anahtarın dakika başına istek sınırı veya saat başına engel sınırı aşıldı (error.refusal "limit") ya da bu adresten çok fazla reddedilen anahtar denemesi yapıldı; Retry-After başlığına bakın.',
    'The key holds the permission, but its writes need a person\'s approval: on the REST API it only reads.' => 'Anahtar bu izne sahip, ancak yazma işlemleri bir kişinin onayını gerektiriyor: REST API\'de yalnızca okuma yapar.',
    'Why a hard limit refused a ban.' => 'Kesin bir sınırın bir engellemeyi neden reddettiği.',
    'What the row is (mcp, rest_api, debug...), or the environment variable\'s name in "variables".' => 'Satırın ne olduğu (mcp, rest_api, debug...) veya "variables" içinde ortam değişkeninin adı.',
    'For kind "secret", only whether it is set.' => '"secret" türü için yalnızca ayarlı olup olmadığı.',
    'The config key, such as shieldon.mcp.enabled.' => 'Yapılandırma anahtarı; örneğin shieldon.mcp.enabled.',
    'The environment variable config/shieldon.php reads it from.' => 'config/shieldon.php dosyasının bunu okuduğu ortam değişkeni.',
    'The panel page it can be changed on: a stage\'s options are changed on its card of the Rule components page.' => 'Değiştirilebileceği panel sayfası: bir aşamanın seçenekleri, Kural bileşenleri sayfasındaki kendi kartından değiştirilir.',
    'The inspection stage whose option it is (ip, frequency...), shown on that stage\'s card of the Rule components page; null for the others.' => 'Bu seçeneğin ait olduğu denetim aşaması (ip, frequency...); Kural bileşenleri sayfasındaki ilgili aşama kartında gösterilir; diğerleri için null.',
    'A value stored from the panel is in force over the configuration.' => 'Panelden kaydedilen bir değer, yapılandırmadaki değerin yerine geçerli.',
    'The command that changes it.' => 'Bunu değiştiren komut.',
    'Empty: it continues the check before it.' => 'Boş: kendisinden önceki kontrolü sürdürür.',
    'The configuration file the variables were read from.' => 'Değişkenlerin okunduğu yapılandırma dosyası.',
    'The public id, after "shd_".' => '"shd_" sonrasında gelen genel kimlik.',
    'What the key was given.' => 'Anahtara verilen kapsamlar.',
    'What it may do now: its scopes its account still holds.' => 'Şu anda yapabilecekleri: hesabının hâlâ sahip olduğu kapsamları.',
    'Requests a minute.' => 'Dakika başına istek.',
    'Its writes need a person\'s approval: it only reads on this API.' => 'Yazma işlemleri bir kişinin onayını gerektirir: bu API\'de yalnızca okuma yapar.',
    'The most bans it may make in an hour.' => 'Bir saatte yapabileceği en fazla engel sayısı.',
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
  also has a limit of bans an hour. A refusal says which; do not try to work around it.' => 'Shieldon, bu sitenin web uygulaması güvenlik duvarıdır. Neyi neden engellediğini görmek ve
anahtar izin verdiğinde bir adresi engellemek, engelini kaldırmak ya da engelleri uç güvenlik
duvarlarına göndermek için bu araçları kullanın.

- Önce okuyun: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Her yazma aracı (ban_ip, unban_ip, sync_edge), işlemi yapmadan ne yapacağını göstermek için
  "dry_run": true alır. Gerçek bir çağrıdan önce bunu kullanın ve nedenini açıklayan bir "note" verin.
- Bazı anahtarlar her yazma işlemi için bir kişinin onayını gerektirir: bu durumda yanıt "pending" olur ve
  panelde biri onaylayana kadar hiçbir şey yapılmaz. Tekrar istemeyin.
- Bazı adresler bir anahtarla asla engellenemez: özel ve ayrılmış aralıklar, sunucunun kendi adresleri,
  izin verilmiş adresler ve doğrulanmış arama motoru botları. Her anahtarın saat başına engel sınırı da
  vardır. Bir ret yanıtı nedenini söyler; bunu aşmaya çalışmayın.',
    'Get the dashboard' => 'Panoyu getir',
    'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.' => 'Güvenlik duvarının son günde ve son günlerde ne kadar isteği engellediği, tuttuğu kurallar ve nasıl yapılandırıldığı (açık/kapalı durumu, aşamalar, CAPTCHA, engel süresi). dashboard:view gerekir.',
    'Search the firewall log' => 'Güvenlik duvarı kayıtlarında ara',
    'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.' => 'Güvenlik duvarının ziyaretçilere ne yaptığı, en yenisi en üstte: adres, işlem (deny, challenge, queue), neden, istek ve zaman; filtreler ve sayfalama ile. logs:view gerekir.',
    'Only this IP address.' => 'Yalnızca bu IP adresi.',
    'Only this action.' => 'Yalnızca bu işlem.',
    'Only this reason.' => 'Yalnızca bu neden.',
    'From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.' => 'Bu ISO 8601 zamanından itibaren; örneğin 2026-12-01T00:00:00Z.',
    'Before this ISO 8601 time.' => 'Bu ISO 8601 zamanından önce.',
    'The page, from 1.' => 'Sayfa numarası, 1\'den başlar.',
    'Entries a page, 25 by default.' => 'Sayfa başına girdi sayısı, varsayılan olarak 25.',
    'List the rules' => 'Kuralları listele',
    'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.' => 'Kayıtlı kurallar, en yenisi en üstte: izinler, engeller ve güvenlik duvarının geçici engelleri; her birinin nedeni, bitiş zamanı ve uç güvenlik duvarlarındaki durumuyla birlikte. rules:view gerekir.',
    'Only the rule of this IP address.' => 'Yalnızca bu IP adresinin kuralı.',
    'Only rules of this type.' => 'Yalnızca bu türdeki kurallar.',
    'Rules a page, 25 by default.' => 'Sayfa başına kural sayısı, varsayılan olarak 25.',
    'Check an IP address' => 'Bir IP adresini kontrol et',
    'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.' => 'Bir IP adresinin durumu: izinli, engelli, güvenlik duvarı tarafından geçici olarak engelli veya kuralı yok; ayrıca bir anahtarın onu engelleyip engelleyemeyeceği (özel ve ayrılmış aralıklar, sunucunun kendi adresleri, izin verilmiş adresler ve doğrulanmış botlar asla engellenemez). rules:view gerekir.',
    'The IPv4 or IPv6 address.' => 'IPv4 veya IPv6 adresi.',
    'Explain why an IP address is blocked' => 'Bir IP adresinin neden engellendiğini açıkla',
    'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.' => 'Bir IP adresinin neden engellendiği: kuralı (bir kişinin koyduğu engel ya da güvenlik duvarının kendi geçici engeli ve bunu koyan filtre), ne zamandan ne zamana kadar geçerli olduğu ve en son kayıt girdileri, tek bir cümleyle özetlenir. rules:view ve logs:view gerekir.',
    'Get the edge firewalls\' status' => 'Uç güvenlik duvarlarının durumunu getir',
    'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.' => 'Kalıcı engellerin gönderildiği uç güvenlik duvarları (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF): hangilerinin açık olduğu, yalnızca deneme modunda (dry run) çalışıp çalışmadıkları, yapılandırma sorunları ve her birinin son eşitlemesinde neleri eklediği, kaldırdığı ve dışarıda bıraktığı. Hiçbir zaman kimlik bilgisi içermez. edge:view gerekir.',
    'Ban an IP address' => 'Bir IP adresini engelle',
    'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.' => 'Bir IP adresini engelle: buradan gelen tüm istekler "seconds" saniye boyunca veya kalıcı olarak reddedilir ve engel uç güvenlik duvarlarına gönderilir. Yalnızca henüz kuralı olmayan adresler için geçerlidir. Özel veya ayrılmış bir aralık, sunucunun kendi adresleri, izin verilmiş bir adres veya doğrulanmış bir bot asla engellenemez; ayrıca anahtar başına saatlik engel sınırı vardır. Önce dry_run ile deneyin. Yazma işlemleri onay gerektiren bir anahtarla bir kişinin onayını bekler. rules:create gerekir.',
    'How long the ban lasts; leave it out for good.' => 'Engelin ne kadar süreceği; kalıcı olması için boş bırakın.',
    'Why: shown to the person who approves it.' => 'Neden: onaylayacak kişiye gösterilir.',
    'Only say what would happen.' => 'Yalnızca ne olacağını söyle.',
    'Lift the ban of an IP address' => 'Bir IP adresinin engelini kaldır',
    'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.' => 'Bir kişinin veya güvenlik duvarının koyduğu IP adresi engelini kaldırır ve reset_counters false olmadığı sürece filtre sayaçlarını sıfırlar. Önce dry_run ile deneyin. Yazma işlemleri onay gerektiren bir anahtarla bir kişinin onayını bekler. rules:delete gerekir.',
    'Start the filters\' counts for it over (the default), so it is not challenged again at once.' => 'Adres hemen yeniden doğrulamaya yönlendirilmesin diye filtre sayaçlarını sıfırlar (varsayılan).',
    'Sync the edge firewalls' => 'Uç güvenlik duvarlarını eşitle',
    'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.' => 'Paneldeki Şimdi eşitle düğmesinin yaptığı gibi, kuyrukta zaten yoksa kalıcı engellerin uç güvenlik duvarlarına eşitlenmesini şimdi kuyruğa alır. Önce dry_run ile deneyin. Yazma işlemleri onay gerektiren bir anahtarla bir kişinin onayını bekler. edge:sync gerekir.',
    'Where each kind of data is kept (counters, rules, logs, settings): its store or connection, driver and table, or the class the app bound in its place, and whether every server sees the same data.' => 'Her veri türünün (sayaçlar, kurallar, kayıtlar, ayarlar) nerede tutulduğu: deposu veya bağlantısı, sürücüsü ve tablosu ya da uygulamanın bunun yerine bağladığı sınıf ve tüm sunucuların aynı veriyi görüp görmediği.',
    'The firewall is switched on (shieldon.enabled).' => 'Güvenlik duvarı açık (shieldon.enabled).',
    'The inspection stages switched on, in the order they run: a stage by its class name, a component built in the panel as component:<id>.' => 'Açık olan denetim aşamaları, çalışma sırasıyla: bir aşama sınıf adıyla, panelde oluşturulan bir bileşen ise component:<id> olarak.',
    'How long a challenged visitor stays banned; null when the challenge lasts only as long as the window that tripped.' => 'Doğrulamaya yönlendirilen bir ziyaretçinin ne kadar süre engelli kalacağı; doğrulama yalnızca tetiklenen pencere süresi kadar sürüyorsa null.',
    'Repeated attempts while banned turn a temporary ban into a permanent one.' => 'Engelliyken yinelenen denemeler geçici bir engeli kalıcı hale getirir.',
    'Blocked and challenged requests are logged (shieldon.logs.enabled).' => 'Engellenen ve doğrulamaya yönlendirilen istekler kaydedilir (shieldon.logs.enabled).',
    'The providers switched on (edge.drivers).' => 'Açık olan sağlayıcılar (edge.drivers).',
    'A sync only logs what it would change.' => 'Eşitleme yalnızca neleri değiştireceğini kaydeder.',
    'The most bans pushed, the most recent first.' => 'Gönderilen en fazla engel sayısı, en yenisi ilk sırada.',
    'Why a provider cannot be used, by its name.' => 'Adına göre bir sağlayıcının neden kullanılamadığı.',
    'The last sync of each provider; null when they cannot be read.' => 'Her sağlayıcının son eşitlemesi; okunamadığında null.',
    'The trusted proxy preset (shieldon.trusted_proxies.preset).' => 'Güvenilir proxy ön ayarı (shieldon.trusted_proxies.preset).',
    'Entries held, bans pending and kept off, and held entries the next sync takes off.' => 'Uçta tutulan girdiler, bekleyen ve uzak tutulan engeller ile sonraki eşitlemenin kaldıracağı tutulan girdiler.',
    'Bans past max_entries, which are not pushed.' => 'max_entries sınırını aşan ve gönderilmeyen engeller.',
    'A sync is queued and has not started.' => 'Bir eşitleme kuyrukta ve henüz başlamadı.',
    'Bans left out, by why.' => 'Nedenine göre dışarıda bırakılan engeller.',
    'Entries the provider holds after the sync; null when its list could not be read.' => 'Eşitlemeden sonra sağlayıcının tuttuğu girdiler; listesi okunamadığında null.',
    'Why the sync failed; null when it succeeded.' => 'Eşitlemenin neden başarısız olduğu; başarılı olduğunda null.',
    'The provider\'s last sync; null before the first.' => 'Sağlayıcının son eşitlemesi; ilk eşitlemeden önce null.',
    'With keep_ban false: the addresses whose bans were lifted.' => 'keep_ban false iken: engeli kaldırılan adresler.',
    'With keep_ban false: the addresses that had no ban.' => 'keep_ban false iken: engeli bulunmayan adresler.',
    'With keep_ban true: the addresses added to never_block.' => 'keep_ban true iken: never_block listesine eklenen adresler.',
    'With keep_ban true: never_block as it is now.' => 'keep_ban true iken: never_block listesinin şu anki hali.',
    'Active rules by type.' => 'Türüne göre etkin kurallar.',
    'Logged requests of the last 24 hours by action.' => 'İşleme göre son 24 saatte kaydedilen istekler.',
    'Logged requests of the last "days" days by action.' => 'İşleme göre son "days" günde kaydedilen istekler.',
    'Until it expires; null when it never does.' => 'Bitiş zamanı; hiç bitmiyorsa null.',
    'Requests the address kept sending while banned.' => 'Adresin engelliyken göndermeye devam ettiği istekler.',
    'Where the rule stands at the edge firewalls; null for a rule never pushed. Only in the list.' => 'Kuralın uç güvenlik duvarlarındaki durumu; asla gönderilmeyen bir kural için null. Yalnızca listede yer alır.',
    'Held by every provider, by some, kept off all of them, or not pushed yet.' => 'Tüm sağlayıcılarda tutuluyor, bazılarında tutuluyor, hepsinden uzak tutuluyor veya henüz gönderilmedi.',
    'Why it is kept off a provider.' => 'Bir sağlayıcıdan neden uzak tutulduğu.',
    'Where it stands with each provider, by its name.' => 'Adına göre her sağlayıcıdaki durumu.',
    'The entry as the provider holds it.' => 'Girdinin sağlayıcıda tutulduğu hali.',
    'Held and kept by the next sync, held and taken off by it, added by it, or kept off.' => 'Tutuluyor ve sonraki eşitlemede korunacak, tutuluyor ve kaldırılacak, sonraki eşitlemede eklenecek ya da uzak tutuluyor.',
    'Why it is kept off or taken off.' => 'Neden uzak tutulduğu veya kaldırıldığı.',
    'The ban it stands for; null when there is none.' => 'Karşılık geldiği engel; yoksa null.',
    'The values it takes, when it takes only some.' => 'Yalnızca belirli değerler alabildiğinde aldığı değerler.',
    'Values it is likely to take; others are accepted.' => 'Alması olası değerler; başka değerler de kabul edilir.',
    'The value in force.' => 'Geçerli değer.',
    'The value config/shieldon.php gives it, which forgetting the stored value brings back.' => 'config/shieldon.php dosyasının verdiği değer; kayıtlı değer unutulduğunda bu değer geri gelir.',
    'The provider\'s list was read.' => 'Sağlayıcının listesi okundu.',
    'It could not be read.' => 'Okunamadı.',
    'With keep_ban false: the bans lifted.' => 'keep_ban false iken: kaldırılan engeller.',
    'With keep_ban true: the addresses kept off the edge.' => 'keep_ban true iken: uçtan uzak tutulan adresler.',
    'For a credential, whose value and default are always null: whether one is in force.' => 'Değeri ve varsayılanı her zaman null olan bir kimlik bilgisi için: geçerli bir değerin olup olmadığı.',
    'For a credential: whether config/shieldon.php gives one.' => 'Bir kimlik bilgisi için: config/shieldon.php dosyasının bir değer verip vermediği.',
];
