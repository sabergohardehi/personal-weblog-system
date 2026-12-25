<?php
defined('BLOG') || exit;

/* ── Layout ────────────────────────────────────────────── */

function theme(): string
{
    $t = $_COOKIE['theme'] ?? '';
    return $t === 'light' || $t === 'dark' ? $t : 'auto';
}

function page(string $title, string $content, string $nav = '', array $meta = []): void
{
    $config = installed() ? config() : [];
    $site = $config['title'] ?? t('install_title');
    $dir = lang() === 'fa' ? 'rtl' : 'ltr';
    $heading = $title === '' ? $site : "$title — $site";
    header('Content-Type: text/html; charset=utf-8');

    echo '<!doctype html><html lang="' . lang() . '" dir="' . $dir . '" data-theme="' . theme() . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($heading) . '</title>'
        . '<link rel="icon" href="' . (empty($config['logo']) ? 'data:,' : e(logo_url($config['logo']))) . '">';
    $description = $meta['description'] ?? ($config['tagline'] ?? '');
    if ($description !== '') {
        echo '<meta name="description" content="' . e($description) . '">';
    }
    echo '<meta property="og:title" content="' . e($heading) . '">';
    if (!empty($meta['image'])) {
        echo '<meta property="og:image" content="' . e($meta['image']) . '">';
    }
    if (installed()) {
        echo '<link rel="alternate" type="application/rss+xml" title="' . e($site) . '" href="' . e(url('feed')) . '">';
    }
    echo '<link rel="stylesheet" href="' . e(base_path()) . 'assets/style.css?v=' . APP_VERSION . '">'
        . '<script defer src="' . e(base_path()) . 'assets/app.js?v=' . APP_VERSION . '"></script>';
    $css = ':root{--accent:' . ($config['accent'] ?? '#0f766e') . '}' . ($config['css'] ?? '');
    echo '<style>' . str_ireplace('</style', '', $css) . '</style></head><body>'
        . '<a class="skip" href="#content">' . e(t('skip')) . '</a>';

    echo '<header class="site"><a class="brand" href="' . e(url()) . '">'
        . (empty($config['logo']) ? '' : '<img src="' . e(logo_url($config['logo'])) . '" alt=""> ')
        . e($site) . '</a>';
    if (installed()) {
        echo '<nav>' . nav_link('', t('home')) . nav_link('archive', t('archive')) . nav_link('about', t('about'));
        if (is_admin()) {
            echo nav_link($config['admin_path'], t('admin')) . logout_button();
        } elseif (member()) {
            echo nav_link('letters', t('my_letters') . unread_badge(unread_replies())) . nav_link('account', t('account')) . logout_button();
        } else {
            echo nav_link('login', t('login')) . ($config['registration'] ? nav_link('register', t('register')) : '');
        }
        $icons = ['auto' => '◐', 'light' => '☀', 'dark' => '☾'];
        echo '<form method="post" action="' . e(url('theme')) . '" class="inline">' . csrf_field()
            . '<input type="hidden" name="back" value="' . e($_SERVER['REQUEST_URI'] ?? '') . '">'
            . '<button class="theme" title="' . e(t('theme_' . theme())) . '" aria-label="' . e(t('theme_' . theme())) . '">' . $icons[theme()] . '</button></form></nav>';
    }
    echo '</header>' . $nav . '<main id="content">';
    foreach ($_SESSION['flash'] ?? [] as [$type, $key]) {
        echo '<p class="notice ' . e($type) . '" role="status">' . e(t($key)) . '</p>';
    }
    unset($_SESSION['flash']);
    echo $content . '</main>';
    unset($_SESSION['old']);
    // The footer text belongs to the site owner; the only fixed item is the small project link.
    $footer = installed() ? (($config['footer'] ?? '') ?: $config['tagline']) : '';
    echo '<footer>' . ($footer !== '' ? '<p dir="auto">' . nl2br(e($footer)) . '</p>' : '')
        . (installed() ? '<p><a href="' . e(url('feed')) . '">RSS</a></p>' : '')
        . '<a class="project" dir="ltr" href="' . PROJECT_URL . '" rel="noopener noreferrer">personal-weblog-system</a></footer>';
    echo '</body></html>';
}

