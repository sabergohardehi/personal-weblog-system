<?php
/** Personal Weblog System — single entry point. PHP 7.4+, no database. */
define('BLOG', true);
define('ROOT', __DIR__);

if (PHP_VERSION_ID < 70400) {
    http_response_code(500);
    exit('This weblog needs PHP 7.4 or newer. / این وبلاگ به PHP 7.4 یا بالاتر نیاز دارد.');
}

define('APP_VERSION', require ROOT . '/app/version.php');
require ROOT . '/app/core.php';
require ROOT . '/app/lang.php';
require ROOT . '/app/views.php';

boot();
