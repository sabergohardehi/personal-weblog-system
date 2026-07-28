/* Site Console — admin panel */

let siteData = null;
let blogPosts = [];
let editingPostSlug = null;

const TEXT_SECTIONS = [
  { key: 'hero', fields: ['tagline', 'cta', 'ctaBlog'] },
  { key: 'about', fields: ['title', 'bio', 'quote'] },
  { key: 'contact', fields: ['title', 'subtitle', 'message'] },
  { key: 'footer', fields: ['tagline', 'rights'] },
  { key: 'blog', fields: ['title', 'subtitle', 'readMore'] },
];

const loginView = document.getElementById('login-view');
const consoleView = document.getElementById('console-view');

async function api(path, options = {}) {
  const res = await fetch(path, {
    headers: { 'Content-Type': 'application/json', ...options.headers },
    ...options,
  });
  if (res.status === 401) {
    showLogin();
    throw new Error('Unauthorized');
  }
  return res;
}

function showLogin() {
  loginView.classList.remove('hidden');
  consoleView.classList.add('hidden');
}

function showConsole() {
  loginView.classList.add('hidden');
  consoleView.classList.remove('hidden');
}

function setStatus(id, msg, isError = false) {
  const el = document.getElementById(id);
  if (!el) return;
  el.textContent = msg;
  el.className = isError ? 'status error' : 'status';
  if (msg) setTimeout(() => { el.textContent = ''; }, 3000);
}

function escapeHtml(str) {
  const div = document.createElement('div');
  div.textContent = str;
  return div.innerHTML;
}

/* ── Tabs ── */

function initTabs() {
  document.querySelectorAll('.tab').forEach((tab) => {
    tab.addEventListener('click', () => {
      document.querySelectorAll('.tab').forEach((t) => t.classList.remove('active'));
      document.querySelectorAll('.panel').forEach((p) => p.classList.remove('active'));
      tab.classList.add('active');
      document.getElementById(`panel-${tab.dataset.tab}`).classList.add('active');
      if (tab.dataset.tab === 'messages') loadMessages();
    });
  });
}

/* ── Text editor ── */

function buildTextEditor() {
  const container = document.getElementById('text-editor');
  container.innerHTML = ['en', 'fa'].map((lang) => `
    <div class="lang-block">
      <h3>${lang === 'en' ? 'English' : 'فارسی'}</h3>
      ${TEXT_SECTIONS.map((section) => `
        <p style="font-size:0.7rem;color:var(--muted);margin:0.75rem 0 0.35rem;text-transform:capitalize">${section.key}</p>
        ${section.fields.map((field) => {
          const val = siteData?.[section.key]?.[lang]?.[field] || '';
          const isLong = field === 'bio' || field === 'message' || field === 'quote';
          const id = `text-${section.key}-${lang}-${field}`;
          if (isLong) {
            return `<label for="${id}">${field}</label><textarea id="${id}" rows="3">${escapeHtml(val)}</textarea>`;
          }
          return `<label for="${id}">${field}</label><input type="text" id="${id}" value="${escapeHtml(val)}">`;
        }).join('')}
      `).join('')}
      <p style="font-size:0.7rem;color:var(--muted);margin:0.75rem 0 0.35rem">siteName</p>
      <label for="site-name-${lang}">name</label>
      <input type="text" id="site-name-${lang}" value="${escapeHtml(siteData?.siteName?.[lang] || '')}">
      ${lang === 'en' ? `
        <p style="font-size:0.7rem;color:var(--muted);margin:0.75rem 0 0.35rem">profile</p>
        <label for="profile-initials">initials</label>
        <input type="text" id="profile-initials" value="${escapeHtml(siteData?.profile?.initials || '')}">
        <label for="profile-image">image URL</label>
        <input type="text" id="profile-image" value="${escapeHtml(siteData?.profile?.image || '')}" placeholder="/data/uploads/...">
      ` : ''}
    </div>
  `).join('');
}

