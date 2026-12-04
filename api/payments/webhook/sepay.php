<?php
declare(strict_types=1);

/**
 * Webhook chính thức tiếp nhận biến động số dư từ SePay (https://developer.sepay.vn/).
 * Xác thực qua Header: Authorization: Apikey <SEPAY_API_TOKEN> (hoặc chữ ký HMAC-SHA256).
 * Tái sử dụng hoàn toàn luồng xác minh Idempotent & Transaction ACID của Bloomora.
 */
require_once __DIR__ . '/bank.php';
