<?php
defined('BLOG') || exit;

/* Every data file starts with this, so no web server can leak it: PHP answers 404 and stops. */
const GUARD = "<?php http_response_code(404); exit; __halt_compiler();\n";
const DATA = ROOT . '/data';

const ALLOWED_EXT = [
    'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
    'pdf' => 'application/pdf', 'txt' => 'text/plain', 'md' => 'text/plain',
    'zip' => 'application/zip', 'rar' => 'application/vnd.rar', '7z' => 'application/x-7z-compressed',
    'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'ppt' => 'application/vnd.ms-powerpoint', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'odt' => 'application/vnd.oasis.opendocument.text',
    'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'm4a' => 'audio/mp4', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
];
const INLINE_EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
const MAX_FILES = 5;
// Where this blog's code and updates come from. A fork only needs to change this line.
const REPO = 'sabergohardehi/personal-weblog-system';
const PROJECT_URL = 'https://github.com/' . REPO;

/* ── Storage ───────────────────────────────────────────── */

function data_path(string $name): string
{
    return DATA . '/' . $name . '.php';
}

function db_read(string $name, $default = [])
{
    $file = data_path($name);
    if (!is_file($file)) {
        return $default;
    }
    $raw = file_get_contents($file);
    $value = $raw === false ? null : json_decode(substr($raw, strlen(GUARD)), true);
    if ($value === null) {
        // Fail closed: a damaged file must never look like an empty one (that would reopen the installer).
        fail(500, 'Damaged data file: ' . $name);
    }
    return $value;
}

function ensure_dir(string $dir): void
{
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        fail(500, 'Cannot create a folder inside data/. Check its permissions.');
    }
}

/** Atomic write: temp file (also guarded) then rename. */
function db_write(string $name, $value): void
{
    $file = data_path($name);
    ensure_dir(dirname($file));
    $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.php';
    if (file_put_contents($tmp, GUARD . $json) === false) {
        fail(500, 'Cannot write to data/. Check its permissions.');
    }
    if (!@rename($tmp, $file)) {
        usleep(100000); // Windows: a reader may still hold the file
        if (!rename($tmp, $file)) {
            @unlink($tmp);
            fail(500, 'Cannot save data.');
        }
    }
}

function db_delete(string $name): void
{
    @unlink(data_path($name));
}

/** @return array records of a folder, newest first */
function db_all(string $dir): array
{
    $items = [];
    foreach (glob(DATA . '/' . $dir . '/*.php') ?: [] as $file) {
        $id = basename($file, '.php');
        if (valid_id($id)) {
            $items[] = db_read($dir . '/' . $id);
        }
    }
    usort($items, function ($a, $b) {
        return ($b['updated'] ?? $b['created']) <=> ($a['updated'] ?? $a['created']);
    });
    return $items;
}

/** One exclusive lock for every state-changing request; released when the script ends. */
function db_lock(): void
{
    static $handle = null;
    if ($handle === null) {
        ensure_dir(DATA);
        $handle = fopen(DATA . '/lock.php', 'c');
        if (!$handle || !flock($handle, LOCK_EX)) {
            fail(500, 'Cannot lock data/.');
        }
        if (filesize(DATA . '/lock.php') === 0) {
            fwrite($handle, GUARD);
            fflush($handle);
        }
    }
}

function new_id(): string
{
    return bin2hex(random_bytes(8));
}

function valid_id($id): bool
{
    return is_string($id) && preg_match('/^[a-f0-9]{16}$/', $id) === 1;
}

function find_record(string $dir, $id): ?array
{
    return valid_id($id) && is_file(data_path("$dir/$id")) ? db_read("$dir/$id") : null;
}

/* ── Request helpers ───────────────────────────────────── */

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

/** Trimmed, length-limited string input. Arrays are treated as empty. */
function input(string $key, int $max = 200): string
{
    $v = $_POST[$key] ?? '';
    if (!is_string($v)) {
        return '';
    }
    $v = trim(str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $v));
    return cut($v, $max);
}

function cut(string $s, int $max): string
{
    if (strlen($s) <= $max) {
        return $s;
    }
    return preg_match('/^.{0,' . min($max, 65535) . '}/su', $s, $m) ? $m[0] : '';
}

function length(string $s): int
{
    return (int) preg_match_all('/./su', $s);
}

