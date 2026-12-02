<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Ho_Chi_Minh');

if (!defined('BASE_URL')) {
    define('BASE_URL', '/EduSync-AJAX');
}

if (!defined('POLL_TIMEOUT_SECONDS')) {
    define('POLL_TIMEOUT_SECONDS', 20);
}

if (!defined('POLL_INTERVAL_MS')) {
    define('POLL_INTERVAL_MS', 500);
}