async function saveText() {
  const data = JSON.parse(JSON.stringify(siteData));

  TEXT_SECTIONS.forEach((section) => {
    if (!data[section.key]) data[section.key] = { en: {}, fa: {} };
    ['en', 'fa'].forEach((lang) => {
      if (!data[section.key][lang]) data[section.key][lang] = {};
      section.fields.forEach((field) => {
        const el = document.getElementById(`text-${section.key}-${lang}-${field}`);
        if (el) data[section.key][lang][field] = el.value;
      });
    });
  });

  if (!data.siteName) data.siteName = { en: '', fa: '' };
  data.siteName.en = document.getElementById('site-name-en')?.value || '';
  data.siteName.fa = document.getElementById('site-name-fa')?.value || '';

  if (!data.profile) data.profile = {};
  const initials = document.getElementById('profile-initials');
  const image = document.getElementById('profile-image');
  if (initials) data.profile.initials = initials.value;
  if (image) data.profile.image = image.value || null;

  try {
    const res = await api('/api/admin/site', { method: 'PUT', body: JSON.stringify(data) });
    if (!res.ok) throw new Error();
    siteData = data;
    setStatus('text-status', 'Saved!');
  } catch {
    setStatus('text-status', 'Save failed.', true);
  }
}

/* ── Cards editor ── */

function buildCardsEditor() {
  const container = document.getElementById('cards-editor');
  const cards = siteData?.cards || [];

  container.innerHTML = cards.map((card, i) => `
    <div class="card-item" data-index="${i}">
      <div class="card-item-head">
        <strong>Card ${i + 1}</strong>
        <button class="btn btn-danger remove-card" data-index="${i}">Remove</button>
      </div>
      <div class="card-fields">
        <div><label>title</label><input type="text" class="card-title" value="${escapeHtml(card.title || '')}"></div>
        <div><label>url</label><input type="url" class="card-url" value="${escapeHtml(card.url || '')}"></div>
        <div><label>icon</label><input type="text" class="card-icon" value="${escapeHtml(card.icon || '')}"></div>
        <div><label>accent</label><input type="text" class="card-accent" value="${escapeHtml(card.accent || '')}"></div>
        <div><label>order</label><input type="number" class="card-order" value="${card.order ?? i}"></div>
        <div><label>desc (en)</label><input type="text" class="card-desc-en" value="${escapeHtml(card.en?.desc || '')}"></div>
        <div style="grid-column:1/-1"><label>desc (fa)</label><input type="text" class="card-desc-fa" value="${escapeHtml(card.fa?.desc || '')}"></div>
      </div>
    </div>
  `).join('');

  container.querySelectorAll('.remove-card').forEach((btn) => {
    btn.addEventListener('click', () => {
      const idx = parseInt(btn.dataset.index, 10);
      siteData.cards.splice(idx, 1);
      buildCardsEditor();
    });
  });
}

function addCard() {
  if (!siteData.cards) siteData.cards = [];
  siteData.cards.push({
    id: `card-${Date.now()}`,
    title: 'New Project',
    url: 'https://',
    icon: '🔗',
    accent: '#f59e0b',
    order: siteData.cards.length,
    en: { desc: '' },
    fa: { desc: '' },
  });
  buildCardsEditor();
}

function collectCards() {
  const items = document.querySelectorAll('.card-item');
  return Array.from(items).map((item, i) => {
    const existing = siteData.cards[i] || {};
    return {
      id: existing.id || `card-${i}`,
      title: item.querySelector('.card-title').value,
      url: item.querySelector('.card-url').value,
      icon: item.querySelector('.card-icon').value,
      accent: item.querySelector('.card-accent').value,
      order: parseInt(item.querySelector('.card-order').value, 10) || i,
      en: { desc: item.querySelector('.card-desc-en').value },
      fa: { desc: item.querySelector('.card-desc-fa').value },
    };
  });
}

async function saveCards() {
  const data = { ...siteData, cards: collectCards() };
  try {
    const res = await api('/api/admin/site', { method: 'PUT', body: JSON.stringify(data) });
    if (!res.ok) throw new Error();
    siteData = data;
    setStatus('cards-status', 'Cards saved!');
  } catch {
    setStatus('cards-status', 'Save failed.', true);
  }
}

