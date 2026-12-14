<script setup lang="ts">
import { ref } from 'vue';
import { withBase } from 'vitepress';
import layersSvg from '../../images/layers.svg';
import panelDashboard from '../../images/panel-dashboard.png';
import panelLogs from '../../images/panel-logs.png';
import panelRules from '../../images/panel-rules.png';
import panelEdge from '../../images/panel-edge.png';

interface StageItem {
  num: string;
  label: string;
  inspection: string;
  trigger: string;
  verdict: string;
}

const stages: StageItem[] = [
  {
    num: '01',
    label: 'Edge & IP Rules',
    inspection: 'Checks client IPs against stored rules.',
    trigger: 'An allowlist or ban match.',
    verdict: 'Allow / Deny 403',
  },
  {
    num: '02',
    label: 'Behavioral Filters',
    inspection: 'Checks request rates and configured session limits.',
    trigger: 'A burst of requests or a full visitor queue.',
    verdict: 'Challenge / Queue 503',
  },
  {
    num: '03',
    label: 'Honeypot',
    inspection: 'Checks requests to generated decoy URLs.',
    trigger: 'A bot follows a hidden link.',
    verdict: 'Deny 403',
  },
  {
    num: '04',
    label: 'Probe Traps',
    inspection: 'Checks paths against known scanner probes.',
    trigger: 'A request for an exposed configuration path.',
    verdict: 'Deny 403',
  },
  {
    num: '05',
    label: 'CAPTCHA',
    inspection: 'Checks the visitor’s challenge response.',
    trigger: 'A behavioral filter requests a CAPTCHA.',
    verdict: 'Challenge',
  },
];

const activeStageIndex = ref(0);

type SetupTabKey = 'laravel' | 'psr' | 'edge';
const activeSetupTab = ref<SetupTabKey>('laravel');

const setupSnippets: Record<SetupTabKey, string> = {
  laravel: `composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate`,
  psr: `$visitor = $visitorFactory->fromServerRequest($request);
$verdict = $firewall->inspect($visitor);
if ($verdict->isAllowed()) {
    return $handler->handle($request);
}`,
  edge: `php artisan shieldon:doctor --edge
php artisan shieldon:edge-sync --dry-run`,
};

type PreviewTabKey = 'architecture' | 'panel';
const activePreviewTab = ref<PreviewTabKey>('architecture');

const panelScreens = [
  { key: 'dashboard', label: 'Dashboard', src: panelDashboard },
  { key: 'logs', label: 'Logs', src: panelLogs },
  { key: 'rules', label: 'Rules', src: panelRules },
  { key: 'edge', label: 'Edge Blocklist', src: panelEdge },
];
const activeScreenIndex = ref(0);

const installCopied = ref(false);
const setupCopied = ref(false);
let installTimer: ReturnType<typeof setTimeout> | undefined;
let setupTimer: ReturnType<typeof setTimeout> | undefined;

async function copyToClipboard(text: string): Promise<boolean> {
  if (typeof navigator !== 'undefined' && navigator.clipboard && window.isSecureContext) {
    try {
      await navigator.clipboard.writeText(text);
      return true;
    } catch {
      // Fall back below
    }
  }
  const textarea = document.createElement('textarea');
  textarea.value = text;
  textarea.style.position = 'fixed';
  textarea.style.opacity = '0';
  document.body.appendChild(textarea);
  textarea.select();
  try {
    return document.execCommand('copy');
  } finally {
    textarea.remove();
  }
}

async function copyInstall() {
  await copyToClipboard('composer require shieldon/shieldon');
  installCopied.value = true;
  clearTimeout(installTimer);
  installTimer = setTimeout(() => {
    installCopied.value = false;
  }, 2000);
}

async function copySetup() {
  await copyToClipboard(setupSnippets[activeSetupTab.value]);
  setupCopied.value = true;
  clearTimeout(setupTimer);
  setupTimer = setTimeout(() => {
    setupCopied.value = false;
  }, 2000);
}
</script>

