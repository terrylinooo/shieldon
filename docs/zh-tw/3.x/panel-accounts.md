# 面板帳號

[所有文件](README.md)

管理面板擁有自己獨立的帳號系統，與您應用程式的使用者分開。本頁介紹如何建立帳號、登入、角色與權限、雙重驗證、進行敏感變更前的確認機制，以及如何改用 gate 讓您應用程式的使用者登入。

## 建立帳號

每個帳號都包含使用者名稱、至少 12 個字元的密碼（使用 Laravel 的 `Hash` 進行雜湊）、顯示名稱、角色以及一組權限。第一位帳號固定為擁有者（Owner），且只能從伺服器上建立：

```bash
php artisan shieldon:admin create admin            # asks for the password twice, hidden
printf '%s\n' "$PASSWORD" | php artisan shieldon:admin create admin --password-stdin
```

| `shieldon:admin` | |
|---|---|
| `create {username} [--name=] [--role=owner] [--password-stdin]` | 建立帳號（除非 `--role` 指定為 `admin`、`operator` 或 `viewer`，否則預設為擁有者）。 |
| `password {username} [--password-stdin]` | 設定新密碼；該帳號會在所有地方登出。 |
| `delete {username} [--force]` | 刪除帳號；最後一位擁有者不可刪除。 |
| `list` | 列出所有帳號、其角色、雙重驗證狀態與上次登入時間。 |
| `reset-2fa {username}` | 關閉帳號的雙重驗證，供遺失手機時使用。 |

密碼只會透過隱藏輸入提示或標準輸入讀取，絕不接受從指令參數傳入，也絕不會被回顯或寫入紀錄。建立第一位擁有者後，擁有者即可在面板的「使用者」頁面新增其他帳號。

## 登入

![登入頁面：白色卡片上方顯示 Shieldon 標誌，內含使用者名稱、密碼欄位與登入按鈕。](../../images/panel-login.png)

登入頁面位於 `{panel.path}/login`（`/shieldon/login`）。登入失敗時，無論該使用者名稱是否存在，都只會提示憑證不相符；登入嘗試會依使用者名稱加上來源位址，以及單獨依來源位址進行頻率限制。登入成功後會為 Session 產生新的 ID，將帳號資訊儲存在 Shieldon 專用的 Session 鍵中（不會影響您應用程式的 `Auth` 使用者），並在閒置超過 `shieldon.panel.session_minutes`（預設 30 分鐘，`SHIELDON_PANEL_SESSION_MINUTES`）後失效，或是在密碼變更時立即失效。登出採用 POST 請求。

每次登入（無論成功或失敗）都會寫入[稽核紀錄](admin-panel.md)。

## 角色與權限

每項權限對應面板中某個區塊的操作：`dashboard`、`rules`、`logs`、`edge`、`edge_credentials`、`settings`、`components`、`users`、`api_keys`、`approvals`、`audit` 與 `system`，操作動作包含 `view`、`create`、`update`、`delete`，以及 `logs:export`、`edge:sync`、`edge:test`。選擇角色時會自動勾選該角色的預設權限；每個勾選框都能依個別帳號調整，但擁有者一定擁有所有權限，且只有擁有者能持有 `users` 相關權限。

| 角色 | 預設權限 |
|---|---|
| 擁有者（Owner） | 擁有全部權限，且是唯一能管理帳號的角色。 |
| 管理員（Admin） | 除帳號管理外的全部權限（包含系統狀態頁面與稽核紀錄）。 |
| 操作員（Operator） | 可管理規則、紀錄、邊緣防火牆、API 金鑰與待核准項目；可檢視總覽、設定、規則元件及憑證是否已設定。 |
| 檢視者（Viewer） | 可檢視總覽、規則、紀錄、邊緣防火牆、設定、規則元件、待核准項目與憑證是否已設定；不可變更任何項目。 |

伺服器會在每次呼叫 API 時檢查權限；面板只是隱藏帳號無權使用的項目。邊緣憑證採唯寫設計：面板只會顯示憑證是否已設定，絕不會顯示其內容。最後一位擁有者既不能被刪除，也不能被變更為其他角色。

