<?php
defined('BLOG') || exit;

/* ── Layout ────────────────────────────────────────────── */

function page(string $title, string $content, string $nav = ''): void
{
    $config = installed() ? config() : [];
    $site = $config['title'] ?? t('install_title');
    $dir = lang() === 'fa' ? 'rtl' : 'ltr';
    header('Content-Type: text/html; charset=utf-8');

    echo '<!doctype html><html lang="' . lang() . '" dir="' . $dir . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($title === '' ? $site : "$title — $site") . '</title>'
        . '<link rel="icon" href="' . (empty($config['logo']) ? 'data:,' : e(logo_url($config['logo']))) . '">'
        . '<link rel="stylesheet" href="' . e(base_path()) . 'assets/style.css?v=2">';
    $css = ':root{--accent:' . ($config['accent'] ?? '#0f766e') . '}' . ($config['css'] ?? '');
    echo '<style>' . str_ireplace('</style', '', $css) . '</style></head><body>';

    echo '<header><a class="brand" href="' . e(url()) . '">'
        . (empty($config['logo']) ? '' : '<img src="' . e(logo_url($config['logo'])) . '" alt=""> ')
        . e($site) . '</a><nav>';
    if (installed()) {
        echo link_to('', t('home')) . link_to('about', t('about'));
        if (is_admin()) {
            echo link_to($config['admin_path'], t('admin')) . logout_button();
        } elseif (member()) {
            echo link_to('letters', t('my_letters')) . link_to('account', t('account')) . logout_button();
        } else {
            echo link_to('login', t('login')) . ($config['registration'] ? link_to('register', t('register')) : '');
        }
    }
    echo '</nav></header>' . $nav . '<main>';
    foreach ($_SESSION['flash'] ?? [] as [$type, $key]) {
        echo '<p class="notice ' . e($type) . '">' . e(t($key)) . '</p>';
    }
    unset($_SESSION['flash']);
    echo $content . '</main>';
    // The footer text belongs to the site owner; the only fixed item is the small project link.
    $footer = installed() ? (($config['footer'] ?? '') ?: $config['tagline']) : '';
    echo '<footer>' . ($footer !== '' ? '<p dir="auto">' . nl2br(e($footer)) . '</p>' : '')
        . '<a class="project" dir="ltr" href="' . PROJECT_URL . '" rel="noopener noreferrer">personal-weblog-system</a></footer>';
    echo '</body></html>';
}

function admin_page(string $title, string $content): void
{
    $base = config()['admin_path'];
    $unread = count(array_filter(db_all('letters'), function ($l) {
        return $l['unread_admin'];
    }));
    $nav = '<nav class="admin-nav">'
        . link_to($base, t('posts')) . link_to("$base/comments", t('comments'))
        . link_to("$base/letters", t('letters') . ($unread ? " ($unread)" : ''))
        . link_to("$base/members", t('members')) . link_to("$base/about", t('about'))
        . link_to("$base/settings", t('settings')) . '</nav>';
    page($title, '<h1>' . e($title) . '</h1>' . $content, $nav);
}

function logo_url(array $logo): string
{
    return url('logo', ['v' => $logo['id']]);
}

function not_found(): void
{
    http_response_code(404);
    page('404', '<h1>404</h1><p>' . e(t('not_found')) . '</p>');
    exit;
}

/* ── Small pieces ──────────────────────────────────────── */

function link_to(string $route, string $label, string $class = ''): string
{
    return '<a href="' . e(url($route)) . '"' . ($class ? ' class="' . $class . '"' : '') . '>' . e($label) . '</a>';
}

function logout_button(): string
{
    return '<form method="post" action="' . e(url('logout')) . '" class="inline">' . csrf_field() . '<button class="link">' . e(t('logout')) . '</button></form>';
}

function form_open(string $extra = ''): string
{
    return '<form method="post" action="' . e($_SERVER['REQUEST_URI'] ?? url()) . '" ' . $extra . '>' . csrf_field();
}

