/* Bilingual site installer */

const T = {
  en: {
    title: 'Site Installer',
    subtitle: 'Set up your personal site in a few steps',
    credit: 'Personal Site Kit — by Saber Gohardehi',
    creditNote: 'Free to install on any domain. Built with care in Iran.',
    stepOf: (n, t) => `Step ${n} of ${t}`,
    s1Title: 'Before you start',
    s1Hint: 'Complete these server steps first, then continue here.',
    s1a: 'Upload and unzip main.zip to your domain folder',
    s1b: 'Run npm install --production in that folder',
    s1c: 'Restart the Node.js app in your hosting panel',
    s1d: 'Open your domain in the browser — you should see this installer',
    s1Ready: 'Server is ready — Node responded OK',
    s2Title: 'Your domain',
    s2Hint: 'Auto-detected from your browser. Change if needed.',
    domain: 'Domain',
    s3Title: 'Site & admin',
    s3Hint: 'Required information only. You can edit everything later in the console.',
    siteNameEn: 'Site name (English)',
    siteNameFa: 'Site name (Persian)',
    taglineEn: 'Tagline (English)',
    taglineFa: 'Tagline (Persian)',
    aboutEn: 'About (English, optional)',
    aboutFa: 'About (Persian, optional)',
    adminPass: 'Admin password (min 8 chars)',
    adminPassConfirm: 'Confirm password',
    accent: 'Accent color',
    s4Title: 'Look & feel (optional)',
    s4Hint: 'Hero background and profile — skip if you prefer.',
    heroBg: 'Hero background image URL',
    initials: 'Profile initials (2–4 letters)',
    welcomePost: 'Create a sample welcome blog post',
    s5Title: 'Installing…',
    s5Done: 'Installation complete!',
    s5Warn: 'Save your admin URL now — it is randomly generated and not linked from the site.',
    adminUrl: 'Your admin console URL',
    adminNote: 'Bookmark this address. Sign in with the password you chose.',
    restartNote: 'If the site does not load immediately, restart the Node app once more in cPanel.',
    goSite: 'Open site',
    goAdmin: 'Open admin console',
    back: 'Back',
    next: 'Next',
    install: 'Install site',
    errPass: 'Password must be at least 8 characters.',
    errMatch: 'Passwords do not match.',
    errName: 'Site name (English) is required.',
    errInstall: 'Installation failed. Check server logs.',
  },
  fa: {
    title: 'نصب سایت',
    subtitle: 'سایت شخصی خود را در چند مرحله راه‌اندازی کنید',
    credit: 'کیت سایت شخصی — اثر صابر گوهردهی',
    creditNote: 'رایگان برای نصب روی هر دامنه. ساخته‌شده با دقت در ایران.',
    stepOf: (n, t) => `مرحله ${n} از ${t}`,
    s1Title: 'قبل از شروع',
    s1Hint: 'ابتدا این مراحل سرور را انجام دهید، سپس ادامه دهید.',
    s1a: 'main.zip را آپلود و در پوشه دامنه از حالت فشرده خارج کنید',
    s1b: 'در همان پوشه npm install --production را اجرا کنید',
    s1c: 'اپ Node.js را در پنل هاستینگ ری‌استارت کنید',
    s1d: 'دامنه را در مرورگر باز کنید — باید این نصب‌کننده را ببینید',
    s1Ready: 'سرور آماده است — Node پاسخ داد',
    s2Title: 'دامنه شما',
    s2Hint: 'از مرورگر شناسایی شد. در صورت نیاز تغییر دهید.',
    domain: 'دامنه',
    s3Title: 'سایت و مدیریت',
    s3Hint: 'فقط اطلاعات ضروری. بعداً همه چیز از پنل قابل ویرایش است.',
    siteNameEn: 'نام سایت (انگلیسی)',
    siteNameFa: 'نام سایت (فارسی)',
    taglineEn: 'شعار (انگلیسی)',
    taglineFa: 'شعار (فارسی)',
    aboutEn: 'درباره (انگلیسی، اختیاری)',
    aboutFa: 'درباره (فارسی، اختیاری)',
    adminPass: 'رمز پنل مدیریت (حداقل ۸ کاراکتر)',
    adminPassConfirm: 'تکرار رمز',
    accent: 'رنگ تأکید (Accent)',
    s4Title: 'ظاهر (اختیاری)',
    s4Hint: 'تصویر پس‌زمینه و حروف پروفایل — می‌توانید رد کنید.',
    heroBg: 'آدرس تصویر پس‌زمینه هیرو',
    initials: 'حروف پروفایل (۲–۴ حرف)',
    welcomePost: 'ایجاد یک نوشته نمونه در وبلاگ',
    s5Title: 'در حال نصب…',
    s5Done: 'نصب با موفقیت انجام شد!',
    s5Warn: 'آدرس پنل مدیریت را ذخیره کنید — به‌صورت تصادفی ساخته شده و در سایت لینک ندارد.',
    adminUrl: 'آدرس پنل مدیریت شما',
    adminNote: 'این آدرس را بوکمارک کنید. با رمزی که انتخاب کردید وارد شوید.',
    restartNote: 'اگر سایت فوراً باز نشد، یک‌بار دیگر اپ Node را در cPanel ری‌استارت کنید.',
    goSite: 'باز کردن سایت',
    goAdmin: 'باز کردن پنل مدیریت',
    back: 'بازگشت',
    next: 'بعدی',
    install: 'نصب سایت',
    errPass: 'رمز باید حداقل ۸ کاراکتر باشد.',
    errMatch: 'رمزها یکسان نیستند.',
    errName: 'نام سایت (انگلیسی) الزامی است.',
    errInstall: 'نصب ناموفق بود. لاگ سرور را بررسی کنید.',
  },
};