`audit:view` 會顯示每個帳號的角色、權限與登入來源位址（請參閱[稽核紀錄](admin-panel.md)），即使該帳號沒有 `users:view` 權限亦然。

![使用者頁面：帳號表格列出每位使用者的角色、雙重驗證狀態、上次登入時間與操作按鈕，下方卡片可設定哪些角色必須啟用雙重驗證。](../../images/panel-users.png)

## 雙重驗證

![帳號頁面：已登入帳號的摘要、變更密碼表單，以及顯示目前狀態與設定按鈕的雙重驗證卡片。](../../images/panel-account.png)

在「帳號」頁面中，每位使用者都可以變更自己的密碼並開啟雙重驗證：即來自驗證器 App 的 TOTP 驗證碼（RFC 6238：每 30 秒更換、6 位數），透過頁面產生的 QR Code 設定，並提供僅顯示一次的 10 組單次使用復原碼。TOTP 金鑰會以您的應用程式金鑰加密儲存，復原碼則以雜湊方式儲存，且每組驗證碼只能使用一次。

在「使用者」頁面中，擁有者可以要求特定角色必須使用雙重驗證（該角色的帳號在輸入密碼後必須立即設定雙重驗證），也能重設其他帳號的雙重驗證。從伺服器上執行 `shieldon:admin reset-2fa` 也可達到相同效果。

## 確認敏感變更

變更帳號或權限、邊緣憑證與雙重驗證、建立 API 金鑰，以及進行[放寬防火牆防護的流程變更](rule-components.md)時，若距離上次輸入密碼（或驗證碼）已超過 15 分鐘，系統會要求再次輸入密碼（或驗證碼）。在完成確認前，伺服器會回應 423 狀態碼。此機制適用於 Shieldon 自有的帳號系統；在 gate 模式下則由您的應用程式負責（如下所述）。

## 改用應用程式的使用者

將 `SHIELDON_PANEL_AUTH=gate`（`shieldon.panel.auth`）設為 `gate`，即可讓應用程式中已登入的使用者透過 `viewShieldon` Gate 進入面板，而不使用 Shieldon 自己的登入頁面或帳號，藉此實現單一登入（SSO）。在您定義該 Gate 之前，系統會拒絕所有人存取。請在服務提供者的 `boot()` 方法中定義它：

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewShieldon', fn (User $user) => $user->is_admin);
```

通過該 Gate 的使用者將擁有除帳號管理以外的所有權限。除非您為某項權限特別定義了名為 `shieldon:<area>:<action>` 的 Gate，否則該權限預設皆會授與；只有定義了 Gate 的權限會依該 Gate 判斷：

```php
Gate::define('shieldon:rules:delete', fn (User $user) => $user->is_security_lead);
```

在 gate 模式下，面板不會在敏感變更前再次要求輸入密碼（sudo 模式與雙重驗證皆由應用程式自行管理）。若要保留此保護機制，請用 Gate 限制這些權限，要求透過應用程式的 `password.confirm` 路由進行近期確認：

```php
Gate::define('shieldon:edge_credentials:update', fn (User $user) => $user->is_admin
    && time() - session('auth.password_confirmed_at', 0) < config('auth.password_timeout', 10800));
```

若希望將未登入的訪客導向應用程式的登入頁面而不是顯示 403，請將您的驗證中介層（`auth`）加入 `shieldon.panel.middleware`，但僅限於 gate 模式；在 `shieldon` 模式下請勿加入，否則會先進入應用程式的登入流程而非面板自己的登入頁面。

帳號選單會顯示應用程式使用者的名稱（取其 `name`、`username` 或 `email`），且僅提供語言切換選項：帳號本身、密碼、雙重驗證與登出皆由應用程式負責，面板並沒有自己的 Session 需要結束。「使用者」與「帳號」頁面也會關閉。此外，API 金鑰、REST API、MCP 伺服器與 API 文件都屬於面板自有帳號的功能，因此在 gate 模式下皆不提供。

執行 `php artisan shieldon:doctor` 會檢查目前的驗證模式：若尚未建立任何擁有者會發出警告，而在 gate 模式下若尚未定義 `viewShieldon` 則會回報失敗。

## 延伸閱讀

- [管理面板](admin-panel.md)。
- [Artisan 指令](artisan.md)：`shieldon:admin`。