function field(string $name, string $label, string $value = '', string $type = 'text', string $attrs = ''): string
{
    return '<label>' . e($label) . '<input type="' . $type . '" name="' . $name . '" value="' . e($value) . '" dir="auto" ' . $attrs . '></label>';
}

function area(string $name, string $label, string $value = '', int $rows = 6, string $attrs = ''): string
{
    return '<label>' . e($label) . '<textarea name="' . $name . '" rows="' . $rows . '" dir="auto" ' . $attrs . '>' . "\n" . e($value) . '</textarea></label>';
}

function check(string $name, string $label, bool $on = false, string $value = '1'): string
{
    return '<label class="check"><input type="checkbox" name="' . $name . '" value="' . e($value) . '"' . ($on ? ' checked' : '') . '> ' . e($label) . '</label>';
}

function button(string $label, string $attrs = ''): string
{
    return '<button ' . $attrs . '>' . e($label) . '</button>';
}

function error_box(?string $key): string
{
    return $key ? '<p class="notice error">' . e(t($key)) . '</p>' : '';
}

function file_input(): string
{
    $hint = sprintf(t('file_hint'), MAX_FILES, round(max_upload() / 1048576, 1), implode(', ', array_keys(ALLOWED_EXT)));
    return '<label>' . e(t('attachments')) . '<input type="file" name="files[]" multiple></label><p class="hint">' . e($hint) . '</p>';
}

function file_list(array $files, string $kind, string $owner): string
{
    if (!$files) {
        return '';
    }
    $html = '<ul class="files">';
    foreach ($files as $f) {
        $html .= '<li><a href="' . e(url("file/$kind/$owner/{$f['id']}")) . '" dir="auto">📎 ' . e($f['name']) . '</a> <small>' . ceil($f['size'] / 1024) . ' KB</small></li>';
    }
    return $html . '</ul>';
}

/* ── Installer ─────────────────────────────────────────── */

function view_install_form(array $problems, ?string $error): string
{
    $switch = '<p class="hint"><a href="' . e(url('', ['lang' => 'fa'])) . '">فارسی</a> · <a href="' . e(url('', ['lang' => 'en'])) . '">English</a></p>';
    $html = $switch . '<h1>' . e(t('install_title')) . '</h1>';
    if ($problems) {
        foreach ($problems as $p) {
            $html .= '<p class="notice error" dir="ltr">' . e($p) . '</p>';
        }
        return $html;
    }
    $html .= '<p>' . e(t('install_intro')) . '</p>' . error_box($error) . form_open('class="card"')
        . field('title', t('site_title'), input('title', 80), 'text', 'required')
        . field('tagline', t('tagline'), input('tagline', 160))
        . field('username', t('username'), input('username', 40), 'text', 'required autocomplete="username"')
        . field('password', t('password_new'), '', 'password', 'required minlength="8" autocomplete="new-password"')
        . field('password2', t('password_repeat'), '', 'password', 'required minlength="8" autocomplete="new-password"')
        . field('email', t('email_optional'), input('email', 120), 'email')
        . field('timezone', t('timezone'), input('timezone', 60) ?: 'Asia/Tehran')
        . button(t('install_button'));
    return $html . '</form>';
}

function view_secrets(string $secrets, ?string $error): string
{
    return '<h1>' . e(t('secrets_title')) . '</h1><p class="notice error">' . e(t('secrets_warning')) . '</p>'
        . '<p><a class="button" download="weblog-secrets.txt" href="data:text/plain;charset=utf-8;base64,' . base64_encode("\xEF\xBB\xBF" . $secrets) . '">⬇ ' . e(t('download_secrets')) . '</a></p>'
        . '<details><summary>' . e(t('show_secrets')) . '</summary><pre dir="auto">' . e($secrets) . '</pre></details>'
        . error_box($error) . form_open('class="card"')
        . '<input type="hidden" name="step" value="confirm"><input type="hidden" name="secrets" value="' . str_replace("\n", '&#10;', e($secrets)) . '">'
        . field('code', t('enter_code'), '', 'text', 'required autocomplete="off"')
        . '<label class="check"><input type="checkbox" required> ' . e(t('i_saved')) . '</label>'
        . button(t('activate')) . '</form>';
}

