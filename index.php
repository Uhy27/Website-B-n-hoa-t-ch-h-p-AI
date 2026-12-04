<?php
declare(strict_types=1);
/**
 * Bloomora Florist - Điểm truy cập trang chủ theo kiến trúc PHP Modular Views
 */
if (!headers_sent()) {
    header('Content-Type: text/html; charset=UTF-8');
}

require __DIR__ . '/views/layouts/head.php';
require __DIR__ . '/views/layouts/header.php';
require __DIR__ . '/views/layouts/navigation.php';
require __DIR__ . '/views/pages/home.php';
require __DIR__ . '/views/components/modals_shop.php';
require __DIR__ . '/views/components/modals_auth.php';
require __DIR__ . '/views/layouts/footer.php';