function url(string $route = '', array $query = []): string
{
    if ($route !== '') {
        $query = ['r' => $route] + $query;
    }
    $qs = http_build_query($query, '', '&');
    return base_path() . ($qs === '' ? '' : '?' . str_replace('%2F', '/', $qs));
}

/** Works at a domain root and in any sub-folder. */
function base_path(): string
{
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    return rtrim($dir, '/') . '/';
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function absolute_url(string $route = ''): string
{
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    return (is_https() ? 'https://' : 'http://') . $host . url($route);
}

function redirect(string $route = '', array $query = []): void
{
    header('Location: ' . url($route, $query), true, 303);
    exit;
}

function flash(string $key, string $type = 'ok'): void
{
    $_SESSION['flash'][] = [$type, $key];
}

function fail(int $code, string $message): void
{
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>' . $code . '</title><p dir="auto">' . e($message) . '</p>'
        . '<p><small><a href="' . PROJECT_URL . '" rel="noopener noreferrer">personal-weblog-system</a></small></p>';
    exit;
}

/* ── Security ──────────────────────────────────────────── */

function security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin'); // keeps the secret admin address out of other sites' logs
    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
}

function start_session(): void
{
    session_name('wl_' . substr(md5(ROOT), 0, 10));
    session_set_cookie_params([
        'lifetime' => 0, 'path' => base_path(), 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    // Own folder and lifetime: shared hosts often expire sessions after 24 minutes, losing long drafts.
    $dir = DATA . '/sessions';
    if ((is_dir($dir) || @mkdir($dir, 0700, true)) && is_writable($dir)) {
        session_save_path($dir);
        ini_set('session.gc_maxlifetime', '28800');
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
    }
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">';
}

function check_csrf(): void
{
    // PHP silently empties $_POST when a request is larger than post_max_size.
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        fail(413, t('too_large'));
    }
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        fail(403, t('bad_token'));
    }
}

/** Allows $max attempts per IP in $window seconds. Call only while holding db_lock(). */
function throttle(string $action, int $max, int $window): bool
{
    $key = $action . ':' . hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . (config()['app_secret'] ?? ''));
    $now = time();
    $all = db_read('rate');
    foreach ($all as $k => $entry) {
        if ($entry['until'] < $now) {
            unset($all[$k]);
        }
    }
    $entry = $all[$key] ?? ['n' => 0, 'until' => $now + $window];
    $entry['n']++;
    $all[$key] = $entry;
    db_write('rate', $all);
    return $entry['n'] <= $max;
}

function password_ok(string $password): bool
{
    // 72 bytes is bcrypt's limit; longer input would be silently ignored.
    return length($password) >= 8 && strlen($password) <= 72;
}

function raw_password(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? $v : '';
}

/* ── Accounts ──────────────────────────────────────────── */

function config(bool $reload = false): array
{
    static $config = null;
    if ($config === null || $reload) {
        $config = db_read('config');
    }
    return $config;
}

function installed(): bool
{
    return !empty(config()['installed']);
}

function is_admin(): bool
{
    $hash = config()['admin_hash'] ?? '';
    // Tied to the hash, so changing the password signs out every other session.
    return $hash !== '' && hash_equals(hash('sha256', $hash), (string) ($_SESSION['admin'] ?? ''));
}

function sign_in_admin(): void
{
    session_regenerate_id(true);
    unset($_SESSION['uid']);
    $_SESSION['admin'] = hash('sha256', config()['admin_hash']);
}

function member(): ?array
{
    $uid = $_SESSION['uid'] ?? '';
    if (!valid_id($uid)) {
        return null;
    }
    $user = db_read('users')[$uid] ?? null;
    if (!$user || !empty($user['blocked']) || !hash_equals(hash('sha256', $user['hash']), (string) ($_SESSION['pw'] ?? ''))) {
        return null;
    }
    return $user;
}

function sign_in_member(array $user): void
{
    session_regenerate_id(true);
    unset($_SESSION['admin']);
    $_SESSION['uid'] = $user['id'];
    $_SESSION['pw'] = hash('sha256', $user['hash']);
}

function member_name($uid): string
{
    if ($uid === 'admin') {
        return config()['author'];
    }
    return db_read('users')[$uid]['name'] ?? t('deleted_member');
}

/* ── Attachments ───────────────────────────────────────── */