/* ── Public pages ──────────────────────────────────────── */

function view_home(array $posts, int $current, int $pages): string
{
    if (!$posts) {
        return '<p class="muted">' . e(t('no_posts')) . '</p>';
    }
    $html = '';
    foreach ($posts as $p) {
        $plain = trim(preg_replace(['/!?\[([^\]]*)\]\([^)]*\)/', '/[#>*`]+/', '/\s+/u'], ['$1', '', ' '], $p['body']));
        $html .= '<article class="summary"><h2 dir="auto">' . link_to("post/{$p['id']}", $p['title']) . '</h2>'
            . '<small>' . e(format_date($p['created'])) . '</small>'
            . '<p dir="auto">' . e(cut($plain, 220)) . (length($plain) > 220 ? '…' : '') . '</p></article>';
    }
    if ($pages > 1) {
        $html .= '<nav class="pager">';
        if ($current > 1) {
            $html .= '<a href="' . e(url('', ['page' => $current - 1])) . '">' . e(t('newer')) . '</a>';
        }
        if ($current < $pages) {
            $html .= '<a href="' . e(url('', ['page' => $current + 1])) . '">' . e(t('older')) . '</a>';
        }
        $html .= '</nav>';
    }
    return $html;
}

function view_post(array $post, array $comments): string
{
    $html = '<article class="content"><h1 dir="auto">' . e($post['title']) . '</h1><small>' . e(format_date($post['created']))
        . ($post['published'] ? '' : ' · ' . e(t('draft'))) . '</small>'
        . markdown($post['body'], $post['id'], $post['files'])
        . file_list($post['files'], 'post', $post['id']) . '</article><section><h2>' . e(t('comments')) . '</h2>';
    foreach ($comments as $c) {
        $html .= '<div class="message"><strong dir="auto">' . e(member_name($c['by'])) . '</strong> <small>' . e(format_date($c['created']))
            . ($c['approved'] ? '' : ' · ' . e(t('pending'))) . '</small><p dir="auto">' . nl2br(e($c['body'])) . '</p></div>';
    }
    if (!$post['comments']) {
        $html .= '<p class="muted">' . e(t('comments_closed')) . '</p>';
    } elseif (is_admin() || member()) {
        $html .= form_open('class="card"') . area('body', t('your_comment'), '', 4, 'required maxlength="3000"') . button(t('send')) . '</form>';
    } else {
        $html .= '<p>' . link_to('login', t('login_to_comment')) . '</p>';
    }
    return $html . '</section>';
}

function view_auth(string $mode, ?string $error): string
{
    $register = $mode === 'register';
    $title = t($mode === 'admin' ? 'admin' : $mode);
    $html = '<h1>' . e($title) . '</h1>' . error_box($error) . form_open('class="card narrow"')
        . field('name', t('username'), input('name', 40), 'text', 'required maxlength="40" autocomplete="username"')
        . field('password', t('password'), '', 'password', 'required autocomplete="' . ($register ? 'new-password' : 'current-password') . '"' . ($register ? ' minlength="8"' : ''));
    if ($register) {
        $html .= '<div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>';
    }
    return $html . button($register ? t('register') : t('login')) . '</form>';
}

