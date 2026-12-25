<?php
defined('BLOG') || exit;

function run_admin(array $p): void
{
    require_once ROOT . '/app/update.php';

    $base = config()['admin_path'];
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');

    if (!is_admin()) {
        admin_login($base);
        return;
    }
    $section = $p[0] ?? '';
    $id = $p[1] ?? '';

    if ($section === '') {
        admin_posts($base);
    } elseif ($section === 'edit') {
        admin_edit($base, $id);
    } elseif ($section === 'comments') {
        admin_comments($base);
    } elseif ($section === 'letters') {
        admin_letters();
    } elseif ($section === 'letter') {
        admin_letter($base, $id);
    } elseif ($section === 'members') {
        admin_members($base);
    } elseif ($section === 'about') {
        admin_about($base);
    } elseif ($section === 'update') {
        admin_update($base);
    } elseif ($section === 'settings') {
        admin_settings($base);
    } else {
        not_found();
    }
}

function admin_login(string $base): void
{
    $error = null;
    if (is_post()) {
        if (!throttle('admin', 8, 900)) {
            $error = 'slow_down';
        } else {
            $passwordOk = password_verify(raw_password('password'), config()['admin_hash']);
            if (hash_equals(config()['admin_user'], input('name', 40)) && $passwordOk) {
                sign_in_admin();
                redirect($base);
            }
            $error = 'bad_login';
        }
    }
    page(t('admin'), view_auth('admin', $error));
}

function admin_posts(string $base): void
{
    $all = array_map('post_fill', db_all('posts'));
    usort($all, function ($a, $b) {
        return $b['created'] <=> $a['created'];
    });
    $pending = 0;
    foreach ($all as $p) {
        $pending += pending_comments($p['id']);
    }
    $stats = [
        'published' => count(array_filter($all, function ($p) {
            return $p['published'];
        })),
        'draft' => count(array_filter($all, function ($p) {
            return !$p['published'];
        })),
        'pending_comments' => $pending,
        'unread_letters' => unread_letters(),
        'members' => count(db_read('users')),
    ];
    $status = query_string_admin('status');
    $query = query_string_admin('q');
    if ($status === 'published' || $status === 'draft') {
        $all = array_filter($all, function ($p) use ($status) {
            return $p['published'] === ($status === 'published');
        });
    }
    $status = update_status();
    $notice = update_available($status) ? view_update_notice($base, $status['release']) : '';
    admin_page(t('posts'), $notice . view_admin_posts($base, search_posts(array_values($all), $query, ''), $stats, $query));
}

function query_string_admin(string $key): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? cut(trim($v), 80) : '';
}

function admin_edit(string $base, string $id): void
{
    $post = $id === 'new'
        ? ['id' => '', 'title' => '', 'body' => '', 'published' => false, 'comments' => true, 'created' => time(), 'published_at' => time(), 'files' => []]
        : find_record('posts', $id);
    if (!$post) {
        not_found();
    }
    $post = post_fill($post);
    $error = null;

    if (is_post() && input('action') === 'delete') {
        if ($post['id'] !== '' && input('sure') === '1') {
            delete_files($post['files']);
            db_delete("comments/{$post['id']}");
            db_delete("posts/{$post['id']}");
            flash('deleted');
            redirect($base);
        }
        flash('tick_sure', 'error');
        redirect("$base/edit/$id");
    }

    if (is_post()) {
        $wasPublished = $post['published'];
        if ($wasPublished) {
            $post['first_published'] = true;
        }
        $post['title'] = input('title', 200);
        $post['body'] = input('body', 100000);
        $post['summary'] = input('summary', 300);
        $post['tags'] = parse_tags(input('tags', 400));
        foreach (['published', 'comments', 'pinned', 'cover'] as $flag) {
            $post[$flag] = input($flag) === '1';
        }
        // The date readers see is the day of first publication, not the day the draft was started.
        if ($post['published'] && !$wasPublished && ($post['id'] === '' || empty($post['first_published']))) {
            $post['published_at'] = time();
        }
        if ($post['published']) {
            $post['first_published'] = true;
        }

        if (input('action') === 'preview') {
            admin_page(t('preview'), view_preview($post));
            return;
        }

        $remove = isset($_POST['remove']) && is_array($_POST['remove']) ? $_POST['remove'] : [];
        $keep = [];
        $drop = [];
        foreach ($post['files'] as $file) {
            if (in_array($file['id'], $remove, true)) {
                $drop[] = $file;
            } else {
                $keep[] = $file;
            }
        }
        if ($post['title'] === '') {
            $error = 'title_required';
        } else {
            [$added, $error] = save_uploads(count($keep));
            if (!$error) {
                delete_files($drop);
                $post['files'] = array_merge($keep, $added);
                $post['id'] = $post['id'] ?: new_id();
                db_write("posts/{$post['id']}", $post);
                flash('saved');
                redirect("$base/edit/{$post['id']}");
            }
        }
    }
    admin_page(t($id === 'new' ? 'new_post' : 'edit_post'), view_editor($base, $post, $error));
}

