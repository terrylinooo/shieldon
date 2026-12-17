<script setup lang="ts">
import { computed, ref } from 'vue';
import { useData, withBase } from 'vitepress';
import { homeI18n } from './homeI18n';
import layersSvg from '../../images/layers.svg';
import panelDashboard from '../../images/panel-dashboard.png';
import panelLogs from '../../images/panel-logs.png';
import panelRules from '../../images/panel-rules.png';
import panelEdge from '../../images/panel-edge.png';

const { localeIndex } = useData();

const t = computed(() => homeI18n[localeIndex.value] ?? homeI18n.root);
const docsBase = computed(() => (localeIndex.value === 'root' ? '/3.x' : `/${localeIndex.value}/3.x`));
const pcdiyLocales = new Set(['zh-tw', 'ja', 'ko']);
const pcdiyUrl = computed(() =>
  pcdiyLocales.has(localeIndex.value) ? `https://pcdiy.com/${localeIndex.value}/` : 'https://pcdiy.com'
);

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

const panelScreenAssets = [panelDashboard, panelLogs, panelRules, panelEdge];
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
  <div class="sh-home" :dir="t.dir">
    <section class="sh-hero" aria-labelledby="sh-hero-title">
      <div class="sh-wrap">
        <span class="sh-badge">{{ t.badge }}</span>
        <h1 id="sh-hero-title" class="sh-h1">{{ t.title }}</h1>
        <p class="sh-subtitle">{{ t.subtitle }}</p>

        <div class="sh-actions">
          <button
            type="button"
            class="sh-control sh-install"
            aria-label="Copy Composer install command"
            dir="ltr"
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
            <span v-if="installCopied" class="sh-copied">{{ t.copied }}</span>
          </button>

          <a class="sh-primary" :href="withBase(`${docsBase}/installation`)">
            {{ t.getStarted }} <span aria-hidden="true">{{ t.dir === 'rtl' ? '←' : '→' }}</span>
          </a>
          <a class="sh-text-link" :href="withBase(`${docsBase}/`)">{{ t.readDocs }}</a>
        </div>

        <div class="sh-pipeline" role="group" aria-label="Defense layers">
          <button
            v-for="(stage, idx) in t.stages"
            :key="stage.num"
            type="button"
            class="sh-stage"
            :aria-pressed="activeStageIndex === idx"
            @click="activeStageIndex = idx"
          >
            <span>{{ stage.num }}</span>{{ stage.label }}
          </button>
          <div class="sh-result">
            <small>{{ t.verdictLabel }}</small>
            <span>{{ t.stages[activeStageIndex].verdict }}</span>
          </div>
        </div>
        <p class="sh-pipeline-detail" aria-live="polite">
          {{ t.stages[activeStageIndex].inspection }}
          <strong>{{ t.triggerLabel }}</strong> {{ t.stages[activeStageIndex].trigger }}
          <strong>{{ t.verdictLabel }}</strong> {{ t.stages[activeStageIndex].verdict }}
        </p>
      </div>
    </section>

    <section class="sh-wrap sh-section" id="features" aria-labelledby="sh-features-title">
      <h2 id="sh-features-title" class="sh-h2">{{ t.capabilitiesTitle }}</h2>
      <div class="sh-cards">
        <article class="sh-card">
          <span class="sh-glyph">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
              <path d="m3 7 9-4 9 4-9 4-9-4Zm0 5 9 4 9-4M3 17l9 4 9-4" />
            </svg>
          </span>
          <div>
            <h3>{{ t.capabilities[0].title }}</h3>
            <p>{{ t.capabilities[0].desc }}</p>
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
            <h3>{{ t.capabilities[1].title }}</h3>
            <p>{{ t.capabilities[1].desc }}</p>
          </div>
        </article>

        <article class="sh-card">
          <span class="sh-glyph">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
              <path d="M4 8h15m-4-4 4 4-4 4m5 4H5m4-4-4 4 4 4" />
            </svg>
          </span>
          <div>
            <h3>{{ t.capabilities[2].title }}</h3>
            <p>{{ t.capabilities[2].desc }}</p>
          </div>
        </article>

        <article class="sh-card">
          <span class="sh-glyph">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
              <path d="M3 4h18l-7 8v6l-4 2v-8L3 4Z" />
            </svg>
          </span>
          <div>
            <h3>{{ t.capabilities[3].title }}</h3>
            <p>{{ t.capabilities[3].desc }}</p>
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
            <h3>{{ t.capabilities[4].title }}</h3>
            <p>{{ t.capabilities[4].desc }}</p>
          </div>
        </article>

        <article class="sh-card">
          <span class="sh-glyph">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
              <path d="m8 6-6 6 6 6m8-12 6 6-6 6m-2-15-4 18" />
            </svg>
          </span>
          <div>
            <h3>{{ t.capabilities[5].title }}</h3>
            <p>{{ t.capabilities[5].desc }}</p>
          </div>
        </article>
      </div>
    </section>

    <section class="sh-wrap sh-section" id="quick-start" aria-labelledby="sh-setup-title">
      <h2 id="sh-setup-title" class="sh-h2">{{ t.setupTitle }}</h2>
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
              {{ setupCopied ? t.copied : t.copy }}
            </button>
          </div>

          <div v-if="activeSetupTab === 'laravel'" class="sh-snippet" role="tabpanel">
            <p>
              {{ t.setupLaravelNote[0] }}<a :href="withBase(`${docsBase}/installation`)">{{ t.setupLaravelNote[1] }}</a>{{ t.setupLaravelNote[2] ?? '' }}
            </p>
            <pre dir="ltr"><code>{{ setupSnippets.laravel }}</code></pre>
          </div>

          <div v-else-if="activeSetupTab === 'psr'" class="sh-snippet" role="tabpanel">
            <p>
              {{ t.setupPsrNote[0] }}<a :href="withBase(`${docsBase}/without-laravel`)">{{ t.setupPsrNote[1] }}</a>{{ t.setupPsrNote[2] ?? '' }}
            </p>
            <pre dir="ltr"><code>{{ setupSnippets.psr }}</code></pre>
          </div>

          <div v-else class="sh-snippet" role="tabpanel">
            <p>
              <a :href="withBase(`${docsBase}/edge-firewalls`)">{{ t.setupEdgeNote[0] }}</a>{{ t.setupEdgeNote[1] ?? '' }}
            </p>
            <pre dir="ltr"><code>{{ setupSnippets.edge }}</code></pre>
          </div>
        </div>

        <aside class="sh-checklist" :aria-label="t.defaultsTitle">
          <h3>{{ t.defaultsTitle }}</h3>
          <ul>
            <li v-for="(item, idx) in t.defaults" :key="idx">
              <span>
                <strong>{{ item.strong }}</strong> {{ item.text }}
              </span>
            </li>
          </ul>
        </aside>
      </div>
    </section>

    <section class="sh-wrap sh-section" id="architecture" aria-labelledby="sh-preview-title">
      <h2 id="sh-preview-title" class="sh-h2">{{ t.previewTitle }}</h2>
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
              {{ t.tabArchitecture }}
            </button>
            <button
              type="button"
              class="sh-tab"
              role="tab"
              :aria-selected="activePreviewTab === 'panel'"
              @click="activePreviewTab = 'panel'"
            >
              {{ t.tabPanel }}
            </button>
          </div>
        </div>

        <div v-if="activePreviewTab === 'architecture'" class="sh-preview-body" role="tabpanel">
          <figure class="sh-diagram">
            <a :href="layersSvg" target="_blank" rel="noopener" aria-label="Open the full architecture diagram">
              <img :src="layersSvg" alt="Shieldon architecture layers diagram" loading="lazy" />
            </a>
          </figure>
          <p class="sh-preview-note">
            {{ t.diagramNote[0] }}<a :href="withBase(`${docsBase}/how-it-works`)">{{ t.diagramNote[1] }}</a>{{ t.diagramNote[2] ?? '' }}
          </p>
        </div>

        <div v-else class="sh-preview-body" role="tabpanel">
          <div class="sh-screens" role="group" aria-label="Admin panel screenshots">
            <button
              v-for="(label, idx) in t.screens"
              :key="idx"
              type="button"
              class="sh-screen"
              :aria-pressed="activeScreenIndex === idx"
              @click="activeScreenIndex = idx"
            >
              <img :src="panelScreenAssets[idx]" alt="" loading="lazy" />{{ label }}
            </button>
          </div>
          <figure class="sh-screenshot">
            <img
              :src="panelScreenAssets[activeScreenIndex]"
              :alt="`Shieldon admin panel — ${t.screens[activeScreenIndex]}`"
              loading="lazy"
            />
          </figure>
        </div>
      </div>
    </section>

    <section class="sh-wrap sh-section" aria-label="Design principles">
      <div class="sh-principles">
        <div v-for="(p, idx) in t.principles" :key="idx">
          <h3>{{ p.title }}</h3>
          <p>{{ p.desc }}</p>
        </div>
      </div>
    </section>

    <section class="sh-wrap sh-section" aria-labelledby="sh-pcdiy-title">
      <div class="sh-pcdiy">
        <div class="sh-pcdiy-body">
          <span class="sh-pcdiy-eyebrow">{{ t.pcdiyEyebrow }}</span>
          <h2 id="sh-pcdiy-title" class="sh-pcdiy-title">{{ t.pcdiyTitle }}</h2>
          <p class="sh-pcdiy-desc">{{ t.pcdiyDesc }}</p>
        </div>
        <a :href="pcdiyUrl" class="sh-pcdiy-cta" target="_blank" rel="noopener">
          {{ t.pcdiyCta }} <span aria-hidden="true">→</span>
        </a>
      </div>
    </section>

    <section class="sh-wrap sh-section sh-faq" aria-labelledby="sh-faq-title">
      <h2 id="sh-faq-title" class="sh-h2">{{ t.faqTitle }}</h2>
      <details v-for="(faq, idx) in t.faqs" :key="idx">
        <summary>{{ faq.q }}</summary>
        <p>{{ faq.a }}</p>
      </details>
    </section>

    <footer class="sh-footer">
      <div class="sh-wrap">
        <nav class="sh-foot-grid" aria-label="Footer navigation">
          <div>
            <h3>{{ t.footerDocs }}</h3>
            <ul>
              <li><a :href="withBase(`${docsBase}/`)">{{ t.footerDocIndex }}</a></li>
              <li><a :href="withBase(`${docsBase}/installation`)">{{ t.footerInstall }}</a></li>
              <li><a :href="withBase(`${docsBase}/configuration`)">{{ t.footerConfig }}</a></li>
            </ul>
          </div>
          <div>
            <h3>{{ t.footerIntegrations }}</h3>
            <ul>
              <li><a :href="withBase(`${docsBase}/edge-firewalls`)">{{ t.footerEdge }}</a></li>
              <li><a :href="withBase(`${docsBase}/fail2ban`)">{{ t.footerFail2ban }}</a></li>
              <li><a :href="withBase(`${docsBase}/mcp`)">{{ t.footerMcp }}</a></li>
            </ul>
          </div>
          <div>
            <h3>{{ t.footerProject }}</h3>
            <ul>
              <li><a href="https://github.com/terrylinooo/shieldon" target="_blank" rel="noopener">GitHub</a></li>
              <li><a href="https://github.com/terrylinooo/shieldon/issues" target="_blank" rel="noopener">Issues</a></li>
              <li><a href="https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md" target="_blank" rel="noopener">{{ t.footerChangelog }}</a></li>
            </ul>
          </div>
        </nav>
        <div class="sh-author-bar">
          <span>{{ t.footerAuthor }}: <a href="https://terryl.in" target="_blank" rel="noopener">Terry Lin</a></span>
          <span class="sh-sep" aria-hidden="true">·</span>
          <a :href="t.blogUrl" target="_blank" rel="noopener">{{ t.footerBlog }}</a>
          <span class="sh-sep" aria-hidden="true">·</span>
          <a href="https://x.com/terrylinooo" target="_blank" rel="noopener" aria-label="X (@terrylinooo)">X</a>
          <span class="sh-sep" aria-hidden="true">·</span>
          <a :href="pcdiyUrl" target="_blank" rel="noopener">PCDIY</a>
        </div>
        <p class="sh-license">
          {{ t.footerLicensePrefix }}<a href="https://github.com/terrylinooo/shieldon/blob/3.x/LICENSE" target="_blank" rel="noopener">{{ t.footerLicenseLink }}</a>.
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

