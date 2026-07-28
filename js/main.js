/* Personal Site Kit — public home */

const UI = {
  en: {
    'nav.about': 'About', 'nav.projects': 'Projects', 'nav.blog': 'Blog', 'nav.contact': 'Contact',
    'blog.viewAll': 'View all', 'projects.empty': 'No projects yet.', 'projects.visit': 'Visit',
    'contact.name': 'Name', 'contact.email': 'Email', 'contact.subject': 'Subject', 'contact.body': 'Message',
    'contact.cta': 'Send Message', 'contact.sending': 'Sending…', 'contact.success': 'Message sent!',
    'contact.error': 'Something went wrong.', 'lang.switch': 'فارسی',
  },
  fa: {
    'nav.about': 'درباره', 'nav.projects': 'پروژه‌ها', 'nav.blog': 'وبلاگ', 'nav.contact': 'تماس',
    'blog.viewAll': 'مشاهده همه', 'projects.empty': 'هنوز پروژه‌ای نیست.', 'projects.visit': 'مشاهده',
    'contact.name': 'نام', 'contact.email': 'ایمیل', 'contact.subject': 'موضوع', 'contact.body': 'پیام',
    'contact.cta': 'ارسال پیام', 'contact.sending': 'در حال ارسال…', 'contact.success': 'پیام ارسال شد!',
    'contact.error': 'مشکلی پیش آمد.', 'lang.switch': 'English',
  },
};

const STORAGE_THEME = 'sg-theme';
const STORAGE_LANG = 'sg-lang';
let siteData = null;

function esc(s) {
  const d = document.createElement('div');
  d.textContent = s || '';
  return d.innerHTML;
}