function ini_bytes(string $key): int
{
    $v = trim((string) ini_get($key));
    $n = (int) $v;
    $unit = strtolower(substr($v, -1));
    $mult = ['g' => 1073741824, 'm' => 1048576, 'k' => 1024];
    return $n * ($mult[$unit] ?? 1);
}

/** Effective per-file limit: the admin's setting, capped by the host's PHP limits. */
function max_upload(): int
{
    $limits = [(config()['max_mb'] ?? 8) * 1048576, ini_bytes('upload_max_filesize')];
    if (ini_bytes('post_max_size') > 0) {
        $limits[] = ini_bytes('post_max_size');
    }
    return (int) min(array_filter($limits));
}

/**
 * Validates and stores the files of <input name="files[]">.
 * Returns [metadata list, error key]. Nothing is kept when there is an error.
 */
function save_uploads(int $already = 0): array
{
    $f = $_FILES['files'] ?? null;
    if (!$f || !is_array($f['name'])) {
        return [[], null];
    }
    $pending = [];
    foreach ($f['name'] as $i => $name) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if (in_array($f['error'][$i], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'][$i] > max_upload()) {
            return [[], 'too_large'];
        }
        if ($f['error'][$i] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'][$i])) {
            return [[], 'upload_failed'];
        }
        $name = preg_replace('/[\x00-\x1F\x7F\/\\"()]+/', '_', (string) $name);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(ALLOWED_EXT[$ext])) {
            return [[], 'bad_type'];
        }
        $title = cut(substr($name, 0, -strlen($ext) - 1), 100);
        $pending[] = [$f['tmp_name'][$i], ['id' => new_id(), 'name' => ($title ?: 'file') . '.' . $ext, 'ext' => $ext, 'size' => (int) $f['size'][$i]]];
    }
    if ($already + count($pending) > MAX_FILES) {
        return [[], 'too_many_files'];
    }
    ensure_dir(DATA . '/files');
    $saved = [];
    foreach ($pending as [$tmp, $meta]) {
        $in = fopen($tmp, 'rb');
        $out = fopen(data_path('files/' . $meta['id']), 'wb');
        $ok = $in && $out && fwrite($out, GUARD) !== false && stream_copy_to_stream($in, $out) === $meta['size'];
        $in && fclose($in);
        $out && fclose($out);
        if (!$ok) {
            delete_files(array_merge($saved, [$meta]));
            return [[], 'upload_failed'];
        }
        $saved[] = $meta;
    }
    return [$saved, null];
}

function delete_files(array $files): void
{
    foreach ($files as $file) {
        db_delete('files/' . $file['id']);
    }
}

function send_file(array $files, string $id): void
{
    foreach ($files as $meta) {
        if ($meta['id'] !== $id || !is_file($path = data_path("files/$id"))) {
            continue;
        }
        $inline = in_array($meta['ext'], INLINE_EXT, true);
        header('Content-Type: ' . ($inline ? ALLOWED_EXT[$meta['ext']] : 'application/octet-stream'));
        header('Content-Length: ' . (filesize($path) - strlen(GUARD)));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($meta['name']));
        header('Cache-Control: private, max-age=3600');
        session_write_close();
        while (ob_get_level()) {
            ob_end_clean();
        }
        $h = fopen($path, 'rb');
        fseek($h, strlen(GUARD));
        fpassthru($h);
        exit;
    }
    not_found();
}

function reply_to_letter(array $letter, string $by): void
{
    $body = input('body', 10000);
    if ($body === '') {
        flash('fill_all', 'error');
        return;
    }
    if ($by !== 'admin' && !throttle('letter', 10, 3600)) {
        keep_input();
        flash('slow_down', 'error');
        return;
    }
    [$files, $error] = save_uploads();
    if ($error) {
        keep_input();
        flash($error, 'error');
        return;
    }
    $letter['messages'][] = ['by' => $by, 'body' => $body, 'created' => time(), 'files' => $files];
    $letter['updated'] = time();
    $letter[$by === 'admin' ? 'unread_member' : 'unread_admin'] = true;
    db_write('letters/' . $letter['id'], $letter);
    if ($by !== 'admin') {
        notify_admin(t('new_letter'), $letter['subject']);
    }
    flash('letter_sent');
}

/* ── Text and dates ────────────────────────────────────── */