function admin_comments(string $base): void
{
    if (is_post()) {
        $postId = input('post');
        $commentId = input('comment');
        if (valid_id($postId) && is_file(data_path("comments/$postId"))) {
            $comments = db_read("comments/$postId");
            foreach ($comments as $i => $c) {
                if ($c['id'] !== $commentId) {
                    continue;
                }
                if (input('action') === 'approve') {
                    $comments[$i]['approved'] = true;
                } elseif (input('action') === 'delete') {
                    unset($comments[$i]);
                }
            }
            db_write("comments/$postId", array_values($comments));
            flash('saved');
            if (input('from') === 'post') {
                redirect("post/$postId");
            }
        }
        redirect("$base/comments");
    }
    $rows = [];
    foreach (db_all('posts') as $post) {
        foreach (db_read("comments/{$post['id']}") as $c) {
            $rows[] = $c + ['post' => $post];
        }
    }
    usort($rows, function ($a, $b) {
        return [$a['approved'], $b['created']] <=> [$b['approved'], $a['created']];
    });
    admin_page(t('comments'), view_admin_comments($base, $rows));
}

function admin_letters(): void
{
    admin_page(t('letters'), view_letters(db_all('letters'), true));
}

function admin_letter(string $base, string $id): void
{
    $letter = find_record('letters', $id);
    if (!$letter) {
        not_found();
    }
    if (is_post()) {
        if (input('action') === 'delete') {
            if (input('sure') !== '1') {
                flash('tick_sure', 'error');
                redirect("$base/letter/$id");
            }
            foreach ($letter['messages'] as $m) {
                delete_files($m['files']);
            }
            db_delete("letters/$id");
            flash('deleted');
            redirect("$base/letters");
        }
        reply_to_letter($letter, 'admin');
        redirect("$base/letter/$id");
    }
    if ($letter['unread_admin']) {
        db_lock();
        $letter = find_record('letters', $id);
        $letter['unread_admin'] = false;
        db_write("letters/$id", $letter);
    }
    admin_page($letter['subject'], view_letter($letter, "$base/letter/$id", true));
}

function admin_members(string $base): void
{
    $users = db_read('users');
    if (is_post()) {
        $uid = input('user');
        $action = input('action');
        if (isset($users[$uid])) {
            if ($action === 'block') {
                $users[$uid]['blocked'] = !$users[$uid]['blocked'];
                flash('saved');
            } elseif ($action === 'password') {
                if (password_ok(raw_password('new_password'))) {
                    $users[$uid]['hash'] = password_hash(raw_password('new_password'), PASSWORD_DEFAULT);
                    flash('saved');
                } else {
                    flash('bad_password', 'error');
                }
            } elseif ($action === 'delete' && input('sure') === '1') {
                unset($users[$uid]);
                flash('deleted');
            } elseif ($action === 'delete') {
                flash('tick_sure', 'error');
            }
            db_write('users', $users);
        }
        redirect("$base/members");
    }
    admin_page(t('members'), view_members($base, $users));
}

function admin_about(string $base): void
{
    if (is_post()) {
        db_write('about', ['body' => input('body', 50000)]);
        flash('saved');
        redirect("$base/about");
    }
    admin_page(t('about'), view_about_form(db_read('about', ['body' => ''])['body']));
}