:where(.sh-home h1, .sh-home h2, .sh-home h3, .sh-home p, .sh-home figure) {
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
  margin-bottom: 16px;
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
  text-align: start;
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
  inset-inline-start: calc(100% + 3px);
  top: 50%;
  transform: translateY(-50%);
  color: var(--sh-muted);
}

.sh-home[dir='rtl'] .sh-stage::after {
  content: '‹';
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
  margin-top: 10px;
  min-height: 35px;
  padding: 8px 12px;
  border: 1px solid var(--sh-line);
  border-radius: 7px;
  background: var(--sh-surface);
  text-align: start;
  font-size: 12px;
}

.sh-pipeline-detail strong {
  color: var(--sh-ink);
  font-weight: 600;
  margin-inline-start: 6px;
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
  text-align: left;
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
  border-inline-start: 1px solid var(--sh-line);
}

.sh-pcdiy {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
  padding: 20px 24px;
  border: 1px solid var(--sh-line);
  border-inline-start: 3px solid var(--sh-teal);
  border-radius: 10px;
  background: var(--sh-surface);
}

.sh-pcdiy-body {
  min-width: 0;
}

.sh-pcdiy-eyebrow {
  display: inline-block;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--sh-teal);
  margin-bottom: 4px;
}

.sh-pcdiy-title {
  margin: 0 0 6px;
  font-size: 18px;
  line-height: 1.3;
  font-weight: 700;
  color: var(--sh-ink);
}