/* ── Blog ── */

function renderBlogList() {
  const container = document.getElementById('blog-list-admin');
  if (!blogPosts.length) {
    container.innerHTML = '<p class="hint">No posts yet. Create one above.</p>';
    return;
  }

  container.innerHTML = `<div class="blog-admin-grid">${blogPosts.map((post) => {
    const thumb = post.image
      ? `<img src="${escapeHtml(post.image)}" class="blog-admin-thumb" alt="">`
      : '<div class="blog-admin-thumb blog-admin-thumb--empty">No image</div>';
    return `
    <div class="blog-admin-card">
      ${thumb}
      <div class="blog-admin-card-body">
        <strong>${escapeHtml(post.en?.title || post.slug)}</strong>
        ${!post.published ? '<span class="draft-badge">Draft</span>' : ''}
        <p class="blog-admin-excerpt">${escapeHtml(post.en?.excerpt || '')}</p>
        <div class="blog-item-meta">${escapeHtml(post.slug)} · ${new Date(post.createdAt).toLocaleDateString()}</div>
        <button class="btn btn-ghost edit-post" data-slug="${escapeHtml(post.slug)}">Edit</button>
      </div>
    </div>`;
  }).join('')}</div>`;

  container.querySelectorAll('.edit-post').forEach((btn) => {
    btn.addEventListener('click', () => openPostEditor(btn.dataset.slug));
  });
}

function buildBlogForm(post = {}) {
  const form = document.getElementById('blog-form');
  form.innerHTML = `
    <label>slug</label>
    <input type="text" id="post-slug" value="${escapeHtml(post.slug || '')}">
    <div class="checkbox-row">
      <input type="checkbox" id="post-published" ${post.published !== false ? 'checked' : ''}>
      <label for="post-published">Published</label>
    </div>
    <label>image URL</label>
    <input type="text" id="post-image" value="${escapeHtml(post.image || '')}" placeholder="/data/uploads/...">
    <div class="editor-grid">
      <div class="lang-block">
        <h3>English</h3>
        <label>title</label><input type="text" id="post-en-title" value="${escapeHtml(post.en?.title || '')}">
        <label>excerpt</label><textarea id="post-en-excerpt" rows="2">${escapeHtml(post.en?.excerpt || '')}</textarea>
        <label>body</label><textarea id="post-en-body" rows="8">${escapeHtml(post.en?.body || '')}</textarea>
      </div>
      <div class="lang-block">
        <h3>فارسی</h3>
        <label>title</label><input type="text" id="post-fa-title" value="${escapeHtml(post.fa?.title || '')}">
        <label>excerpt</label><textarea id="post-fa-excerpt" rows="2">${escapeHtml(post.fa?.excerpt || '')}</textarea>
        <label>body</label><textarea id="post-fa-body" rows="8">${escapeHtml(post.fa?.body || '')}</textarea>
      </div>
    </div>
  `;
  bindBlogPreview();
}

function bindBlogPreview() {
  const fields = ['post-slug', 'post-image', 'post-en-title', 'post-en-excerpt', 'post-en-body', 'post-fa-title'];
  fields.forEach((id) => {
    document.getElementById(id)?.addEventListener('input', updateBlogPreview);
  });
  updateBlogPreview();
}

function updateBlogPreview() {
  const el = document.getElementById('blog-live-preview');
  if (!el) return;
  const title = document.getElementById('post-en-title')?.value || 'Post title';
  const excerpt = document.getElementById('post-en-excerpt')?.value || '';
  const body = document.getElementById('post-en-body')?.value || '';
  const image = document.getElementById('post-image')?.value.trim();
  const img = image ? `<div class="preview-img"><img src="${escapeHtml(image)}" alt=""></div>` : '';
  const bodyHtml = body.split('\n').filter(Boolean).map((l) => `<p>${escapeHtml(l)}</p>`).join('');
  el.innerHTML = `
    <article class="preview-article">
      ${img}
      <h4>${escapeHtml(title)}</h4>
      <p class="preview-excerpt">${escapeHtml(excerpt)}</p>
      <div class="preview-body">${bodyHtml || '<p class="hint">Body preview…</p>'}</div>
    </article>`;
}