<template>
  <div class="sh-home">
    <section class="sh-hero" aria-labelledby="sh-hero-title">
      <div class="sh-wrap">
        <span class="sh-badge">v3.0 · PHP 8.2+ · Laravel 12 &amp; 13 · PSR-15</span>
        <h1 id="sh-hero-title" class="sh-h1">Application-layer firewall for PHP &amp; Laravel</h1>
        <p class="sh-subtitle">
          Five ordered defense layers, a built-in admin panel in 15 languages, and edge blocklist
          export — running directly inside your app with zero SaaS dependency.
        </p>

        <div class="sh-actions">
          <button
            type="button"
            class="sh-control sh-install"
            aria-label="Copy Composer install command"
            @click="copyInstall"
          >
            <span class="sh-prompt sh-mono" aria-hidden="true">$</span>
            <code class="sh-mono">composer require shieldon/shieldon</code>
            <svg
              class="sh-copy-icon"
              viewBox="0 0 20 20"
              fill="none"
              stroke="currentColor"
              stroke-width="1.4"
              aria-hidden="true"
            >
              <rect x="7" y="7" width="9" height="9" rx="2" />
              <path d="M12 4H6a2 2 0 0 0-2 2v6" />
            </svg>
            <span v-if="installCopied" class="sh-copied">Copied</span>
          </button>

          <a class="sh-primary" :href="withBase('/3.x/installation')">
            Get Started <span aria-hidden="true">→</span>
          </a>
          <a class="sh-text-link" :href="withBase('/3.x/')">Read Docs</a>
        </div>

        <div class="sh-pipeline" role="group" aria-label="Defense layers">
          <button
            v-for="(stage, idx) in stages"
            :key="stage.num"
            type="button"
            class="sh-stage"
            :aria-pressed="activeStageIndex === idx"
            @click="activeStageIndex = idx"
          >
            <span>{{ stage.num }}</span>{{ stage.label }}
          </button>
          <div class="sh-result">
            <small>Verdict</small>
            <span>{{ stages[activeStageIndex].verdict }}</span>
          </div>
        </div>
        <p class="sh-pipeline-detail" aria-live="polite">
          {{ stages[activeStageIndex].inspection }}
          <strong>Trigger</strong> {{ stages[activeStageIndex].trigger }}
          <strong>Verdict</strong> {{ stages[activeStageIndex].verdict }}.
        </p>
      </div>
    </section>

    <section class="sh-wrap sh-section" id="features" aria-labelledby="sh-features-title">
      <h2 id="sh-features-title" class="sh-h2">Core Capabilities</h2>
      <div class="sh-cards">
        <article class="sh-card">
          <span class="sh-glyph">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
              <path d="m3 7 9-4 9 4-9 4-9-4Zm0 5 9 4 9-4M3 17l9 4 9-4" />
            </svg>
          </span>
          <div>
            <h3>Ordered 5-Layer Inspection</h3>
            <p>Evaluate configured rules in a deterministic order and see what drove each verdict.</p>
          </div>
        </article>

        <article class="sh-card">
          <span class="sh-glyph">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
              <rect x="3" y="4" width="18" height="16" rx="2" />
              <path d="M3 9h18M7 13h4m-4 3h8" />
            </svg>
          </span>
          <div>
            <h3>Built-in Admin Panel</h3>
            <p>React 19 SPA with a live dashboard, request logs, and 15 languages including Arabic RTL.</p>
          </div>
        </article>

        <article class="sh-card">
          <span class="sh-glyph">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
              <path d="M4 8h15m-4-4 4 4-4 4m5 4H5m4-4-4 4 4 4" />
            </svg>
          </span>
          <div>
            <h3>Edge Blocklist Sync</h3>
            <p>Export permanent bans to Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF, or fail2ban.</p>
          </div>
        </article>

        <article class="sh-card">
          <span class="sh-glyph">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
              <path d="M3 4h18l-7 8v6l-4 2v-8L3 4Z" />
            </svg>
          </span>
          <div>
            <h3>Honeypot &amp; Probe Traps</h3>
            <p>Decoy form fields and hidden trap paths catch bots and scanners automatically.</p>
          </div>
        </article>

        <article class="sh-card">
          <span class="sh-glyph">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
              <ellipse cx="12" cy="5" rx="8" ry="3" />
              <path d="M4 5v14c0 4 16 4 16 0V5M4 12c0 4 16 4 16 0" />
            </svg>
          </span>
          <div>
            <h3>Self-Hosted Storage</h3>
            <p>Store rules and logs in SQLite, MySQL, or PostgreSQL. Use Redis for counters. Run inside your own app.</p>
          </div>
        </article>

        <article class="sh-card">
          <span class="sh-glyph">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
              <path d="m8 6-6 6 6 6m8-12 6 6-6 6m-2-15-4 18" />
            </svg>
          </span>
          <div>
            <h3>REST API, CLI &amp; MCP</h3>
            <p>Automate with OpenAPI-documented endpoints, Artisan commands, and an MCP server for AI agents.</p>
          </div>
        </article>
      </div>
    </section>

    <section class="sh-wrap sh-section" id="quick-start" aria-labelledby="sh-setup-title">
      <h2 id="sh-setup-title" class="sh-h2">Quick Setup</h2>
      <div class="sh-setup">
        <div class="sh-frame">
          <div class="sh-toolbar">
            <div class="sh-tabs" role="tablist" aria-label="Setup options">
              <button
                type="button"
                class="sh-tab"
                role="tab"
                :aria-selected="activeSetupTab === 'laravel'"
                @click="activeSetupTab = 'laravel'"
              >
                Laravel
              </button>
              <button
                type="button"
                class="sh-tab"
                role="tab"
                :aria-selected="activeSetupTab === 'psr'"
                @click="activeSetupTab = 'psr'"
              >
                PSR-15
              </button>
              <button
                type="button"
                class="sh-tab"
                role="tab"
                :aria-selected="activeSetupTab === 'edge'"
                @click="activeSetupTab = 'edge'"
              >
                Edge Sync
              </button>
            </div>
            <button type="button" class="sh-control" @click="copySetup">
              {{ setupCopied ? 'Copied' : 'Copy' }}
            </button>
          </div>

          <div v-if="activeSetupTab === 'laravel'" class="sh-snippet" role="tabpanel">
            <p>
              Install and migrate, then
              <a :href="withBase('/3.x/installation#protect-your-routes')">register the middleware</a>.
            </p>
            <pre><code>{{ setupSnippets.laravel }}</code></pre>
          </div>

          <div v-else-if="activeSetupTab === 'psr'" class="sh-snippet" role="tabpanel">
            <p>
              In your PSR-15 adapter, use your configured firewall and
              <a :href="withBase('/3.x/without-laravel#a-front-controller')">map the verdict to a response</a>.
            </p>
            <pre><code>{{ setupSnippets.psr }}</code></pre>
          </div>

          <div v-else class="sh-snippet" role="tabpanel">
            <p>
              <a :href="withBase('/3.x/edge-firewalls')">Configure an edge provider</a>, then verify
              access and preview the sync.
            </p>
            <pre><code>{{ setupSnippets.edge }}</code></pre>
          </div>
        </div>

        <aside class="sh-checklist" aria-label="Laravel defaults">
          <h3>Laravel defaults</h3>
          <ul>
            <li>
              <span>
                <strong>Request inspection.</strong> Protected web routes check stored IP rules,
                probe paths, and request frequency.
              </span>
            </li>
            <li>
              <span>
                <strong>Local state.</strong> Migrations create tables in your app’s database for
                rules, settings, and logs.
              </span>
            </li>
            <li>
              <span>
                <strong>Panel assets.</strong> The installer publishes the admin SPA and offers to
                create the first panel account.
              </span>
            </li>
          </ul>
        </aside>
      </div>
    </section>

    <section class="sh-wrap sh-section" id="architecture" aria-labelledby="sh-preview-title">
      <h2 id="sh-preview-title" class="sh-h2">Architecture &amp; Panel Preview</h2>
      <div class="sh-frame">
        <div class="sh-toolbar">
          <div class="sh-tabs" role="tablist" aria-label="Preview options">
            <button
              type="button"
              class="sh-tab"
              role="tab"
              :aria-selected="activePreviewTab === 'architecture'"
              @click="activePreviewTab = 'architecture'"
            >
              Architecture
            </button>
            <button
              type="button"
              class="sh-tab"
              role="tab"
              :aria-selected="activePreviewTab === 'panel'"
              @click="activePreviewTab = 'panel'"
            >
              Admin Panel
            </button>
          </div>
        </div>

        <div v-if="activePreviewTab === 'architecture'" class="sh-preview-body" role="tabpanel">
          <figure class="sh-diagram">
            <a :href="layersSvg" target="_blank" rel="noopener" aria-label="Open the full architecture diagram">
              <img
                :src="layersSvg"
                alt="Traffic flows through an optional edge blocklist and fail2ban to the PHP middleware. Temporary bans stay in the app and permanent bans can be exported."
                loading="lazy"
              />
            </a>
          </figure>
          <p class="sh-preview-note">
            The diagram groups defenses by role. See the
            <a :href="withBase('/3.x/how-it-works')">default middleware order and verdicts</a>.
          </p>
        </div>

        <div v-else class="sh-preview-body" role="tabpanel">
          <div class="sh-screens" role="group" aria-label="Admin panel screenshots">
            <button
              v-for="(screen, idx) in panelScreens"
              :key="screen.key"
              type="button"
              class="sh-screen"
              :aria-pressed="activeScreenIndex === idx"
              @click="activeScreenIndex = idx"
            >
              <img :src="screen.src" alt="" loading="lazy" />{{ screen.label }}
            </button>
          </div>
          <figure class="sh-screenshot">
            <img
              :src="panelScreens[activeScreenIndex].src"
              :alt="`Shieldon admin panel — ${panelScreens[activeScreenIndex].label}`"
              loading="lazy"
            />
          </figure>
        </div>
      </div>
    </section>

    <section class="sh-wrap sh-section" aria-label="Design principles">
      <div class="sh-principles">
        <div>
          <h3>Inside your application</h3>
          <p>Run checks alongside your routes and session handling.</p>
        </div>
        <div>
          <h3>First decisive rule wins</h3>
          <p>Follow each blocked request back to the deciding rule or filter.</p>
        </div>
        <div>
          <h3>Keep your own data</h3>
          <p>Manage settings, counters, and logs on infrastructure you control.</p>
        </div>
      </div>
    </section>

    <section class="sh-wrap sh-section sh-faq" aria-labelledby="sh-faq-title">
      <h2 id="sh-faq-title" class="sh-h2">Frequently Asked Questions</h2>
      <details>
        <summary>Can I run Shieldon without Laravel?</summary>
        <p>
          Yes. Wire the PHP core into your request handler, supply storage and inspection stages,
          and translate each verdict into an HTTP response.
        </p>
      </details>
      <details>
        <summary>Do I need a CDN or reverse proxy?</summary>
        <p>
          Shieldon runs in your application. Edge synchronization is optional. If you already use a
          proxy, configure trusted proxies before enabling the firewall so rules see the real client
          IP.
        </p>
      </details>
      <details>
        <summary>Does every visitor see a CAPTCHA?</summary>
        <p>
          A CAPTCHA appears when an inspection returns a challenge verdict. Requests that pass
          inspection continue to the application.
        </p>
      </details>
      <details>
        <summary>Which bans are sent to the edge?</summary>
        <p>
          Configured edge providers receive permanent bans. Temporary bans expire inside Shieldon.
        </p>
      </details>
      <details>
        <summary>Can I protect selected Laravel routes?</summary>
        <p>Yes. Apply the <code>shieldon</code> middleware to the route group you want to inspect.</p>
      </details>
    </section>

    <footer class="sh-footer">
      <div class="sh-wrap">
        <nav class="sh-foot-grid" aria-label="Footer navigation">
          <div>
            <h3>Documentation</h3>
            <ul>
              <li><a :href="withBase('/3.x/')">Documentation index</a></li>
              <li><a :href="withBase('/3.x/installation')">Installation</a></li>
              <li><a :href="withBase('/3.x/configuration')">Configuration</a></li>
            </ul>
          </div>
          <div>
            <h3>Integrations</h3>
            <ul>
              <li><a :href="withBase('/3.x/edge-firewalls')">Edge firewalls</a></li>
              <li><a :href="withBase('/3.x/fail2ban')">fail2ban</a></li>
              <li><a :href="withBase('/3.x/mcp')">MCP server</a></li>
            </ul>
          </div>
          <div>
            <h3>Project</h3>
            <ul>
              <li><a href="https://github.com/terrylinooo/shieldon" target="_blank" rel="noopener">GitHub</a></li>
              <li><a href="https://github.com/terrylinooo/shieldon/issues" target="_blank" rel="noopener">Issues</a></li>
              <li><a href="https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md" target="_blank" rel="noopener">Changelog</a></li>
            </ul>
          </div>
        </nav>
        <p class="sh-license">
          Shieldon is released under the
          <a href="https://github.com/terrylinooo/shieldon/blob/3.x/LICENSE" target="_blank" rel="noopener">MIT License</a>.
        </p>
      </div>
    </footer>
  </div>
