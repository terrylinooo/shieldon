<?php

declare(strict_types=1);

// The panel's API docs in this language: each English text of the
// OpenAPI document and the MCP catalog => its translation. A key must
// match the English exactly; see Shieldon\Laravel\Http\Panel\DocsTranslator.
return [
    'Shieldon REST API' => 'Shieldon REST API',
    'The firewall\'s rules, logs, edge firewalls and audit log, for scripts and agents.' => 'Aturan, log, firewall edge, dan log audit firewall, untuk skrip dan agen.',
    'Every request carries an API key made on the panel\'s API keys screen: `Authorization: Bearer shd_...`. A key holds scopes ("resource:action") its account holds itself, and is checked again on every request: it stops working when revoked, expired, used from an address outside its allow list, or when its account is deleted, and loses a scope as soon as its account does.

Errors share one shape: `{"error": {"code", "message"}}`, with `fields` on 422, `permission` on 403 and `retry_after` on 429. Each key has a rate limit a minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); past it the answer is 429 with `Retry-After`.

A ban made with a key is refused (422, `refusal` says why) for a private or reserved address, the server\'s own addresses (edge `never_block`), an allowed address or a verified search engine crawler, and past the key\'s bans an hour (429, `refusal`: `limit`). A key whose writes need a person\'s approval only reads here; its writes go through the MCP server, which holds them for approval.

Every change made with a key is recorded in the audit log under the key\'s name. Times are ISO 8601 in UTC. The examples use addresses set aside for documentation (RFC 5737, RFC 3849); a real ban made with a key refuses them as reserved.' => 'Setiap permintaan menyertakan kunci API yang dibuat di layar Kunci API pada panel: `Authorization: Bearer shd_...`. Kunci memiliki cakupan ("resource:action") yang juga dimiliki akunnya sendiri, dan diperiksa ulang di setiap permintaan: kunci berhenti berfungsi jika dicabut, kedaluwarsa, digunakan dari alamat di luar daftar izinnya, atau jika akunnya dihapus, dan kehilangan suatu cakupan begitu akunnya kehilangan cakupan tersebut.

Semua kesalahan memiliki satu bentuk: `{"error": {"code", "message"}}`, dengan `fields` pada 422, `permission` pada 403, dan `retry_after` pada 429. Setiap kunci memiliki batas laju per menit (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); jika terlampaui, responsnya 429 dengan `Retry-After`.

Blokir yang dibuat dengan kunci akan ditolak (422, `refusal` menjelaskan alasannya) untuk alamat privat atau cadangan, alamat milik server sendiri (`never_block` edge), alamat yang diizinkan, atau crawler mesin pencari yang terverifikasi, serta jika melebihi batas blokir per jam milik kunci tersebut (429, `refusal`: `limit`). Kunci yang penulisannya memerlukan persetujuan manusia hanya dapat membaca di sini; operasi tulisnya melalui server MCP, yang menahannya untuk disetujui.

