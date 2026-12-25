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
    } elseif ($route === 'archive') {
        show_archive();
    } elseif ($route === 'feed') {
        show_feed();
    } elseif ($route === 'theme' && is_post()) {
        switch_theme();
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
    return post_fill($post);
}

function query_string(string $key): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? cut(trim($v), 80) : '';
}

function show_home(): void
{
    $query = query_string('q');
    $tag = query_string('tag');
    $posts = search_posts(published_posts(), $query, $tag);
    $pages = max(1, (int) ceil(count($posts) / 10));
    $current = min($pages, max(1, (int) query_string('page')));
    page('', view_home(array_slice($posts, ($current - 1) * 10, 10), $current, $pages, $query, $tag, count($posts)));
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
    $byDate = published_posts();
    usort($byDate, function ($a, $b) {
        return $b['published_at'] <=> $a['published_at'];
    });
    $newer = $older = null;
    foreach ($byDate as $i => $p) {
        if ($p['id'] === $id) {
            $newer = $byDate[$i - 1] ?? null;
            $older = $byDate[$i + 1] ?? null;
        }
    }
    $cover = cover_of($post);
    page($post['title'], view_post($post, $comments, $newer, $older), '', [
        'description' => excerpt($post, 160),
        'image' => $cover ? absolute_url("file/post/$id/{$cover['id']}") : '',
    ]);
}

function show_archive(): void
{
    $posts = published_posts();
    usort($posts, function ($a, $b) {
        return $b['published_at'] <=> $a['published_at'];
    });
    page(t('archive'), view_archive($posts));
}

function show_feed(): void
{
    $posts = published_posts();
    usort($posts, function ($a, $b) {
        return $b['published_at'] <=> $a['published_at'];
    });
    $x = function (string $s): string {
        return htmlspecialchars(preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    };
    header('Content-Type: application/rss+xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>' . $x(config()['title']) . '</title><link>'
        . $x(absolute_url()) . '</link><description>' . $x(config()['tagline'] ?: config()['title']) . '</description>';
    foreach (array_slice($posts, 0, 20) as $p) {
        $link = $x(absolute_url("post/{$p['id']}"));
        echo '<item><title>' . $x($p['title']) . "</title><link>$link</link><guid>$link</guid><pubDate>" . date(DATE_RSS, $p['published_at'])
            . '</pubDate><description>' . $x(excerpt($p, 400)) . '</description></item>';
    }
    echo '</channel></rss>';
}

function switch_theme(): void
{
    $next = ['auto' => 'light', 'light' => 'dark', 'dark' => 'auto'][theme()];
    setcookie('theme', $next, ['expires' => time() + 31536000, 'path' => base_path(), 'samesite' => 'Lax', 'secure' => is_https(), 'httponly' => true]);
    $back = input('back', 500);
    // Only ever return to a page of this blog.
    $safe = strpos($back, base_path()) === 0 && substr($back, 0, 2) !== '//' && !preg_match('/[\\\x00-\x1F]/', $back);
    header('Location: ' . ($safe ? $back : url()), true, 303);
    exit;
}

function add_comment(array $post): void
{
    $id = $post['id'];
    $user = is_admin() ? ['id' => 'admin'] : require_member();
    $body = input('body', 3000);
    if (!$post['comments'] || $body === '') {
        flash('fill_all', 'error');
    } elseif (!is_admin() && !throttle('comment', 10, 600)) {
        keep_input();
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
            keep_input();
            flash('slow_down', 'error');
        } else {
            [$files, $error] = save_uploads();
            if ($error) {
                keep_input();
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