</template>

<style scoped>
.sh-home {
  background: var(--sh-canvas);
  color: var(--sh-ink);
  font-size: 13.5px;
  line-height: 1.58;
}

.sh-home a {
  color: inherit;
  text-decoration: none;
}

.sh-home a:hover {
  color: var(--sh-teal);
}

.sh-home h1,
.sh-home h2,
.sh-home h3,
.sh-home p,
.sh-home figure {
  margin: 0;
}

.sh-home p {
  color: var(--sh-muted);
}

.sh-mono,
.sh-home code {
  font-family: var(--vp-font-family-mono, 'JetBrains Mono', ui-monospace, monospace);
}

.sh-wrap {
  width: min(1120px, calc(100% - 48px));
  margin-inline: auto;
}

.sh-hero {
  position: relative;
  isolation: isolate;
  padding: 54px 0 32px;
  border-bottom: 1px solid var(--sh-line);
  text-align: center;
}

.sh-hero::before,
.sh-hero::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: -1;
  pointer-events: none;
}

.sh-hero::before {
  background:
    radial-gradient(ellipse at 42% 0%, rgba(20, 184, 166, 0.12), transparent 54%),
    radial-gradient(ellipse at 61% 11%, rgba(56, 189, 248, 0.1), transparent 49%);
}