/** Small, safe Markdown subset. Input is escaped first; only our own tags are produced. */
function markdown(string $text, string $postId = '', array $files = []): string
{
    $text = str_replace(["\r", "\x01"], '', $text);
    $html = '';
    $para = [];
    $list = null;
    $code = null;

    $inline = function (string $s) use ($postId, $files): string {
        $keep = [];
        $hold = function (string $h) use (&$keep): string {
            $keep[] = $h;
            return "\x01" . (count($keep) - 1) . "\x01";
        };
        $s = preg_replace_callback('/`([^`]+)`/', function ($m) use ($hold) {
            return $hold('<code>' . e($m[1]) . '</code>');
        }, $s);
        // ![alt](file:name.jpg) shows an attached image inside the text
        $s = preg_replace_callback('/!\[([^\]]*)\]\(file:([^)]+)\)/', function ($m) use ($hold, $postId, $files) {
            foreach ($files as $f) {
                if ($f['name'] === trim($m[2]) && in_array($f['ext'], INLINE_EXT, true)) {
                    return $hold('<img loading="lazy" src="' . e(url("file/post/$postId/{$f['id']}")) . '" alt="' . e($m[1]) . '">');
                }
            }
            return $m[0];
        }, $s);
        $s = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/', function ($m) use ($hold) {
            return $hold('<a href="' . e($m[2]) . '" rel="noopener noreferrer">' . e($m[1]) . '</a>');
        }, $s);
        $s = e($s);
        $s = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $s);
        $s = preg_replace('/(?<![\*\w])\*([^\*]+)\*(?![\*\w])/u', '<em>$1</em>', $s);
        return preg_replace_callback('/\x01(\d+)\x01/', function ($m) use (&$keep) {
            return $keep[(int) $m[1]] ?? '';
        }, $s);
    };
    $flush = function () use (&$html, &$para, &$list, $inline) {
        if ($para) {
            $html .= '<p dir="auto">' . implode('<br>', array_map($inline, $para)) . '</p>';
            $para = [];
        }
        if ($list) {
            $html .= "</$list>";
            $list = null;
        }
    };

    foreach (explode("\n", $text) as $line) {
        if (substr(trim($line), 0, 3) === '```') {
            if ($code === null) {
                $flush();
                $code = [];
            } else {
                $html .= '<pre dir="ltr"><code>' . e(implode("\n", $code)) . '</code></pre>';
                $code = null;
            }
            continue;
        }
        if ($code !== null) {
            $code[] = $line;
        } elseif (trim($line) === '') {
            $flush();
        } elseif (preg_match('/^(#{1,3})\s+(.+)$/', $line, $m)) {
            $flush();
            $level = strlen($m[1]) + 1;
            $html .= "<h$level dir=\"auto\">" . $inline($m[2]) . "</h$level>";
        } elseif (preg_match('/^>\s?(.*)$/', $line, $m)) {
            $flush();
            $html .= '<blockquote dir="auto">' . $inline($m[1]) . '</blockquote>';
        } elseif (preg_match('/^\s*(?:([-*])|\d+\.)\s+(.+)$/', $line, $m)) {
            $type = $m[1] !== '' ? 'ul' : 'ol';
            if ($list !== $type) {
                $flush();
                $list = $type;
                $html .= "<$type>";
            }
            $html .= '<li dir="auto">' . $inline($m[2]) . '</li>';
        } else {
            if ($list) {
                $flush();
            }
            $para[] = $line;
        }
    }
    $flush();
    if ($code !== null) {
        $html .= '<pre dir="ltr"><code>' . e(implode("\n", $code)) . '</code></pre>';
    }
    return $html;
}

function jalali(int $gy, int $gm, int $gd): array
{
    $offset = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    $gy2 = $gm > 2 ? $gy + 1 : $gy;
    $days = 355666 + 365 * $gy + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400) + $gd + $offset[$gm - 1];
    $jy = -1595 + 33 * intdiv($days, 12053);
    $days %= 12053;
    $jy += 4 * intdiv($days, 1461);
    $days %= 1461;
    if ($days > 365) {
        $jy += intdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }
    if ($days < 186) {
        return [$jy, 1 + intdiv($days, 31), 1 + $days % 31];
    }
    return [$jy, 7 + intdiv($days - 186, 30), 1 + ($days - 186) % 30];
}