/** Navigation link; the label may already contain a badge, so it is passed through as HTML. */
function nav_link(string $route, string $label, bool $exact = false): string
{
    $current = isset($_GET['r']) && is_string($_GET['r']) ? trim($_GET['r'], '/') : '';
    $active = $current === $route || (!$exact && $route !== '' && strpos($current, "$route/") === 0 && strpos($route, '/') !== false);
    return '<a href="' . e(url($route)) . '"' . ($active ? ' aria-current="page"' : '') . '>' . $label . '</a>';
}

function unread_badge(int $n): string
{
    return $n ? ' <span class="badge">' . num($n) . '</span>' : '';
}

function unread_letters(): int
{
    return count(array_filter(db_all('letters'), function ($l) {
        return $l['unread_admin'];
    }));
}

function unread_replies(): int
{
    $id = member()['id'] ?? '';
    return count(array_filter(db_all('letters'), function ($l) use ($id) {
        return $l['member'] === $id && $l['unread_member'];
    }));
}

function pending_comments(string $postId): int
{
    return count(array_filter(db_read("comments/$postId"), function ($c) {
        return !$c['approved'];
    }));
}

function admin_page(string $title, string $content): void
{
    $base = config()['admin_path'];
    $pending = 0;
    foreach (db_all('posts') as $p) {
        $pending += pending_comments($p['id']);
    }
    $nav = '<nav class="admin-nav">'
        . nav_link($base, e(t('posts')), true) . nav_link("$base/comments", e(t('comments')) . unread_badge($pending))
        . nav_link("$base/letters", e(t('letters')) . unread_badge(unread_letters()))
        . nav_link("$base/members", e(t('members'))) . nav_link("$base/about", e(t('about')))
        . nav_link("$base/settings", e(t('settings')))
        . nav_link("$base/update", e(t('update')) . (update_available($_SESSION['update'] ?? []) ? ' <span class="badge">!</span>' : '')) . '</nav>';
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

function markdown_hint(): string
{
    $html = '<p class="hint">';
    foreach (['# ' . t('ed_heading') => 'heading', '**x**' => 'bold', '*x*' => 'italic', '- x' => 'list', '> x' => 'quote', '```' => 'code', '[x](https://…)' => 'link'] as $sample => $key) {
        $sample = $key === 'heading' ? '# x' : $sample;
        $html .= e(t("ed_$key")) . ' <code dir="ltr">' . e($sample) . '</code> · ';
    }
    return $html . e(t('image_hint')) . ' <code dir="ltr">![x](file:photo.jpg)</code></p>';
}

function file_input(): string
{
    $hint = sprintf(t('file_hint'), num(MAX_FILES), num(round(max_upload() / 1048576, 1)));
    return '<label>' . e(t('attachments')) . '<input type="file" name="files[]" multiple></label><p class="hint">' . e($hint) . ' <bdi dir="ltr">' . implode(', ', array_keys(ALLOWED_EXT)) . '</bdi></p>';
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

function tag_list(array $tags): string
{
    $html = '';
    foreach ($tags as $tag) {
        $html .= '<a class="tag" dir="auto" href="' . e(url('', ['tag' => $tag])) . '">#' . e($tag) . '</a>';
    }
    return $html === '' ? '' : '<p class="tags">' . $html . '</p>';
}

function post_meta(array $p): string
{
    return '<p class="meta"><time datetime="' . date('c', $p['published_at']) . '">' . e(format_date($p['published_at'])) . '</time> · '
        . e(sprintf(t('minutes'), num(reading_minutes($p['body']))))
        . ($p['published'] ? '' : ' · <span class="badge">' . e(t('draft')) . '</span>')
        . ($p['pinned'] ? ' · 📌 ' . e(t('pinned')) : '') . '</p>';
}

function cover_img(array $p): string
{
    $cover = cover_of($p);
    return $cover ? '<img class="cover" loading="lazy" alt="" src="' . e(url("file/post/{$p['id']}/{$cover['id']}")) . '">' : '';
}

function search_form(string $query): string
{
    return '<form class="search" role="search" method="get" action="' . e(base_path()) . '">'
        . '<input type="search" name="q" value="' . e($query) . '" placeholder="' . e(t('search')) . '" aria-label="' . e(t('search')) . '" dir="auto">'
        . button(t('search')) . '</form>';
}

function view_home(array $posts, int $current, int $pages, string $query, string $tag, int $total): string
{
    $html = search_form($query);
    if ($query !== '' || $tag !== '') {
        $html .= '<p class="muted">' . e(sprintf(t('results'), num($total))) . ($tag !== '' ? ' · #' . e($tag) : '') . ' · ' . link_to('', t('clear')) . '</p>';
    }
    if (!$posts) {
        return $html . '<p class="empty">' . e(t($query !== '' || $tag !== '' ? 'no_results' : 'no_posts')) . '</p>';
    }
    foreach ($posts as $p) {
        $html .= '<article class="summary">' . cover_img($p) . '<h2 dir="auto">' . link_to("post/{$p['id']}", $p['title']) . '</h2>'
            . post_meta($p) . '<p dir="auto">' . e(excerpt($p)) . '</p>' . tag_list($p['tags']) . '</article>';
    }
    if ($pages > 1) {
        $keep = array_filter(['q' => $query, 'tag' => $tag], 'strlen');
        $html .= '<nav class="pager">' . ($current > 1 ? '<a href="' . e(url('', $keep + ['page' => $current - 1])) . '">' . e(t('newer')) . '</a>' : '<span></span>')
            . '<span class="muted">' . num($current) . ' / ' . num($pages) . '</span>'
            . ($current < $pages ? '<a href="' . e(url('', $keep + ['page' => $current + 1])) . '">' . e(t('older')) . '</a>' : '<span></span>') . '</nav>';
    }
    return $html;
}

function view_archive(array $posts): string
{
    $html = '<h1>' . e(t('archive')) . '</h1>' . search_form('');
    if (!$posts) {
        return $html . '<p class="empty">' . e(t('no_posts')) . '</p>';
    }
    $tags = [];
    foreach ($posts as $p) {
        foreach ($p['tags'] as $tag) {
            $tags[normalize($tag)] = $tag;
        }
    }
    $html .= tag_list(array_values($tags));
    $year = '';
    foreach ($posts as $p) {
        $y = lang() === 'fa'
            ? num(jalali((int) date('Y', $p['published_at']), (int) date('n', $p['published_at']), (int) date('j', $p['published_at']))[0])
            : date('Y', $p['published_at']);
        if ($y !== $year) {
            $html .= ($year === '' ? '' : '</ul>') . '<h2>' . $y . '</h2><ul class="rows">';
            $year = $y;
        }
        $html .= '<li><span dir="auto">' . link_to("post/{$p['id']}", $p['title']) . '</span><small>' . e(format_date($p['published_at'])) . '</small></li>';
    }
    return $html . '</ul>';
}

function comment_tools(array $post, array $c): string
{
    return '<form method="post" class="inline" action="' . e(url(config()['admin_path'] . '/comments')) . '">' . csrf_field()
        . '<input type="hidden" name="from" value="post"><input type="hidden" name="post" value="' . $post['id'] . '"><input type="hidden" name="comment" value="' . $c['id'] . '">'
        . ($c['approved'] ? '' : button(t('approve'), 'name="action" value="approve" class="small"'))
        . button(t('delete'), 'name="action" value="delete" class="small danger"') . '</form>';
}

function view_post(array $post, array $comments, ?array $newer, ?array $older): string
{
    $html = '<article class="content">' . cover_img($post) . '<h1 dir="auto">' . e($post['title']) . '</h1>' . post_meta($post)
        . markdown($post['body'], $post['id'], $post['files']) . tag_list($post['tags'])
        . file_list($post['files'], 'post', $post['id']) . '</article>';
    if (is_admin()) {
        $html .= '<p>' . link_to(config()['admin_path'] . "/edit/{$post['id']}", '✎ ' . t('edit_post'), 'button ghost') . '</p>';
    }
    if ($newer || $older) {
        $html .= '<nav class="neighbours">';
        foreach (['newer' => $newer, 'older' => $older] as $label => $p) {
            $html .= $p ? '<a href="' . e(url("post/{$p['id']}")) . '"><small>' . e(t($label . '_post')) . '</small><span dir="auto">' . e($p['title']) . '</span></a>' : '<span></span>';
        }
        $html .= '</nav>';
    }
    $html .= '<section id="comments"><h2>' . e(t('comments')) . ($comments ? ' (' . num(count($comments)) . ')' : '') . '</h2>';
    foreach ($comments as $c) {
        $html .= '<div class="message' . ($c['by'] === 'admin' ? ' from-admin' : '') . '"><strong dir="auto">' . e(member_name($c['by'])) . '</strong> <small>' . e(format_date($c['created']))
            . ($c['approved'] ? '' : ' · ' . e(t('pending'))) . '</small><p dir="auto">' . nl2br(e($c['body'])) . '</p>'
            . (is_admin() ? comment_tools($post, $c) : '') . '</div>';
    }
    if (!$post['comments']) {
        $html .= '<p class="muted">' . e(t('comments_closed')) . '</p>';
    } elseif (is_admin() || member()) {
        $html .= form_open('class="card"') . area('body', t('your_comment'), old('body'), 4, 'required maxlength="3000"') . button(t('send')) . '</form>';
    } else {
        $html .= '<p>' . link_to('login', t('login_to_comment'), 'button ghost') . '</p>';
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
        . field('subject', t('subject'), old('subject'), 'text', 'required maxlength="150"')
        . area('body', t('letter_body'), old('body'), 8, 'required maxlength="10000"')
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
    $html .= form_open('class="card" enctype="multipart/form-data"') . area('body', t('reply'), old('body'), 5, 'required maxlength="10000"') . file_input() . button(t('send')) . '</form>';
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

function md_attrs(string $draft): string
{
    $labels = [];
    foreach (['bold', 'italic', 'heading', 'list', 'quote', 'code', 'link', 'restore', 'discard', 'found'] as $k) {
        $labels[$k] = t('ed_' . $k);
    }
    return 'data-md data-draft="' . e($draft) . '" data-labels="' . e(json_encode($labels, JSON_UNESCAPED_UNICODE)) . '"';
}

function view_admin_posts(string $base, array $posts, array $stats, string $query): string
{
    $html = '<div class="stats">';
    $links = ['published' => [$base, ['status' => 'published']], 'draft' => [$base, ['status' => 'draft']],
        'pending_comments' => ["$base/comments", []], 'unread_letters' => ["$base/letters", []], 'members' => ["$base/members", []]];
    foreach ($stats as $key => $n) {
        $html .= '<a class="stat' . ($n && ($key === 'pending_comments' || $key === 'unread_letters') ? ' hot' : '') . '" href="' . e(url($links[$key][0], $links[$key][1])) . '"><b>' . num($n) . '</b>' . e(t($key)) . '</a>';
    }
    $html .= '</div><p>' . link_to("$base/edit/new", '+ ' . t('new_post'), 'button') . '</p>'
        . '<form class="search" method="get" action="' . e(base_path()) . '"><input type="hidden" name="r" value="' . e($base) . '">'
        . '<input type="search" name="q" value="' . e($query) . '" placeholder="' . e(t('search')) . '" aria-label="' . e(t('search')) . '" dir="auto">' . button(t('search')) . '</form>';
    if (!$posts) {
        return $html . '<p class="empty">' . e(t('nothing')) . '</p>';
    }
    $html .= '<ul class="rows">';
    foreach ($posts as $p) {
        $html .= '<li><span dir="auto">' . ($p['pinned'] ? '📌 ' : '') . link_to("$base/edit/{$p['id']}", $p['title']) . '</span><small>'
            . e(format_date($p['published'] ? $p['published_at'] : $p['created'])) . ' · <span class="badge' . ($p['published'] ? '' : ' soft') . '">' . e(t($p['published'] ? 'published' : 'draft')) . '</span></small></li>';
    }
    return $html . '</ul>';
}

function view_editor(string $base, array $post, ?string $error): string
{
    $key = 'post:' . ($post['id'] ?: 'new');
    $html = error_box($error) . form_open('class="card" enctype="multipart/form-data" data-guard')
        . field('title', t('post_title'), $post['title'], 'text', 'required maxlength="200"')
        . area('body', t('post_body'), $post['body'], 18, md_attrs($key))
        . markdown_hint()
        . area('summary', t('summary'), $post['summary'], 2, 'maxlength="300"')
        . field('tags', t('tags'), implode('، ', $post['tags']));
    if ($post['files']) {
        $html .= '<ul class="files">';
        foreach ($post['files'] as $f) {
            $html .= '<li><a href="' . e(url("file/post/{$post['id']}/{$f['id']}")) . '" dir="auto">📎 ' . e($f['name']) . '</a> ' . check('remove[]', t('remove'), false, $f['id']) . '</li>';
        }
        $html .= '</ul>';
    }
    $html .= file_input() . '<div class="checks">' . check('published', t('publish'), $post['published']) . check('comments', t('allow_comments'), $post['comments'])
        . check('pinned', t('pin'), $post['pinned']) . check('cover', t('use_cover'), $post['cover']) . '</div>'
        . '<div class="actions">' . button(t('save')) . button(t('preview'), 'name="action" value="preview" formtarget="_blank" class="ghost"')
        . ($post['id'] !== '' ? link_to("post/{$post['id']}", t('view'), 'button ghost') : '') . '</div></form>';
    if ($post['id'] !== '') {
        $html .= form_open('class="danger-zone"') . '<input type="hidden" name="action" value="delete">' . check('sure', t('sure')) . button(t('delete'), 'class="danger"') . '</form>';
    }
    return $html;
}

function view_preview(array $post): string
{
    // New, not yet saved files are not uploaded by a preview.
    return '<p class="notice">' . e(t('preview_note')) . '</p><article class="content"><h1 dir="auto">' . e($post['title']) . '</h1>'
        . markdown($post['body'], $post['id'], $post['files']) . tag_list($post['tags']) . '</article>';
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
    return form_open('class="card" data-guard') . area('body', t('about'), $body, 14, md_attrs('about')) . markdown_hint() . button(t('save')) . '</form>';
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
        . button(t('save')) . '</form>'
        . '<h2>' . e(t('backup')) . '</h2>' . (class_exists('ZipArchive')
            ? form_open('class="card narrow"') . '<input type="hidden" name="action" value="backup"><p class="hint">' . e(t('backup_hint')) . '</p>' . button(t('download_backup')) . '</form>'
            : '<p class="muted">' . e(t('backup_manual')) . '</p>');
}

/* ── Updates ───────────────────────────────────────────── */

function update_button(string $base, string $action, string $label, string $class = ''): string
{
    return '<form method="post" class="inline" action="' . e(url("$base/update")) . '">' . csrf_field()
        . button($label, 'name="action" value="' . $action . '"' . ($class ? ' class="' . $class . '"' : '')) . '</form>';
}

/** The question on the dashboard: there is a new version, update now? */
function view_update_notice(string $base, array $release): string
{
    if (!empty($_SESSION['update_later'])) {
        return '';
    }
    return '<div class="notice"><p>' . e(sprintf(t('update_ask'), $release['version'])) . '</p><p class="actions">'
        . update_button($base, 'github', t('update_now')) . update_button($base, 'later', t('update_later'), 'ghost')
        . link_to("$base/update", t('update_details')) . '</p></div>';
}

function view_update(string $base, array $status): string
{
    $html = '<p>' . e(t('current_version')) . ': <bdi dir="ltr">' . e(APP_VERSION) . '</bdi></p>';
    if (update_available($status)) {
        $release = $status['release'];
        $html .= '<div class="card"><strong>' . e(sprintf(t('update_ask'), $release['version'])) . '</strong>'
            . ($release['notes'] !== '' ? '<pre dir="auto">' . e($release['notes']) . '</pre>' : '')
            . '<p class="hint">' . e(t('update_safe')) . '</p>' . update_button($base, 'github', t('update_now')) . '</div>';
    } else {
        $html .= '<p class="muted">' . e(t($status['reachable'] ? 'update_latest' : 'update_unreachable')) . '</p>';
    }
    return $html . '<p>' . update_button($base, 'check', t('update_check'), 'ghost') . '</p>'
        . '<h2>' . e(t('update_manual')) . '</h2>' . form_open('class="card" enctype="multipart/form-data"')
        . '<input type="hidden" name="action" value="upload"><p class="hint">' . e(t('update_manual_hint')) . ' <a href="' . PROJECT_URL . '/releases" rel="noopener noreferrer">GitHub Releases</a></p>'
        . '<label>ZIP<input type="file" name="package" accept=".zip" required></label>' . button(t('update_install_file')) . '</form>';
}