.sh-hero::after {
  background: radial-gradient(circle, var(--sh-blue) 0.7px, transparent 1px) center / 16px 16px;
  mask-image: radial-gradient(ellipse at 50% 15%, black, transparent 63%);
  opacity: 0.12;
}

.sh-badge,
.sh-result {
  border: 1px solid var(--sh-line);
  border-radius: 999px;
  font: 11px/1.5 var(--vp-font-family-mono, ui-monospace, monospace);
}

.sh-badge {
  display: inline-block;
  padding: 4px 11px;
  color: var(--sh-teal);
  background: var(--sh-surface);
}

.sh-h1 {
  margin: 15px auto 10px;
  font-size: clamp(28px, 3.5vw, 40px);
  font-weight: 600;
  letter-spacing: -0.03em;
  line-height: 1.15;
  color: var(--sh-ink);
}

.sh-h2 {
  font-size: 22px;
  font-weight: 600;
  letter-spacing: -0.025em;
  line-height: 1.25;
  margin-bottom: 13px;
  color: var(--sh-ink);
}

.sh-home h3 {
  font-size: 14.5px;
  font-weight: 600;
  color: var(--sh-ink);
}

.sh-home .sh-subtitle {
  margin: 0 auto;
  max-width: 42em;
  font-size: 15.5px;
  text-wrap: balance;
}