function openPostEditor(slug) {
  const post = slug ? blogPosts.find((p) => p.slug === slug) : null;
  editingPostSlug = slug || null;
  document.getElementById('blog-editor-title').textContent = slug ? 'Edit post' : 'New post';
  document.getElementById('blog-editor').classList.remove('hidden');
  document.getElementById('delete-post-btn').style.display = slug ? 'inline-flex' : 'none';
  buildBlogForm(post || {});
}

function closePostEditor() {
  editingPostSlug = null;
  document.getElementById('blog-editor').classList.add('hidden');
}

function collectPostData() {
  return {
    slug: document.getElementById('post-slug').value.trim(),
    published: document.getElementById('post-published').checked,
    image: document.getElementById('post-image').value.trim() || null,
    en: {
      title: document.getElementById('post-en-title').value,
      excerpt: document.getElementById('post-en-excerpt').value,
      body: document.getElementById('post-en-body').value,
    },
    fa: {
      title: document.getElementById('post-fa-title').value,
      excerpt: document.getElementById('post-fa-excerpt').value,
      body: document.getElementById('post-fa-body').value,
    },
  };
}

async function savePost() {
  const data = collectPostData();
  if (!data.slug && !data.en.title) {
    setStatus('blog-status', 'Slug or English title required.', true);
    return;
  }

  try {
    const isNew = !editingPostSlug;
    const url = isNew ? '/api/admin/blog' : `/api/admin/blog/${editingPostSlug}`;
    const method = isNew ? 'POST' : 'PUT';
    const res = await api(url, { method, body: JSON.stringify(data) });
    if (!res.ok) {
      const err = await res.json();
      throw new Error(err.error || 'Save failed');
    }
    await loadBlog();
    closePostEditor();
    setStatus('blog-status', 'Post saved!');
  } catch (err) {
    setStatus('blog-status', err.message || 'Save failed.', true);
  }
}

async function deletePost() {
  if (!editingPostSlug || !confirm('Delete this post?')) return;
  try {
    await api(`/api/admin/blog/${editingPostSlug}`, { method: 'DELETE' });
    await loadBlog();
    closePostEditor();
    setStatus('blog-status', 'Post deleted.');
  } catch {
    setStatus('blog-status', 'Delete failed.', true);
  }
}

async function loadBlog() {
  const res = await api('/api/admin/blog');
  const data = await res.json();
  blogPosts = data.posts || [];
  renderBlogList();
}

/* ── Images ── */

async function loadImages() {
  const res = await api('/api/admin/images');
  const data = await res.json();
  const grid = document.getElementById('images-grid');

  if (!data.images?.length) {
    grid.innerHTML = '<p class="hint">No images uploaded yet.</p>';
    return;
  }

  grid.innerHTML = data.images.map((url) => `
    <div class="image-item">
      <img src="${escapeHtml(url)}" alt="">
      <div class="image-item-actions">
        <span class="image-url" data-url="${escapeHtml(url)}" title="Click to copy">${escapeHtml(url)}</span>
        <button class="btn btn-danger delete-image" data-url="${escapeHtml(url)}">Delete</button>
      </div>
    </div>
  `).join('');

  grid.querySelectorAll('.image-url').forEach((el) => {
    el.addEventListener('click', () => {
      navigator.clipboard.writeText(el.dataset.url);
      setStatus('images-status', 'URL copied!');
    });
  });

  grid.querySelectorAll('.delete-image').forEach((btn) => {
    btn.addEventListener('click', async () => {
      if (!confirm('Delete this image?')) return;
      await api('/api/admin/images', { method: 'DELETE', body: JSON.stringify({ url: btn.dataset.url }) });
      loadImages();
    });
  });
}

