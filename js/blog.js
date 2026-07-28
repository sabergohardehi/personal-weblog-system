/* Blog pages — list & single post */

const UI = {
  en: {
    'nav.blog': 'Blog',
    'lang.switch': 'فارسی',
    'blog.empty': 'No posts yet.',
    'blog.notFound': 'Post not found.',
    'blog.backHome': '← Back to home',
    'blog.allPosts': '← All posts',
  },
  fa: {
    'nav.blog': 'وبلاگ',
    'lang.switch': 'English',
    'blog.empty': 'هنوز نوشته‌ای نیست.',
    'blog.notFound': 'نوشته پیدا نشد.',
    'blog.backHome': '← بازگشت به خانه',
    'blog.allPosts': '← همه نوشته‌ها',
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

function t(key) {
  return UI[getLang()][key] || key;
}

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

  const langBtn = document.getElementById('lang-toggle');
  if (langBtn) langBtn.textContent = UI[lang]['lang.switch'];

  updatePageText();
  if (isListPage()) renderList(window._blogPosts || []);
  if (isPostPage() && window._currentPost) renderPost(window._currentPost);
}

function isListPage() {
  return !!document.getElementById('blog-list');
}

function isPostPage() {
  return !!document.getElementById('post-article');
}

function getSlugFromPath() {
  const parts = window.location.pathname.split('/').filter(Boolean);
  if (parts[0] === 'blog' && parts[1]) return parts[1];
  return null;
}

function formatDate(iso, lang) {
  return new Date(iso).toLocaleDateString(lang === 'fa' ? 'fa-IR' : 'en-GB', {
    weekday: 'long', year: 'numeric', month: 'long', day: 'numeric',
  });
}

function updatePageText() {
  const lang = getLang();
  if (siteData?.blog?.[lang]) {
    const title = document.getElementById('page-title');
    const subtitle = document.getElementById('page-subtitle');
    if (title) title.textContent = siteData.blog[lang].title;
    if (subtitle) subtitle.textContent = siteData.blog[lang].subtitle;
  }
}

function renderList(posts) {
  const list = document.getElementById('blog-list');
  const empty = document.getElementById('blog-empty');
  if (!list) return;

  const lang = getLang();

  if (!posts.length) {
    list.innerHTML = '';
    if (empty) {
      empty.textContent = t('blog.empty');
      empty.classList.remove('hidden');
    }
    return;
  }

  if (empty) empty.classList.add('hidden');

  list.innerHTML = posts.map((post) => {
    const p = post[lang] || post.en;
    const img = post.image
      ? `<div class="blog-card-img"><img src="${esc(post.image)}" alt=""></div>` : '';
    return `
      <a href="/blog/${esc(post.slug)}" class="blog-card glass-card rounded-xl overflow-hidden block hover-lift">
        ${img}
        <div class="p-6">
          <p class="text-xs text-muted mb-2">${formatDate(post.createdAt, lang)}</p>
          <h2 class="text-xl font-semibold mb-2">${esc(p?.title)}</h2>
          <p class="text-sm text-secondary line-clamp-2">${esc(p?.excerpt)}</p>
        </div>
      </a>`;
  }).join('');
}

function renderPost(post) {
  const lang = getLang();
  const p = post[lang] || post.en;
  const article = document.getElementById('post-article');
  const error = document.getElementById('post-error');

  if (!p?.title) {
    if (article) article.classList.add('hidden');
    if (error) {
      error.textContent = t('blog.notFound');
      error.classList.remove('hidden');
    }
    return;
  }

  document.title = `${p.title} | Saber Gohardehi`;

  const dateEl = document.getElementById('post-date');
  const titleEl = document.getElementById('post-title');
  const bodyEl = document.getElementById('post-body');
  const imgWrap = document.getElementById('post-image-wrap');
  const imgEl = document.getElementById('post-image');

  if (dateEl) dateEl.textContent = formatDate(post.createdAt, lang);
  if (titleEl) titleEl.textContent = p.title;
  if (bodyEl) {
    bodyEl.innerHTML = (p.body || '').split('\n').map((line) =>
      line.trim() ? `<p class="mb-4">${line}</p>` : ''
    ).join('');
  }

  if (post.image && imgWrap && imgEl) {
    imgEl.src = post.image;
    imgEl.alt = p.title;
    imgEl.className = 'post-hero-img';
    imgWrap.classList.remove('hidden');
  }

  const name = siteData?.siteName?.[lang] || siteData?.siteName?.en;
  if (name) {
    document.getElementById('nav-name').textContent = name;
    document.title = `${p.title} | ${name}`;
  }
}

async function loadSiteMeta() {
  try {
    const res = await fetch('/api/site');
    siteData = await res.json();
    updatePageText();
    const lang = getLang();
    const name = siteData?.siteName?.[lang] || siteData?.siteName?.en;
    if (name) {
      document.getElementById('nav-name').textContent = name;
      document.title = `${siteData.blog?.[lang]?.title || 'Blog'} | ${name}`;
    }
  } catch { /* ignore */ }
}

async function initListPage() {
  try {
    const res = await fetch('/api/blog');
    const data = await res.json();
    window._blogPosts = data.posts || [];
    renderList(window._blogPosts);
  } catch {
    renderList([]);
  }
}

async function initPostPage() {
  const slug = getSlugFromPath();
  if (!slug) return;

  try {
    const res = await fetch(`/api/blog/${slug}`);
    if (!res.ok) throw new Error();
    window._currentPost = await res.json();
    renderPost(window._currentPost);
  } catch {
    renderPost({});
  }
}

function initToggles() {
  document.getElementById('theme-toggle')?.addEventListener('click', () => {
    applyTheme(getTheme() === 'dark' ? 'light' : 'dark');
  });
  document.getElementById('lang-toggle')?.addEventListener('click', () => {
    applyLang(getLang() === 'en' ? 'fa' : 'en');
  });
}

document.addEventListener('DOMContentLoaded', () => {
  applyTheme(getTheme());
  applyLang(getLang());
  initToggles();
  loadSiteMeta();

  if (isListPage()) initListPage();
  if (isPostPage()) initPostPage();
});