.sh-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: 9px;
  margin: 21px 0 27px;
}

.sh-control {
  border: 1px solid var(--sh-line);
  border-radius: 7px;
  background: var(--sh-surface);
  color: var(--sh-ink);
  padding: 6px 10px;
  font-size: 12px;
  white-space: nowrap;
  cursor: pointer;
  transition: border-color 0.15s ease;
}

.sh-control:hover {
  border-color: var(--sh-teal);
}

.sh-install,
.sh-primary,
.sh-text-link {
  min-height: 38px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.sh-install {
  padding: 0 11px;
  font-size: 12px;
}

.sh-copy-icon {
  width: 15px;
  height: 15px;
  flex: none;
  color: var(--sh-muted);
}

.sh-copied {
  color: var(--sh-teal);
  font-weight: 600;
}

.sh-prompt {
  color: var(--sh-teal);
}

.sh-primary {
  padding: 0 14px;
  border-radius: 7px;
  background: #08796d;
  background-image: var(--sh-gradient);
  color: #ffffff !important;
  font-weight: 600;
  white-space: nowrap;
}

.sh-primary:hover {
  color: #ffffff !important;
  background: #006e6d;
}

.sh-text-link {
  padding: 0 8px;
  color: var(--sh-muted);
}

.sh-pipeline {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr)) minmax(120px, 1fr);
  gap: 13px;
  align-items: stretch;
}