Setiap perubahan yang dibuat dengan kunci dicatat di log audit atas nama kunci tersebut. Waktu menggunakan ISO 8601 dalam UTC. Contoh-contoh menggunakan alamat yang dicadangkan untuk dokumentasi (RFC 5737, RFC 3849); blokir sungguhan yang dibuat dengan kunci akan menolaknya sebagai alamat cadangan.',
    'The key in use.' => 'Kunci yang sedang digunakan.',
    'What the firewall stopped lately.' => 'Apa yang baru-baru ini dihentikan firewall.',
    'Stored allows and bans.' => 'Izin dan blokir yang tersimpan.',
    'Blocked and challenged requests.' => 'Permintaan yang diblokir dan diminta verifikasi.',
    'The edge firewalls: status, sync and blocklists.' => 'Firewall edge: status, sinkronisasi, dan daftar blokir.',
    'The settings in force (read only; credentials never shown).' => 'Pengaturan yang berlaku (hanya-baca; kredensial tidak pernah ditampilkan).',
    'Who changed what.' => 'Siapa mengubah apa.',
    'How the install is set up and whether it is healthy (read only; secrets only "set" or "not set").' => 'Konfigurasi dan kondisi instalasi (hanya-baca; rahasia hanya ditampilkan sebagai "sudah diatur" atau "belum diatur").',
    'The key in use: its name, scopes and limits.' => 'Kunci yang sedang digunakan: nama, cakupan, dan batasnya.',
    'OK.' => 'OK.',
    'This document.' => 'Dokumen ini.',
    'The dashboard\'s figures and how the firewall is set up.' => 'Angka-angka di dasbor dan konfigurasi firewall.',
    'The stored rules, newest first; ?ip= for one address.' => 'Aturan tersimpan, yang terbaru di awal; ?ip= untuk satu alamat.',
    'Allow or ban an address, for good or for a number of seconds. 409 when it has a rule already.' => 'Izinkan atau blokir alamat, secara permanen atau selama sejumlah detik. 409 jika alamat sudah memiliki aturan.',
    'An IPv4 or IPv6 address.' => 'Alamat IPv4 atau IPv6.',
    'For how long; null or left out for good.' => 'Durasinya; null atau dihilangkan berarti permanen.',
    'The rule of one address.' => 'Aturan untuk satu alamat.',
    'Store a rule for the address, replacing any it has.' => 'Simpan aturan untuk alamat tersebut, menggantikan aturan yang sudah ada.',
    'Lift a ban or take an allow back. Lifting a ban starts the address\'s filter counts over unless reset_counters is 0.' => 'Buka blokir atau cabut izin. Membuka blokir mengulang hitungan filter untuk alamat tersebut dari awal, kecuali reset_counters bernilai 0.',
    'Removed.' => 'Dihapus.',
    'The log of blocked and challenged requests, newest first.' => 'Log permintaan yang diblokir dan diminta verifikasi, yang terbaru di awal.',
    'How the edge firewalls are set up and what the last sync of each did. Never a credential.' => 'Konfigurasi firewall edge dan hasil sinkronisasi terakhir masing-masing. Kredensial tidak pernah ditampilkan.',
    'Queue a sync of the edge firewalls now. 422 when none is switched on.' => 'Masukkan sinkronisasi firewall edge ke antrean sekarang. 422 jika tidak ada yang diaktifkan.',
    'Read the provider\'s list with the saved settings; nothing is changed. A failure is "ok": false with a safe message.' => 'Membaca daftar penyedia dengan pengaturan yang tersimpan; tidak ada yang diubah. Kegagalan ditandai "ok": false dengan pesan yang aman.',
    'What the provider holds after its last sync, or the bans pending or kept off it.' => 'Isi daftar penyedia setelah sinkronisasi terakhirnya, atau blokir yang menunggu dikirim atau tidak dikirim ke penyedia tersebut.',
    'Ban an address for good; the next sync pushes it to every provider. 409 when it has a rule already.' => 'Blokir alamat secara permanen; sinkronisasi berikutnya mengirimkannya ke setiap penyedia. 409 jika alamat sudah memiliki aturan.',
    'Take addresses off the edge firewalls: lift their bans, or keep the bans and list the addresses in never_block.' => 'Hapus alamat dari firewall edge: buka blokirnya, atau pertahankan blokirnya dan cantumkan alamat tersebut di never_block.',
    'The settings in force, each with its value, default and whether it is stored.' => 'Pengaturan yang berlaku, masing-masing dengan nilainya, nilai default-nya, dan apakah disimpan di panel.',
    'The audit log, newest first.' => 'Log audit, yang terbaru di awal.',
    'Part of the name an entry was recorded under, in any case.' => 'Sebagian dari nama yang tercatat pada entri, tanpa membedakan huruf besar dan kecil.',
    'How the install is set up (versions, environment, the switches of config/shieldon.php with the environment variable that sets each, cached configuration and routes) and the checks of shieldon:doctor without network calls. Credentials, APP_KEY, tokens and webhook URLs are only true (set) or false (not set).' => 'Konfigurasi instalasi (versi, lingkungan, sakelar di config/shieldon.php beserta variabel lingkungan yang mengatur masing-masing, cache konfigurasi dan route) serta pemeriksaan shieldon:doctor tanpa panggilan jaringan. Kredensial, APP_KEY, token, dan URL webhook hanya ditampilkan sebagai true (sudah diatur) atau false (belum diatur).',
    'An API key: "shd_" followed by its id and secret.' => 'Kunci API: "shd_" diikuti ID dan rahasianya.',
    'ISO 8601, inclusive.' => 'ISO 8601, inklusif.',
    'ISO 8601, exclusive.' => 'ISO 8601, eksklusif.',
    'No key, or a key that is unknown, revoked, expired, used from an address it does not allow, or whose account is gone.' => 'Tidak ada kunci, atau kunci tidak dikenal, dicabut, kedaluwarsa, digunakan dari alamat yang tidak diizinkannya, atau akunnya sudah tidak ada.',
    'The key lacks the permission (error.permission), or its account does. A key whose writes need a person\'s approval only reads here: a write it holds answers with error.approval_required true; make it through the MCP server, or with a key without approval.' => 'Kunci tidak memiliki izin tersebut (error.permission), atau akunnya yang tidak memilikinya. Kunci yang penulisannya memerlukan persetujuan manusia hanya dapat membaca di sini: operasi tulis yang ditahannya menjawab dengan error.approval_required true; lakukan melalui server MCP, atau dengan kunci tanpa persetujuan.',
    'Not found.' => 'Tidak ditemukan.',
    'The address has a rule already. On /edge/blocklist the message ends "; change it on the Rules page." instead.' => 'Alamat sudah memiliki aturan. Pada /edge/blocklist, pesannya diakhiri dengan "; change it on the Rules page.".',
    'The input is refused; error.fields has the messages by input, error.refusal why a ban may not be made with a key.' => 'Input ditolak; error.fields berisi pesan per input, error.refusal berisi alasan blokir tidak boleh dibuat dengan kunci.',
    'Past the key\'s rate limit or its bans an hour (error.refusal "limit"), or too many refused keys from this address; see Retry-After.' => 'Melebihi batas laju kunci atau batas blokir per jamnya (error.refusal "limit"), atau terlalu banyak kunci yang ditolak dari alamat ini; lihat Retry-After.',
    'The key holds the permission, but its writes need a person\'s approval: on the REST API it only reads.' => 'Kunci memiliki izin tersebut, tetapi penulisannya memerlukan persetujuan manusia: di REST API, kunci ini hanya dapat membaca.',
    'Why a hard limit refused a ban.' => 'Alasan suatu batas mutlak menolak blokir.',
    'What the row is (mcp, rest_api, debug...), or the environment variable\'s name in "variables".' => 'Apa isi baris ini (mcp, rest_api, debug...), atau nama variabel lingkungan di "variables".',
    'For kind "secret", only whether it is set.' => 'Untuk jenis "secret", hanya apakah sudah diatur.',
    'The config key, such as shieldon.mcp.enabled.' => 'Kunci konfigurasi, misalnya shieldon.mcp.enabled.',
    'The environment variable config/shieldon.php reads it from.' => 'Variabel lingkungan tempat config/shieldon.php membaca nilainya.',
    'The panel page it can be changed on: a stage\'s options are changed on its card of the Rule components page.' => 'Halaman panel tempat nilai ini dapat diubah: opsi suatu tahap diubah di kartunya pada halaman Komponen aturan.',
    'The inspection stage whose option it is (ip, frequency...), shown on that stage\'s card of the Rule components page; null for the others.' => 'Tahap pemeriksaan pemilik opsi ini (ip, frequency...), ditampilkan di kartu tahap tersebut pada halaman Komponen aturan; null untuk yang lainnya.',
    'A value stored from the panel is in force over the configuration.' => 'Nilai yang disimpan dari panel berlaku dan menimpa konfigurasi.',
    'The command that changes it.' => 'Perintah untuk mengubahnya.',
    'Empty: it continues the check before it.' => 'Kosong: baris ini melanjutkan pemeriksaan sebelumnya.',
    'The configuration file the variables were read from.' => 'File konfigurasi tempat variabel-variabel dibaca.',
    'The public id, after "shd_".' => 'ID publik, setelah "shd_".',
    'What the key was given.' => 'Cakupan yang diberikan kepada kunci.',
    'What it may do now: its scopes its account still holds.' => 'Apa yang boleh dilakukannya sekarang: cakupannya yang masih dimiliki akunnya.',
    'Requests a minute.' => 'Permintaan per menit.',
    'Its writes need a person\'s approval: it only reads on this API.' => 'Penulisannya memerlukan persetujuan manusia: di API ini, kunci hanya dapat membaca.',
    'The most bans it may make in an hour.' => 'Jumlah blokir maksimal yang boleh dibuatnya dalam satu jam.',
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
  also has a limit of bans an hour. A refusal says which; do not try to work around it.' => 'Shieldon adalah web application firewall situs ini. Gunakan tool ini untuk melihat apa yang