async function uploadImage(file) {
  const reader = new FileReader();
  reader.onload = async () => {
    const base64 = reader.result.split(',')[1];
    try {
      const res = await api('/api/admin/images', {
        method: 'POST',
        body: JSON.stringify({ filename: file.name, data: base64, mimeType: file.type }),
      });
      if (!res.ok) throw new Error();
      setStatus('images-status', 'Image uploaded!');
      loadImages();
    } catch {
      setStatus('images-status', 'Upload failed.', true);
    }
  };
  reader.readAsDataURL(file);
}

/* ── Theme ── */

function buildThemeEditor() {
  const accent = siteData?.theme?.accent || '#6366f1';
  const hero = siteData?.backgrounds?.hero || '';
  const overlay = siteData?.backgrounds?.heroOverlay ?? 0.55;
  document.getElementById('theme-editor').innerHTML = `
    <label>Accent color</label>
    <input type="color" id="theme-accent" value="${escapeHtml(accent)}">
    <label>Hero background URL (optional)</label>
    <input type="text" id="theme-hero-bg" value="${escapeHtml(hero)}" placeholder="/data/uploads/…">
    <label>Background overlay darkness (0–1)</label>
    <input type="range" id="theme-hero-overlay" min="0" max="1" step="0.05" value="${overlay}">
    <div class="theme-preview" id="theme-preview">
      <div class="theme-preview-hero" id="theme-preview-hero">
        <span>Hero preview</span>
      </div>
    </div>`;
  const updatePreview = () => {
    const a = document.getElementById('theme-accent').value;
    const bg = document.getElementById('theme-hero-bg').value;
    const ov = document.getElementById('theme-hero-overlay').value;
    const heroEl = document.getElementById('theme-preview-hero');
    heroEl.style.setProperty('--accent', a);
    heroEl.style.backgroundImage = bg ? `linear-gradient(rgba(0,0,0,${ov}), rgba(0,0,0,${ov})), url("${bg}")` : '';
  };
  ['theme-accent', 'theme-hero-bg', 'theme-hero-overlay'].forEach((id) => {
    document.getElementById(id)?.addEventListener('input', updatePreview);
  });
  updatePreview();
}

async function saveTheme() {
  const data = JSON.parse(JSON.stringify(siteData));
  data.theme = { accent: document.getElementById('theme-accent').value };
  data.backgrounds = {
    hero: document.getElementById('theme-hero-bg').value.trim() || null,
    heroOverlay: parseFloat(document.getElementById('theme-hero-overlay').value) || 0.55,
  };
  try {
    const res = await api('/api/admin/site', { method: 'PUT', body: JSON.stringify(data) });
    if (!res.ok) throw new Error();
    siteData = data;
    setStatus('theme-status', 'Theme saved!');
  } catch {
    setStatus('theme-status', 'Save failed.', true);
  }
}

/* ── Style ── */

async function loadStyle() {
  const res = await api('/api/admin/style');
  const data = await res.json();
  document.getElementById('style-editor').value = data.css || '';
}

async function saveStyle() {
  const css = document.getElementById('style-editor').value;
  try {
    const res = await api('/api/admin/style', { method: 'PUT', body: JSON.stringify({ css }) });
    if (!res.ok) throw new Error();
    setStatus('style-status', 'CSS saved!');
  } catch {
    setStatus('style-status', 'Save failed.', true);
  }
}

/* ── Messages ── */

function formatDate(dateStr) {
  return new Date(dateStr + 'T12:00:00').toLocaleDateString('en-GB', {
    weekday: 'long', year: 'numeric', month: 'long', day: 'numeric',
  });
}