.sh-stage {
  position: relative;
  min-width: 0;
  min-height: 54px;
  padding: 6px 8px;
  border: 1px solid var(--sh-line);
  border-radius: 8px;
  background: var(--sh-surface);
  color: var(--sh-ink);
  text-align: left;
  font-size: 12px;
  font-weight: 600;
  line-height: 1.28;
  cursor: pointer;
}

.sh-stage span {
  display: block;
  color: var(--sh-muted);
  font: 10px/1.4 var(--vp-font-family-mono, ui-monospace, monospace);
  margin-bottom: 3px;
}

.sh-stage::after {
  content: '›';
  position: absolute;
  left: calc(100% + 3px);
  top: 50%;
  transform: translateY(-50%);
  color: var(--sh-muted);
}

.sh-stage[aria-pressed='true'] {
  border-color: var(--sh-teal);
  background: var(--sh-raised);
}

.sh-stage[aria-pressed='true'] span,
.sh-stage:hover span {
  color: var(--sh-teal);
}

.sh-result {
  align-self: center;
  justify-self: end;
  width: 100%;
  padding: 7px 5px;
  color: var(--sh-blue);
  background: var(--sh-surface);
}

.sh-result small {
  display: block;
  color: var(--sh-muted);
  font: inherit;
  font-size: 9px;
  text-transform: uppercase;
  letter-spacing: 0.08em;
}

.sh-pipeline-detail {
  margin-top: 8px;
  min-height: 35px;
  padding: 7px 11px;
  border: 1px solid var(--sh-line);
  border-radius: 7px;
  background: var(--sh-surface);
  text-align: left;
  font-size: 12px;
}

.sh-pipeline-detail strong {
  color: var(--sh-ink);
  font-weight: 600;
  margin-left: 6px;
}

.sh-section {
  padding-top: 32px;
}

.sh-cards {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 9px;
}

.sh-card {
  display: grid;
  grid-template-columns: 28px 1fr;
  gap: 10px;
  align-content: start;
  padding: 14px;
  border: 1px solid var(--sh-line);
  border-radius: 9px;
  background: var(--sh-surface);
}

.sh-card p {
  margin-top: 4px;
}

.sh-glyph {
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  border: 1px solid var(--sh-line);
  border-radius: 6px;
  color: var(--sh-teal);
  background: var(--sh-raised);
}

.sh-glyph svg {
  width: 16px;
  height: 16px;
}

.sh-setup {
  display: grid;
  grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
  gap: 10px;
}

.sh-frame,
.sh-checklist {
  border: 1px solid var(--sh-line);
  border-radius: 9px;
  background: var(--sh-surface);
  min-width: 0;
}

.sh-toolbar {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 6px;
  padding: 7px;
  border-bottom: 1px solid var(--sh-line);
}

