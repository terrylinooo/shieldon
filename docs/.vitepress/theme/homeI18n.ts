export interface HomeStage {
  num: string;
  label: string;
  inspection: string;
  trigger: string;
  verdict: string;
}

export interface HomeCopy {
  code: string;
  dir: 'ltr' | 'rtl';
  blogUrl: string;
  badge: string;
  title: string;
  subtitle: string;
  getStarted: string;
  readDocs: string;
  copied: string;
  copy: string;
  verdictLabel: string;
  triggerLabel: string;
  stages: HomeStage[];
  capabilitiesTitle: string;
  capabilities: { title: string; desc: string }[];
  setupTitle: string;
  setupLaravelNote: string[];
  setupPsrNote: string[];
  setupEdgeNote: string[];
  defaultsTitle: string;
  defaults: { strong: string; text: string }[];
  previewTitle: string;
  tabArchitecture: string;
  tabPanel: string;
  diagramNote: string[];
  screens: string[];
  principles: { title: string; desc: string }[];
  faqTitle: string;
  faqs: { q: string; a: string }[];
  footerDocs: string;
  footerIntegrations: string;
  footerProject: string;
  footerDocIndex: string;
  footerInstall: string;
  footerConfig: string;
  footerEdge: string;
  footerFail2ban: string;
  footerMcp: string;
  footerChangelog: string;
  footerAuthor: string;
  footerBlog: string;
  footerLicensePrefix: string;
  footerLicenseLink: string;
  pcdiyEyebrow: string;
  pcdiyTitle: string;
  pcdiyDesc: string;
  pcdiyCta: string;
}

