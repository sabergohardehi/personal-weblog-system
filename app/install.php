<?php
defined('BLOG') || exit;

function install_problems(): array
{
    $problems = [];
    foreach (['json', 'session'] as $ext) {
        if (!extension_loaded($ext)) {
            $problems[] = "PHP extension missing: $ext";
        }
    }
    $probe = DATA . '/probe.php';
    if (!is_dir(DATA)) {
        @mkdir(DATA, 0755, true);
    }
    if (@file_put_contents($probe, GUARD) === false) {
        $problems[] = 'data/ is not writable (chmod 755 or 775)';
    } else {
        @unlink($probe);
    }
    return $problems;
}

function run_install(): void
{
    $problems = install_problems();
    $error = null;

    if (is_post() && !$problems) {
        check_csrf();
        db_lock();
        config(true);
        if (installed()) {
            redirect();
        }
        if (input('step') === 'confirm') {
            confirm_install();
            return;
        }
        $error = start_install();
        if ($error === null) {
            return;
        }
    }

    page(t('install_title'), view_install_form($problems, $error));
}

/** Creates a pending configuration and shows the secrets file. The site stays closed until confirmed. */
function start_install(): ?string
{
    $title = input('title', 80);
    $user = input('username', 40);
    $password = raw_password('password');
    $email = input('email', 120);
    $timezone = input('timezone', 60);

    if ($title === '' || $user === '') {
        return 'fill_all';
    }
    if (!password_ok($password)) {
        return 'bad_password';
    }
    if ($password !== raw_password('password2')) {
        return 'password_mismatch';
    }
    if ($email !== '' && !preg_match('/^[^\s@<>,;]+@[^\s@<>,;]+\.[^\s@<>,;]+$/', $email)) {
        return 'bad_email';
    }
    if (!in_array($timezone, timezone_identifiers_list(), true)) {
        $timezone = 'Asia/Tehran';
    }

    $adminPath = 'panel-' . bin2hex(random_bytes(8));
    $code = strtoupper(bin2hex(random_bytes(4)));

    db_write('config', [
        'installed' => false,
        'title' => $title,
        'tagline' => input('tagline', 160),
        'author' => $user,
        'admin_user' => $user,
        'admin_hash' => password_hash($password, PASSWORD_DEFAULT),
        'admin_path' => $adminPath,
        'app_secret' => bin2hex(random_bytes(32)),
        'confirm_hash' => hash('sha256', $code),
        'email' => $email,
        'lang' => lang(),
        'timezone' => $timezone,
        'accent' => '#0f766e',
        'css' => '',
        'registration' => true,
        'moderation' => true,
        'max_mb' => 8,
    ]);

    $secrets = implode("\r\n", [
        t('secrets_header'),
        str_repeat('=', 40),
        t('secrets_site') . ': ' . absolute_url(),
        t('secrets_admin_url') . ': ' . absolute_url($adminPath),
        t('username') . ': ' . $user,
        t('password') . ': ' . $password,
        t('confirm_code') . ': ' . $code,
        str_repeat('=', 40),
        t('secrets_footer'),
        '',
    ]);
    page(t('secrets_title'), view_secrets($secrets, null));
    return null;
}

function confirm_install(): void
{
    $config = config();
    $secrets = input('secrets', 4000);
    if (empty($config['confirm_hash'])) {
        redirect();
    }
    if (!throttle('confirm', 15, 900)) {
        fail(429, t('slow_down'));
    }
    $code = strtoupper(input('code', 20));
    if (!hash_equals($config['confirm_hash'], hash('sha256', $code))) {
        page(t('secrets_title'), view_secrets($secrets, 'bad_code'));
        return;
    }
    unset($config['confirm_hash']);
    $config['installed'] = true;
    db_write('config', $config);
    config(true);
    date_default_timezone_set($config['timezone']);

    if (!db_all('posts')) {
        $id = new_id();
        db_write("posts/$id", [
            'id' => $id, 'title' => t('welcome_title'), 'body' => t('welcome_body'),
            'published' => true, 'comments' => true, 'created' => time(), 'files' => [],
        ]);
    }
    notify_admin(t('installed_done'), $config['title'] . ' — ' . t('installed_mail'));
    sign_in_admin();
    flash('installed_done');
    redirect($config['admin_path']);
}