function getTheme() {
  return localStorage.getItem(STORAGE_THEME) ||
    (window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');
}

function getLang() {
  return localStorage.getItem(STORAGE_LANG) || 'en';
}

function t(key) { return UI[getLang()][key] || key; }

function applyTheme(theme) {
  document.documentElement.setAttribute('data-theme', theme);
  localStorage.setItem(STORAGE_THEME, theme);
  const btn = document.getElementById('theme-toggle');
  if (btn) {
    btn.innerHTML = theme === 'dark'
      ? '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>'
      : '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>';
  }
}

function applyLang(lang) {
  document.documentElement.setAttribute('data-lang', lang);
  document.documentElement.setAttribute('lang', lang === 'fa' ? 'fa' : 'en');
  document.documentElement.setAttribute('dir', lang === 'fa' ? 'rtl' : 'ltr');
  document.body.classList.toggle('font-fa', lang === 'fa');
  localStorage.setItem(STORAGE_LANG, lang);
  document.querySelectorAll('[data-i18n]').forEach((el) => {
    const key = el.getAttribute('data-i18n');
    if (UI[lang][key]) el.textContent = UI[lang][key];
  });
  document.getElementById('lang-toggle').textContent = UI[lang]['lang.switch'];
  renderSiteContent();
}

function setText(id, text, hideIfEmpty = false) {
  const el = document.getElementById(id);
  if (!el) return;
  if (text) {
    el.textContent = text;
    el.classList.remove('hidden');
  } else if (hideIfEmpty) {
    el.classList.add('hidden');
  }
}

function renderBackground() {
  const hero = document.getElementById('home');
  const bg = siteData?.backgrounds?.hero;
  if (hero) hero.classList.toggle('has-bg-image', !!bg);
  if (bg) {
    const layer = document.getElementById('hero-bg-layer');
    if (layer) layer.style.backgroundImage = `url("${bg}")`;
    const overlay = siteData.backgrounds.heroOverlay ?? 0.55;
    if (hero) hero.style.setProperty('--hero-overlay', overlay);
  }
}

function renderProfile() {
  const avatar = document.getElementById('profile-avatar');
  if (!avatar) return;
  if (siteData?.profile?.image) {
    avatar.innerHTML = `<img src="${esc(siteData.profile.image)}" alt="" class="w-full h-full object-cover rounded-full">`;
  } else {
    avatar.textContent = siteData?.profile?.initials || '—';
  }
}

function renderCards() {
  const grid = document.getElementById('cards-grid');
  const empty = document.getElementById('cards-empty');
  if (!grid) return;
  const cards = siteData?.cards || [];
  const lang = getLang();

  if (!cards.length) {
    grid.innerHTML = '';
    if (empty) empty.classList.remove('hidden');
    return;
  }
  if (empty) empty.classList.add('hidden');

  grid.innerHTML = [...cards].sort((a, b) => (a.order ?? 0) - (b.order ?? 0)).map((card) => `
    <article class="glass-card project-card rounded-xl p-5" style="--card-accent:${esc(card.accent || 'var(--accent)')}">
      <div class="flex items-center gap-3 mb-3">
        <span class="text-2xl">${esc(card.icon || '🔗')}</span>
        <h3 class="font-bold">${esc(card.title)}</h3>
      </div>
      <p class="text-sm text-secondary mb-4">${esc(card[lang]?.desc || card.en?.desc)}</p>
      <a href="${esc(card.url)}" target="_blank" rel="noopener noreferrer" class="btn-outline text-sm">${t('projects.visit')} ↗</a>
    </article>
  `).join('');
}

function blogCardHtml(post, lang, readMore) {
  const p = post[lang] || post.en;
  const date = new Date(post.createdAt).toLocaleDateString(lang === 'fa' ? 'fa-IR' : 'en-GB', {
    year: 'numeric', month: 'short', day: 'numeric',
  });
  const img = post.image
    ? `<div class="blog-card-img"><img src="${esc(post.image)}" alt=""></div>` : '';
  return `
    <a href="/blog/${esc(post.slug)}" class="blog-card glass-card rounded-xl overflow-hidden block hover-lift">
      ${img}
      <div class="p-5">
        <p class="text-xs text-muted mb-2">${date}</p>
        <h3 class="font-semibold mb-2">${esc(p?.title)}</h3>
        <p class="text-sm text-secondary line-clamp-2">${esc(p?.excerpt)}</p>
        <span class="text-xs accent-text mt-3 inline-block">${readMore} →</span>
      </div>
    </a>`;
}

function renderBlogPreview(posts) {
  const grid = document.getElementById('blog-preview-grid');
  if (!grid) return;
  const lang = getLang();
  const readMore = siteData?.blog?.[lang]?.readMore || 'Read more';
  const preview = posts.slice(0, 4);
  grid.innerHTML = preview.length
    ? preview.map((p) => blogCardHtml(p, lang, readMore)).join('')
    : '<p class="text-sm text-muted sm:col-span-2">—</p>';
}

function renderSiteContent() {
  if (!siteData) return;
  const lang = getLang();
  const name = siteData.siteName?.[lang] || siteData.siteName?.en || 'Site';
  const otherLang = lang === 'en' ? 'fa' : 'en';
  const secondary = siteData.siteName?.[otherLang] || '';

  document.title = name;
  document.querySelector('meta[name="description"]')?.setAttribute('content', siteData.hero?.[lang]?.tagline || '');

  ['nav-name', 'hero-name', 'footer-name'].forEach((id) => setText(id, name));
  setText('hero-name-secondary', secondary);
  setText('hero-tagline', siteData.hero?.[lang]?.tagline);
  setText('hero-cta', siteData.hero?.[lang]?.cta);
  setText('hero-cta-blog', siteData.hero?.[lang]?.ctaBlog);
  setText('about-title', siteData.about?.[lang]?.title);
  setText('about-bio', siteData.about?.[lang]?.bio);
  setText('about-quote', siteData.about?.[lang]?.quote, true);
  setText('blog-title', siteData.blog?.[lang]?.title);
  setText('blog-subtitle', siteData.blog?.[lang]?.subtitle);
  setText('contact-title', siteData.contact?.[lang]?.title);
  setText('contact-subtitle', siteData.contact?.[lang]?.subtitle);
  setText('contact-message', siteData.contact?.[lang]?.message);
  setText('footer-rights', siteData.footer?.[lang]?.rights);
  setText('footer-tagline', siteData.footer?.[lang]?.tagline, true);

  renderBackground();
  renderProfile();
  renderCards();
}

async function loadSite() {
  try {
    const res = await fetch('/api/site');
    siteData = await res.json();
    renderSiteContent();
  } catch { /* ignore */ }
}

async function loadBlogPreview() {
  try {
    const res = await fetch('/api/blog');
    renderBlogPreview((await res.json()).posts || []);
  } catch { /* ignore */ }
}

function initThemeToggle() {
  document.getElementById('theme-toggle')?.addEventListener('click', () => {
    applyTheme(getTheme() === 'dark' ? 'light' : 'dark');
  });
}

function initLangToggle() {
  document.getElementById('lang-toggle')?.addEventListener('click', () => {
    applyLang(getLang() === 'en' ? 'fa' : 'en');
  });
}

function initMobileMenu() {
  const btn = document.getElementById('menu-toggle');
  const menu = document.getElementById('mobile-menu');
  if (!btn || !menu) return;
  btn.addEventListener('click', () => {
    const open = menu.classList.toggle('open');
    btn.setAttribute('aria-expanded', open);
  });
  menu.querySelectorAll('a').forEach((link) => {
    link.addEventListener('click', () => {
      menu.classList.remove('open');
      btn.setAttribute('aria-expanded', 'false');
    });
  });
}

function showContactStatus(type, message) {
  const el = document.getElementById('contact-status');
  if (!el) return;
  el.textContent = message;
  el.className = `contact-status visible contact-status--${type}`;
}

function initContactForm() {
  const form = document.getElementById('contact-form');
  if (!form) return;
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const lang = getLang();
    const submitBtn = document.getElementById('contact-submit');
    if (form.querySelector('[name="website"]')?.value) return;
    const payload = {
      name: form.name.value.trim(), email: form.email.value.trim(),
      subject: form.subject.value.trim(), message: form.message.value.trim(),
    };
    if (!payload.name || !payload.email || !payload.subject || !payload.message) return;
    if (submitBtn) { submitBtn.disabled = true; submitBtn.textContent = UI[lang]['contact.sending']; }
    try {
      const res = await fetch('/api/contact', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
      if (!res.ok) throw new Error();
      form.reset();
      showContactStatus('success', UI[lang]['contact.success']);
    } catch {
      showContactStatus('error', UI[lang]['contact.error']);
    } finally {
      if (submitBtn) { submitBtn.disabled = false; submitBtn.textContent = UI[lang]['contact.cta']; }
    }
  });
}

document.addEventListener('DOMContentLoaded', () => {
  applyTheme(getTheme());
  applyLang(getLang());
  initThemeToggle();
  initLangToggle();
  initMobileMenu();
  initContactForm();
  loadSite();
  loadBlogPreview();
});