.sh-pcdiy-desc {
  margin: 0;
  font-size: 14px;
  line-height: 1.6;
  color: var(--sh-muted);
  max-width: 660px;
}

.sh-pcdiy-cta {
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 9px 16px;
  border-radius: 7px;
  border: 1px solid var(--sh-teal);
  background: transparent;
  color: var(--sh-teal);
  font-size: 13.5px;
  font-weight: 600;
  text-decoration: none;
  white-space: nowrap;
  transition: background-color 0.15s ease, color 0.15s ease;
}

.sh-pcdiy-cta:hover {
  background: var(--sh-teal);
  color: #fff;
}

@media (max-width: 720px) {
  .sh-pcdiy {
    flex-direction: column;
    align-items: flex-start;
  }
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

.sh-author-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 12px 0;
  border-top: 1px solid var(--sh-line);
  font-size: 13px;
  color: var(--sh-ink);
}

.sh-author-bar a {
  color: var(--sh-teal);
  font-weight: 500;
}

.sh-author-bar a:hover {
  color: var(--sh-blue);
}

.sh-sep {
  color: var(--sh-muted);
}

.sh-license {
  padding: 10px 0 14px;
  border-top: 1px solid var(--sh-line);
  font-size: 12px;
  text-align: center;
}

.sh-license a {
  color: var(--sh-blue);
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
    border-inline-start: 0;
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
    inset-inline-start: calc(100% + 1px);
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
