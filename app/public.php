<?php
defined('BLOG') || exit;

function run_public(array $p): void
{
    $route = $p[0];
    if ($route === '') {
        show_home();
    } elseif ($route === 'post' && count($p) === 2) {
        show_post($p[1]);
    } elseif ($route === 'file' && count($p) === 4) {
        serve_file($p[1], $p[2], $p[3]);
    } elseif ($route === 'logo' && !empty(config()['logo'])) {
        send_file([config()['logo']], config()['logo']['id']);
    } elseif ($route === 'about') {
        page(t('about'), '<article class="content">' . markdown(db_read('about', ['body' => ''])['body']) . '</article>');
    } elseif ($route === 'register') {
        do_register();
    } elseif ($route === 'login') {
        do_login();
    } elseif ($route === 'logout' && is_post()) {
        $_SESSION = [];
        session_regenerate_id(true);
        redirect();
    } elseif ($route === 'letters') {
        show_letters();
    } elseif ($route === 'letter' && count($p) === 2) {
        show_letter($p[1]);
    } elseif ($route === 'account') {
        show_account();
    } else {
        not_found();
    }
}

function require_member(): array
{
    $user = member();
    if (!$user) {
        flash('login_first', 'error');
        redirect('login');
    }
    return $user;
}

function published_post(string $id): array
{
    $post = find_record('posts', $id);
    if (!$post || (!$post['published'] && !is_admin())) {
        not_found();
    }
    return $post;
}

function show_home(): void
{
    $posts = array_values(array_filter(db_all('posts'), function ($p) {
        return $p['published'];
    }));
    usort($posts, function ($a, $b) {
        return $b['created'] <=> $a['created'];
    });
    $pages = max(1, (int) ceil(count($posts) / 10));
    $current = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
    page('', view_home(array_slice($posts, ($current - 1) * 10, 10), $current, $pages));
}

function show_post(string $id): void
{
    $post = published_post($id);
    if (is_post()) {
        add_comment($post);
    }
    $comments = array_values(array_filter(db_read("comments/$id"), function ($c) {
        return $c['approved'] || is_admin() || ($c['by'] === (member()['id'] ?? null));
    }));
    page($post['title'], view_post($post, $comments));
}

function add_comment(array $post): void
{
    $id = $post['id'];
    $user = is_admin() ? ['id' => 'admin'] : require_member();
    $body = input('body', 3000);
    if (!$post['comments'] || $body === '') {
        flash('fill_all', 'error');
    } elseif (!is_admin() && !throttle('comment', 10, 600)) {
        flash('slow_down', 'error');
    } else {
        $comments = db_read("comments/$id");
        $approved = is_admin() || !config()['moderation'];
        $comments[] = ['id' => new_id(), 'by' => $user['id'], 'body' => $body, 'created' => time(), 'approved' => $approved];
        db_write("comments/$id", $comments);
        if (!is_admin()) {
            notify_admin(t('new_comment'), $post['title']);
        }
        flash($approved ? 'comment_added' : 'comment_pending');
    }
    redirect("post/$id");
}

/** Post files follow the post's visibility; letter files are for their writer and the admin only. */
function serve_file(string $kind, string $owner, string $file): void
{
    if ($kind === 'post') {
        send_file(published_post($owner)['files'], $file);
    }
    if ($kind === 'letter') {
        $letter = readable_letter($owner);
        foreach ($letter['messages'] as $message) {
            foreach ($message['files'] as $meta) {
                if ($meta['id'] === $file) {
                    send_file([$meta], $file);
                }
            }
        }
    }
    not_found();
}

/** Same 404 for "missing" and "not yours", so letter ids reveal nothing. */
function readable_letter(string $id): array
{
    $letter = find_record('letters', $id);
    if (!$letter || (!is_admin() && $letter['member'] !== (member()['id'] ?? null))) {
        not_found();
    }
    return $letter;
}

