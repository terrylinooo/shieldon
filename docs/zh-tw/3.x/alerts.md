# 警示通知

[所有文件](README.md)

Shieldon 會在封鎖位址時透過電子郵件、Slack、Discord 或 Telegram 通知您，無需安裝任何額外套件。本頁說明如何設定通知路徑、測試發送、選擇通知事件、大量通知防護機制，以及透過其他管道發送警示。若不在 Laravel 環境中使用，請參閱[不使用 Laravel](without-laravel.md)。

## 設定通知路徑

在 `.env` 中設定您需要的通知路徑，不需要的項目留空即可：

```dotenv
SHIELDON_NOTIFY_MAIL=ops@example.com
SHIELDON_NOTIFY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
SHIELDON_NOTIFY_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
SHIELDON_NOTIFY_TELEGRAM_TOKEN=123456789:AAE...
SHIELDON_NOTIFY_TELEGRAM_CHAT_ID=-1001234567890
```

`shieldon.notifications.routes` 會將各個管道對應到其通知路徑：`mail` 可接受單一電子郵件位址或位址陣列。若未設定任何通知路徑，則不會發送任何通知。

接著向每個已設定的路徑發送測試警示：

```bash
php artisan shieldon:alert-test
```

此指令會立即發送而不經過佇列，並回報每個路徑是否成功送出或失敗原因：例如服務端回傳的訊息（「Telegram answered with HTTP 400: Bad Request: chat not found」）或哪個設定格式有誤。`shieldon:doctor` 也會檢查通知路徑設定，但不會實際發送。

## 事件

`notifications.events` 列出會觸發警示的事件：

| 事件 | 觸發時機 |
|---|---|
| `ban_escalated` | 暫時封鎖升級為永久封鎖（[升級機制](how-it-works.md)）。 |
| `temporary_ban` | 被要求驗證的訪客遭到暫時封鎖；在流量大的網站上會頻繁觸發。 |
| `manual_ban` | 管理員手動封鎖了一個位址。 |
| `honeypot_ban` | 用戶端請求了[誘捕網址](honeypot.md)並遭到封鎖。 |
| `probe_ban` | 用戶端持續探測[掃描器嘗試的路徑](scanner-probes.md)並遭到封鎖；在任何公開網站上都會頻繁觸發。 |
| `stage_ban` | 您的[自訂階段](extending.md)拒絕了訪客並要求封鎖。 |
| `approval_requested` | API 金鑰的寫入操作正在等待人工核准；請參閱 [AI 代理與 MCP](mcp.md)。 |

預設啟用的事件為 `ban_escalated` 與 `approval_requested`，您也可以在管理面板的設定頁面中調整此清單。`approval_requested` 為 Laravel 整合套件專用（Core 沒有核准機制）：無論綁定了哪個 `SettingsSchema`，服務提供者都會將它加入該設定的選項中，因此設定頁面與 `GET {panel}/api/settings` 都會將它與其他事件一併列出。

## 警示發送機制

- **佇列發送。** 警示通知是透過佇列（queued notifications）發送的，因此觸發封鎖的請求絕不會卡在等待郵件伺服器或 Webhook 回應。背景的佇列工作程式會負責發送，若發送失敗則該工作會失敗，並依工作程式的 `--tries` 參數重試。`notifications.queue` 可指定連線與佇列名稱，Webhook 等待回應的逾時時間為 `notifications.timeout`（預設 5 秒）。
- **大量通知防護。** 每個時間視窗內每種事件只會發送一則警示，預設視窗為 10 分鐘（`SHIELDON_NOTIFY_THROTTLE_WINDOW`，單位為秒；設為 `null` 或 `0` 則每筆都會發送）。之後發生的同類封鎖會被累計，並在時間視窗結束後發送一則彙總通知（例如「Shop: 37 more temporary bans during this period」）。此彙總會由延遲佇列工作或下一次同類型封鎖觸發發送，以先到者為準。在 `sync` 佇列連線上沒有延遲佇列工作：彙總會等待下一次同類型封鎖才送出，若在 `lookback`（預設六個視窗，即一小時）內都沒有新的封鎖則會捨棄。計數資料存放在計數器的快取儲存區（`shieldon.counters`），因此共用該儲存區的所有工作程式與伺服器都會共享同一份限制。時間視窗依整點時鐘劃分（10:00、10:10、...），而非從第一次封鎖開始計算；修改視窗長度會捨棄仍在等待發送的彙總。若使用延遲上限為 15 分鐘的 SQS，請將視窗時間保持在該上限以內。`approval_requested` 不受此頻率限制，因為每一筆都在等待管理員決策。
- **機密保護。** Webhook 網址與 Bot Token 僅保留在 `.env` 中。放入佇列的通知物件只攜帶指向設定的指標，因此機密資訊永遠不會寫入 `jobs` 或 `failed_jobs` 資料表，也不會出現在錯誤訊息、日誌或指令輸出中。
- **訊息文案。** 訊息語系依 `shieldon.notifications.locale` 或應用程式目前的語系決定（內建英文、繁體中文、簡體中文與日文；可透過 `--tag=shieldon-lang` 發佈語言檔以自訂文案）。若您的中介層會依訪客切換語系，請明確設定 `locale`。所有通知皆為純文字格式。

## Telegram

透過 @BotFather 建立機器人，將其加入群組或頻道（或直接與它開啟對話），並使用該聊天室的數字 ID（群組與頻道為 `-100...`）或公開頻道的 `@name`。`SHIELDON_NOTIFY_TELEGRAM_API_BASE` 可指向您自建的 Bot API 伺服器。Telegram 無法阻止訊息提及使用者，因此若您的應用程式名稱中含有 `@username`，將會通知該成員；Discord 則不會通知任何人。

## 其他通知管道

若要使用其他通知管道，請將 `notifications.notification` 設為 `Shieldon\Laravel\Notifications\FirewallAlert` 的子類別並實作您的管道方法 `to<Channel>()`，同時將對應路徑加入 `notifications.routes`。若要修改發送至 Slack、Discord 與 Telegram 的內容，請覆寫其 `toAlert()` 方法。

如有其他需求，每次封鎖都會派發一個事件供您監聽；請參閱[Artisan 指令與 Facade](artisan.md)及 [fail2ban](fail2ban.md) 範例。

## 延伸閱讀

- [設定說明](configuration.md)。
- [在多台伺服器上執行](several-servers.md)：佇列工作程式與共用計數器儲存區。