const TOTAL = 4;
let lang = 'en';
let step = 1;
let serverOk = false;
let result = null;

const form = {
  domain: window.location.hostname,
  siteNameEn: '', siteNameFa: '',
  taglineEn: '', taglineFa: '',
  aboutEn: '', aboutFa: '',
  adminPassword: '', adminPasswordConfirm: '',
  accent: '#6366f1',
  heroBackground: '', profileInitials: 'YS',
  createWelcomePost: true,
};

function t(key) {
  const v = T[lang][key];
  return typeof v === 'function' ? v : v;
}

function applyLang(l) {
  lang = l;
  document.documentElement.lang = l;
  document.body.classList.toggle('rtl', l === 'fa');
  document.querySelectorAll('.lang-btn').forEach((b) => {
    b.classList.toggle('active', b.dataset.lang === l);
  });
  document.querySelectorAll('[data-i18n]').forEach((el) => {
    const k = el.getAttribute('data-i18n');
    if (T[l][k]) el.textContent = T[l][k];
  });
  document.documentElement.style.setProperty('--accent', form.accent);
  render();
}

function render() {
  const card = document.getElementById('install-card');
  document.getElementById('progress-fill').style.width = `${(step / TOTAL) * 100}%`;
  document.getElementById('step-label').textContent = T[lang].stepOf(step, TOTAL);

  if (step === 1) {
    card.innerHTML = `
      <div class="step">
        <h2>${t('s1Title')}</h2>
        <p class="hint">${t('s1Hint')}</p>
        <ul class="checklist">
          <li><span class="check-icon">✓</span><span>${t('s1a')}</span></li>
          <li><span class="check-icon">✓</span><span>${t('s1b')}</span></li>
          <li><span class="check-icon">✓</span><span>${t('s1c')}</span></li>
          <li><span class="${serverOk ? 'check-icon' : 'check-pending'}">${serverOk ? '✓' : '○'}</span><span>${serverOk ? t('s1Ready') : t('s1d')}</span></li>
        </ul>
        <div class="nav-row"><span></span><button class="btn btn-primary" id="btn-next">${t('next')}</button></div>
      </div>`;
  } else if (step === 2) {
    card.innerHTML = `
      <div class="step">
        <h2>${t('s2Title')}</h2>
        <p class="hint">${t('s2Hint')}</p>
        <label>${t('domain')}</label>
        <input type="text" id="f-domain" value="${form.domain}">
        <div class="nav-row">
          <button class="btn btn-ghost" id="btn-back">${t('back')}</button>
          <button class="btn btn-primary" id="btn-next">${t('next')}</button>
        </div>
      </div>`;
  } else if (step === 3) {
    card.innerHTML = `
      <div class="step">
        <h2>${t('s3Title')}</h2>
        <p class="hint">${t('s3Hint')}</p>
        <div class="grid-2">
          <div><label>${t('siteNameEn')}</label><input type="text" id="f-name-en" value="${form.siteNameEn}"></div>
          <div><label>${t('siteNameFa')}</label><input type="text" id="f-name-fa" value="${form.siteNameFa}"></div>
        </div>
        <div class="grid-2">
          <div><label>${t('taglineEn')}</label><input type="text" id="f-tag-en" value="${form.taglineEn}"></div>
          <div><label>${t('taglineFa')}</label><input type="text" id="f-tag-fa" value="${form.taglineFa}"></div>
        </div>
        <label>${t('aboutEn')}</label><textarea id="f-about-en">${form.aboutEn}</textarea>
        <label>${t('aboutFa')}</label><textarea id="f-about-fa">${form.aboutFa}</textarea>
        <div class="grid-2">
          <div><label>${t('adminPass')}</label><input type="password" id="f-pass" autocomplete="new-password"></div>
          <div><label>${t('adminPassConfirm')}</label><input type="password" id="f-pass2" autocomplete="new-password"></div>
        </div>
        <label>${t('accent')}</label>
        <input type="color" id="f-accent" value="${form.accent}">
        <p class="error" id="err"></p>
        <div class="nav-row">
          <button class="btn btn-ghost" id="btn-back">${t('back')}</button>
          <button class="btn btn-primary" id="btn-next">${t('next')}</button>
        </div>
      </div>`;
  } else if (step === 4) {
    if (result) {
      card.innerHTML = `
        <div class="step">
          <h2>${t('s5Done')}</h2>
          <div class="warn-box">${t('s5Warn')}</div>
          <p><strong>${t('adminUrl')}</strong></p>
          <code class="admin-url" id="admin-link">${window.location.origin}${result.adminPath}</code>
          <p class="hint">${t('adminNote')}</p>
          <p class="hint" style="margin-top:0.75rem">${t('restartNote')}</p>
          <div class="nav-row" style="margin-top:1.25rem">
            <a href="/" class="btn btn-ghost">${t('goSite')}</a>
            <a href="${result.adminPath}" class="btn btn-primary">${t('goAdmin')}</a>
          </div>
        </div>`;
      return;
    }
    card.innerHTML = `
      <div class="step">
        <h2>${t('s4Title')}</h2>
        <p class="hint">${t('s4Hint')}</p>
        <label>${t('heroBg')}</label>
        <input type="url" id="f-hero" value="${form.heroBackground}" placeholder="https://… or /data/uploads/…">
        <label>${t('initials')}</label>
        <input type="text" id="f-initials" value="${form.profileInitials}" maxlength="4">
        <label class="checkbox-row"><input type="checkbox" id="f-welcome" ${form.createWelcomePost ? 'checked' : ''}> ${t('welcomePost')}</label>
        <p class="error" id="err"></p>
        <div class="nav-row">
          <button class="btn btn-ghost" id="btn-back">${t('back')}</button>
          <button class="btn btn-primary" id="btn-install">${t('install')}</button>
        </div>
      </div>`;
  }

  bindButtons();
}