function do_register(): void
{
    if (!config()['registration']) {
        not_found();
    }
    $error = null;
    if (is_post()) {
        $name = input('name', 40);
        $password = raw_password('password');
        $users = db_read('users');
        $taken = strcasecmp($name, config()['admin_user']) === 0 || strcasecmp($name, config()['author']) === 0;
        foreach ($users as $u) {
            $taken = $taken || strcasecmp($name, $u['name']) === 0;
        }
        if (input('website') !== '') { // honeypot
            redirect();
        } elseif (!throttle('register', 5, 3600)) {
            $error = 'slow_down';
        } elseif (length($name) < 3 || preg_match('/[\x00-\x1F<>]/', $name)) {
            $error = 'bad_name';
        } elseif ($taken) {
            $error = 'name_taken';
        } elseif (!password_ok($password)) {
            $error = 'bad_password';
        } elseif (count($users) >= 5000) {
            $error = 'slow_down';
        } else {
            $user = ['id' => new_id(), 'name' => $name, 'hash' => password_hash($password, PASSWORD_DEFAULT), 'created' => time(), 'blocked' => false];
            $users[$user['id']] = $user;
            db_write('users', $users);
            sign_in_member($user);
            flash('welcome_member');
            redirect('letters');
        }
    }
    page(t('register'), view_auth('register', $error));
}

function do_login(): void
{
    $error = null;
    if (is_post()) {
        $name = input('name', 40);
        $password = raw_password('password');
        if (!throttle('login', 10, 900)) {
            $error = 'slow_down';
        } else {
            foreach (db_read('users') as $user) {
                if (strcasecmp($name, $user['name']) === 0 && empty($user['blocked']) && password_verify($password, $user['hash'])) {
                    sign_in_member($user);
                    redirect('letters');
                }
            }
            $error = 'bad_login';
        }
    }
    page(t('login'), view_auth('login', $error));
}

function show_letters(): void
{
    $user = require_member();
    if (is_post()) {
        $subject = input('subject', 150);
        $body = input('body', 10000);
        if ($subject === '' || $body === '') {
            flash('fill_all', 'error');
        } elseif (!throttle('letter', 10, 3600)) {
            flash('slow_down', 'error');
        } else {
            [$files, $error] = save_uploads();
            if ($error) {
                flash($error, 'error');
            } else {
                $id = new_id();
                db_write("letters/$id", [
                    'id' => $id, 'member' => $user['id'], 'subject' => $subject, 'created' => time(), 'updated' => time(),
                    'unread_admin' => true, 'unread_member' => false,
                    'messages' => [['by' => $user['id'], 'body' => $body, 'created' => time(), 'files' => $files]],
                ]);
                notify_admin(t('new_letter'), $subject);
                flash('letter_sent');
                redirect("letter/$id");
            }
        }
        redirect('letters');
    }
    $mine = array_filter(db_all('letters'), function ($l) use ($user) {
        return $l['member'] === $user['id'];
    });
    page(t('my_letters'), view_letters($mine));
}

function show_letter(string $id): void
{
    if (!is_admin()) {
        require_member();
    }
    $letter = readable_letter($id);
    if (is_admin()) {
        redirect(config()['admin_path'] . "/letter/$id");
    }
    if (is_post()) {
        reply_to_letter($letter, member()['id']);
        redirect("letter/$id");
    }
    if ($letter['unread_member']) {
        db_lock();
        $letter = readable_letter($id);
        $letter['unread_member'] = false;
        db_write("letters/$id", $letter);
    }
    page($letter['subject'], view_letter($letter, "letter/$id"));
}

function show_account(): void
{
    $user = require_member();
    if (is_post()) {
        $new = raw_password('new_password');
        if (!throttle('account', 10, 900)) {
            flash('slow_down', 'error');
        } elseif (!password_verify(raw_password('current'), $user['hash'])) {
            flash('bad_current', 'error');
        } elseif (!password_ok($new)) {
            flash('bad_password', 'error');
        } else {
            $users = db_read('users');
            $users[$user['id']]['hash'] = password_hash($new, PASSWORD_DEFAULT);
            db_write('users', $users);
            sign_in_member($users[$user['id']]);
            flash('saved');
        }
        redirect('account');
    }
    page(t('account'), view_password_form('account'));
}