diblokirnya dan alasannya, dan, jika kunci mengizinkan, untuk memblokir atau membuka blokir
alamat, atau mengirim blokir ke firewall edge.

- Baca terlebih dahulu: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Setiap tool penulisan (ban_ip, unban_ip, sync_edge) menerima "dry_run": true untuk menunjukkan
  apa yang akan dilakukannya tanpa benar-benar melakukannya. Gunakan sebelum panggilan sungguhan,
  dan sertakan "note" yang menjelaskan alasannya.
- Sebagian kunci memerlukan persetujuan manusia untuk setiap operasi tulis: jawabannya
  kemudian "pending", dan tidak ada yang terjadi sampai seseorang menyetujuinya di panel.
  Jangan meminta lagi.
- Sebagian alamat tidak pernah dapat diblokir dengan kunci: rentang privat dan cadangan,
  alamat milik server sendiri, alamat yang diizinkan, dan crawler mesin pencari yang
  terverifikasi. Setiap kunci juga memiliki batas blokir per jam. Penolakan menyebutkan
  alasannya; jangan mencoba mengakalinya.',
    'Get the dashboard' => 'Ambil dasbor',
    'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.' => 'Seberapa banyak yang diblokir firewall dalam sehari terakhir dan beberapa hari terakhir, aturan yang dimilikinya, dan konfigurasinya (sakelar, tahap, CAPTCHA, lama blokir). Memerlukan dashboard:view.',
    'Search the firewall log' => 'Cari di log firewall',
    'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.' => 'Tindakan firewall terhadap pengunjung, yang terbaru di awal: alamat, tindakan (deny, challenge, queue), alasan, permintaan, dan waktunya, dengan filter dan halaman. Memerlukan logs:view.',
    'Only this IP address.' => 'Hanya alamat IP ini.',
    'Only this action.' => 'Hanya tindakan ini.',
    'Only this reason.' => 'Hanya alasan ini.',
    'From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.' => 'Mulai waktu ISO 8601 ini, misalnya 2026-12-01T00:00:00Z.',
    'Before this ISO 8601 time.' => 'Sebelum waktu ISO 8601 ini.',
    'The page, from 1.' => 'Halaman, dimulai dari 1.',
    'Entries a page, 25 by default.' => 'Entri per halaman, default 25.',
    'List the rules' => 'Tampilkan daftar aturan',
    'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.' => 'Aturan tersimpan, yang terbaru di awal: izin, blokir, dan blokir sementara dari firewall, masing-masing dengan alasan, masa berlaku, dan statusnya di firewall edge. Memerlukan rules:view.',
    'Only the rule of this IP address.' => 'Hanya aturan untuk alamat IP ini.',
    'Only rules of this type.' => 'Hanya aturan dengan tipe ini.',
    'Rules a page, 25 by default.' => 'Aturan per halaman, default 25.',
    'Check an IP address' => 'Periksa alamat IP',
    'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.' => 'Status suatu alamat IP: diizinkan, diblokir, diblokir sementara oleh firewall, atau tanpa aturan; dan apakah kunci boleh memblokirnya (rentang privat dan cadangan, alamat milik server sendiri, alamat yang diizinkan, dan crawler terverifikasi tidak pernah boleh). Memerlukan rules:view.',
    'The IPv4 or IPv6 address.' => 'Alamat IPv4 atau IPv6.',
    'Explain why an IP address is blocked' => 'Jelaskan alasan alamat IP diblokir',
    'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.' => 'Alasan suatu alamat IP diblokir: aturannya (blokir oleh manusia, atau blokir sementara dari firewall beserta filter yang memasangnya), sejak kapan dan sampai kapan, serta entri log terbarunya, dirangkum dalam satu kalimat. Memerlukan rules:view dan logs:view.',
    'Get the edge firewalls\' status' => 'Ambil status firewall edge',
    'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.' => 'Firewall edge (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) tujuan pengiriman blokir permanen: mana yang aktif, apakah hanya uji coba (dry run), masalah konfigurasinya, serta apa yang ditambahkan, dihapus, dan tidak dikirim pada sinkronisasi terakhir masing-masing. Kredensial tidak pernah ditampilkan. Memerlukan edge:view.',
    'Ban an IP address' => 'Blokir alamat IP',
    'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.' => 'Blokir alamat IP: setiap permintaan darinya ditolak, selama "seconds" atau secara permanen, dan blokir dikirim ke firewall edge. Hanya untuk alamat yang belum memiliki aturan. Tidak pernah untuk rentang privat atau cadangan, alamat milik server sendiri, alamat yang diizinkan, atau crawler terverifikasi, dan jumlah blokir per jam untuk setiap kunci dibatasi. Coba dulu dengan dry_run. Dengan kunci yang penulisannya memerlukan persetujuan, permintaan menunggu sampai disetujui manusia. Memerlukan rules:create.',
    'How long the ban lasts; leave it out for good.' => 'Lama blokir; hilangkan untuk blokir permanen.',
    'Why: shown to the person who approves it.' => 'Alasan: ditampilkan kepada orang yang menyetujuinya.',
    'Only say what would happen.' => 'Hanya beri tahu apa yang akan terjadi.',
    'Lift the ban of an IP address' => 'Buka blokir alamat IP',
    'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.' => 'Buka blokir alamat IP, baik blokir oleh manusia maupun dari firewall sendiri, dan ulang hitungan filternya dari awal kecuali reset_counters bernilai false. Coba dulu dengan dry_run. Dengan kunci yang penulisannya memerlukan persetujuan, permintaan menunggu sampai disetujui manusia. Memerlukan rules:delete.',
    'Start the filters\' counts for it over (the default), so it is not challenged again at once.' => 'Ulang hitungan filter untuk alamat ini dari awal (default), agar tidak langsung diminta verifikasi lagi.',
    'Sync the edge firewalls' => 'Sinkronkan firewall edge',
    'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.' => 'Masukkan sinkronisasi blokir permanen ke firewall edge ke antrean sekarang, seperti tombol Sinkronkan di panel, kecuali sudah ada yang di antrean. Coba dulu dengan dry_run. Dengan kunci yang penulisannya memerlukan persetujuan, permintaan menunggu sampai disetujui manusia. Memerlukan edge:sync.',
    'Where each kind of data is kept (counters, rules, logs, settings): its store or connection, driver and table, or the class the app bound in its place, and whether every server sees the same data.' => 'Tempat setiap jenis data disimpan (penghitung, aturan, log, pengaturan): store atau koneksinya, driver dan tabelnya, atau kelas yang di-bind aplikasi sebagai penggantinya, serta apakah semua server melihat data yang sama.',
    'The firewall is switched on (shieldon.enabled).' => 'Firewall diaktifkan (shieldon.enabled).',
    'The inspection stages switched on, in the order they run: a stage by its class name, a component built in the panel as component:<id>.' => 'Tahap pemeriksaan yang diaktifkan, sesuai urutan berjalannya: tahap berdasarkan nama kelasnya, komponen yang dibuat di panel sebagai component:<id>.',
    'How long a challenged visitor stays banned; null when the challenge lasts only as long as the window that tripped.' => 'Berapa lama pengunjung yang diminta verifikasi tetap diblokir; null jika verifikasi hanya berlaku selama jendela waktu yang terpicu.',
    'Repeated attempts while banned turn a temporary ban into a permanent one.' => 'Percobaan berulang selama diblokir mengubah blokir sementara menjadi permanen.',
    'Blocked and challenged requests are logged (shieldon.logs.enabled).' => 'Permintaan yang diblokir dan diminta verifikasi dicatat di log (shieldon.logs.enabled).',
    'The providers switched on (edge.drivers).' => 'Penyedia yang diaktifkan (edge.drivers).',
    'A sync only logs what it would change.' => 'Sinkronisasi hanya mencatat apa yang akan diubahnya.',
    'The most bans pushed, the most recent first.' => 'Jumlah maksimal blokir yang dikirim, yang terbaru didahulukan.',
    'Why a provider cannot be used, by its name.' => 'Alasan suatu penyedia tidak dapat digunakan, berdasarkan namanya.',
    'The last sync of each provider; null when they cannot be read.' => 'Sinkronisasi terakhir setiap penyedia; null jika tidak dapat dibaca.',
    'The trusted proxy preset (shieldon.trusted_proxies.preset).' => 'Preset proxy tepercaya (shieldon.trusted_proxies.preset).',
    'Entries held, bans pending and kept off, and held entries the next sync takes off.' => 'Entri tersimpan, blokir yang menunggu dan yang tidak dikirim, serta entri tersimpan yang akan dihapus sinkronisasi berikutnya.',
    'Bans past max_entries, which are not pushed.' => 'Blokir yang melebihi max_entries, yang tidak dikirim.',
    'A sync is queued and has not started.' => 'Sinkronisasi sudah di antrean dan belum dimulai.',
    'Bans left out, by why.' => 'Blokir yang tidak dikirim, berdasarkan alasannya.',
    'Entries the provider holds after the sync; null when its list could not be read.' => 'Entri yang disimpan penyedia setelah sinkronisasi; null jika daftarnya tidak dapat dibaca.',
    'Why the sync failed; null when it succeeded.' => 'Alasan sinkronisasi gagal; null jika berhasil.',
    'The provider\'s last sync; null before the first.' => 'Sinkronisasi terakhir penyedia; null sebelum sinkronisasi pertama.',
    'With keep_ban false: the addresses whose bans were lifted.' => 'Dengan keep_ban false: alamat yang blokirnya dibuka.',
    'With keep_ban false: the addresses that had no ban.' => 'Dengan keep_ban false: alamat yang sudah tidak diblokir.',
    'With keep_ban true: the addresses added to never_block.' => 'Dengan keep_ban true: alamat yang ditambahkan ke never_block.',
    'With keep_ban true: never_block as it is now.' => 'Dengan keep_ban true: isi never_block saat ini.',
    'Active rules by type.' => 'Aturan aktif per tipe.',
    'Logged requests of the last 24 hours by action.' => 'Permintaan yang tercatat dalam 24 jam terakhir per tindakan.',
    'Logged requests of the last "days" days by action.' => 'Permintaan yang tercatat dalam "days" hari terakhir per tindakan.',
    'Until it expires; null when it never does.' => 'Sampai kapan berlaku; null jika tidak pernah berakhir.',
    'Requests the address kept sending while banned.' => 'Jumlah permintaan yang terus dikirim alamat tersebut selama diblokir.',
    'Where the rule stands at the edge firewalls; null for a rule never pushed. Only in the list.' => 'Status aturan di firewall edge; null untuk aturan yang tidak pernah dikirim. Hanya di daftar.',
    'Held by every provider, by some, kept off all of them, or not pushed yet.' => 'Tersimpan di semua penyedia, di sebagian penyedia, tidak dikirim ke penyedia mana pun, atau belum dikirim.',
    'Why it is kept off a provider.' => 'Alasan tidak dikirim ke suatu penyedia.',
    'Where it stands with each provider, by its name.' => 'Statusnya di setiap penyedia, berdasarkan nama penyedia.',
    'The entry as the provider holds it.' => 'Entri sebagaimana disimpan penyedia.',
    'Held and kept by the next sync, held and taken off by it, added by it, or kept off.' => 'Tersimpan dan dipertahankan sinkronisasi berikutnya, tersimpan dan akan dihapusnya, akan ditambahkannya, atau tidak dikirim.',
    'Why it is kept off or taken off.' => 'Alasan tidak dikirim atau dihapus.',
    'The ban it stands for; null when there is none.' => 'Blokir yang diwakilinya; null jika tidak ada.',
    'The values it takes, when it takes only some.' => 'Nilai yang dapat diterimanya, jika hanya menerima nilai tertentu.',
    'Values it is likely to take; others are accepted.' => 'Nilai yang kemungkinan dipakai; nilai lain juga diterima.',
    'The value in force.' => 'Nilai yang berlaku.',
    'The value config/shieldon.php gives it, which forgetting the stored value brings back.' => 'Nilai dari config/shieldon.php, yang berlaku kembali jika nilai tersimpan dihapus.',
    'The provider\'s list was read.' => 'Daftar penyedia berhasil dibaca.',
    'It could not be read.' => 'Daftar tidak dapat dibaca.',
    'With keep_ban false: the bans lifted.' => 'Dengan keep_ban false: blokir yang dibuka.',
    'With keep_ban true: the addresses kept off the edge.' => 'Dengan keep_ban true: alamat yang tidak dikirim ke edge.',
    'For a credential, whose value and default are always null: whether one is in force.' => 'Untuk kredensial, yang nilai dan default-nya selalu null: apakah ada yang berlaku.',
    'For a credential: whether config/shieldon.php gives one.' => 'Untuk kredensial: apakah config/shieldon.php menyediakannya.',
];