function showErr(msg) {
  const el = document.getElementById('err');
  if (el) { el.textContent = msg; el.classList.add('visible'); }
}

function collectStep2() {
  form.domain = document.getElementById('f-domain')?.value.trim() || form.domain;
}

function collectStep3() {
  form.siteNameEn = document.getElementById('f-name-en')?.value.trim() || '';
  form.siteNameFa = document.getElementById('f-name-fa')?.value.trim() || '';
  form.taglineEn = document.getElementById('f-tag-en')?.value.trim() || '';
  form.taglineFa = document.getElementById('f-tag-fa')?.value.trim() || '';
  form.aboutEn = document.getElementById('f-about-en')?.value.trim() || '';
  form.aboutFa = document.getElementById('f-about-fa')?.value.trim() || '';
  form.adminPassword = document.getElementById('f-pass')?.value || '';
  form.adminPasswordConfirm = document.getElementById('f-pass2')?.value || '';
  form.accent = document.getElementById('f-accent')?.value || '#6366f1';
  document.documentElement.style.setProperty('--accent', form.accent);

  if (!form.siteNameEn) { showErr(t('errName')); return false; }
  if (form.adminPassword.length < 8) { showErr(t('errPass')); return false; }
  if (form.adminPassword !== form.adminPasswordConfirm) { showErr(t('errMatch')); return false; }
  return true;
}

function collectStep4() {
  form.heroBackground = document.getElementById('f-hero')?.value.trim() || '';
  form.profileInitials = document.getElementById('f-initials')?.value.trim() || 'YS';
  form.createWelcomePost = !!document.getElementById('f-welcome')?.checked;
}

async function runInstall() {
  collectStep4();
  const btn = document.getElementById('btn-install');
  if (btn) { btn.disabled = true; btn.textContent = '…'; }

  try {
    const res = await fetch('/api/install', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        domain: form.domain,
        siteName: { en: form.siteNameEn, fa: form.siteNameFa || form.siteNameEn },
        tagline: { en: form.taglineEn, fa: form.taglineFa },
        about: { en: form.aboutEn, fa: form.aboutFa },
        accent: form.accent,
        adminPassword: form.adminPassword,
        adminPasswordConfirm: form.adminPasswordConfirm,
        heroBackground: form.heroBackground || null,
        profileInitials: form.profileInitials,
        createWelcomePost: form.createWelcomePost,
      }),
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.error || t('errInstall'));
    result = data;
    render();
  } catch (e) {
    showErr(e.message || t('errInstall'));
    if (btn) { btn.disabled = false; btn.textContent = t('install'); }
  }
}

function bindButtons() {
  document.getElementById('btn-back')?.addEventListener('click', () => { step--; render(); });
  document.getElementById('btn-next')?.addEventListener('click', () => {
    if (step === 2) collectStep2();
    if (step === 3 && !collectStep3()) return;
    step++;
    render();
  });
  document.getElementById('btn-install')?.addEventListener('click', runInstall);
  document.getElementById('f-accent')?.addEventListener('input', (e) => {
    document.documentElement.style.setProperty('--accent', e.target.value);
  });
}

async function init() {
  document.querySelectorAll('.lang-btn').forEach((b) => {
    b.addEventListener('click', () => applyLang(b.dataset.lang));
  });

  try {
    const res = await fetch('/api/install/status');
    const data = await res.json();
    if (data.installed) { window.location.href = '/'; return; }
    serverOk = data.nodeOk;
    if (data.domain) form.domain = data.domain;
  } catch { serverOk = false; }

  applyLang('en');
}

init();