function view_letters(iterable $letters, bool $admin = false): string
{
    $base = $admin ? config()['admin_path'] . '/letter/' : 'letter/';
    $rows = '';
    foreach ($letters as $l) {
        $unread = $admin ? $l['unread_admin'] : $l['unread_member'];
        $rows .= '<li' . ($unread ? ' class="unread"' : '') . '><span dir="auto">' . link_to($base . $l['id'], $l['subject']) . '</span><small>'
            . ($admin ? e(member_name($l['member'])) . ' · ' : '') . e(format_date($l['updated'])) . ($unread ? ' · ' . e(t('unread')) : '') . '</small></li>';
    }
    $html = $rows ? '<ul class="rows">' . $rows . '</ul>' : '<p class="muted">' . e(t('no_letters')) . '</p>';
    if ($admin) {
        return $html;
    }
    return '<h1>' . e(t('my_letters')) . '</h1>' . $html . '<h2>' . e(t('new_letter')) . '</h2>'
        . form_open('class="card" enctype="multipart/form-data"')
        . field('subject', t('subject'), '', 'text', 'required maxlength="150"')
        . area('body', t('letter_body'), '', 8, 'required maxlength="10000"')
        . file_input() . button(t('send')) . '</form>';
}

function view_letter(array $letter, string $route, bool $admin = false): string
{
    $html = $admin ? '<p class="muted" dir="auto">' . e(member_name($letter['member'])) . '</p>' : '<h1 dir="auto">' . e($letter['subject']) . '</h1>';
    foreach ($letter['messages'] as $m) {
        $html .= '<div class="message' . ($m['by'] === 'admin' ? ' from-admin' : '') . '"><strong dir="auto">' . e(member_name($m['by'])) . '</strong> <small>'
            . e(format_date($m['created'])) . '</small><p dir="auto">' . nl2br(e($m['body'])) . '</p>'
            . file_list($m['files'], 'letter', $letter['id']) . '</div>';
    }
    $html .= form_open('class="card" enctype="multipart/form-data"') . area('body', t('reply'), '', 5, 'required maxlength="10000"') . file_input() . button(t('send')) . '</form>';
    if ($admin) {
        $html .= form_open('class="danger-zone"') . '<input type="hidden" name="action" value="delete">' . check('sure', t('sure')) . button(t('delete'), 'class="danger"') . '</form>';
    }
    return $html;
}

function view_password_form(string $who): string
{
    $html = '<h2>' . e(t('change_password')) . '</h2>' . form_open('class="card narrow"');
    if ($who === 'admin') {
        $html .= '<input type="hidden" name="action" value="password">';
    }
    return $html . field('current', t('password_current'), '', 'password', 'required autocomplete="current-password"')
        . field('new_password', t('password_new'), '', 'password', 'required minlength="8" autocomplete="new-password"')
        . button(t('save')) . '</form>';
}

/* ── Admin pages ───────────────────────────────────────── */

function view_admin_posts(string $base, array $posts): string
{
    $html = '<p>' . link_to("$base/edit/new", '+ ' . t('new_post'), 'button') . '</p><ul class="rows">';
    foreach ($posts as $p) {
        $html .= '<li><span dir="auto">' . link_to("$base/edit/{$p['id']}", $p['title']) . '</span><small>'
            . e(format_date($p['created'])) . ' · ' . e(t($p['published'] ? 'published' : 'draft')) . '</small></li>';
    }
    return $html . '</ul>';
}

function view_editor(string $base, string $id, array $post, ?string $error): string
{
    $html = error_box($error) . form_open('class="card" enctype="multipart/form-data"')
        . field('title', t('post_title'), $post['title'], 'text', 'required maxlength="200"')
        . area('body', t('post_body'), $post['body'], 18)
        . '<p class="hint">' . e(t('markdown_hint')) . '</p>';
    if ($post['files']) {
        $html .= '<ul class="files">';
        foreach ($post['files'] as $f) {
            $html .= '<li><a href="' . e(url("file/post/{$post['id']}/{$f['id']}")) . '" dir="auto">📎 ' . e($f['name']) . '</a> ' . check('remove[]', t('remove'), false, $f['id']) . '</li>';
        }
        $html .= '</ul>';
    }
    $html .= file_input() . check('published', t('publish'), $post['published']) . check('comments', t('allow_comments'), $post['comments'])
        . button(t('save')) . '</form>';
    if ($post['id'] !== '') {
        $html .= '<p>' . link_to("post/{$post['id']}", t('view')) . '</p>'
            . form_open('class="danger-zone"') . '<input type="hidden" name="action" value="delete">' . check('sure', t('sure')) . button(t('delete'), 'class="danger"') . '</form>';
    }
    return $html;
}

