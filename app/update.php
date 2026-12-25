<?php
defined('BLOG') || exit;

/*
 * Updates come from the GitHub releases of REPO (see core.php).
 * The data/ folder is never written by an update.
 */
const UPDATE_API = 'https://api.github.com/repos/' . REPO . '/releases/latest';
const DOWNLOAD_PREFIX = 'https://github.com/' . REPO . '/releases/download/';
const MAX_PACKAGE = 10485760; // 10 MB, packed or unpacked

/** HTTPS GET with certificate checks. Returns null on any failure. */
function http_get(string $url, int $timeout = 6): ?string
{
    if (strpos($url, 'https://') !== 0) {
        return null;
    }
    $agent = 'personal-weblog/' . APP_VERSION;
    if (function_exists('curl_init')) {
        $body = '';
        $ch = curl_init($url);
        $options = [
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 4, CURLOPT_USERAGENT => $agent,
            CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_WRITEFUNCTION => function ($c, $chunk) use (&$body) {
                $body .= $chunk;
                return strlen($body) > MAX_PACKAGE ? -1 : strlen($chunk);
            },
        ];
        if (defined('CURLOPT_REDIR_PROTOCOLS')) {
            $options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        curl_setopt_array($ch, $options);
        $ok = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return $ok && $code === 200 ? $body : null;
    }
    if (!ini_get('allow_url_fopen') || !extension_loaded('openssl')) {
        return null;
    }
    $context = stream_context_create(['http' => ['timeout' => $timeout, 'header' => "User-Agent: $agent\r\n", 'max_redirects' => 4]]);
    $body = @file_get_contents($url, false, $context, 0, MAX_PACKAGE + 1);
    return $body !== false && strlen($body) <= MAX_PACKAGE ? $body : null;
}

/** @return array|null null when GitHub cannot be reached; otherwise the latest release (version '' if none). */
function latest_release(): ?array
{
    $json = http_get(UPDATE_API, 5);
    $release = $json === null ? null : json_decode($json, true);
    if (!is_array($release) || empty($release['tag_name'])) {
        return null;
    }
    $version = ltrim((string) $release['tag_name'], 'v');
    $result = ['version' => '', 'zip' => '', 'sha' => '', 'notes' => cut((string) ($release['body'] ?? ''), 2000)];
    if (!preg_match('/^\d+(\.\d+){1,3}$/', $version)) {
        return $result;
    }
    foreach ($release['assets'] ?? [] as $asset) {
        $url = (string) ($asset['browser_download_url'] ?? '');
        if (strpos($url, DOWNLOAD_PREFIX) !== 0) {
            continue;
        }
        if (($asset['name'] ?? '') === "weblog-$version.zip") {
            $result['zip'] = $url;
        } elseif (($asset['name'] ?? '') === "weblog-$version.zip.sha256") {
            $result['sha'] = $url;
        }
    }
    if ($result['zip'] !== '' && $result['sha'] !== '') {
        $result['version'] = $version;
    }
    return $result;
}

/** Asks GitHub once per admin session; $force asks again. */
function update_status(bool $force = false): array
{
    if ($force || !isset($_SESSION['update'])) {
        // Marked first, so an unreachable GitHub delays only one page view.
        $_SESSION['update'] = ['reachable' => false, 'release' => null];
        $release = latest_release();
        $_SESSION['update'] = ['reachable' => $release !== null, 'release' => $release];
    }
    return $_SESSION['update'];
}

function update_available(array $status): bool
{
    $v = $status['release']['version'] ?? '';
    return $v !== '' && version_compare($v, APP_VERSION, '>');
}

/** Downloads the release and installs it. Returns [new version, error key]. */
function update_from_github(): array
{
    $release = latest_release();
    if (!$release || !update_available(['release' => $release])) {
        return [null, 'update_none'];
    }
    $zip = http_get($release['zip'], 60);
    $sha = http_get($release['sha'], 15);
    if ($zip === null || $sha === null) {
        return [null, 'update_download_failed'];
    }
    if (!hash_equals(strtolower(substr(trim($sha), 0, 64)), hash('sha256', $zip))) {
        return [null, 'update_bad_package'];
    }
    $tmp = tempnam(is_writable(sys_get_temp_dir()) ? sys_get_temp_dir() : DATA, 'wlu');
    file_put_contents($tmp, $zip);
    $result = install_package($tmp);
    @unlink($tmp);
    return $result;
}

/** Which paths a package may write. Anything under data/ is ignored. */
function package_path_allowed(string $name): bool
{
    if (strpos($name, '..') !== false || !preg_match('#^[A-Za-z0-9._/-]+$#', $name)) {
        return false;
    }
    return in_array($name, ['index.php', 'README.md', 'LICENSE'], true)
        || preg_match('#^app/(\.htaccess|[a-z_]+\.php)$#', $name)
        || preg_match('#^assets/[a-z0-9_-]+\.(css|js)$#', $name);
}

/**
 * Validates a release zip completely before touching any file, then swaps the files in
 * and puts the old ones back if a write fails.
 */
function install_package(string $path): array
{
    if (!class_exists('ZipArchive')) {
        return [null, 'update_no_zip'];
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        return [null, 'update_bad_package'];
    }
    $files = [];
    $total = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        $name = $stat['name'];
        if (substr($name, -1) === '/' || strpos($name, 'data/') === 0) {
            continue;
        }
        $total += $stat['size'];
        if (!package_path_allowed($name) || $total > MAX_PACKAGE) {
            $zip->close();
            return [null, 'update_bad_package'];
        }
        $files[$name] = $zip->getFromIndex($i);
    }
    $zip->close();

    foreach (['index.php', 'app/core.php', 'app/update.php', 'app/version.php', 'assets/style.css'] as $required) {
        if (!isset($files[$required])) {
            return [null, 'update_bad_package'];
        }
    }
    if (!preg_match("/return '(\d+(?:\.\d+){1,3})';/", $files['app/version.php'], $m)) {
        return [null, 'update_bad_package'];
    }
    $version = $m[1];
    if (version_compare($version, APP_VERSION, '<')) {
        return [null, 'update_older'];
    }
    foreach ($files as $name => $code) {
        if ($code === false) {
            return [null, 'update_bad_package'];
        }
        // Refuses code this server's PHP cannot even read.
        if (substr($name, -4) === '.php' && function_exists('token_get_all')) {
            try {
                token_get_all($code, TOKEN_PARSE);
            } catch (ParseError $e) {
                return [null, 'update_incompatible'];
            }
        }
        $target = ROOT . '/' . $name;
        $dir = dirname($target);
        if ((is_file($target) && !is_writable($target)) || !is_writable(is_dir($dir) ? $dir : ROOT)) {
            return [null, 'update_not_writable'];
        }
    }

    ignore_user_abort(true);
    @set_time_limit(60);
    // Entry point and core go last, so they never refer to files that are not there yet.
    uksort($files, function ($a, $b) {
        $rank = ['app/core.php' => 1, 'index.php' => 2];
        return ($rank[$a] ?? 0) <=> ($rank[$b] ?? 0);
    });
    $old = [];
    foreach ($files as $name => $code) {
        $target = ROOT . '/' . $name;
        $old[$name] = is_file($target) ? file_get_contents($target) : null;
        if (!replace_file($target, $code)) {
            foreach ($old as $n => $previous) {
                $previous === null ? @unlink(ROOT . '/' . $n) : replace_file(ROOT . '/' . $n, $previous);
            }
            return [null, 'update_not_writable'];
        }
    }
    return [$version, null];
}

function replace_file(string $target, string $content): bool
{
    $dir = dirname($target);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return false;
    }
    $tmp = $target . '.new';
    if (@file_put_contents($tmp, $content) !== strlen($content) || !@rename($tmp, $target)) {
        @unlink($tmp);
        return false;
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($target, true);
    }
    return true;
}
