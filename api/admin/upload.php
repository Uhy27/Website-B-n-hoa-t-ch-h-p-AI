<?php
declare(strict_types=1);

/**
 * API Tải lên & Xóa an toàn Hình ảnh Quản trị
 * POST   /api/admin/upload.php - Tải lên 1 hoặc nhiều ảnh (multipart form-data: images[] hoặc image)
 * DELETE /api/admin/upload.php - Xóa an toàn ảnh cục bộ nếu không còn liên kết
 */
require_once __DIR__ . '/../../core/bootstrap.php';

require_admin_auth();

try {
    $pdo = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'POST';

    if ($method === 'POST') {
        $target = trim((string)($_POST['target'] ?? $_GET['target'] ?? 'products'));
        $subDir = in_array($target, ['products', 'categories'], true) ? $target : 'products';

        $uploadedPaths = [];

        if (!empty($_FILES['images']) && is_array($_FILES['images']['name'])) {
            $count = count($_FILES['images']['name']);
            if ($count > 10) {
                json_response(['success' => false, 'message' => 'Chỉ được tải lên tối đa 10 ảnh mỗi lần.'], 400);
            }
            for ($i = 0; $i < $count; $i++) {
                if (($_FILES['images']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $single = [
                    'name'     => $_FILES['images']['name'][$i],
                    'type'     => $_FILES['images']['type'][$i],
                    'tmp_name' => $_FILES['images']['tmp_name'][$i],
                    'error'    => $_FILES['images']['error'][$i],
                    'size'     => $_FILES['images']['size'][$i],
                ];
                $uploadedPaths[] = ProductService::uploadImageFile($single, $subDir);
            }
        } elseif (!empty($_FILES['image'])) {
            $uploadedPaths[] = ProductService::uploadImageFile($_FILES['image'], $subDir);
        } else {
            json_response(['success' => false, 'message' => 'Vui lòng chọn tệp hình ảnh để tải lên.'], 400);
        }

        if (empty($uploadedPaths)) {
            json_response(['success' => false, 'message' => 'Không có tệp hợp lệ nào được tải lên.'], 400);
        }

        json_response([
            'success' => true,
            'message' => 'Tải ảnh lên thành công!',
            'data'    => [
                'paths' => $uploadedPaths,
                'url'   => $uploadedPaths[0],
            ]
        ]);
    }

    if ($method === 'DELETE') {
        $in = get_json_input();
        $path = trim((string)($in['image_path'] ?? $_GET['image_path'] ?? ''));
        if ($path === '' || !preg_match('#^uploads/(products|categories)/[a-zA-Z0-9_.-]+$#', $path)) {
            json_response(['success' => false, 'message' => 'Đường dẫn ảnh cục bộ không hợp lệ hoặc là ảnh ngoài.'], 400);
        }

        // Đảm bảo tệp ảnh không được tham chiếu bởi sản phẩm hoặc danh mục nào trước khi xóa khỏi ổ đĩa
        $chk1 = $pdo->prepare("SELECT COUNT(*) FROM products WHERE thumbnail = :p");
        $chk1->execute([':p' => $path]);
        $chk2 = $pdo->prepare("SELECT COUNT(*) FROM product_images WHERE image_path = :p");
        $chk2->execute([':p' => $path]);
        $chk3 = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE image = :p");
        $chk3->execute([':p' => $path]);

        if ((int)$chk1->fetchColumn() > 0 || (int)$chk2->fetchColumn() > 0 || (int)$chk3->fetchColumn() > 0) {
            json_response([
                'success' => false,
                'message' => 'Không thể xóa tệp ảnh này vì đang được gắn vào sản phẩm hoặc danh mục. Hãy gỡ khỏi sản phẩm trước.'
            ], 409);
        }

        $abs = realpath(__DIR__ . '/../../' . $path);
        $baseDir = realpath(__DIR__ . '/../../uploads');
        if ($abs && $baseDir && strpos($abs, $baseDir) === 0 && is_file($abs)) {
            @unlink($abs);
        }
        json_response(['success' => true, 'message' => 'Đã xóa tệp ảnh an toàn.']);
    }

    json_response(['success' => false, 'message' => 'Phương thức HTTP không được hỗ trợ.'], 405);
} catch (InvalidArgumentException $e) {
    json_response(['success' => false, 'message' => $e->getMessage()], 400);
} catch (Throwable $e) {
    error_log('[Admin Upload Error] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Lỗi hệ thống khi xử lý hình ảnh.'], 500);
}