function admin_update(string $base): void
{
    if (is_post()) {
        $action = input('action');
        if ($action === 'check') {
            update_status(true);
            redirect("$base/update");
        }
        if ($action === 'later') {
            $_SESSION['update_later'] = true;
            redirect($base);
        }
        if ($action === 'github') {
            [$version, $error] = update_from_github();
        } elseif ($action === 'upload') {
            $f = $_FILES['package'] ?? null;
            if ($f && $f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name'])) {
                [$version, $error] = install_package($f['tmp_name']);
            } else {
                [$version, $error] = [null, 'upload_failed'];
            }
        } else {
            not_found();
        }
        if ($error) {
            flash($error, 'error');
        } else {
            unset($_SESSION['update']);
            flash('updated');
        }
        redirect("$base/update");
    }
    admin_page(t('update'), view_update($base, update_status()));
}

function admin_settings(string $base): void
{
    $config = config();
    if (is_post() && input('action') === 'backup') {
        send_backup();
    }
    if (is_post() && input('action') === 'password') {
        $new = raw_password('new_password');
        if (!password_verify(raw_password('current'), $config['admin_hash'])) {
            flash('bad_current', 'error');
        } elseif (!password_ok($new)) {
            flash('bad_password', 'error');
        } else {
            $config['admin_hash'] = password_hash($new, PASSWORD_DEFAULT);
            db_write('config', $config);
            config(true);
            sign_in_admin();
            flash('saved');
        }
        redirect("$base/settings");
    }
    if (is_post()) {
        $config['title'] = input('title', 80) ?: $config['title'];
        $config['tagline'] = input('tagline', 160);
        $config['footer'] = input('footer', 500);
        [$logo, $logoError] = save_uploads();
        if (!$logoError && $logo && !in_array($logo[0]['ext'], INLINE_EXT, true)) {
            delete_files($logo);
            [$logo, $logoError] = [[], 'bad_type'];
        }
        if ($logoError) {
            flash($logoError, 'error');
        } elseif ($logo || input('remove_logo') === '1') {
            delete_files(array_filter([$config['logo'] ?? null]));
            $config['logo'] = $logo[0] ?? null;
            delete_files(array_slice($logo, 1));
        }
        $config['author'] = input('author', 40) ?: $config['author'];
        $config['email'] = input('email', 120);
        $config['lang'] = input('lang') === 'en' ? 'en' : 'fa';
        if (in_array(input('timezone', 60), timezone_identifiers_list(), true)) {
            $config['timezone'] = input('timezone', 60);
        }
        if (preg_match('/^#[0-9a-fA-F]{6}$/', input('accent'))) {
            $config['accent'] = input('accent');
        }
        $config['css'] = input('css', 20000);
        $config['registration'] = input('registration') === '1';
        $config['moderation'] = input('moderation') === '1';
        $config['max_mb'] = max(1, min(200, (int) input('max_mb')));
        db_write('config', $config);
        flash('saved');
        redirect("$base/settings");
    }
    admin_page(t('settings'), view_settings($config) . view_password_form('admin'));
}

/** Zip of the data folder. It holds password hashes and private letters, so it is POST-only and admin-only. */
function send_backup(): void
{
    if (!class_exists('ZipArchive')) {
        not_found();
    }
    // Built outside the web folder when the host allows it, and removed even if the download is cancelled.
    $tmp = @is_writable(sys_get_temp_dir())
        ? sys_get_temp_dir() . '/weblog-' . bin2hex(random_bytes(12)) . '.zip'
        : DATA . '/backup-' . bin2hex(random_bytes(12)) . '.zip';
    register_shutdown_function(function () use ($tmp) {
        @unlink($tmp);
    });
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        fail(500, 'Cannot create the backup.');
    }
    foreach (['', 'posts/', 'comments/', 'letters/', 'files/'] as $dir) {
        foreach (glob(DATA . '/' . $dir . '*.php') ?: [] as $file) {
            $name = $dir . basename($file);
            if (!in_array($name, ['lock.php', 'rate.php'], true) && strpos($name, 'backup-') !== 0) {
                $zip->addFile($file, 'data/' . $name);
            }
        }
    }
    $zip->addFile(DATA . '/.htaccess', 'data/.htaccess');
    $zip->close();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="weblog-backup-' . date('Y-m-d') . '.zip"');
    header('Content-Length: ' . filesize($tmp));
    while (ob_get_level()) {
        ob_end_clean();
    }
    readfile($tmp);
    exit;
}