async function loadMessages() {
  const res = await api('/api/admin/messages');
  const data = await res.json();
  const container = document.getElementById('messages-container');
  const count = document.getElementById('msg-count');

  const unread = data.groups.reduce((n, g) => n + g.items.filter((m) => !m.read).length, 0);
  count.textContent = `${data.total} total${unread ? ` · ${unread} unread` : ''}`;

  if (!data.total) {
    container.innerHTML = '<p class="hint">No messages yet.</p>';
    return;
  }

  container.innerHTML = data.groups.map((group) => `
    <div class="date-label">${escapeHtml(formatDate(group.date))}</div>
    ${group.items.map((msg) => `
      <div class="msg ${msg.read ? '' : 'unread'}">
        <div class="msg-from">${escapeHtml(msg.name)}</div>
        <div class="msg-email">${escapeHtml(msg.email)}</div>
        <div class="msg-subject">${escapeHtml(msg.subject)}</div>
        <div class="msg-body">${escapeHtml(msg.message)}</div>
        <div class="msg-actions">
          ${!msg.read ? `<button class="btn btn-ghost mark-read" data-id="${escapeHtml(msg.id)}">Mark read</button>` : ''}
          <button class="btn btn-danger delete-msg" data-id="${escapeHtml(msg.id)}">Delete</button>
        </div>
      </div>
    `).join('')}
  `).join('');

  container.querySelectorAll('.mark-read').forEach((btn) => {
    btn.addEventListener('click', async () => {
      await api(`/api/admin/messages/${btn.dataset.id}/read`, { method: 'PATCH' });
      loadMessages();
    });
  });

  container.querySelectorAll('.delete-msg').forEach((btn) => {
    btn.addEventListener('click', async () => {
      if (!confirm('Delete this message?')) return;
      await api(`/api/admin/messages/${btn.dataset.id}`, { method: 'DELETE' });
      loadMessages();
    });
  });
}

/* ── Init ── */

async function loadAll() {
  const [siteRes, configRes, sessionRes] = await Promise.all([
    api('/api/admin/site'),
    api('/api/admin/config'),
    fetch('/api/admin/session'),
  ]);
  siteData = await siteRes.json();
  const config = await configRes.json();
  const session = await sessionRes.json();
  const pathEl = document.getElementById('console-path');
  if (pathEl && (config.adminPath || session.adminPath)) {
    pathEl.textContent = `Console URL: ${window.location.origin}${config.adminPath || session.adminPath}`;
  }
  buildTextEditor();
  buildThemeEditor();
  buildCardsEditor();
  await loadBlog();
  await loadImages();
  await loadStyle();
}

document.getElementById('login-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const errEl = document.getElementById('login-error');
  errEl.classList.add('hidden');
  const btn = document.getElementById('login-btn');
  btn.disabled = true;

  try {
    const res = await fetch('/api/admin/login', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ password: document.getElementById('password').value }),
    });
    if (!res.ok) {
      const data = await res.json();
      errEl.textContent = data.error || 'Login failed';
      errEl.classList.remove('hidden');
      return;
    }
    document.getElementById('password').value = '';
    showConsole();
    await loadAll();
  } catch {
    errEl.textContent = 'Connection error';
    errEl.classList.remove('hidden');
  } finally {
    btn.disabled = false;
  }
});

document.getElementById('logout-btn').addEventListener('click', async () => {
  await fetch('/api/admin/logout', { method: 'POST' });
  showLogin();
});

document.getElementById('save-text-btn').addEventListener('click', saveText);
document.getElementById('save-cards-btn').addEventListener('click', saveCards);
document.getElementById('add-card-btn').addEventListener('click', addCard);
document.getElementById('new-post-btn').addEventListener('click', () => openPostEditor(null));
document.getElementById('save-post-btn').addEventListener('click', savePost);
document.getElementById('cancel-post-btn').addEventListener('click', closePostEditor);
document.getElementById('delete-post-btn').addEventListener('click', deletePost);
document.getElementById('save-theme-btn').addEventListener('click', saveTheme);
document.getElementById('save-style-btn').addEventListener('click', saveStyle);

document.getElementById('image-upload').addEventListener('change', (e) => {
  const file = e.target.files?.[0];
  if (file) uploadImage(file);
  e.target.value = '';
});

initTabs();

fetch('/api/admin/session').then((r) => r.json()).then((data) => {
  if (data.authenticated) {
    showConsole();
    loadAll();
  } else {
    showLogin();
  }
}).catch(() => showLogin());