function format_date(int $time): string
{
    if (lang() !== 'fa') {
        return date('j M Y', $time);
    }
    [$y, $m, $d] = jalali((int) date('Y', $time), (int) date('n', $time), (int) date('j', $time));
    $months = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
    return strtr("$d {$months[$m - 1]} $y", ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
}

/** Best effort only: many local PCs and some hosts cannot send mail. Never include secrets. */
function notify_admin(string $subject, string $body): void
{
    $to = config()['email'] ?? '';
    if ($to !== '' && function_exists('mail')) {
        @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, "Content-Type: text/plain; charset=utf-8");
    }
}

/* ── Posts ─────────────────────────────────────────────── */

/** Fills the fields that posts written by an older version do not have. */
function post_fill(array $p): array
{
    return $p + ['summary' => '', 'tags' => [], 'pinned' => false, 'cover' => false, 'published_at' => $p['created']];
}

/** Published posts: pinned first, then newest. */
function published_posts(): array
{
    $posts = [];
    foreach (db_all('posts') as $p) {
        if ($p['published']) {
            $posts[] = post_fill($p);
        }
    }
    usort($posts, function ($a, $b) {
        return [$b['pinned'], $b['published_at']] <=> [$a['pinned'], $a['published_at']];
    });
    return $posts;
}

function parse_tags(string $text): array
{
    $tags = [];
    foreach (preg_split('/[,،;\n]+/u', $text) ?: [] as $tag) {
        $tag = cut(trim($tag, " \t#"), 40);
        if ($tag !== '') {
            $tags[normalize($tag)] = $tag;
        }
    }
    return array_slice(array_values($tags), 0, 8);
}

/** Makes Arabic and Persian letter forms (and half-spaces) compare as equal. */
function normalize(string $s): string
{
    $s = strtr($s, ['ي' => 'ی', 'ك' => 'ک', "\u{200C}" => ' ']);
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

function search_posts(array $posts, string $query, string $tag): array
{
    $query = normalize($query);
    $tag = normalize($tag);
    return array_values(array_filter($posts, function ($p) use ($query, $tag) {
        if ($tag !== '' && !in_array($tag, array_map('normalize', $p['tags']), true)) {
            return false;
        }
        $text = normalize($p['title'] . "\n" . $p['summary'] . "\n" . $p['body'] . "\n" . implode(' ', $p['tags']));
        return $query === '' || strpos($text, $query) !== false;
    }));
}

function plain_text(string $markdown): string
{
    return trim(preg_replace(['/!?\[([^\]]*)\]\([^)]*\)/', '/[#>*`]+/', '/\s+/u'], ['$1', '', ' '], $markdown));
}

function excerpt(array $post, int $max = 220): string
{
    $text = $post['summary'] !== '' ? $post['summary'] : plain_text($post['body']);
    return length($text) > $max ? cut($text, $max) . '…' : $text;
}

function cover_of(array $post): ?array
{
    if ($post['cover']) {
        foreach ($post['files'] as $f) {
            if (in_array($f['ext'], INLINE_EXT, true)) {
                return $f;
            }
        }
    }
    return null;
}

function num($n): string
{
    return lang() === 'fa' ? strtr((string) $n, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']) : (string) $n;
}

function reading_minutes(string $body): int
{
    return max(1, (int) ceil(count(preg_split('/\s+/u', trim($body)) ?: []) / 200));
}

/* ── Forms that fail must not lose what was typed ──────── */

function keep_input(): void
{
    $_SESSION['old'] = [$_SERVER['REQUEST_URI'] ?? '', ['subject' => input('subject', 150), 'body' => input('body', 10000)]];
}

function old(string $key): string
{
    $old = $_SESSION['old'] ?? null;
    return $old && $old[0] === ($_SERVER['REQUEST_URI'] ?? '') ? $old[1][$key] : '';
}

/* ── Router ────────────────────────────────────────────── */

function boot(): void
{
    ini_set('display_errors', '0');
    security_headers();
    start_session();

    $route = isset($_GET['r']) && is_string($_GET['r']) ? trim($_GET['r'], '/') : '';
    $parts = $route === '' ? [''] : explode('/', $route);

    if (!installed()) {
        require ROOT . '/app/install.php';
        run_install();
        return;
    }
    date_default_timezone_set(config()['timezone']);

    if (is_post()) {
        check_csrf();
        db_lock();
        config(true);
    }

    if (hash_equals(config()['admin_path'], $parts[0])) {
        require ROOT . '/app/admin.php';
        run_admin(array_slice($parts, 1));
        return;
    }
    require ROOT . '/app/public.php';
    run_public($parts);
}