function view_admin_comments(string $base, array $rows): string
{
    if (!$rows) {
        return '<p class="muted">' . e(t('nothing')) . '</p>';
    }
    $html = '';
    foreach ($rows as $c) {
        $html .= '<div class="message"><strong dir="auto">' . e(member_name($c['by'])) . '</strong> <small>' . e(format_date($c['created']))
            . ($c['approved'] ? '' : ' · ' . e(t('pending'))) . ' · ' . link_to("post/{$c['post']['id']}", $c['post']['title'])
            . '</small><p dir="auto">' . nl2br(e($c['body'])) . '</p>' . form_open('class="inline"')
            . '<input type="hidden" name="post" value="' . $c['post']['id'] . '"><input type="hidden" name="comment" value="' . $c['id'] . '">'
            . ($c['approved'] ? '' : button(t('approve'), 'name="action" value="approve"'))
            . button(t('delete'), 'name="action" value="delete" class="danger"') . '</form></div>';
    }
    return $html;
}

function view_members(string $base, array $users): string
{
    if (!$users) {
        return '<p class="muted">' . e(t('nothing')) . '</p>';
    }
    $html = '';
    foreach ($users as $u) {
        $html .= '<div class="message"><strong dir="auto">' . e($u['name']) . '</strong> <small>' . e(format_date($u['created']))
            . ($u['blocked'] ? ' · ' . e(t('blocked')) : '') . '</small>' . form_open('class="inline"')
            . '<input type="hidden" name="user" value="' . $u['id'] . '">'
            . button(t($u['blocked'] ? 'unblock' : 'block'), 'name="action" value="block"')
            . '<input type="password" name="new_password" placeholder="' . e(t('password_new')) . '" autocomplete="new-password">'
            . button(t('set_password'), 'name="action" value="password"')
            . check('sure', t('sure')) . button(t('delete'), 'name="action" value="delete" class="danger"') . '</form></div>';
    }
    return $html;
}

function view_about_form(string $body): string
{
    return form_open('class="card"') . area('body', t('about'), $body, 14) . '<p class="hint">' . e(t('markdown_hint')) . '</p>' . button(t('save')) . '</form>';
}

function view_settings(array $c): string
{
    $lang = '<label>' . e(t('language')) . '<select name="lang"><option value="fa"' . ($c['lang'] === 'fa' ? ' selected' : '') . '>فارسی</option>'
        . '<option value="en"' . ($c['lang'] === 'en' ? ' selected' : '') . '>English</option></select></label>';
    $logo = '<label>' . e(t('logo')) . '<input type="file" name="files[]" accept=".png,.jpg,.jpeg,.gif,.webp"></label>'
        . (empty($c['logo']) ? '' : check('remove_logo', t('remove_logo')));
    return form_open('class="card" enctype="multipart/form-data"')
        . field('title', t('site_title'), $c['title'], 'text', 'required')
        . field('tagline', t('tagline'), $c['tagline'])
        . field('author', t('author'), $c['author'], 'text', 'required')
        . $logo
        . area('footer', t('footer_text'), $c['footer'] ?? '', 2)
        . field('email', t('email_optional'), $c['email'], 'email')
        . $lang
        . field('timezone', t('timezone'), $c['timezone'])
        . field('accent', t('accent'), $c['accent'], 'color')
        . field('max_mb', t('max_mb'), (string) $c['max_mb'], 'number', 'min="1" max="200"')
        . check('registration', t('allow_registration'), $c['registration'])
        . check('moderation', t('moderate_comments'), $c['moderation'])
        . area('css', t('custom_css'), $c['css'], 5)
        . button(t('save')) . '</form>';
}