export const homeI18n: Record<string, HomeCopy> = {
  "root": {
    "code": "en",
    "dir": "ltr",
    "blogUrl": "https://terryl.in/en/blog",
    "badge": "v3.0 · PHP 8.2+ · Laravel 12 & 13 · PSR-15",
    "title": "Application-layer firewall for PHP & Laravel",
    "subtitle": "Five ordered defense layers, a built-in admin panel in 15 languages, and edge blocklist export — running directly inside your app with zero SaaS dependency.",
    "getStarted": "Get Started",
    "readDocs": "Read Docs",
    "copied": "Copied",
    "copy": "Copy",
    "verdictLabel": "Verdict",
    "triggerLabel": "Trigger",
    "stages": [
      {
        "num": "01",
        "label": "Edge & IP Rules",
        "inspection": "Checks client IPs against stored rules.",
        "trigger": "An allowlist or ban match.",
        "verdict": "Allow / Deny 403"
      },
      {
        "num": "02",
        "label": "Behavioral Filters",
        "inspection": "Checks request rates and configured session limits.",
        "trigger": "A burst of requests or a full visitor queue.",
        "verdict": "Challenge / Queue 503"
      },
      {
        "num": "03",
        "label": "Honeypot",
        "inspection": "Checks requests to generated decoy URLs.",
        "trigger": "A bot follows a hidden link.",
        "verdict": "Deny 403"
      },
      {
        "num": "04",
        "label": "Probe Traps",
        "inspection": "Checks paths against known scanner probes.",
        "trigger": "A request for an exposed configuration path.",
        "verdict": "Deny 403"
      },
      {
        "num": "05",
        "label": "CAPTCHA",
        "inspection": "Checks the visitor’s challenge response.",
        "trigger": "A behavioral filter requests a CAPTCHA.",
        "verdict": "Challenge"
      }
    ],
    "capabilitiesTitle": "Core Capabilities",
    "capabilities": [
      {
        "title": "Ordered 5-Layer Inspection",
        "desc": "Evaluate configured rules in a deterministic order and see what drove each verdict."
      },
      {
        "title": "Built-in Admin Panel",
        "desc": "React 19 SPA with a live dashboard, request logs, and 15 languages including Arabic RTL."
      },
      {
        "title": "Edge Blocklist Sync",
        "desc": "Export permanent bans to Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF, or fail2ban."
      },
      {
        "title": "Honeypot & Probe Traps",
        "desc": "Decoy form fields and hidden trap paths catch bots and scanners automatically."
      },
      {
        "title": "Self-Hosted Storage",
        "desc": "Store rules and logs in SQLite, MySQL, or PostgreSQL. Use Redis for counters. Run inside your own app."
      },
      {
        "title": "REST API, CLI & MCP",
        "desc": "Automate with OpenAPI-documented endpoints, Artisan commands, and an MCP server for AI agents."
      }
    ],
    "setupTitle": "Quick Setup",
    "setupLaravelNote": [
      "Install and migrate, then ",
      "register the middleware",
      "."
    ],
    "setupPsrNote": [
      "In your PSR-15 adapter, use your configured firewall and ",
      "map the verdict to a response",
      "."
    ],
    "setupEdgeNote": [
      "Configure an edge provider",
      ", then verify access and preview the sync."
    ],
    "defaultsTitle": "Laravel defaults",
    "defaults": [
      {
        "strong": "Request inspection.",
        "text": "Protected web routes check stored IP rules, probe paths, and request frequency."
      },
      {
        "strong": "Local state.",
        "text": "Migrations create tables in your app’s database for rules, settings, and logs."
      },
      {
        "strong": "Panel assets.",
        "text": "The installer publishes the admin SPA and offers to create the first panel account."
      }
    ],
    "previewTitle": "Architecture & Panel Preview",
    "tabArchitecture": "Architecture",
    "tabPanel": "Admin Panel",
    "diagramNote": [
      "The diagram groups defenses by role. See the ",
      "default middleware order and verdicts",
      "."
    ],
    "screens": [
      "Dashboard",
      "Logs",
      "Rules",
      "Edge Blocklist"
    ],
    "principles": [
      {
        "title": "Inside your application",
        "desc": "Run checks alongside your routes and session handling."
      },
      {
        "title": "First decisive rule wins",
        "desc": "Follow each blocked request back to the deciding rule or filter."
      },
      {
        "title": "Keep your own data",
        "desc": "Manage settings, counters, and logs on infrastructure you control."
      }
    ],
    "faqTitle": "Frequently Asked Questions",
    "faqs": [
      {
        "q": "Can I run Shieldon without Laravel?",
        "a": "Yes. Wire the PHP core into your request handler, supply storage and inspection stages, and translate each verdict into an HTTP response."
      },
      {
        "q": "Do I need a CDN or reverse proxy?",
        "a": "Shieldon runs in your application. Edge synchronization is optional. If you already use a proxy, configure trusted proxies before enabling the firewall so rules see the real client IP."
      },
      {
        "q": "Does every visitor see a CAPTCHA?",
        "a": "A CAPTCHA appears when an inspection returns a challenge verdict. Requests that pass inspection continue to the application."
      },
      {
        "q": "Which bans are sent to the edge?",
        "a": "Configured edge providers receive permanent bans. Temporary bans expire inside Shieldon."
      },
      {
        "q": "Can I protect selected Laravel routes?",
        "a": "Yes. Apply the shieldon middleware to the route group you want to inspect."
      }
    ],
    "footerDocs": "Documentation",
    "footerIntegrations": "Integrations",
    "footerProject": "Project",
    "footerDocIndex": "Documentation index",
    "footerInstall": "Installation",
    "footerConfig": "Configuration",
    "footerEdge": "Edge firewalls",
    "footerFail2ban": "fail2ban",
    "footerMcp": "MCP server",
    "footerChangelog": "Changelog",
    "footerAuthor": "Author",
    "footerBlog": "Blog",
    "footerLicensePrefix": "Shieldon is released under the ",
    "footerLicenseLink": "MIT License",
    "pcdiyEyebrow": "Also by the Author",
    "pcdiyTitle": "PCDIY — Free Browser-Based Online Tools",
    "pcdiyDesc": "Developer utilities, network diagnostics, media conversion, image & video processing, 3D models, and local AI tools. File tools run locally in your browser with no uploads and no sign-up.",
    "pcdiyCta": "Explore pcdiy.com"
  },
  "zh-tw": {
    "badge": "v3.0 · PHP 8.2+ · Laravel 12 & 13 · PSR-15",
    "title": "專為 PHP 與 Laravel 打造的應用層防火牆",
    "subtitle": "五道依序執行的防禦層、支援 15 種語言的內建管理面板，以及邊緣封鎖名單匯出功能 — 直接在您的應用程式內執行，無需依賴任何 SaaS 服務。",
    "getStarted": "立即開始",
    "readDocs": "閱讀文件",
    "copied": "已複製",
    "copy": "複製",
    "verdictLabel": "判定",
    "triggerLabel": "觸發條件",
    "stages": [
      {
        "num": "01",
        "label": "邊緣與 IP 規則",
        "inspection": "比對用戶端 IP 與已儲存的規則。",
        "trigger": "符合允許名單或封鎖名單。",
        "verdict": "允許 / 拒絕 403"
      },
      {
        "num": "02",
        "label": "行為過濾器",
        "inspection": "檢查請求頻率與設定的工作階段上限。",
        "trigger": "短時間內大量請求或訪客佇列已滿。",
        "verdict": "驗證 / 排隊 503"
      },
      {
        "num": "03",
        "label": "蜜罐陷阱",
        "inspection": "檢查針對動態產生誘餌網址的請求。",
        "trigger": "機器人跟隨了隱藏連結。",
        "verdict": "拒絕 403"
      },
      {
        "num": "04",
        "label": "探測陷阱",
        "inspection": "比對路徑與已知的掃描器探測特徵。",
        "trigger": "請求暴露的設定檔路徑。",
        "verdict": "拒絕 403"
      },
      {
        "num": "05",
        "label": "驗證碼",
        "inspection": "檢查訪客的驗證挑戰回應。",
        "trigger": "行為過濾器要求進行驗證碼驗證。",
        "verdict": "驗證挑戰"
      }
    ],
    "capabilitiesTitle": "核心功能",
    "capabilities": [
      {
        "title": "依序執行的 5 層檢查",
        "desc": "以確定性順序評估已設定的規則，並清楚掌握每項判定的依據。"
      },
      {
        "title": "內建管理面板",
        "desc": "採用 React 19 打造的 SPA，提供即時儀表板、請求日誌，並支援包含阿拉伯文 RTL 在內的 15 種語言。"
      },
      {
        "title": "邊緣封鎖名單同步",
        "desc": "將永久封鎖匯出至 Cloudflare、AWS WAF、Google Cloud Armor、Azure WAF 或 fail2ban。"
      },
      {
        "title": "蜜罐與探測陷阱",
        "desc": "誘餌表單欄位與隱藏陷阱路徑可自動捕捉機器人與掃描器。"
      },
      {
        "title": "自架儲存空間",
        "desc": "將規則與日誌儲存於 SQLite、MySQL 或 PostgreSQL，並使用 Redis 記錄計數器，完全在您自己的應用程式內執行。"
      },
      {
        "title": "REST API、CLI 與 MCP",
        "desc": "透過 OpenAPI 文件化的端點、Artisan 指令以及專為 AI 代理設計的 MCP 伺服器實現自動化。"
      }
    ],
    "setupTitle": "快速設定",
    "setupLaravelNote": [
      "安裝並執行資料庫遷移，然後",
      "註冊中介軟體",
      "。"
    ],
    "setupPsrNote": [
      "在您的 PSR-15 轉接器中，使用設定好的防火牆並",
      "將判定結果對應為回應",
      "。"
    ],
    "setupEdgeNote": [
      "設定邊緣供應商",
      "，接著驗證存取權限並預覽同步結果。"
    ],
    "defaultsTitle": "Laravel 預設行為",
    "defaults": [
      {
        "strong": "請求檢查。",
        "text": "受保護的網頁路由會檢查已儲存的 IP 規則、探測路徑與請求頻率。"
      },
      {
        "strong": "本地狀態。",
        "text": "資料庫遷移會在您應用程式的資料庫中建立用於規則、設定與日誌的資料表。"
      },
      {
        "strong": "面板資源。",
        "text": "安裝程式會發佈管理面板 SPA，並引導建立第一個管理面板帳號。"
      }
    ],
    "previewTitle": "架構與管理面板預覽",
    "tabArchitecture": "架構圖",
    "tabPanel": "管理面板",
    "diagramNote": [
      "此圖表依角色將防禦層分組。請參閱",
      "預設中介軟體順序與判定結果",
      "。"
    ],
    "screens": [
      "儀表板",
      "日誌",
      "規則",
      "邊緣封鎖名單"
    ],
    "principles": [
      {
        "title": "在您的應用程式內執行",
        "desc": "與您的路由及工作階段處理緊密整合並同步執行檢查。"
      },
      {
        "title": "首條決定性規則勝出",
        "desc": "將每一筆被攔截的請求精準追溯至做出判定的規則或過濾器。"
      },
      {
        "title": "掌握自己的資料",
        "desc": "在您完全掌控的基礎設施上管理設定、計數器與日誌。"
      }
    ],
    "faqTitle": "常見問題",
    "faqs": [
      {
        "q": "我可以在沒有 Laravel 的環境下使用 Shieldon 嗎？",
        "a": "可以。將 PHP 核心接入您的請求處理常式，提供儲存區與檢查階段，並將每個判定轉換為 HTTP 回應即可。"
      },
      {
        "q": "我需要 CDN 或反向代理伺服器嗎？",
        "a": "Shieldon 直接在您的應用程式內執行，邊緣同步為選用功能。若您已使用代理伺服器，請在啟用防火牆前先設定信任代理，確保規則能取得真實的用戶端 IP。"
      },
      {
        "q": "每位訪客都會看到驗證碼嗎？",
        "a": "只有當檢查回傳「驗證挑戰」判定時才會顯示驗證碼。通過檢查的請求會繼續進入應用程式。"
      },
      {
        "q": "哪些封鎖名單會傳送至邊緣防護？",
        "a": "已設定的邊緣供應商只會接收永久封鎖；暫時封鎖會在 Shieldon 內部到期後自動解除。"
      },
      {
        "q": "我可以只保護指定的 Laravel 路由嗎？",
        "a": "可以。將 shieldon 中介軟體套用至您想要檢查的路由群組即可。"
      }
    ],
    "footerDocs": "文件",
    "footerIntegrations": "整合項目",
    "footerProject": "專案",
    "footerDocIndex": "文件索引",
    "footerInstall": "安裝指南",
    "footerConfig": "組態設定",
    "footerEdge": "邊緣防火牆",
    "footerFail2ban": "fail2ban",
    "footerMcp": "MCP 伺服器",
    "footerChangelog": "更新日誌",
    "footerAuthor": "作者",
    "footerBlog": "部落格",
    "footerLicensePrefix": "Shieldon 授權條款為 ",
    "footerLicenseLink": "MIT License",
    "code": "zh-tw",
    "dir": "ltr",
    "blogUrl": "https://terryl.in/zh-tw/blog",
    "pcdiyEyebrow": "作者的另一個專案",
    "pcdiyTitle": "PCDIY — 免費瀏覽器線上工具集",
    "pcdiyDesc": "收錄開發者工具、網路診斷、影音轉檔、圖片與影片處理、3D 模型與本機 AI 工具。檔案類工具全程在您的裝置本機處理，免上傳、免註冊。",
    "pcdiyCta": "前往 pcdiy.com"
  },
  "zh-cn": {
    "badge": "v3.0 · PHP 8.2+ · Laravel 12 & 13 · PSR-15",
    "title": "适用于 PHP 与 Laravel 的应用层防火墙",
    "subtitle": "五层有序防御、支持 15 种语言的内置管理面板，以及边缘封禁列表导出——无需依赖任何 SaaS 服务，直接运行于您的应用内部。",
    "getStarted": "快速开始",
    "readDocs": "阅读文档",
    "copied": "已复制",
    "copy": "复制",
    "verdictLabel": "裁决",
    "triggerLabel": "触发条件",
    "stages": [
      {
        "num": "01",
        "label": "边缘与 IP 规则",
        "inspection": "根据已存储的规则检查客户端 IP。",
        "trigger": "命中白名单或封禁规则。",
        "verdict": "放行 / 拒绝 403"
      },
      {
        "num": "02",
        "label": "行为过滤器",
        "inspection": "检查请求频率与配置的会话限制。",
        "trigger": "突发高频请求或访客队列已满。",
        "verdict": "质询 / 排队 503"
      },
      {
        "num": "03",
        "label": "蜜罐",
        "inspection": "检查对所生成诱饵 URL 的请求。",
        "trigger": "机器人访问了隐藏链接。",
        "verdict": "拒绝 403"
      },
      {
        "num": "04",
        "label": "探测陷阱",
        "inspection": "将请求路径与已知扫描器探测特征进行比对。",
        "trigger": "请求暴露的配置文件路径。",
        "verdict": "拒绝 403"
      },
      {
        "num": "05",
        "label": "验证码",
        "inspection": "校验访客的验证响应。",
        "trigger": "行为过滤器触发验证码质询。",
        "verdict": "质询"
      }
    ],
    "capabilitiesTitle": "核心能力",
    "capabilities": [
      {
        "title": "有序五层检测",
        "desc": "按确定性顺序评估已配置的规则，并清晰追溯每次裁决的触发依据。"
      },
      {
        "title": "内置管理面板",
        "desc": "基于 React 19 的单页应用，提供实时仪表盘、请求日志，支持包含阿拉伯语 RTL 在内的 15 种语言。"
      },
      {
        "title": "边缘封禁列表同步",
        "desc": "将永久封禁导出至 Cloudflare、AWS WAF、Google Cloud Armor、Azure WAF 或 fail2ban。"
      },
      {
        "title": "蜜罐与探测陷阱",
        "desc": "通过诱饵表单字段和隐藏陷阱路径自动捕获恶意机器人与扫描器。"
      },
      {
        "title": "自托管存储",
        "desc": "将规则与日志存储于 SQLite、MySQL 或 PostgreSQL，使用 Redis 存储计数器，完全运行在您自己的应用中。"
      },
      {
        "title": "REST API、CLI 与 MCP",
        "desc": "通过附带 OpenAPI 文档的接口、Artisan 命令以及面向 AI 智能体的 MCP 服务器实现自动化运维。"
      }
    ],
    "setupTitle": "快速配置",
    "setupLaravelNote": [
      "安装并执行数据库迁移，然后",
      "注册中间件",
      "。"
    ],
    "setupPsrNote": [
      "在您的 PSR-15 适配器中，调用已配置的防火墙并",
      "将裁决映射为 HTTP 响应",
      "。"
    ],
    "setupEdgeNote": [
      "配置边缘防护提供商",
      "，随后验证访问权限并预览同步内容。"
    ],
    "defaultsTitle": "Laravel 默认配置",
    "defaults": [
      {
        "strong": "请求检测。",
        "text": "受保护的 Web 路由会检查已存储的 IP 规则、探测路径以及请求频率。"
      },
      {
        "strong": "本地状态存储。",
        "text": "数据库迁移会在您应用的数据库中创建用于存储规则、设置和日志的数据表。"
      },
      {
        "strong": "面板静态资源。",
        "text": "安装器会发布管理单页应用资源，并引导创建首个面板管理员账号。"
      }
    ],
    "previewTitle": "架构与面板预览",
    "tabArchitecture": "系统架构",
    "tabPanel": "管理面板",
    "diagramNote": [
      "架构图按职责对各防御层进行了分组。请参阅",
      "默认中间件顺序与裁决说明",
      "。"
    ],
    "screens": [
      "仪表盘",
      "日志",
      "规则",
      "边缘封禁列表"
    ],
    "principles": [
      {
        "title": "内嵌于您的应用",
        "desc": "与您的路由和会话处理流程协同执行安全检测。"
      },
      {
        "title": "首条决定性规则生效",
        "desc": "将每一次被拦截的请求精准追溯到触发裁决的具体规则或过滤器。"
      },
      {
        "title": "数据自主可控",
        "desc": "在您完全掌控的基础设施上管理配置、计数器与日志。"
      }
    ],
    "faqTitle": "常见问题",
    "faqs": [
      {
        "q": "可以在不依赖 Laravel 的情况下运行 Shieldon 吗？",
        "a": "可以。只需将 PHP 核心库接入您的请求处理程序，提供存储驱动与检测阶段，并将每项裁决转换为对应的 HTTP 响应即可。"
      },
      {
        "q": "必须搭配 CDN 或反向代理使用吗？",
        "a": "不需要。Shieldon 直接运行在您的应用程序内部，边缘同步为可选功能。如果您已使用了代理，请在启用防火墙前先配置受信任代理，以便规则获取真实的客户端 IP。"
      },
      {
        "q": "每位访客都会看到验证码吗？",
        "a": "只有当检测返回“质询”裁决时才会显示验证码。通过检测的请求会正常继续进入您的应用程序。"
      },
      {
        "q": "哪些封禁会被同步到边缘防火墙？",
        "a": "已配置的边缘防护提供商仅接收永久封禁记录；临时封禁则会在 Shieldon 内部到期后自动解除。"
      },
      {
        "q": "可以仅保护特定的 Laravel 路由吗？",
        "a": "可以。只需将 shieldon 中间件应用到您需要检测的路由组即可。"
      }
    ],
    "footerDocs": "文档",
    "footerIntegrations": "生态集成",
    "footerProject": "项目",
    "footerDocIndex": "文档索引",
    "footerInstall": "安装",
    "footerConfig": "配置",
    "footerEdge": "边缘防火墙",
    "footerFail2ban": "fail2ban",
    "footerMcp": "MCP 服务器",
    "footerChangelog": "更新日志",
    "footerAuthor": "作者",
    "footerBlog": "博客",
    "footerLicensePrefix": "Shieldon 采用",
    "footerLicenseLink": "MIT License",
    "code": "zh-cn",
    "dir": "ltr",
    "blogUrl": "https://terryl.in/zh-cn/blog",
    "pcdiyEyebrow": "作者的另一个项目",
    "pcdiyTitle": "PCDIY — 免费浏览器在线工具集",
    "pcdiyDesc": "提供开发者工具、网络诊断、媒体转换、图片与视频处理、3D 模型与本地 AI 工具。文件类工具全程在本地浏览器处理，无需上传、无需注册。",
    "pcdiyCta": "访问 pcdiy.com"
  },
  "ja": {
    "badge": "v3.0 · PHP 8.2+ · Laravel 12 & 13 · PSR-15",
    "title": "PHP・Laravel 向けアプリケーション層ファイアウォール",
    "subtitle": "順序付けられた5つの防御レイヤー、15言語対応の組み込み管理パネル、エッジブロックリストのエクスポート — SaaS に依存せず、アプリ内で直接動作します。",
    "getStarted": "はじめる",
    "readDocs": "ドキュメントを読む",
    "copied": "コピーしました",
    "copy": "コピー",
    "verdictLabel": "判定",
    "triggerLabel": "トリガー",
    "stages": [
      {
        "num": "01",
        "label": "エッジ・IP ルール",
        "inspection": "保存されたルールに対してクライアント IP をチェックします。",
        "trigger": "許可リストまたは BAN ルールへの一致。",
        "verdict": "許可 / 403 拒否"
      },
      {
        "num": "02",
        "label": "振る舞いフィルター",
        "inspection": "リクエスト頻度と設定されたセッション上限をチェックします。",
        "trigger": "リクエストの急増またはビジターキューの満杯。",
        "verdict": "チャレンジ / 503 キュー待機"
      },
      {
        "num": "03",
        "label": "ハニーポット",
        "inspection": "生成されたおとり URL へのリクエストをチェックします。",
        "trigger": "ボットが隠しリンクを辿ること。",
        "verdict": "403 拒否"
      },
      {
        "num": "04",
        "label": "プローブトラップ",
        "inspection": "既知のスキャナープローブに対してパスをチェックします。",
        "trigger": "公開された設定ファイルパスへのリクエスト。",
        "verdict": "403 拒否"
      },
      {
        "num": "05",
        "label": "CAPTCHA",
        "inspection": "ビジターのチャレンジ応答をチェックします。",
        "trigger": "振る舞いフィルターが CAPTCHA を要求すること。",
        "verdict": "チャレンジ"
      }
    ],
    "capabilitiesTitle": "主な機能",
    "capabilities": [
      {
        "title": "順序付けられた5層インスペクション",
        "desc": "設定されたルールを決定論的な順序で評価し、どの要素が判定を下したかを確認できます。"
      },
      {
        "title": "組み込み管理パネル",
        "desc": "ライブダッシュボードとリクエストログを備えた React 19 SPA。アラビア語 RTL を含む15言語に対応しています。"
      },
      {
        "title": "エッジブロックリスト同期",
        "desc": "永久 BAN を Cloudflare、AWS WAF、Google Cloud Armor、Azure WAF、または fail2ban にエクスポートできます。"
      },
      {
        "title": "ハニーポットとプローブトラップ",
        "desc": "おとりのフォームフィールドや隠されたトラップパスによって、ボットやスキャナーを自動的に捕捉します。"
      },
      {
        "title": "セルフホスト型ストレージ",
        "desc": "ルールやログを SQLite、MySQL、PostgreSQL に保存し、カウンターに Redis を使用できます。自身のアプリ内で完結します。"
      },
      {
        "title": "REST API・CLI・MCP",
        "desc": "OpenAPI 対応エンドポイント、Artisan コマンド、AI エージェント向けの MCP サーバーで運用を自動化できます。"
      }
    ],
    "setupTitle": "クイックセットアップ",
    "setupLaravelNote": [
      "インストールしてマイグレーションを実行した後、",
      "ミドルウェアを登録",
      "します。"
    ],
    "setupPsrNote": [
      "PSR-15 アダプター内で設定済みのファイアウォールを使用し、",
      "判定結果をレスポンスにマッピング",
      "します。"
    ],
    "setupEdgeNote": [
      "エッジプロバイダーを設定",
      "し、アクセスを確認して同期をプレビューします。"
    ],
    "defaultsTitle": "Laravel のデフォルト動作",
    "defaults": [
      {
        "strong": "リクエスト検査。",
        "text": "保護された Web ルートでは、保存された IP ルール、プローブパス、リクエスト頻度をチェックします。"
      },
      {
        "strong": "ローカル状態管理。",
        "text": "マイグレーションにより、ルール、設定、ログ用のテーブルがアプリのデータベースに作成されます。"
      },
      {
        "strong": "パネルアセット。",
        "text": "インストーラーは管理用 SPA を公開し、最初のパネルアカウントの作成を案内します。"
      }
    ],
    "previewTitle": "アーキテクチャとパネルプレビュー",
    "tabArchitecture": "アーキテクチャ",
    "tabPanel": "管理パネル",
    "diagramNote": [
      "この図は防御機構を役割ごとにグループ化しています。詳細は",
      "デフォルトのミドルウェア順序と判定",
      "をご覧ください。"
    ],
    "screens": [
      "ダッシュボード",
      "ログ",
      "ルール",
      "エッジブロックリスト"
    ],
    "principles": [
      {
        "title": "アプリケーションの内部で動作",
        "desc": "ルートやセッション処理と並んで検査を実行します。"
      },
      {
        "title": "最初に決定したルールが優先",
        "desc": "ブロックされたすべてのリクエストを、決定を下したルールやフィルターまで遡って追跡できます。"
      },
      {
        "title": "データを手元に保持",
        "desc": "設定、カウンター、ログをすべて自身の管理下にあるインフラで運用できます。"
      }
    ],
    "faqTitle": "よくある質問",
    "faqs": [
      {
        "q": "Laravel なしでも Shieldon を実行できますか？",
        "a": "はい。PHP コアをリクエストハンドラーに組み込み、ストレージと検査ステージを渡して、各判定を HTTP レスポンスに変換するだけで利用できます。"
      },
      {
        "q": "CDN やリバースプロキシは必要ですか？",
        "a": "Shieldon はアプリケーション内で動作するため、エッジ同期はオプションです。すでにプロキシを使用している場合は、ルールが実際のクライアント IP を認識できるように、ファイアウォールを有効にする前に信頼できるプロキシを設定してください。"
      },
      {
        "q": "すべての訪問者に CAPTCHA が表示されますか？",
        "a": "CAPTCHA は検査でチャレンジ判定が返された場合にのみ表示されます。検査を通過したリクエストはそのままアプリケーションへ進みます。"
      },
      {
        "q": "どの BAN がエッジに送信されますか？",
        "a": "設定されたエッジプロバイダーには永久 BAN のみが送信されます。一時的な BAN は Shieldon 内部で期限切れになります。"
      },
      {
        "q": "特定の Laravel ルートだけを保護できますか？",
        "a": "はい。検査したいルートグループに shieldon ミドルウェアを適用してください。"
      }
    ],
    "footerDocs": "ドキュメント",
    "footerIntegrations": "連携機能",
    "footerProject": "プロジェクト",
    "footerDocIndex": "ドキュメント一覧",
    "footerInstall": "インストール",
    "footerConfig": "設定",
    "footerEdge": "エッジファイアウォール",
    "footerFail2ban": "fail2ban",
    "footerMcp": "MCP サーバー",
    "footerChangelog": "変更履歴",
    "footerAuthor": "著者",
    "footerBlog": "ブログ",
    "footerLicensePrefix": "Shieldon のライセンス: ",
    "footerLicenseLink": "MIT License",
    "code": "ja",
    "dir": "ltr",
    "blogUrl": "https://terryl.in/ja/blog",
    "pcdiyEyebrow": "作者の別プロジェクト",
    "pcdiyTitle": "PCDIY — 無料のブラウザ完結オンラインツール",
    "pcdiyDesc": "開発者向けユーティリティ、ネットワーク診断、メディア変換、画像・動画処理、3Dモデル、ローカルAIツールを提供。ファイル処理は端末内で完結し、アップロードや登録は不要です。",
    "pcdiyCta": "pcdiy.com を見る"
  },
  "ko": {
    "badge": "v3.0 · PHP 8.2+ · Laravel 12 & 13 · PSR-15",
    "title": "PHP 및 Laravel용 애플리케이션 계층 방화벽",
    "subtitle": "순차적 5단계 방어 계층, 15개 언어를 지원하는 내장 관리자 패널, 엣지 차단 목록 내보내기까지 — 외부 SaaS 의존성 없이 애플리케이션 내부에서 직접 실행됩니다.",
    "getStarted": "시작하기",
    "readDocs": "문서 보기",
    "copied": "복사됨",
    "copy": "복사",
    "verdictLabel": "판정",
    "triggerLabel": "트리거",
    "stages": [
      {
        "num": "01",
        "label": "엣지 및 IP 규칙",
        "inspection": "저장된 규칙과 클라이언트 IP를 대조합니다.",
        "trigger": "허용 목록 또는 차단 목록과 일치할 때.",
        "verdict": "허용 / 403 거부"
      },
      {
        "num": "02",
        "label": "행동 필터",
        "inspection": "요청 빈도와 설정된 세션 제한을 검사합니다.",
        "trigger": "단시간 내 요청 폭주 또는 방문자 대기열이 가득 찰 때.",
        "verdict": "챌린지 / 503 대기열"
      },
      {
        "num": "03",
        "label": "허니팟",
        "inspection": "생성된 미끼 URL로의 요청을 검사합니다.",
        "trigger": "봇이 숨겨진 링크를 따라갈 때.",
        "verdict": "403 거부"
      },
      {
        "num": "04",
        "label": "프로브 트랩",
        "inspection": "알려진 스캐너 프로브 경로와 대조합니다.",
        "trigger": "노출된 설정 경로에 대한 요청이 들어올 때.",
        "verdict": "403 거부"
      },
      {
        "num": "05",
        "label": "CAPTCHA",
        "inspection": "방문자의 챌린지 응답을 검사합니다.",
        "trigger": "행동 필터가 CAPTCHA를 요청할 때.",
        "verdict": "챌린지"
      }
    ],
    "capabilitiesTitle": "핵심 기능",
    "capabilities": [
      {
        "title": "순차적 5단계 검사",
        "desc": "설정된 규칙을 결정론적 순서로 평가하고 각 판정의 원인을 파악합니다."
      },
      {
        "title": "내장 관리자 패널",
        "desc": "실시간 대시보드, 요청 로그, 아랍어 RTL을 포함한 15개 언어를 지원하는 React 19 SPA입니다."
      },
      {
        "title": "엣지 차단 목록 동기화",
        "desc": "영구 차단을 Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF 또는 fail2ban으로 내보냅니다."
      },
      {
        "title": "허니팟 및 프로브 트랩",
        "desc": "미끼 폼 필드와 숨겨진 트랩 경로가 봇과 스캐너를 자동으로 포착합니다."
      },
      {
        "title": "자체 호스팅 저장소",
        "desc": "규칙과 로그를 SQLite, MySQL 또는 PostgreSQL에 저장하고, 카운터는 Redis를 사용합니다. 자체 앱 내부에서 실행됩니다."
      },
      {
        "title": "REST API, CLI 및 MCP",
        "desc": "OpenAPI 문서화된 엔드포인트, Artisan 명령어, AI 에이전트용 MCP 서버로 자동화할 수 있습니다."
      }
    ],
    "setupTitle": "빠른 설정",
    "setupLaravelNote": [
      "설치 및 마이그레이션을 실행한 후 ",
      "미들웨어를 등록",
      "하세요."
    ],
    "setupPsrNote": [
      "PSR-15 어댑터에서 설정된 방화벽을 사용하여 ",
      "판정을 HTTP 응답으로 매핑",
      "하세요."
    ],
    "setupEdgeNote": [
      "엣지 공급자를 설정",
      "한 다음 접근 권한을 확인하고 동기화를 미리 보세요."
    ],
    "defaultsTitle": "Laravel 기본 동작",
    "defaults": [
      {
        "strong": "요청 검사.",
        "text": "보호된 웹 라우트에서 저장된 IP 규칙, 프로브 경로, 요청 빈도를 확인합니다."
      },
      {
        "strong": "로컬 상태 저장.",
        "text": "마이그레이션을 통해 앱의 데이터베이스에 규칙, 설정, 로그용 테이블을 생성합니다."
      },
      {
        "strong": "패널 에셋.",
        "text": "설치 도구가 관리자 SPA를 퍼블리시하고 첫 번째 패널 계정 생성을 안내합니다."
      }
    ],
    "previewTitle": "아키텍처 및 패널 미리보기",
    "tabArchitecture": "아키텍처",
    "tabPanel": "관리자 패널",
    "diagramNote": [
      "이 다이어그램은 역할별로 방어 계층을 묶어 보여줍니다. ",
      "기본 미들웨어 순서 및 판정 기준",
      "을 확인하세요."
    ],
    "screens": [
      "대시보드",
      "로그",
      "규칙",
      "엣지 차단 목록"
    ],
    "principles": [
      {
        "title": "애플리케이션 내부에서 동작",
        "desc": "라우트 및 세션 처리와 함께 검사를 실행합니다."
      },
      {
        "title": "최초 결정 규칙 우선",
        "desc": "차단된 모든 요청이 어떤 규칙이나 필터에 의해 결정되었는지 추적할 수 있습니다."
      },
      {
        "title": "데이터의 완전한 소유권",
        "desc": "직접 제어하는 인프라에서 설정, 카운터, 로그를 관리하세요."
      }
    ],
    "faqTitle": "자주 묻는 질문",
    "faqs": [
      {
        "q": "Laravel 없이도 Shieldon을 실행할 수 있나요?",
        "a": "네. PHP 코어를 요청 핸들러에 연결하고, 저장소와 검사 단계를 구성한 뒤, 각 판정을 HTTP 응답으로 변환하면 됩니다."
      },
      {
        "q": "CDN이나 리버스 프록시가 꼭 필요한가요?",
        "a": "아니요. Shieldon은 애플리케이션 내부에서 실행되며 엣지 동기화는 선택 사항입니다. 이미 프록시를 사용 중이라면 방화벽을 활성화하기 전에 신뢰할 수 있는 프록시를 설정해 규칙이 실제 클라이언트 IP를 인식하도록 하세요."
      },
      {
        "q": "모든 방문자에게 CAPTCHA가 표시되나요?",
        "a": "아니요. 검사 결과 챌린지 판정이 내려진 경우에만 CAPTCHA가 표시됩니다. 검사를 통과한 요청은 그대로 애플리케이션으로 전달됩니다."
      },
      {
        "q": "어떤 차단 내역이 엣지로 전송되나요?",
        "a": "설정된 엣지 공급자에게는 영구 차단 내역만 전송됩니다. 임시 차단은 Shieldon 내부에서 처리되며 만료 시 해제됩니다."
      },
      {
        "q": "특정 Laravel 라우트만 선택적으로 보호할 수 있나요?",
        "a": "네. 검사하려는 라우트 그룹에만 shieldon 미들웨어를 적용하면 됩니다."
      }
    ],
    "footerDocs": "문서",
    "footerIntegrations": "연동",
    "footerProject": "프로젝트",
    "footerDocIndex": "문서 색인",
    "footerInstall": "설치",
    "footerConfig": "설정",
    "footerEdge": "엣지 방화벽",
    "footerFail2ban": "fail2ban",
    "footerMcp": "MCP 서버",
    "footerChangelog": "변경 이력",
    "footerAuthor": "제작자",
    "footerBlog": "블로그",
    "footerLicensePrefix": "Shieldon은 다음 라이선스에 따라 배포됩니다: ",
    "footerLicenseLink": "MIT License",
    "code": "ko",
    "dir": "ltr",
    "blogUrl": "https://terryl.in/ko/blog",
    "pcdiyEyebrow": "제작자의 또 다른 프로젝트",
    "pcdiyTitle": "PCDIY — 무료 브라우저 기반 온라인 도구",
    "pcdiyDesc": "개발자 유틸리티, 네트워크 진단, 미디어 변환, 이미지·동영상 처리, 3D 모델 및 로컬 AI 도구를 제공합니다. 파일 도구는 업로드나 회원가입 없이 기기에서 로컬로 처리됩니다.",
    "pcdiyCta": "pcdiy.com 방문하기"
  },
  "fr": {
    "badge": "v3.0 · PHP 8.2+ · Laravel 12 & 13 · PSR-15",
    "title": "Pare-feu applicatif pour PHP & Laravel",
    "subtitle": "Cinq couches de défense ordonnées, un panneau d'administration intégré en 15 langues et l'export de listes de blocage en périphérie — directement dans votre application, sans aucune dépendance SaaS.",
    "getStarted": "Démarrer",
    "readDocs": "Lire la documentation",
    "copied": "Copié",
    "copy": "Copier",
    "verdictLabel": "Verdict",
    "triggerLabel": "Déclencheur",
    "stages": [
      {
        "num": "01",
        "label": "Règles périphérie & IP",
        "inspection": "Vérifie les IP clientes par rapport aux règles enregistrées.",
        "trigger": "Correspondance dans la liste d'autorisation ou de bannissement.",
        "verdict": "Autoriser / Refuser 403"
      },
      {
        "num": "02",
        "label": "Filtres comportementaux",
        "inspection": "Vérifie la cadence des requêtes et les limites de session configurées.",
        "trigger": "Une rafale de requêtes ou une file de visiteurs saturée.",
        "verdict": "Défi / File d'attente 503"
      },
      {
        "num": "03",
        "label": "Pot de miel",
        "inspection": "Vérifie les requêtes vers les URL leurres générées.",
        "trigger": "Un robot suit un lien caché.",
        "verdict": "Refuser 403"
      },
      {
        "num": "04",
        "label": "Pièges à sondes",
        "inspection": "Vérifie les chemins par rapport aux sondes de scanners connues.",
        "trigger": "Une requête vers un chemin de configuration exposé.",
        "verdict": "Refuser 403"
      },
      {
        "num": "05",
        "label": "CAPTCHA",
        "inspection": "Vérifie la réponse du visiteur au défi.",
        "trigger": "Un filtre comportemental demande un CAPTCHA.",
        "verdict": "Défi"
      }
    ],
    "capabilitiesTitle": "Fonctionnalités principales",
    "capabilities": [
      {
        "title": "Inspection ordonnée en 5 couches",
        "desc": "Évaluez les règles configurées dans un ordre déterministe et identifiez l'origine de chaque verdict."
      },
      {
        "title": "Panneau d'administration intégré",
        "desc": "SPA React 19 avec tableau de bord en direct, journaux de requêtes et 15 langues, dont l'arabe RTL."
      },
      {
        "title": "Synchronisation en périphérie",
        "desc": "Exportez les bannissements permanents vers Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF ou fail2ban."
      },
      {
        "title": "Pot de miel & pièges à sondes",
        "desc": "Des champs de formulaire leurres et des chemins pièges cachés interceptent automatiquement robots et scanners."
      },
      {
        "title": "Stockage auto-hébergé",
        "desc": "Stockez règles et journaux dans SQLite, MySQL ou PostgreSQL. Utilisez Redis pour les compteurs. Exécutez le tout dans votre propre application."
      },
      {
        "title": "API REST, CLI & MCP",
        "desc": "Automatisez via des points d'accès documentés OpenAPI, des commandes Artisan et un serveur MCP pour agents IA."
      }
    ],
    "setupTitle": "Configuration rapide",
    "setupLaravelNote": [
      "Installez et exécutez les migrations, puis",
      "enregistrez le middleware",
      "."
    ],
    "setupPsrNote": [
      "Dans votre adaptateur PSR-15, utilisez votre pare-feu configuré et",
      "traduisez le verdict en réponse",
      "."
    ],
    "setupEdgeNote": [
      "Configurez un fournisseur en périphérie",
      ", puis vérifiez l'accès et prévisualisez la synchronisation."
    ],
    "defaultsTitle": "Valeurs par défaut Laravel",
    "defaults": [
      {
        "strong": "Inspection des requêtes.",
        "text": "Les routes web protégées vérifient les règles IP enregistrées, les chemins de sondes et la fréquence des requêtes."
      },
      {
        "strong": "État local.",
        "text": "Les migrations créent des tables dans la base de données de votre application pour les règles, les paramètres et les journaux."
      },
      {
        "strong": "Ressources du panneau.",
        "text": "L'installateur publie la SPA d'administration et propose de créer le premier compte du panneau."
      }
    ],
    "previewTitle": "Architecture & aperçu du panneau",
    "tabArchitecture": "Architecture",
    "tabPanel": "Panneau d'administration",
    "diagramNote": [
      "Le schéma regroupe les défenses par rôle. Consultez",
      "l'ordre par défaut des middlewares et les verdicts",
      "."
    ],
    "screens": [
      "Tableau de bord",
      "Journaux",
      "Règles",
      "Liste de blocage périphérique"
    ],
    "principles": [
      {
        "title": "Au cœur de votre application",
        "desc": "Exécutez les contrôles au même niveau que vos routes et la gestion des sessions."
      },
      {
        "title": "La première règle décisive l'emporte",
        "desc": "Remontez chaque requête bloquée jusqu'à la règle ou au filtre qui a tranché."
      },
      {
        "title": "Gardez la maîtrise de vos données",
        "desc": "Gérez les paramètres, les compteurs et les journaux sur une infrastructure que vous contrôlez."
      }
    ],
    "faqTitle": "Questions fréquentes",
    "faqs": [
      {
        "q": "Puis-je exécuter Shieldon sans Laravel ?",
        "a": "Oui. Intégrez le cœur PHP dans votre gestionnaire de requêtes, fournissez le stockage et les étapes d'inspection, puis traduisez chaque verdict en réponse HTTP."
      },
      {
        "q": "Ai-je besoin d'un CDN ou d'un proxy inverse ?",
        "a": "Shieldon s'exécute dans votre application. La synchronisation en périphérie est facultative. Si vous utilisez déjà un proxy, configurez les proxies de confiance avant d'activer le pare-feu afin que les règles voient la véritable adresse IP du client."
      },
      {
        "q": "Chaque visiteur voit-il un CAPTCHA ?",
        "a": "Un CAPTCHA n'apparaît que lorsqu'une inspection renvoie un verdict de défi. Les requêtes qui passent l'inspection poursuivent vers l'application."
      },
      {
        "q": "Quels bannissements sont envoyés en périphérie ?",
        "a": "Les fournisseurs en périphérie configurés reçoivent les bannissements permanents. Les bannissements temporaires expirent dans Shieldon."
      },
      {
        "q": "Puis-je protéger uniquement certaines routes Laravel ?",
        "a": "Oui. Appliquez le middleware shieldon au groupe de routes que vous souhaitez inspecter."
      }
    ],
    "footerDocs": "Documentation",
    "footerIntegrations": "Intégrations",
    "footerProject": "Projet",
    "footerDocIndex": "Index de la documentation",
    "footerInstall": "Installation",
    "footerConfig": "Configuration",
    "footerEdge": "Pare-feu en périphérie",
    "footerFail2ban": "fail2ban",
    "footerMcp": "Serveur MCP",
    "footerChangelog": "Journal des modifications",
    "footerAuthor": "Auteur",
    "footerBlog": "Blog",
    "footerLicensePrefix": "Shieldon est publié sous la",
    "footerLicenseLink": "MIT License",
    "code": "fr",
    "dir": "ltr",
    "blogUrl": "https://terryl.in/fr/blog",
    "pcdiyEyebrow": "Aussi par l’auteur",
    "pcdiyTitle": "PCDIY — Outils en ligne gratuits dans le navigateur",
    "pcdiyDesc": "Utilitaires développeur, diagnostics réseau, conversion média, traitement image & vidéo, modèles 3D et IA locale. Les outils de fichiers fonctionnent localement sur votre appareil, sans téléversement ni inscription.",
    "pcdiyCta": "Découvrir pcdiy.com"
  },
  "de": {
    "badge": "v3.0 · PHP 8.2+ · Laravel 12 & 13 · PSR-15",
    "title": "Application-Layer-Firewall für PHP & Laravel",
    "subtitle": "Fünf geordnete Schutzschichten, ein integriertes Admin-Panel in 15 Sprachen und Edge-Blocklisten-Export — direkt in Ihrer Anwendung ohne SaaS-Abhängigkeit.",
    "getStarted": "Erste Schritte",
    "readDocs": "Dokumentation lesen",
    "copied": "Kopiert",
    "copy": "Kopieren",
    "verdictLabel": "Entscheidung",
    "triggerLabel": "Auslöser",
    "stages": [
      {
        "num": "01",
        "label": "Edge- & IP-Regeln",
        "inspection": "Prüft Client-IPs anhand gespeicherter Regeln.",
        "trigger": "Ein Treffer in der Positivliste oder einer Sperre.",
        "verdict": "Zulassen / Ablehnen 403"
      },
      {
        "num": "02",
        "label": "Verhaltensfilter",
        "inspection": "Prüft Anfrageraten und konfigurierte Sitzungslimits.",
        "trigger": "Eine Anfragespitze oder eine volle Besucher-Warteschlange.",
        "verdict": "Challenge / Warteschlange 503"
      },
      {
        "num": "03",
        "label": "Honeypot",
        "inspection": "Prüft Anfragen an generierte Köder-URLs.",
        "trigger": "Ein Bot folgt einem versteckten Link.",
        "verdict": "Ablehnen 403"
      },
      {
        "num": "04",
        "label": "Probe-Fallen",
        "inspection": "Prüft Pfade gegen bekannte Scanner-Probes.",
        "trigger": "Eine Anfrage nach einem exponierten Konfigurationspfad.",
        "verdict": "Ablehnen 403"
      },
      {
        "num": "05",
        "label": "CAPTCHA",
        "inspection": "Prüft die Challenge-Antwort des Besuchers.",
        "trigger": "Ein Verhaltensfilter fordert ein CAPTCHA an.",
        "verdict": "Challenge"
      }
    ],
    "capabilitiesTitle": "Kernfunktionen",
    "capabilities": [
      {
        "title": "Geordnete 5-Schichten-Prüfung",
        "desc": "Konfigurierte Regeln in deterministischer Reihenfolge auswerten und nachvollziehen, was jede Entscheidung ausgelöst hat."
      },
      {
        "title": "Integriertes Admin-Panel",
        "desc": "React-19-SPA mit Live-Dashboard, Anfrageprotokollen und 15 Sprachen inklusive Arabisch (RTL)."
      },
      {
        "title": "Edge-Blocklisten-Synchronisation",
        "desc": "Dauerhafte Sperren an Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF oder fail2ban exportieren."
      },
      {
        "title": "Honeypot- & Probe-Fallen",
        "desc": "Köder-Formularfelder und versteckte Fallen-Pfade fangen Bots und Scanner automatisch ab."
      },
      {
        "title": "Selbstgehostete Speicherung",
        "desc": "Regeln und Protokolle in SQLite, MySQL oder PostgreSQL speichern. Redis für Zähler nutzen. Läuft in Ihrer eigenen App."
      },
      {
        "title": "REST-API, CLI & MCP",
        "desc": "Automatisierung über OpenAPI-dokumentierte Endpunkte, Artisan-Befehle und einen MCP-Server für KI-Agenten."
      }
    ],
    "setupTitle": "Schnelleinrichtung",
    "setupLaravelNote": [
      "Installieren und migrieren, dann die ",
      "Middleware registrieren",
      "."
    ],
    "setupPsrNote": [
      "Verwenden Sie in Ihrem PSR-15-Adapter Ihre konfigurierte Firewall und ",
      "wandeln Sie die Entscheidung in eine Antwort um",
      "."
    ],
    "setupEdgeNote": [
      "Konfigurieren Sie einen Edge-Anbieter",
      ", prüfen Sie anschließend den Zugriff und zeigen Sie eine Vorschau der Synchronisation an."
    ],
    "defaultsTitle": "Laravel-Standards",
    "defaults": [
      {
        "strong": "Anfrageprüfung.",
        "text": "Geschützte Web-Routen prüfen gespeicherte IP-Regeln, Probe-Pfade und Anfragehäufigkeit."
      },
      {
        "strong": "Lokaler Zustand.",
        "text": "Migrationen erstellen Tabellen in der Datenbank Ihrer App für Regeln, Einstellungen und Protokolle."
      },
      {
        "strong": "Panel-Assets.",
        "text": "Der Installer veröffentlicht die Admin-SPA und bietet an, das erste Panel-Konto anzulegen."
      }
    ],
    "previewTitle": "Architektur- & Panel-Vorschau",
    "tabArchitecture": "Architektur",
    "tabPanel": "Admin-Panel",
    "diagramNote": [
      "Das Diagramm gruppiert Schutzmechanismen nach Rolle. Siehe die ",
      "Standard-Middleware-Reihenfolge und Entscheidungen",
      "."
    ],
    "screens": [
      "Dashboard",
      "Protokolle",
      "Regeln",
      "Edge-Blockliste"
    ],
    "principles": [
      {
        "title": "In Ihrer Anwendung",
        "desc": "Führen Sie Prüfungen direkt neben Ihren Routen und der Sitzungsverwaltung aus."
      },
      {
        "title": "Erste entscheidende Regel gewinnt",
        "desc": "Verfolgen Sie jede blockierte Anfrage bis zur auslösenden Regel oder dem Filter zurück."
      },
      {
        "title": "Behalten Sie Ihre eigenen Daten",
        "desc": "Verwalten Sie Einstellungen, Zähler und Protokolle auf Ihrer eigenen Infrastruktur."
      }
    ],
    "faqTitle": "Häufig gestellte Fragen",
    "faqs": [
      {
        "q": "Kann ich Shieldon ohne Laravel verwenden?",
        "a": "Ja. Binden Sie den PHP-Kern in Ihren Request-Handler ein, stellen Sie Speicher und Prüfphasen bereit und übersetzen Sie jede Entscheidung in eine HTTP-Antwort."
      },
      {
        "q": "Benötige ich ein CDN oder einen Reverse-Proxy?",
        "a": "Shieldon läuft direkt in Ihrer Anwendung. Edge-Synchronisation ist optional. Wenn Sie bereits einen Proxy verwenden, konfigurieren Sie vertrauenswürdige Proxys, bevor Sie die Firewall aktivieren, damit Regeln die echte Client-IP sehen."
      },
      {
        "q": "Sieht jeder Besucher ein CAPTCHA?",
        "a": "Ein CAPTCHA erscheint nur, wenn eine Prüfung eine Challenge-Entscheidung zurückgibt. Anfragen, die die Prüfung bestehen, gelangen weiter zur Anwendung."
      },
      {
        "q": "Welche Sperren werden an das Edge gesendet?",
        "a": "Konfigurierte Edge-Anbieter erhalten dauerhafte Sperren. Temporäre Sperren laufen innerhalb von Shieldon ab."
      },
      {
        "q": "Kann ich ausgewählte Laravel-Routen schützen?",
        "a": "Ja. Wenden Sie die Middleware shieldon auf die Routengruppe an, die Sie prüfen möchten."
      }
    ],
    "footerDocs": "Dokumentation",
    "footerIntegrations": "Integrationen",
    "footerProject": "Projekt",
    "footerDocIndex": "Dokumentationsindex",
    "footerInstall": "Installation",
    "footerConfig": "Konfiguration",
    "footerEdge": "Edge-Firewalls",
    "footerFail2ban": "fail2ban",
    "footerMcp": "MCP-Server",
    "footerChangelog": "Changelog",
    "footerAuthor": "Autor",
    "footerBlog": "Blog",
    "footerLicensePrefix": "Shieldon wird veröffentlicht unter der ",
    "footerLicenseLink": "MIT License",
    "code": "de",
    "dir": "ltr",
    "blogUrl": "https://terryl.in/de/blog",
    "pcdiyEyebrow": "Ebenfalls vom Autor",
    "pcdiyTitle": "PCDIY — Kostenlose Browser-Tools",
    "pcdiyDesc": "Entwickler-Utilities, Netzwerkdiagnose, Medienkonvertierung, Bild- & Videobearbeitung, 3D-Modelle und lokale KI-Tools. Dateitools laufen lokal auf Ihrem Gerät — ohne Upload und ohne Anmeldung.",
    "pcdiyCta": "pcdiy.com entdecken"
  },
  "es": {
    "badge": "v3.0 · PHP 8.2+ · Laravel 12 & 13 · PSR-15",
    "title": "Firewall de capa de aplicación para PHP y Laravel",
    "subtitle": "Cinco capas de defensa ordenadas, un panel de administración integrado en 15 idiomas y exportación de listas de bloqueo perimetrales, ejecutándose directamente dentro de tu aplicación sin dependencias de SaaS.",
    "getStarted": "Comenzar",
    "readDocs": "Leer documentación",
    "copied": "Copiado",
    "copy": "Copiar",
    "verdictLabel": "Veredicto",
    "triggerLabel": "Disparador",
    "stages": [
      {
        "num": "01",
        "label": "Reglas de borde e IP",
        "inspection": "Comprueba las IP de los clientes frente a las reglas almacenadas.",
        "trigger": "Coincidencia en la lista de permitidos o de bloqueos.",
        "verdict": "Permitir / Denegar 403"
      },
      {
        "num": "02",
        "label": "Filtros de comportamiento",
        "inspection": "Comprueba las tasas de solicitudes y los límites de sesión configurados.",
        "trigger": "Una ráfaga de solicitudes o una cola de visitantes llena.",
        "verdict": "Desafío / Cola 503"
      },
      {
        "num": "03",
        "label": "Honeypot",
        "inspection": "Comprueba las solicitudes a las URL señuelo generadas.",
        "trigger": "Un bot sigue un enlace oculto.",
        "verdict": "Denegar 403"
      },
      {
        "num": "04",
        "label": "Trampas de sondeo",
        "inspection": "Comprueba las rutas frente a sondeos de escáneres conocidos.",
        "trigger": "Una solicitud a una ruta de configuración expuesta.",
        "verdict": "Denegar 403"
      },
      {
        "num": "05",
        "label": "CAPTCHA",
        "inspection": "Comprueba la respuesta al desafío del visitante.",
        "trigger": "Un filtro de comportamiento solicita un CAPTCHA.",
        "verdict": "Desafío"
      }
    ],
    "capabilitiesTitle": "Capacidades principales",
    "capabilities": [
      {
        "title": "Inspección ordenada en 5 capas",
        "desc": "Evalúa las reglas configuradas en un orden determinista y observa qué motivó cada veredicto."
      },
      {
        "title": "Panel de administración integrado",
        "desc": "SPA en React 19 con panel en vivo, registros de solicitudes y 15 idiomas, incluido árabe RTL."
      },
      {
        "title": "Sincronización de listas de bloqueo perimetrales",
        "desc": "Exporta bloqueos permanentes a Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF o fail2ban."
      },
      {
        "title": "Honeypot y trampas de sondeo",
        "desc": "Campos de formulario señuelo y rutas trampa ocultas atrapan bots y escáneres automáticamente."
      },
      {
        "title": "Almacenamiento autoalojado",
        "desc": "Guarda reglas y registros en SQLite, MySQL o PostgreSQL. Usa Redis para los contadores. Ejecútalo dentro de tu propia aplicación."
      },
      {
        "title": "API REST, CLI y MCP",
        "desc": "Automatiza con endpoints documentados en OpenAPI, comandos Artisan y un servidor MCP para agentes de IA."
      }
    ],
    "setupTitle": "Configuración rápida",
    "setupLaravelNote": [
      "Instala y migra, luego ",
      "registra el middleware",
      "."
    ],
    "setupPsrNote": [
      "En tu adaptador PSR-15, usa tu firewall configurado y ",
      "asigna el veredicto a una respuesta",
      "."
    ],
    "setupEdgeNote": [
      "Configura un proveedor perimetral",
      ", luego verifica el acceso y previsualiza la sincronización."
    ],
    "defaultsTitle": "Valores predeterminados de Laravel",
    "defaults": [
      {
        "strong": "Inspección de solicitudes.",
        "text": "Las rutas web protegidas comprueban las reglas de IP almacenadas, las rutas de sondeo y la frecuencia de solicitudes."
      },
      {
        "strong": "Estado local.",
        "text": "Las migraciones crean tablas en la base de datos de tu aplicación para reglas, ajustes y registros."
      },
      {
        "strong": "Recursos del panel.",
        "text": "El instalador publica la SPA de administración y te ofrece crear la primera cuenta del panel."
      }
    ],
    "previewTitle": "Vista previa de arquitectura y panel",
    "tabArchitecture": "Arquitectura",
    "tabPanel": "Panel de administración",
    "diagramNote": [
      "El diagrama agrupa las defensas por función. Consulta el ",
      "orden predeterminado del middleware y los veredictos",
      "."
    ],
    "screens": [
      "Panel",
      "Registros",
      "Reglas",
      "Lista de bloqueo perimetral"
    ],
    "principles": [
      {
        "title": "Dentro de tu aplicación",
        "desc": "Ejecuta comprobaciones junto con tus rutas y la gestión de sesiones."
      },
      {
        "title": "Prevalece la primera regla decisiva",
        "desc": "Rastrea cada solicitud bloqueada hasta la regla o el filtro que tomó la decisión."
      },
      {
        "title": "Conserva tus propios datos",
        "desc": "Gestiona ajustes, contadores y registros en la infraestructura que tú controlas."
      }
    ],
    "faqTitle": "Preguntas frecuentes",
    "faqs": [
      {
        "q": "¿Puedo ejecutar Shieldon sin Laravel?",
        "a": "Sí. Conecta el núcleo PHP a tu manejador de solicitudes, proporciona el almacenamiento y las etapas de inspección, y traduce cada veredicto en una respuesta HTTP."
      },
      {
        "q": "¿Necesito un CDN o un proxy inverso?",
        "a": "Shieldon se ejecuta en tu aplicación. La sincronización perimetral es opcional. Si ya usas un proxy, configura los proxies de confianza antes de activar el firewall para que las reglas vean la IP real del cliente."
      },
      {
        "q": "¿Todos los visitantes ven un CAPTCHA?",
        "a": "Solo aparece un CAPTCHA cuando una inspección devuelve un veredicto de desafío. Las solicitudes que superan la inspección continúan hacia la aplicación."
      },
      {
        "q": "¿Qué bloqueos se envían al borde?",
        "a": "Los proveedores perimetrales configurados reciben los bloqueos permanentes. Los bloqueos temporales caducan dentro de Shieldon."
      },
      {
        "q": "¿Puedo proteger solo rutas seleccionadas de Laravel?",
        "a": "Sí. Aplica el middleware shieldon al grupo de rutas que quieras inspeccionar."
      }
    ],
    "footerDocs": "Documentación",
    "footerIntegrations": "Integraciones",
    "footerProject": "Proyecto",
    "footerDocIndex": "Índice de documentación",
    "footerInstall": "Instalación",
    "footerConfig": "Configuración",
    "footerEdge": "Firewalls perimetrales",
    "footerFail2ban": "fail2ban",
    "footerMcp": "Servidor MCP",
    "footerChangelog": "Registro de cambios",
    "footerAuthor": "Autor",
    "footerBlog": "Blog",
    "footerLicensePrefix": "Shieldon se publica bajo la",
    "footerLicenseLink": "MIT License",
    "code": "es",
    "dir": "ltr",
    "blogUrl": "https://terryl.in/es/blog",
    "pcdiyEyebrow": "También del autor",
    "pcdiyTitle": "PCDIY — Herramientas online gratuitas en el navegador",
    "pcdiyDesc": "Utilidades para desarrolladores, diagnóstico de red, conversión multimedia, procesamiento de imagen y vídeo, modelos 3D e IA local. Los archivos se procesan localmente en tu dispositivo, sin subidas ni registro.",
    "pcdiyCta": "Explorar pcdiy.com"
  },
  "pt": {
    "badge": "v3.0 · PHP 8.2+ · Laravel 12 & 13 · PSR-15",
    "title": "Firewall na camada de aplicação para PHP & Laravel",
    "subtitle": "Cinco camadas de defesa ordenadas, um painel administrativo integrado em 15 idiomas e exportação de listas de bloqueio na borda — executando diretamente dentro da sua aplicação sem dependência de SaaS.",
    "getStarted": "Começar",
    "readDocs": "Ler Documentação",
    "copied": "Copiado",
    "copy": "Copiar",
    "verdictLabel": "Veredito",
    "triggerLabel": "Gatilho",
    "stages": [
      {
        "num": "01",
        "label": "Regras de Borda & IP",
        "inspection": "Verifica os IPs dos clientes em relação às regras armazenadas.",
        "trigger": "Uma correspondência na lista de permissões ou de banimentos.",
        "verdict": "Permitir / Negar 403"
      },
      {
        "num": "02",
        "label": "Filtros Comportamentais",
        "inspection": "Verifica as taxas de requisições e os limites de sessão configurados.",
        "trigger": "Um pico de requisições ou uma fila de visitantes cheia.",
        "verdict": "Desafio / Fila 503"
      },
      {
        "num": "03",
        "label": "Honeypot",
        "inspection": "Verifica requisições para URLs chamariz geradas.",
        "trigger": "Um bot segue um link oculto.",
        "verdict": "Negar 403"
      },
      {
        "num": "04",
        "label": "Armadilhas de Sondagem",
        "inspection": "Verifica os caminhos em relação a sondas de scanners conhecidas.",
        "trigger": "Uma requisição para um caminho de configuração exposto.",
        "verdict": "Negar 403"
      },
      {
        "num": "05",
        "label": "CAPTCHA",
        "inspection": "Verifica a resposta do visitante ao desafio.",
        "trigger": "Um filtro comportamental solicita um CAPTCHA.",
        "verdict": "Desafio"
      }
    ],
    "capabilitiesTitle": "Recursos Principais",
    "capabilities": [
      {
        "title": "Inspeção Ordenada em 5 Camadas",
        "desc": "Avalie as regras configuradas em ordem determinística e veja o que motivou cada veredito."
      },
      {
        "title": "Painel Administrativo Integrado",
        "desc": "SPA em React 19 com painel em tempo real, registros de requisições e 15 idiomas, incluindo árabe RTL."
      },
      {
        "title": "Sincronização de Bloqueio na Borda",
        "desc": "Exporte banimentos permanentes para Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF ou fail2ban."
      },
      {
        "title": "Honeypot & Armadilhas de Sondagem",
        "desc": "Campos de formulário chamariz e caminhos de armadilha ocultos capturam bots e scanners automaticamente."
      },
      {
        "title": "Armazenamento Auto-hospedado",
        "desc": "Armazene regras e registros em SQLite, MySQL ou PostgreSQL. Use Redis para contadores. Execute dentro da sua própria aplicação."
      },
      {
        "title": "API REST, CLI & MCP",
        "desc": "Automatize com endpoints documentados em OpenAPI, comandos Artisan e um servidor MCP para agentes de IA."
      }
    ],
    "setupTitle": "Configuração Rápida",
    "setupLaravelNote": [
      "Instale e execute as migrações, depois ",
      "registre o middleware",
      "."
    ],
    "setupPsrNote": [
      "No seu adaptador PSR-15, use o firewall configurado e ",
      "mapeie o veredito para uma resposta",
      "."
    ],
    "setupEdgeNote": [
      "Configure um provedor de borda",
      ", depois verifique o acesso e visualize a sincronização."
    ],
    "defaultsTitle": "Padrões do Laravel",
    "defaults": [
      {
        "strong": "Inspeção de requisições.",
        "text": "As rotas web protegidas verificam regras de IP armazenadas, caminhos de sondagem e frequência de requisições."
      },
      {
        "strong": "Estado local.",
        "text": "As migrações criam tabelas no banco de dados da sua aplicação para regras, configurações e registros."
      },
      {
        "strong": "Recursos do painel.",
        "text": "O instalador publica a SPA administrativa e oferece a criação da primeira conta do painel."
      }
    ],
    "previewTitle": "Arquitetura & Prévia do Painel",
    "tabArchitecture": "Arquitetura",
    "tabPanel": "Painel Administrativo",
    "diagramNote": [
      "O diagrama agrupa as defesas por função. Veja a ",
      "ordem padrão de middleware e os vereditos",
      "."
    ],
    "screens": [
      "Painel",
      "Registros",
      "Regras",
      "Lista de Bloqueio na Borda"
    ],
    "principles": [
      {
        "title": "Dentro da sua aplicação",
        "desc": "Execute verificações junto às suas rotas e ao gerenciamento de sessão."
      },
      {
        "title": "A primeira regra decisiva vence",
        "desc": "Rastreie cada requisição bloqueada até a regra ou filtro determinante."
      },
      {
        "title": "Mantenha seus próprios dados",
        "desc": "Gerencie configurações, contadores e registros em uma infraestrutura sob seu controle."
      }
    ],
    "faqTitle": "Perguntas Frequentes",
    "faqs": [
      {
        "q": "Posso executar o Shieldon sem o Laravel?",
        "a": "Sim. Conecte o núcleo em PHP ao seu manipulador de requisições, forneça o armazenamento e os estágios de inspeção e traduza cada veredito em uma resposta HTTP."
      },
      {
        "q": "Preciso de uma CDN ou proxy reverso?",
        "a": "O Shieldon roda dentro da sua aplicação. A sincronização na borda é opcional. Se você já usa um proxy, configure os proxies confiáveis antes de ativar o firewall para que as regras vejam o IP real do cliente."
      },
      {
        "q": "Todo visitante vê um CAPTCHA?",
        "a": "Um CAPTCHA aparece quando uma inspeção retorna um veredito de desafio. Requisições que passam pela inspeção seguem normalmente para a aplicação."
      },
      {
        "q": "Quais banimentos são enviados para a borda?",
        "a": "Os provedores de borda configurados recebem banimentos permanentes. Banimentos temporários expiram dentro do Shieldon."
      },
      {
        "q": "Posso proteger apenas rotas selecionadas do Laravel?",
        "a": "Sim. Aplique o middleware shieldon ao grupo de rotas que você deseja inspecionar."
      }
    ],
    "footerDocs": "Documentação",
    "footerIntegrations": "Integrações",
    "footerProject": "Projeto",
    "footerDocIndex": "Índice da documentação",
    "footerInstall": "Instalação",
    "footerConfig": "Configuração",
    "footerEdge": "Firewalls de borda",
    "footerFail2ban": "fail2ban",
    "footerMcp": "Servidor MCP",
    "footerChangelog": "Registro de alterações",
    "footerAuthor": "Autor",
    "footerBlog": "Blog",
    "footerLicensePrefix": "O Shieldon é lançado sob a ",
    "footerLicenseLink": "MIT License",
    "code": "pt",
    "dir": "ltr",
    "blogUrl": "https://terryl.in/pt/blog",
    "pcdiyEyebrow": "Também pelo autor",
    "pcdiyTitle": "PCDIY — Ferramentas online gratuitas no navegador",
    "pcdiyDesc": "Utilitários para desenvolvedores, diagnóstico de rede, conversão de mídia, edição de imagem e vídeo, modelos 3D e IA local. As ferramentas de arquivo rodam localmente no seu dispositivo, sem uploads nem cadastro.",
    "pcdiyCta": "Explorar pcdiy.com"
  },
  "it": {
    "badge": "v3.0 · PHP 8.2+ · Laravel 12 & 13 · PSR-15",
    "title": "Firewall a livello applicativo per PHP e Laravel",
    "subtitle": "Cinque livelli di difesa ordinati, un pannello di amministrazione integrato in 15 lingue ed esportazione delle blocklist verso l'edge — in esecuzione direttamente nella tua app senza alcuna dipendenza SaaS.",
    "getStarted": "Inizia ora",
    "readDocs": "Leggi la documentazione",
    "copied": "Copiato",
    "copy": "Copia",
    "verdictLabel": "Verdetto",
    "triggerLabel": "Attivazione",
    "stages": [
      {
        "num": "01",
        "label": "Regole Edge e IP",
        "inspection": "Controlla gli IP dei client rispetto alle regole salvate.",
        "trigger": "Una corrispondenza nella allowlist o nei ban.",
        "verdict": "Consenti / Nega 403"
      },
      {
        "num": "02",
        "label": "Filtri comportamentali",
        "inspection": "Controlla la frequenza delle richieste e i limiti di sessione configurati.",
        "trigger": "Un picco di richieste o una coda di visitatori piena.",
        "verdict": "Sfida / Coda 503"
      },
      {
        "num": "03",
        "label": "Honeypot",
        "inspection": "Controlla le richieste verso gli URL esca generati.",
        "trigger": "Un bot segue un link nascosto.",
        "verdict": "Nega 403"
      },
      {
        "num": "04",
        "label": "Trappole per probe",
        "inspection": "Controlla i percorsi rispetto alle sonde degli scanner note.",
        "trigger": "Una richiesta verso un percorso di configurazione esposto.",
        "verdict": "Nega 403"
      },
      {
        "num": "05",
        "label": "CAPTCHA",
        "inspection": "Verifica la risposta del visitatore alla sfida.",
        "trigger": "Un filtro comportamentale richiede un CAPTCHA.",
        "verdict": "Sfida"
      }
    ],
    "capabilitiesTitle": "Funzionalità principali",
    "capabilities": [
      {
        "title": "Ispezione ordinata a 5 livelli",
        "desc": "Valuta le regole configurate in ordine deterministico e mostra cosa ha determinato ogni verdetto."
      },
      {
        "title": "Pannello di amministrazione integrato",
        "desc": "SPA React 19 con dashboard in tempo reale, log delle richieste e 15 lingue incluso l'arabo RTL."
      },
      {
        "title": "Sincronizzazione blocklist edge",
        "desc": "Esporta i ban permanenti verso Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF o fail2ban."
      },
      {
        "title": "Honeypot e trappole per probe",
        "desc": "Campi modulo esca e percorsi trappola nascosti individuano automaticamente bot e scanner."
      },
      {
        "title": "Archiviazione self-hosted",
        "desc": "Salva regole e log in SQLite, MySQL o PostgreSQL. Usa Redis per i contatori. Eseguilo dentro la tua stessa app."
      },
      {
        "title": "API REST, CLI e MCP",
        "desc": "Automatizza con endpoint documentati in OpenAPI, comandi Artisan e un server MCP per agenti IA."
      }
    ],
    "setupTitle": "Configurazione rapida",
    "setupLaravelNote": [
      "Installa ed esegui la migrazione, poi ",
      "registra il middleware",
      "."
    ],
    "setupPsrNote": [
      "Nel tuo adattatore PSR-15, usa il firewall configurato e ",
      "mappa il verdetto a una risposta",
      "."
    ],
    "setupEdgeNote": [
      "Configura un provider edge",
      ", poi verifica l'accesso e visualizza l'anteprima della sincronizzazione."
    ],
    "defaultsTitle": "Impostazioni predefinite di Laravel",
    "defaults": [
      {
        "strong": "Ispezione delle richieste.",
        "text": "Le rotte web protette controllano le regole IP salvate, i percorsi sonda e la frequenza delle richieste."
      },
      {
        "strong": "Stato locale.",
        "text": "Le migrazioni creano nel database della tua app le tabelle per regole, impostazioni e log."
      },
      {
        "strong": "Asset del pannello.",
        "text": "L'installer pubblica la SPA di amministrazione e propone di creare il primo account del pannello."
      }
    ],
    "previewTitle": "Architettura e anteprima del pannello",
    "tabArchitecture": "Architettura",
    "tabPanel": "Pannello di amministrazione",
    "diagramNote": [
      "Il diagramma raggruppa le difese per ruolo. Consulta ",
      "l'ordine predefinito dei middleware e i verdetti",
      "."
    ],
    "screens": [
      "Dashboard",
      "Log",
      "Regole",
      "Blocklist Edge"
    ],
    "principles": [
      {
        "title": "Dentro la tua applicazione",
        "desc": "Esegui i controlli insieme alle tue rotte e alla gestione delle sessioni."
      },
      {
        "title": "Vince la prima regola decisiva",
        "desc": "Risali da ogni richiesta bloccata alla regola o al filtro che l'ha determinata."
      },
      {
        "title": "Mantieni i tuoi dati",
        "desc": "Gestisci impostazioni, contatori e log su un'infrastruttura sotto il tuo controllo."
      }
    ],
    "faqTitle": "Domande frequenti",
    "faqs": [
      {
        "q": "Posso eseguire Shieldon senza Laravel?",
        "a": "Sì. Collega il core PHP nel tuo gestore delle richieste, fornisci lo storage e le fasi di ispezione, e traduci ogni verdetto in una risposta HTTP."
      },
      {
        "q": "Ho bisogno di una CDN o di un reverse proxy?",
        "a": "Shieldon viene eseguito nella tua applicazione. La sincronizzazione edge è facoltativa. Se usi già un proxy, configura i proxy attendibili prima di abilitare il firewall in modo che le regole vedano il vero IP del client."
      },
      {
        "q": "Ogni visitatore vede un CAPTCHA?",
        "a": "Un CAPTCHA appare quando un'ispezione restituisce un verdetto di sfida. Le richieste che superano l'ispezione proseguono verso l'applicazione."
      },
      {
        "q": "Quali ban vengono inviati all'edge?",
        "a": "I provider edge configurati ricevono i ban permanenti. I ban temporanei scadono all'interno di Shieldon."
      },
      {
        "q": "Posso proteggere rotte Laravel selezionate?",
        "a": "Sì. Applica il middleware shieldon al gruppo di rotte che desideri ispezionare."
      }
    ],
    "footerDocs": "Documentazione",
    "footerIntegrations": "Integrazioni",
    "footerProject": "Progetto",
    "footerDocIndex": "Indice della documentazione",
    "footerInstall": "Installazione",
    "footerConfig": "Configurazione",
    "footerEdge": "Firewall edge",
    "footerFail2ban": "fail2ban",
    "footerMcp": "Server MCP",
    "footerChangelog": "Changelog",
    "footerAuthor": "Autore",
    "footerBlog": "Blog",
    "footerLicensePrefix": "Shieldon è rilasciato sotto",
    "footerLicenseLink": "MIT License",
    "code": "it",
    "dir": "ltr",
    "blogUrl": "https://terryl.in/it/blog",
    "pcdiyEyebrow": "Anche dall’autore",
    "pcdiyTitle": "PCDIY — Strumenti online gratuiti nel browser",
    "pcdiyDesc": "Utility per sviluppatori, diagnostica di rete, conversione media, elaborazione immagini e video, modelli 3D e IA locale. I file vengono elaborati localmente sul tuo dispositivo, senza caricamenti né registrazione.",
    "pcdiyCta": "Scopri pcdiy.com"
  },
  "ru": {
    "badge": "v3.0 · PHP 8.2+ · Laravel 12 & 13 · PSR-15",
    "title": "Веб-файрвол уровня приложений для PHP и Laravel",
    "subtitle": "Пять последовательных слоёв защиты, встроенная панель администратора на 15 языках и экспорт списков блокировки на периферию — работает прямо внутри вашего приложения без зависимости от SaaS.",
    "getStarted": "Начать работу",
    "readDocs": "Читать документацию",
    "copied": "Скопировано",
    "copy": "Копировать",
    "verdictLabel": "Вердикт",
    "triggerLabel": "Триггер",
    "stages": [
      {
        "num": "01",
        "label": "Периферия и IP-правила",
        "inspection": "Проверяет IP-адрес клиента по сохранённым правилам.",
        "trigger": "Совпадение со списком разрешённых или заблокированных адресов.",
        "verdict": "Разрешить / Запретить 403"
      },
      {
        "num": "02",
        "label": "Поведенческие фильтры",
        "inspection": "Проверяет частоту запросов и заданные лимиты сессий.",
        "trigger": "Всплеск запросов или заполненная очередь посетителей.",
        "verdict": "Проверка / Очередь 503"
      },
      {
        "num": "03",
        "label": "Honeypot",
        "inspection": "Проверяет обращения к сгенерированным URL-ловушкам.",
        "trigger": "Бот переходит по скрытой ссылке.",
        "verdict": "Запретить 403"
      },
      {
        "num": "04",
        "label": "Ловушки для сканеров",
        "inspection": "Сверяет запрашиваемые пути с известными шаблонами сканеров.",
        "trigger": "Запрос к потенциально открытому пути конфигурации.",
        "verdict": "Запретить 403"
      },
      {
        "num": "05",
        "label": "CAPTCHA",
        "inspection": "Проверяет ответ посетителя на задание.",
        "trigger": "Поведенческий фильтр запрашивает прохождение CAPTCHA.",
        "verdict": "Проверка"
      }
    ],
    "capabilitiesTitle": "Основные возможности",
    "capabilities": [
      {
        "title": "Упорядоченная 5-слойная проверка",
        "desc": "Проверяйте настроенные правила в детерминированном порядке и отслеживайте причину каждого вердикта."
      },
      {
        "title": "Встроенная панель администратора",
        "desc": "SPA на React 19 с интерактивной панелью мониторинга, журналами запросов и поддержкой 15 языков, включая арабский RTL."
      },
      {
        "title": "Синхронизация с периферийными файрволами",
        "desc": "Экспортируйте постоянные блокировки в Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF или fail2ban."
      },
      {
        "title": "Honeypot и ловушки для сканеров",
        "desc": "Фиктивные поля форм и скрытые URL-ловушки автоматически выявляют ботов и сканеры."
      },
      {
        "title": "Хранение на вашей инфраструктуре",
        "desc": "Храните правила и журналы в SQLite, MySQL или PostgreSQL. Используйте Redis для счётчиков. Всё работает внутри вашего приложения."
      },
      {
        "title": "REST API, CLI и MCP",
        "desc": "Автоматизируйте работу с помощью эндпоинтов с документацией OpenAPI, команд Artisan и MCP-сервера для ИИ-агентов."
      }
    ],
    "setupTitle": "Быстрая настройка",
    "setupLaravelNote": [
      "Установите пакет и выполните миграции, затем",
      "зарегистрируйте middleware",
      "."
    ],
    "setupPsrNote": [
      "В вашем PSR-15-адаптере используйте настроенный файрвол и",
      "сопоставьте вердикт с HTTP-ответом",
      "."
    ],
    "setupEdgeNote": [
      "Настройте провайдера периферийного файрвола",
      ", затем проверьте доступ и выполните предпросмотр синхронизации."
    ],
    "defaultsTitle": "Настройки по умолчанию для Laravel",
    "defaults": [
      {
        "strong": "Проверка запросов.",
        "text": "Защищённые веб-маршруты проверяют сохранённые IP-правила, пути сканирования и частоту запросов."
      },
      {
        "strong": "Локальное состояние.",
        "text": "Миграции создают таблицы в базе данных вашего приложения для правил, настроек и журналов."
      },
      {
        "strong": "Ресурсы панели.",
        "text": "Установщик публикует SPA-панель администратора и предлагает создать первую учётную запись."
      }
    ],
    "previewTitle": "Архитектура и обзор панели",
    "tabArchitecture": "Архитектура",
    "tabPanel": "Панель администратора",
    "diagramNote": [
      "На диаграмме механизмы защиты сгруппированы по ролям. См.",
      "порядок middleware и вердикты по умолчанию",
      "."
    ],
    "screens": [
      "Панель управления",
      "Журналы",
      "Правила",
      "Периферийная блокировка"
    ],
    "principles": [
      {
        "title": "Внутри вашего приложения",
        "desc": "Выполняйте проверки рядом с маршрутами и обработкой сессий."
      },
      {
        "title": "Побеждает первое решающее правило",
        "desc": "Прослеживайте каждый заблокированный запрос до конкретного правила или фильтра, принявшего решение."
      },
      {
        "title": "Полный контроль над данными",
        "desc": "Управляйте настройками, счётчиками и журналами на собственной инфраструктуре."
      }
    ],
    "faqTitle": "Часто задаваемые вопросы",
    "faqs": [
      {
        "q": "Можно ли использовать Shieldon без Laravel?",
        "a": "Да. Подключите PHP-ядро к обработчику запросов, передайте хранилище и этапы проверки и преобразуйте каждый вердикт в HTTP-ответ."
      },
      {
        "q": "Нужен ли CDN или обратный прокси?",
        "a": "Shieldon работает непосредственно внутри вашего приложения. Синхронизация с периферией необязательна. Если вы уже используете прокси, настройте доверенные прокси-серверы до включения файрвола, чтобы правила видели реальный IP клиента."
      },
      {
        "q": "CAPTCHA показывается каждому посетителю?",
        "a": "CAPTCHA отображается только тогда, когда проверка возвращает вердикт «challenge». Запросы, успешно прошедшие проверку, передаются приложению."
      },
      {
        "q": "Какие блокировки отправляются на периферию?",
        "a": "Настроенные провайдеры периферийной защиты получают только постоянные блокировки. Временные блокировки истекают внутри самого Shieldon."
      },
      {
        "q": "Можно ли защитить только выбранные маршруты Laravel?",
        "a": "Да. Примените middleware shieldon к той группе маршрутов, которую хотите проверять."
      }
    ],
    "footerDocs": "Документация",
    "footerIntegrations": "Интеграции",
    "footerProject": "Проект",
    "footerDocIndex": "Содержание документации",
    "footerInstall": "Установка",
    "footerConfig": "Конфигурация",
    "footerEdge": "Периферийные файрволы",
    "footerFail2ban": "fail2ban",
    "footerMcp": "MCP-сервер",
    "footerChangelog": "Список изменений",
    "footerAuthor": "Автор",
    "footerBlog": "Блог",
    "footerLicensePrefix": "Shieldon распространяется под лицензией",
    "footerLicenseLink": "MIT License",
    "code": "ru",
    "dir": "ltr",
    "blogUrl": "https://terryl.in/ru/blog",
    "pcdiyEyebrow": "Также от автора",
    "pcdiyTitle": "PCDIY — Бесплатные онлайн-инструменты в браузере",
    "pcdiyDesc": "Утилиты для разработчиков, диагностика сети, конвертация медиа, обработка фото и видео, 3D-модели и локальный ИИ. Файлы обрабатываются локально на вашем устройстве — без загрузки на сервер и регистрации.",
    "pcdiyCta": "Перейти на pcdiy.com"
  },
  "tr": {
    "badge": "v3.0 · PHP 8.2+ · Laravel 12 & 13 · PSR-15",
    "title": "PHP ve Laravel için uygulama katmanı güvenlik duvarı",
    "subtitle": "Beş sıralı savunma katmanı, 15 dilde yerleşik yönetim paneli ve uç engelleme listesi dışa aktarımı — hiçbir SaaS bağımlılığı olmadan doğrudan uygulamanızın içinde çalışır.",
    "getStarted": "Başlayın",
    "readDocs": "Dokümanları Oku",
    "copied": "Kopyalandı",
    "copy": "Kopyala",
    "verdictLabel": "Karar",
    "triggerLabel": "Tetikleyici",
    "stages": [
      {
        "num": "01",
        "label": "Uç ve IP Kuralları",
        "inspection": "İstemci IP adreslerini kayıtlı kurallara göre denetler.",
        "trigger": "İzin listesi veya engelleme eşleşmesi.",
        "verdict": "İzin Ver / Reddet 403"
      },
      {
        "num": "02",
        "label": "Davranış Filtreleri",
        "inspection": "İstek hızlarını ve yapılandırılan oturum sınırlarını denetler.",
        "trigger": "Ani istek artışı veya dolu ziyaretçi kuyruğu.",
        "verdict": "Doğrulama / Kuyruk 503"
      },
      {
        "num": "03",
        "label": "Bal Küpü",
        "inspection": "Oluşturulan tuzak URL'lere yapılan istekleri denetler.",
        "trigger": "Bir botun gizli bir bağlantıyı izlemesi.",
        "verdict": "Reddet 403"
      },
      {
        "num": "04",
        "label": "Yoklama Tuzakları",
        "inspection": "Yolları bilinen tarayıcı yoklamalarına karşı denetler.",
        "trigger": "Açıkta kalan bir yapılandırma yoluna istek yapılması.",
        "verdict": "Reddet 403"
      },
      {
        "num": "05",
        "label": "CAPTCHA",
        "inspection": "Ziyaretçinin doğrulama yanıtını denetler.",
        "trigger": "Bir davranış filtresinin CAPTCHA istemesi.",
        "verdict": "Doğrulama"
      }
    ],
    "capabilitiesTitle": "Temel Yetenekler",
    "capabilities": [
      {
        "title": "Sıralı 5 Katmanlı Denetim",
        "desc": "Yapılandırılan kuralları belirleyici bir sırada değerlendirin ve her kararın arkasındaki nedeni görün."
      },
      {
        "title": "Yerleşik Yönetim Paneli",
        "desc": "Canlı pano, istek günlükleri ve Arapça sağdan sola (RTL) desteği dahil 15 dil sunan React 19 SPA."
      },
      {
        "title": "Uç Engelleme Listesi Senkronizasyonu",
        "desc": "Kalıcı engellemeleri Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF veya fail2ban'a aktarın."
      },
      {
        "title": "Bal Küpü ve Yoklama Tuzakları",
        "desc": "Sahte form alanları ve gizli tuzak yolları botları ve tarayıcıları otomatik olarak yakalar."
      },
      {
        "title": "Kendi Sunucunuzda Depolama",
        "desc": "Kuralları ve günlükleri SQLite, MySQL veya PostgreSQL'de saklayın. Sayaçlar için Redis kullanın. Kendi uygulamanızın içinde çalıştırın."
      },
      {
        "title": "REST API, CLI ve MCP",
        "desc": "OpenAPI belgeli uç noktalar, Artisan komutları ve yapay zeka ajanları için bir MCP sunucusu ile otomasyon sağlayın."
      }
    ],
    "setupTitle": "Hızlı Kurulum",
    "setupLaravelNote": [
      "Kurulum ve veritabanı geçişini yapın, ardından ",
      "ara yazılımı kaydedin",
      "."
    ],
    "setupPsrNote": [
      "PSR-15 bağdaştırıcınızda yapılandırılmış güvenlik duvarınızı kullanın ve ",
      "kararı bir HTTP yanıtına dönüştürün",
      "."
    ],
    "setupEdgeNote": [
      "Bir uç sağlayıcı yapılandırın",
      ", ardından erişimi doğrulayın ve senkronizasyonu önizleyin."
    ],
    "defaultsTitle": "Laravel varsayılanları",
    "defaults": [
      {
        "strong": "İstek denetimi.",
        "text": "Korunan web rotaları kayıtlı IP kurallarını, yoklama yollarını ve istek sıklığını denetler."
      },
      {
        "strong": "Yerel durum.",
        "text": "Veritabanı geçişleri (migrations), uygulamanızın veritabanında kurallar, ayarlar ve günlükler için tablolar oluşturur."
      },
      {
        "strong": "Panel varlıkları.",
        "text": "Kurulum aracı yönetim SPA'sını yayımlar ve ilk panel hesabını oluşturmayı önerir."
      }
    ],
    "previewTitle": "Mimari ve Panel Önizlemesi",
    "tabArchitecture": "Mimari",
    "tabPanel": "Yönetim Paneli",
    "diagramNote": [
      "Diyagram savunmaları rollerine göre gruplar. Ayrıntılar için ",
      "varsayılan ara yazılım sırasına ve kararlara",
      " göz atın."
    ],
    "screens": [
      "Pano",
      "Günlükler",
      "Kurallar",
      "Uç Engelleme Listesi"
    ],
    "principles": [
      {
        "title": "Uygulamanızın içinde",
        "desc": "Denetimleri rotalarınız ve oturum yönetiminizle birlikte çalıştırın."
      },
      {
        "title": "İlk belirleyici kural kazanır",
        "desc": "Engellenen her isteği kararı veren kurala veya filtreye kadar geriye dönük izleyin."
      },
      {
        "title": "Verileriniz sizde kalsın",
        "desc": "Ayarları, sayaçları ve günlükleri kontrolünüzdeki altyapıda yönetin."
      }
    ],
    "faqTitle": "Sıkça Sorulan Sorular",
    "faqs": [
      {
        "q": "Shieldon'u Laravel olmadan çalıştırabilir miyim?",
        "a": "Evet. PHP çekirdeğini istek işleyicinize bağlayın, depolama ve denetim aşamalarını sağlayın ve her kararı bir HTTP yanıtına dönüştürün."
      },
      {
        "q": "Bir CDN veya ters proxy kullanmam gerekir mi?",
        "a": "Shieldon uygulamanızın içinde çalışır. Uç senkronizasyonu isteğe bağlıdır. Zaten bir proxy kullanıyorsanız, kuralların gerçek istemci IP adresini görebilmesi için güvenlik duvarını etkinleştirmeden önce güvenilir proxy'leri yapılandırın."
      },
      {
        "q": "Her ziyaretçi CAPTCHA görür mü?",
        "a": "CAPTCHA yalnızca bir denetim doğrulama (challenge) kararı döndürdüğünde görünür. Denetimden geçen istekler uygulamaya devam eder."
      },
      {
        "q": "Hangi engellemeler uca (edge) gönderilir?",
        "a": "Yapılandırılan uç sağlayıcılar kalıcı engellemeleri alır. Geçici engellemelerin süresi Shieldon içinde dolar."
      },
      {
        "q": "Seçili Laravel rotalarını koruyabilir miyim?",
        "a": "Evet. Denetlemek istediğiniz rota grubuna shieldon ara yazılımını uygulamanız yeterlidir."
      }
    ],
    "footerDocs": "Dokümantasyon",
    "footerIntegrations": "Entegrasyonlar",
    "footerProject": "Proje",
    "footerDocIndex": "Dokümantasyon dizini",
    "footerInstall": "Kurulum",
    "footerConfig": "Yapılandırma",
    "footerEdge": "Uç güvenlik duvarları",
    "footerFail2ban": "fail2ban",
    "footerMcp": "MCP sunucusu",
    "footerChangelog": "Değişiklik Günlüğü",
    "footerAuthor": "Yazar",
    "footerBlog": "Blog",
    "footerLicensePrefix": "Shieldon şu lisans altında yayımlanmıştır: ",
    "footerLicenseLink": "MIT License",
    "code": "tr",
    "dir": "ltr",
    "blogUrl": "https://terryl.in/tr/blog",
    "pcdiyEyebrow": "Yazardan başka bir proje",
    "pcdiyTitle": "PCDIY — Ücretsiz tarayıcı tabanlı çevrimiçi araçlar",
    "pcdiyDesc": "Geliştirici araçları, ağ tanılama, medya dönüştürme, görsel ve video işleme, 3D modeller ve yerel yapay zeka araçları. Dosya araçları yükleme veya kayıt olmadan doğrudan cihazınızda çalışır.",
    "pcdiyCta": "pcdiy.com sitesini keşfet"
  },
  "vi": {
    "badge": "v3.0 · PHP 8.2+ · Laravel 12 & 13 · PSR-15",
    "title": "Tường lửa lớp ứng dụng cho PHP & Laravel",
    "subtitle": "Năm lớp phòng vệ theo thứ tự, bảng quản trị tích hợp với 15 ngôn ngữ và xuất danh sách chặn biên — chạy trực tiếp bên trong ứng dụng của bạn mà không phụ thuộc SaaS.",
    "getStarted": "Bắt đầu",
    "readDocs": "Đọc tài liệu",
    "copied": "Đã sao chép",
    "copy": "Sao chép",
    "verdictLabel": "Phán quyết",
    "triggerLabel": "Kích hoạt",
    "stages": [
      {
        "num": "01",
        "label": "Biên & Quy tắc IP",
        "inspection": "Kiểm tra IP máy khách theo các quy tắc đã lưu.",
        "trigger": "Khớp danh sách cho phép hoặc lệnh cấm.",
        "verdict": "Cho phép / Từ chối 403"
      },
      {
        "num": "02",
        "label": "Bộ lọc hành vi",
        "inspection": "Kiểm tra tần suất yêu cầu và giới hạn phiên đã cấu hình.",
        "trigger": "Lưu lượng yêu cầu tăng đột biến hoặc hàng đợi khách truy cập đầy.",
        "verdict": "Thử thách / Hàng đợi 503"
      },
      {
        "num": "03",
        "label": "Honeypot",
        "inspection": "Kiểm tra các yêu cầu tới những URL mồi nhử được tạo ra.",
        "trigger": "Bot truy cập vào một liên kết ẩn.",
        "verdict": "Từ chối 403"
      },
      {
        "num": "04",
        "label": "Bẫy thăm dò",
        "inspection": "Kiểm tra đường dẫn theo các mẫu thăm dò trình quét đã biết.",
        "trigger": "Yêu cầu truy cập đường dẫn cấu hình bị lộ.",
        "verdict": "Từ chối 403"
      },
      {
        "num": "05",
        "label": "CAPTCHA",
        "inspection": "Kiểm tra phản hồi thử thách của khách truy cập.",
        "trigger": "Bộ lọc hành vi yêu cầu CAPTCHA.",
        "verdict": "Thử thách"
      }
    ],
    "capabilitiesTitle": "Khả năng cốt lõi",
    "capabilities": [
      {
        "title": "Kiểm tra 5 lớp theo thứ tự",
        "desc": "Đánh giá các quy tắc đã cấu hình theo thứ tự xác định và xem yếu tố nào dẫn đến từng phán quyết."
      },
      {
        "title": "Bảng quản trị tích hợp",
        "desc": "SPA React 19 với bảng điều khiển trực tiếp, nhật ký yêu cầu và 15 ngôn ngữ bao gồm tiếng Ả Rập RTL."
      },
      {
        "title": "Đồng bộ danh sách chặn biên",
        "desc": "Xuất các lệnh cấm vĩnh viễn sang Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF hoặc fail2ban."
      },
      {
        "title": "Honeypot & Bẫy thăm dò",
        "desc": "Các trường biểu mẫu mồi nhử và đường dẫn bẫy ẩn tự động phát hiện bot và trình quét."
      },
      {
        "title": "Lưu trữ tự chủ",
        "desc": "Lưu quy tắc và nhật ký trong SQLite, MySQL hoặc PostgreSQL. Dùng Redis cho bộ đếm. Chạy ngay trong ứng dụng của bạn."
      },
      {
        "title": "REST API, CLI & MCP",
        "desc": "Tự động hóa với các endpoint theo chuẩn OpenAPI, lệnh Artisan và máy chủ MCP cho các tác nhân AI."
      }
    ],
    "setupTitle": "Thiết lập nhanh",
    "setupLaravelNote": [
      "Cài đặt và chạy migration, sau đó ",
      "đăng ký middleware",
      "."
    ],
    "setupPsrNote": [
      "Trong bộ điều hợp PSR-15 của bạn, hãy dùng tường lửa đã cấu hình và ",
      "ánh xạ phán quyết sang phản hồi",
      "."
    ],
    "setupEdgeNote": [
      "Cấu hình nhà cung cấp biên",
      ", sau đó xác minh quyền truy cập và xem trước đồng bộ."
    ],
    "defaultsTitle": "Mặc định cho Laravel",
    "defaults": [
      {
        "strong": "Kiểm tra yêu cầu.",
        "text": "Các route web được bảo vệ sẽ kiểm tra quy tắc IP đã lưu, đường dẫn thăm dò và tần suất yêu cầu."
      },
      {
        "strong": "Trạng thái cục bộ.",
        "text": "Các migration tạo bảng trong cơ sở dữ liệu ứng dụng của bạn cho quy tắc, cài đặt và nhật ký."
      },
      {
        "strong": "Tài nguyên bảng quản trị.",
        "text": "Trình cài đặt xuất bản SPA quản trị và đề nghị tạo tài khoản bảng quản trị đầu tiên."
      }
    ],
    "previewTitle": "Kiến trúc & Xem trước bảng quản trị",
    "tabArchitecture": "Kiến trúc",
    "tabPanel": "Bảng quản trị",
    "diagramNote": [
      "Sơ đồ nhóm các lớp phòng vệ theo vai trò. Xem ",
      "thứ tự middleware và phán quyết mặc định",
      "."
    ],
    "screens": [
      "Bảng điều khiển",
      "Nhật ký",
      "Quy tắc",
      "Danh sách chặn biên"
    ],
    "principles": [
      {
        "title": "Bên trong ứng dụng của bạn",
        "desc": "Chạy các kiểm tra cùng với route và xử lý phiên của bạn."
      },
      {
        "title": "Quy tắc quyết định đầu tiên thắng",
        "desc": "Truy vết mỗi yêu cầu bị chặn về đúng quy tắc hoặc bộ lọc đã đưa ra quyết định."
      },
      {
        "title": "Giữ dữ liệu của riêng bạn",
        "desc": "Quản lý cài đặt, bộ đếm và nhật ký trên hạ tầng do bạn kiểm soát."
      }
    ],
    "faqTitle": "Câu hỏi thường gặp",
    "faqs": [
      {
        "q": "Tôi có thể chạy Shieldon mà không cần Laravel không?",
        "a": "Có. Hãy đấu nối lõi PHP vào trình xử lý yêu cầu của bạn, cung cấp bộ lưu trữ và các bước kiểm tra, rồi chuyển đổi từng phán quyết thành phản hồi HTTP."
      },
      {
        "q": "Tôi có cần CDN hoặc reverse proxy không?",
        "a": "Shieldon chạy ngay trong ứng dụng của bạn. Đồng bộ biên là tùy chọn. Nếu bạn đã dùng proxy, hãy cấu hình proxy tin cậy trước khi bật tường lửa để các quy tắc thấy được IP thực của máy khách."
      },
      {
        "q": "Mọi khách truy cập đều thấy CAPTCHA chứ?",
        "a": "CAPTCHA chỉ xuất hiện khi quá trình kiểm tra trả về phán quyết thử thách. Các yêu cầu vượt qua kiểm tra sẽ tiếp tục đi vào ứng dụng."
      },
      {
        "q": "Những lệnh cấm nào được gửi ra biên?",
        "a": "Các nhà cung cấp biên đã cấu hình sẽ nhận các lệnh cấm vĩnh viễn. Các lệnh cấm tạm thời tự hết hạn bên trong Shieldon."
      },
      {
        "q": "Tôi có thể chỉ bảo vệ một số route Laravel nhất định không?",
        "a": "Có. Hãy áp dụng middleware shieldon cho nhóm route mà bạn muốn kiểm tra."
      }
    ],
    "footerDocs": "Tài liệu",
    "footerIntegrations": "Tích hợp",
    "footerProject": "Dự án",
    "footerDocIndex": "Mục lục tài liệu",
    "footerInstall": "Cài đặt",
    "footerConfig": "Cấu hình",
    "footerEdge": "Tường lửa biên",
    "footerFail2ban": "fail2ban",
    "footerMcp": "Máy chủ MCP",
    "footerChangelog": "Nhật ký thay đổi",
    "footerAuthor": "Tác giả",
    "footerBlog": "Blog",
    "footerLicensePrefix": "Shieldon được phát hành theo ",
    "footerLicenseLink": "MIT License",
    "code": "vi",
    "dir": "ltr",
    "blogUrl": "https://terryl.in/vi/blog",
    "pcdiyEyebrow": "Cũng từ tác giả",
    "pcdiyTitle": "PCDIY — Bộ công cụ trực tuyến miễn phí trên trình duyệt",
    "pcdiyDesc": "Tiện ích lập trình, chẩn đoán mạng, chuyển đổi đa phương tiện, xử lý ảnh & video, mô hình 3D và AI cục bộ. Công cụ xử lý tệp chạy trực tiếp trên thiết bị, không tải lên và không cần đăng ký.",
    "pcdiyCta": "Khám phá pcdiy.com"
  },
  "id": {
    "badge": "v3.0 · PHP 8.2+ · Laravel 12 & 13 · PSR-15",
    "title": "Firewall lapisan aplikasi untuk PHP & Laravel",
    "subtitle": "Lima lapisan pertahanan berurutan, panel admin bawaan dalam 15 bahasa, dan ekspor daftar blokir edge — berjalan langsung di dalam aplikasi Anda tanpa ketergantungan SaaS.",
    "getStarted": "Mulai Sekarang",
    "readDocs": "Baca Dokumentasi",
    "copied": "Disalin",
    "copy": "Salin",
    "verdictLabel": "Keputusan",
    "triggerLabel": "Pemicu",
    "stages": [
      {
        "num": "01",
        "label": "Aturan Edge & IP",
        "inspection": "Memeriksa IP klien terhadap aturan yang tersimpan.",
        "trigger": "Kecocokan daftar izin atau daftar blokir.",
        "verdict": "Izinkan / Tolak 403"
      },
      {
        "num": "02",
        "label": "Filter Perilaku",
        "inspection": "Memeriksa laju permintaan dan batas sesi yang dikonfigurasi.",
        "trigger": "Lonjakan permintaan atau antrean pengunjung penuh.",
        "verdict": "Tantangan / Antre 503"
      },
      {
        "num": "03",
        "label": "Honeypot",
        "inspection": "Memeriksa permintaan ke URL umpan yang dibuat.",
        "trigger": "Bot mengikuti tautan tersembunyi.",
        "verdict": "Tolak 403"
      },
      {
        "num": "04",
        "label": "Jebakan Probe",
        "inspection": "Memeriksa jalur terhadap probe pemindai yang dikenal.",
        "trigger": "Permintaan untuk jalur konfigurasi yang terekspos.",
        "verdict": "Tolak 403"
      },
      {
        "num": "05",
        "label": "CAPTCHA",
        "inspection": "Memeriksa respons tantangan pengunjung.",
        "trigger": "Filter perilaku meminta CAPTCHA.",
        "verdict": "Tantangan"
      }
    ],
    "capabilitiesTitle": "Kemampuan Inti",
    "capabilities": [
      {
        "title": "Inspeksi 5 Lapisan Berurutan",
        "desc": "Evaluasi aturan yang dikonfigurasi dalam urutan deterministik dan lihat apa yang mendorong setiap keputusan."
      },
      {
        "title": "Panel Admin Bawaan",
        "desc": "SPA React 19 dengan dasbor langsung, log permintaan, dan 15 bahasa termasuk RTL Arab."
      },
      {
        "title": "Sinkronisasi Daftar Blokir Edge",
        "desc": "Ekspor pemblokiran permanen ke Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF, atau fail2ban."
      },
      {
        "title": "Jebakan Honeypot & Probe",
        "desc": "Kolom formulir umpan dan jalur jebakan tersembunyi menangkap bot dan pemindai secara otomatis."
      },
      {
        "title": "Penyimpanan Self-Hosted",
        "desc": "Simpan aturan dan log di SQLite, MySQL, atau PostgreSQL. Gunakan Redis untuk penghitung. Berjalan di dalam aplikasi Anda sendiri."
      },
      {
        "title": "REST API, CLI & MCP",
        "desc": "Otomatiskan dengan endpoint berdokumentasi OpenAPI, perintah Artisan, dan server MCP untuk agen AI."
      }
    ],
    "setupTitle": "Penyiapan Cepat",
    "setupLaravelNote": [
      "Instal dan migrasikan, lalu ",
      "daftarkan middleware",
      "."
    ],
    "setupPsrNote": [
      "Di adaptor PSR-15 Anda, gunakan firewall yang telah dikonfigurasi dan ",
      "petakan keputusan ke respons",
      "."
    ],
    "setupEdgeNote": [
      "Konfigurasikan penyedia edge",
      ", lalu verifikasi akses dan pratinjau sinkronisasi."
    ],
    "defaultsTitle": "Default Laravel",
    "defaults": [
      {
        "strong": "Inspeksi permintaan.",
        "text": "Rute web yang dilindungi memeriksa aturan IP tersimpan, jalur probe, dan frekuensi permintaan."
      },
      {
        "strong": "Status lokal.",
        "text": "Migrasi membuat tabel di basis data aplikasi Anda untuk aturan, pengaturan, dan log."
      },
      {
        "strong": "Aset panel.",
        "text": "Pemasang memublikasikan SPA admin dan menawarkan untuk membuat akun panel pertama."
      }
    ],
    "previewTitle": "Pratinjau Arsitektur & Panel",
    "tabArchitecture": "Arsitektur",
    "tabPanel": "Panel Admin",
    "diagramNote": [
      "Diagram ini mengelompokkan pertahanan berdasarkan peran. Lihat ",
      "urutan middleware dan keputusan default",
      "."
    ],
    "screens": [
      "Dasbor",
      "Log",
      "Aturan",
      "Daftar Blokir Edge"
    ],
    "principles": [
      {
        "title": "Di dalam aplikasi Anda",
        "desc": "Jalankan pemeriksaan bersama rute dan penanganan sesi Anda."
      },
      {
        "title": "Aturan penentu pertama menang",
        "desc": "Lacak setiap permintaan yang diblokir kembali ke aturan atau filter yang menentukannya."
      },
      {
        "title": "Simpan data Anda sendiri",
        "desc": "Kelola pengaturan, penghitung, dan log di infrastruktur yang Anda kendalikan."
      }
    ],
    "faqTitle": "Pertanyaan yang Sering Diajukan",
    "faqs": [
      {
        "q": "Bisakah saya menjalankan Shieldon tanpa Laravel?",
        "a": "Ya. Hubungkan inti PHP ke penangan permintaan Anda, sediakan penyimpanan dan tahapan inspeksi, lalu terjemahkan setiap keputusan menjadi respons HTTP."
      },
      {
        "q": "Apakah saya memerlukan CDN atau reverse proxy?",
        "a": "Shieldon berjalan di dalam aplikasi Anda. Sinkronisasi edge bersifat opsional. Jika Anda sudah menggunakan proxy, konfigurasikan proxy tepercaya sebelum mengaktifkan firewall agar aturan melihat IP klien yang sebenarnya."
      },
      {
        "q": "Apakah setiap pengunjung melihat CAPTCHA?",
        "a": "CAPTCHA muncul ketika inspeksi mengembalikan keputusan tantangan. Permintaan yang lolos inspeksi dilanjutkan ke aplikasi."
      },
      {
        "q": "Pemblokiran mana yang dikirim ke edge?",
        "a": "Penyedia edge yang dikonfigurasi menerima pemblokiran permanen. Pemblokiran sementara kedaluwarsa di dalam Shieldon."
      },
      {
        "q": "Bisakah saya melindungi rute Laravel tertentu saja?",
        "a": "Ya. Terapkan middleware shieldon ke grup rute yang ingin Anda inspeksi."
      }
    ],
    "footerDocs": "Dokumentasi",
    "footerIntegrations": "Integrasi",
    "footerProject": "Proyek",
    "footerDocIndex": "Indeks dokumentasi",
    "footerInstall": "Instalasi",
    "footerConfig": "Konfigurasi",
    "footerEdge": "Firewall edge",
    "footerFail2ban": "fail2ban",
    "footerMcp": "Server MCP",
    "footerChangelog": "Catatan Perubahan",
    "footerAuthor": "Penulis",
    "footerBlog": "Blog",
    "footerLicensePrefix": "Shieldon dirilis di bawah ",
    "footerLicenseLink": "MIT License",
    "code": "id",
    "dir": "ltr",
    "blogUrl": "https://terryl.in/id/blog",
    "pcdiyEyebrow": "Juga dari penulis",
    "pcdiyTitle": "PCDIY — Alat online gratis berbasis browser",
    "pcdiyDesc": "Utilitas pengembang, diagnostik jaringan, konversi media, pemrosesan gambar & video, model 3D, dan AI lokal. Alat file berjalan secara lokal di perangkat Anda tanpa unggahan dan tanpa pendaftaran.",
    "pcdiyCta": "Jelajahi pcdiy.com"
  },
  "ar": {
    "badge": "v3.0 · PHP 8.2+ · Laravel 12 & 13 · PSR-15",
    "title": "جدار حماية طبقة التطبيق لـ PHP و Laravel",
    "subtitle": "خمس طبقات دفاعية مرتبة، ولوحة تحكم مدمجة بـ 15 لغة، وتصدير لقوائم الحظر الطرفية — يعمل مباشرة داخل تطبيقك دون أي اعتماد على خدمات SaaS.",
    "getStarted": "ابدأ الآن",
    "readDocs": "اقرأ التوثيق",
    "copied": "تم النسخ",
    "copy": "نسخ",
    "verdictLabel": "الحكم",
    "triggerLabel": "المُشغِّل",
    "stages": [
      {
        "num": "01",
        "label": "قواعد الحافة و IP",
        "inspection": "يفحص عناوين IP الخاصة بالعملاء مقابل القواعد المخزّنة.",
        "trigger": "تطابق مع قائمة السماح أو الحظر.",
        "verdict": "سماح / رفض 403"
      },
      {
        "num": "02",
        "label": "مرشّحات السلوك",
        "inspection": "يفحص معدلات الطلبات وحدود الجلسات المُعدّة.",
        "trigger": "طفرة في الطلبات أو امتلاء طابور الزوار.",
        "verdict": "تحقق / طابور 503"
      },
      {
        "num": "03",
        "label": "مصيدة Honeypot",
        "inspection": "يفحص الطلبات الموجّهة إلى روابط الطُعم المُولّدة.",
        "trigger": "روبوت يتبع رابطًا مخفيًا.",
        "verdict": "رفض 403"
      },
      {
        "num": "04",
        "label": "فخاخ الفحص",
        "inspection": "يفحص المسارات مقابل مسابر الفحص المعروفة.",
        "trigger": "طلب لمسار إعدادات مكشوف.",
        "verdict": "رفض 403"
      },
      {
        "num": "05",
        "label": "CAPTCHA",
        "inspection": "يفحص استجابة الزائر لتحدي التحقق.",
        "trigger": "مرشّح سلوك يطلب اختبار CAPTCHA.",
        "verdict": "تحقق"
      }
    ],
    "capabilitiesTitle": "القدرات الأساسية",
    "capabilities": [
      {
        "title": "فحص مرتّب من 5 طبقات",
        "desc": "تقييم القواعد المُعدّة بترتيب حتمي ومعرفة السبب الذي أدى إلى كل حكم."
      },
      {
        "title": "لوحة تحكم مدمجة",
        "desc": "تطبيق React 19 أحادي الصفحة مع لوحة معلومات مباشرة وسجلات للطلبات ودعم لـ 15 لغة بما في ذلك العربية RTL."
      },
      {
        "title": "مزامنة قوائم الحظر الطرفية",
        "desc": "تصدير حالات الحظر الدائم إلى Cloudflare أو AWS WAF أو Google Cloud Armor أو Azure WAF أو fail2ban."
      },
      {
        "title": "مصائد Honeypot وفخاخ الفحص",
        "desc": "حقول نماذج طُعمية ومسارات فخ مخفية تلتقط الروبوتات وأدوات الفحص تلقائيًا."
      },
      {
        "title": "تخزين مستضاف ذاتيًا",
        "desc": "خزّن القواعد والسجلات في SQLite أو MySQL أو PostgreSQL. واستخدم Redis للعدّادات. يعمل بالكامل داخل تطبيقك."
      },
      {
        "title": "واجهة REST API وسطر الأوامر و MCP",
        "desc": "أتمت كل شيء عبر نقاط نهاية موثّقة بـ OpenAPI وأوامر Artisan وخادم MCP لوكلاء الذكاء الاصطناعي."
      }
    ],
    "setupTitle": "الإعداد السريع",
    "setupLaravelNote": [
      "ثبّت الحزمة ونفّذ الترحيل، ثم",
      "سجّل البرمجية الوسيطة",
      "."
    ],
    "setupPsrNote": [
      "في محوّل PSR-15 الخاص بك، استخدم جدار الحماية المُعدّ و",
      "حوّل الحكم إلى استجابة HTTP",
      "."
    ],
    "setupEdgeNote": [
      "أعدّ مزوّد حماية طرفية",
      "، ثم تحقّق من الوصول وعايِن المزامنة."
    ],
    "defaultsTitle": "الإعدادات الافتراضية لـ Laravel",
    "defaults": [
      {
        "strong": "فحص الطلبات.",
        "text": "تتحقق مسارات الويب المحمية من قواعد IP المخزّنة ومسارات الفحص وتكرار الطلبات."
      },
      {
        "strong": "حالة محلية.",
        "text": "تُنشئ ملفات الترحيل جداول في قاعدة بيانات تطبيقك للقواعد والإعدادات والسجلات."
      },
      {
        "strong": "أصول لوحة التحكم.",
        "text": "ينشر المثبّت تطبيق لوحة التحكم أحادي الصفحة ويعرض إنشاء أول حساب للوحة."
      }
    ],
    "previewTitle": "معاينة البنية ولوحة التحكم",
    "tabArchitecture": "البنية المعمارية",
    "tabPanel": "لوحة التحكم",
    "diagramNote": [
      "يصنّف المخطط طبقات الدفاع حسب دورها. راجع",
      "الترتيب الافتراضي للبرمجيات الوسيطة والأحكام",
      "."
    ],
    "screens": [
      "لوحة المعلومات",
      "السجلات",
      "القواعد",
      "قائمة الحظر الطرفية"
    ],
    "principles": [
      {
        "title": "داخل تطبيقك",
        "desc": "شغّل عمليات الفحص جنبًا إلى جنب مع مساراتك وإدارة الجلسات."
      },
      {
        "title": "أول قاعدة حاسمة تفوز",
        "desc": "تتبّع كل طلب محظور وصولًا إلى القاعدة أو المرشّح الذي أصدر القرار."
      },
      {
        "title": "احتفظ ببياناتك",
        "desc": "أدِر الإعدادات والعدّادات والسجلات على بنية تحتية تتحكم بها بالكامل."
      }
    ],
    "faqTitle": "الأسئلة الشائعة",
    "faqs": [
      {
        "q": "هل يمكنني تشغيل Shieldon بدون Laravel؟",
        "a": "نعم. اربط نواة PHP بمعالج الطلبات لديك، وزوّدها بمخزن البيانات ومراحل الفحص، وترجم كل حكم إلى استجابة HTTP."
      },
      {
        "q": "هل أحتاج إلى شبكة CDN أو وكيل عكسي؟",
        "a": "يعمل Shieldon داخل تطبيقك، ومزامنة الحافة اختيارية. إذا كنت تستخدم وكيلًا بالفعل، فاضبط الوكلاء الموثوقين قبل تفعيل جدار الحماية حتى ترى القواعد عنوان IP الحقيقي للعميل."
      },
      {
        "q": "هل يرى كل زائر اختبار CAPTCHA؟",
        "a": "يظهر اختبار CAPTCHA فقط عندما يُرجِع الفحص حكم تحدٍّ (Challenge). أما الطلبات التي تجتاز الفحص فتستمر إلى التطبيق."
      },
      {
        "q": "ما حالات الحظر التي تُرسَل إلى الحافة؟",
        "a": "يتلقى مزوّدو الحماية الطرفية المُعدّون حالات الحظر الدائم فقط، بينما تنتهي صلاحية حالات الحظر المؤقت داخل Shieldon."
      },
      {
        "q": "هل يمكنني حماية مسارات Laravel محددة فقط؟",
        "a": "نعم. طبّق البرمجية الوسيطة shieldon على مجموعة المسارات التي تريد فحصها."
      }
    ],
    "footerDocs": "التوثيق",
    "footerIntegrations": "التكاملات",
    "footerProject": "المشروع",
    "footerDocIndex": "فهرس التوثيق",
    "footerInstall": "التثبيت",
    "footerConfig": "الإعدادات",
    "footerEdge": "جدران الحماية الطرفية",
    "footerFail2ban": "fail2ban",
    "footerMcp": "خادم MCP",
    "footerChangelog": "سجل التغييرات",
    "footerAuthor": "المؤلف",
    "footerBlog": "المدونة",
    "footerLicensePrefix": "صدر Shieldon بموجب",
    "footerLicenseLink": "MIT License",
    "code": "ar",
    "dir": "rtl",
    "blogUrl": "https://terryl.in/ar/blog",
    "pcdiyEyebrow": "أيضاً من نفس المؤلف",
    "pcdiyTitle": "PCDIY — أدوات مجانية عبر المتصفح",
    "pcdiyDesc": "أدوات للمطورين، تشخيص الشبكة، تحويل الوسائط، معالجة الصور والفيديو، نماذج ثلاثية الأبعاد، والذكاء الاصطناعي المحلي. تعمل أدوات الملفات محلياً على جهازك دون رفع ملفات أو تسجيل.",
    "pcdiyCta": "تصفح pcdiy.com"
  }
};
