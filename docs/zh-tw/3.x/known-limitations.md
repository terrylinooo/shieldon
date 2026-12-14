# 已知限制

[所有文件](README.md)

在依賴 Shieldon 3.x 之前，您應該先了解它不支援哪些行為，以及設計上採取了哪些權衡取捨。

- **封鎖以單一位址為單位，計數則以網段為單位。** 暫時封鎖與升級機制是針對單一 IP 位址生效，而過濾器則以 `/64` 網段計算 IPv6 用戶端（`shieldon.ipv6_prefix`）。在同一個 `/64` 網段內輪換 IP 位址的用戶端會因為共用計數而立即再次觸發過濾器，但每個新位址仍會拿到各自的封鎖紀錄。若改為直接對整個網段進行封鎖，將會連帶封鎖共用該網段的所有人，而且對 `/64` 套用永久封鎖作為預設行為過於粗糙。
- **防火牆採用失效關閉（fail-closed）設計。** 若資料庫無法連線，經過中介層的請求將會直接失敗，而不會未經檢查就放行（請參閱[安裝指南](installation.md)）。
- **DNS 查詢會阻塞工作程序。** 受信任爬蟲規則與 rDNS 規則在等待解析器回應期間會阻塞目前的工作程序。`config/shieldon.php` 中說明了限制查詢上限的配額與快取設定；請將系統 DNS 解析器的逾時時間設短（例如在 `/etc/resolv.conf` 中設定 `options timeout:1 attempts:1`，或使用本機快取解析器）。
- **MySQL 的 upsert 語法使用 `VALUES(column)`**，雖然此語法自 MySQL 8.0.20 起已標記為過時（deprecated），但目前仍獲得支援，藉此確保 MariaDB 與 MySQL 5.7 都能繼續正常運作。
- **在管理面板中建立的元件**無法讀取查詢字串（query string）或請求主體（body），因為 `Visitor` 物件本身並未保存這兩項資料。
- **管線設定目前僅限透過面板操作。** REST API 與 MCP 伺服器目前尚不支援讀取或修改管線順序：請使用[規則元件](rule-components.md)頁面或 `shieldon:pipeline` 指令。
- **Shieldon 絕不會修改伺服器本身的防火牆。** 由於 PHP 不應以 root 權限執行，設計上不會去異動 nftables 與 iptables。若要在 PHP 執行前就將已封鎖的用戶端攔截下來，請搭配[邊緣防火牆](edge-firewalls.md)，或在訪客直接連線的單台伺服器上使用 [fail2ban](fail2ban.md)。

## 延伸閱讀

- [CHANGELOG.md](../../../CHANGELOG.md)。