.sh-tabs,
.sh-screens {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.sh-tab,
.sh-screen {
  padding: 6px 9px;
  border: 1px solid transparent;
  border-radius: 6px;
  background: transparent;
  color: var(--sh-muted);
  font-size: 12px;
  cursor: pointer;
}

.sh-tab[aria-selected='true'],
.sh-screen[aria-pressed='true'] {
  background: var(--sh-raised);
  color: var(--sh-teal);
  border-color: var(--sh-line);
}

.sh-tab:hover,
.sh-screen:hover {
  color: var(--sh-teal);
}

.sh-snippet {
  padding: 12px 14px;
}

.sh-snippet p {
  font-size: 12px;
}

.sh-snippet a,
.sh-preview-note a {
  color: var(--sh-blue);
}

.sh-snippet pre {
  margin: 8px 0 0;
  overflow: auto;
  padding: 9px 10px;
  background: var(--sh-canvas);
  border: 1px solid var(--sh-line);
  border-radius: 6px;
  font: 12px/1.65 var(--vp-font-family-mono, ui-monospace, monospace);
  color: var(--sh-ink);
}

.sh-checklist {
  padding: 13px 15px;
}

.sh-checklist ul {
  padding: 0;
  margin: 4px 0 0;
  list-style: none;
}

.sh-checklist li {
  display: grid;
  grid-template-columns: 15px 1fr;
  gap: 7px;
  padding: 6px 0;
  color: var(--sh-muted);
}

.sh-checklist li + li {
  border-top: 1px solid var(--sh-line);
}

.sh-checklist strong {
  color: var(--sh-ink);
  font-weight: 600;
}

.sh-checklist li::before {
  content: '✓';
  color: var(--sh-teal);
}

.sh-preview-body {
  padding: 10px;
}

.sh-diagram,
.sh-screenshot {
  display: grid;
  place-items: center;
  border: 1px solid var(--sh-line);
  border-radius: 6px;
  overflow: hidden;
}

.sh-diagram {
  background: #f4f7fa;
  padding: 12px;
}

.sh-diagram a {
  display: block;
  max-width: 880px;
}

.sh-diagram img {
  display: block;
  max-width: 100%;
  max-height: 620px;
  width: auto;
  height: auto;
}

.sh-screenshot {
  background: var(--sh-raised);
}

.sh-screenshot img {
  display: block;
  max-width: 100%;
  max-height: 380px;
  object-fit: contain;
}

.sh-screens {
  margin-bottom: 8px;
}

.sh-screen {
  display: flex;
  align-items: center;
  gap: 6px;
}

.sh-screen img {
  width: 30px;
  height: 19px;
  object-fit: cover;
  object-position: top;
  border: 1px solid var(--sh-line);
  border-radius: 3px;
}

.sh-preview-note {
  font-size: 12px;
  margin-top: 7px;
}

.sh-principles {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  border-block: 1px solid var(--sh-line);
}

.sh-principles div {
  padding: 11px 15px;
}

.sh-principles div + div {
  border-left: 1px solid var(--sh-line);
}

.sh-faq {
  padding-bottom: 34px;
}

.sh-faq details {
  border: 1px solid var(--sh-line);
  border-radius: 7px;
  background: var(--sh-surface);
  margin-bottom: 6px;
}

.sh-faq summary {
  padding: 9px 12px;
  cursor: pointer;
  font-weight: 600;
  color: var(--sh-ink);
}

.sh-faq summary::marker {
  color: var(--sh-teal);
}

.sh-faq details p {
  padding: 0 12px 10px;
}

.sh-footer {
  border-top: 1px solid var(--sh-line);
  background: var(--sh-surface);
}

.sh-foot-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 12px;
  padding-block: 20px;
}

.sh-foot-grid ul {
  list-style: none;
  padding: 0;
  margin: 5px 0 0;
  color: var(--sh-muted);
}

.sh-foot-grid li + li {
  margin-top: 4px;
}

.sh-license {
  padding: 10px 0 14px;
  border-top: 1px solid var(--sh-line);
  font-size: 12px;
}

@media (max-width: 850px) {
  .sh-pipeline {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
  .sh-stage:nth-child(3)::after {
    display: none;
  }
}

@media (max-width: 660px) {
  .sh-wrap {
    width: calc(100% - 28px);
  }
  .sh-hero {
    padding: 38px 0 22px;
  }
  .sh-section {
    padding-top: 24px;
  }
  .sh-cards {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .sh-setup {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: 460px) {
  .sh-cards,
  .sh-principles {
    grid-template-columns: minmax(0, 1fr);
  }
  .sh-principles div + div {
    border-left: 0;
    border-top: 1px solid var(--sh-line);
  }
  .sh-actions {
    margin-bottom: 20px;
  }
  .sh-install {
    width: 100%;
  }
  .sh-pipeline {
    gap: 8px;
  }
  .sh-stage::after {
    left: calc(100% + 1px);
  }
  .sh-foot-grid {
    gap: 7px;
    font-size: 12px;
  }
  .sh-foot-grid h3 {
    font-size: 13px;
  }
}
</style>
