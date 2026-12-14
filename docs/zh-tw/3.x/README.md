# Shieldon 3.x 文件

本文件提供安裝、設定與執行 Shieldon 3.x 的指南——一款專為 PHP 打造並具備一級 Laravel 整合的網頁應用程式防火牆（WAF）。建議先從[安裝](installation.md)與[運作原理](how-it-works.md)開始閱讀，其餘章節可依任何順序瀏覽。專案首頁請見 [README](../../../README.md)。

以下指南面向安裝及維運 Shieldon 的使用者，檔名皆採小寫；供貢獻者參考的設計文件則另置於 [design/](#供貢獻者參考)，檔名採大寫。篇幅超過 400 行的指南會在開頭列出章節目錄。

## 快速入門

| 文件 | 涵蓋內容 |
|---|---|
| [安裝](installation.md) | 系統需求、套件安裝、資料庫遷移（migrations）、中介層（middleware）、CDN 或負載平衡器後的用戶端位址、佇列背景處理程式（queue worker）、排程清理、第一個後台管理帳號，以及更新 Shieldon (3.x)。 |
| [運作原理](how-it-works.md) | 專有名詞、防禦層級、檢測管線（inspection pipeline）、判定結果（verdicts）、規則、過濾器與封鎖機制。 |
| [設定](configuration.md) | `config/shieldon.php` 各區塊說明、執行時期設定，以及訪客端頁面與其多語系翻譯。 |

## 防護機制

| 文件 | 涵蓋內容 |
|---|---|
| [規則元件](rule-components.md) | 在管理面板中排序與開關各個階段、順序檢查、免寫程式碼建置元件，以及測試單筆請求。 |
| [誘捕陷阱（Honeypot）](honeypot.md) | 隱藏於 JavaScript 中的誘餌 URL，凡請求該網址者即予以封鎖。 |
| [掃描器探測](scanner-probes.md) | 拒絕弱點掃描器常嘗試的路徑，並封鎖持續探測的來源。 |
| [封鎖跨站請求](cross-site-bans.md) | 為何瀏覽器為其他網站發出的請求預設不會被封鎖，以及啟用封鎖的開關說明。 |
| [JavaScript Cookie](javascript-cookie.md) | 對未執行 JavaScript 的用戶端進行驗證挑戰，同時確保 AJAX 與 API 用戶端正常運作。 |
| [驗證碼驅動程式](captcha.md) | 圖片驗證碼、工作量證明（proof of work）、滑塊拼圖、reCAPTCHA 與 Turnstile：各自的驗證原理與成本。 |

## 維運管理

| 文件 | 涵蓋內容 |
|---|---|
| [警示通知](alerts.md) | 透過電子郵件、Slack、Discord 與 Telegram 發送封鎖警示，以及防洪保護（flood protection）。 |
| [邊緣防火牆](edge-firewalls.md) | 將永久封鎖推送至 Cloudflare、AWS WAF、Google Cloud Armor 或 Azure WAF，以及在邊緣節點後方讀取用戶端位址。 |
| [使用 fail2ban 在伺服器端封鎖](fail2ban.md) | 在直接對外連線的單一伺服器上丟棄已封鎖的位址。 |
| [在多台伺服器上執行](several-servers.md) | 哪些狀態存放在何處，以及每台伺服器必須共用的資源。 |
| [已知限制](known-limitations.md) | 使用前應了解的權衡取捨。 |

## 管理面板與自動化

| 文件 | 涵蓋內容 |
|---|---|
| [管理面板](admin-panel.md) | 面板各頁面介紹、稽核日誌（audit log）、系統頁面與自訂商標（logo）。 |
| [面板帳號](panel-accounts.md) | 帳號、角色與權限、雙重驗證（2FA），以及改用應用程式自身的使用者登入。 |
| [REST API](api.md) | API 金鑰、端點、錯誤回應、速率限制與 OpenAPI 文件。 |
| [openapi.json](openapi.json) | REST API 的 OpenAPI 3.1 文件，透過測試與程式碼保持同步。 |
| [AI 代理與 MCP](mcp.md) | MCP 伺服器、其工具、核准機制與硬性限制，以及連接用戶端的方式。 |
| [Artisan 指令與 Facade](artisan.md) | 所有指令、`Shieldon` facade 與相關事件。 |

## Laravel 以外的環境

| 文件 | 涵蓋內容 |
|---|---|
| [擴充功能](extending.md) | 自訂檢測階段、驗證碼驅動程式與設定項目。 |
| [不使用 Laravel](without-laravel.md) | 原生 PHP 與 WordPress：前端控制器、誘捕陷阱、探測防護、警示通知與邊緣同步。 |

## 升級指南

[UPGRADE.md](../../../UPGRADE.md) 列出了自 2.x 以來的變更以及如何遷移 2.x 的設定；[CHANGELOG.md](../../../CHANGELOG.md) 則列出每個版本的變更紀錄。

## 供貢獻者參考

`design/` 目錄下的文件是審查程式碼與架構時所依據的設計契約，一般使用者無需閱讀。

| 文件 | 涵蓋內容 |
|---|---|
| [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md) | 設計目標、層級架構、請求流程、設計模式、目錄結構、安全性與效能基準、測試規範。 |
| [EDGE.md](../../3.x/design/EDGE.md) | 邊緣防火牆同步的設計架構，以及各驅動程式與其服務供應商通訊的方式。 |
| [ROADMAP.md](../../3.x/design/ROADMAP.md) | 各階段已完成的功能與後續規劃。 |
