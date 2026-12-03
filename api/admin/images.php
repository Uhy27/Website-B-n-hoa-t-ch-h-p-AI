<?php
declare(strict_types=1);

/**
 * API QUẢN LÝ THƯ VIỆN HÌNH ẢNH ADMIN (Bloomora Image Management System)
 * GET    /api/admin/images.php?audit=1               - Báo cáo chất lượng ảnh (thiếu, trùng, lỗi, giấy phép)
 * GET    /api/admin/images.php                       - Danh sách ảnh / lọc theo sản phẩm, loại, lỗi, trùng, bản quyền
 * POST   /api/admin/images.php                       - Tải lên nhiều ảnh vào PRDxxx/, chuẩn hóa WebP hoặc thay thế ảnh
 * PUT    /api/admin/images.php?id=X                  - Cập nhật nguồn, giấy phép, alt, loại ảnh, thứ tự, ảnh đại diện
 * DELETE /api/admin/images.php?id=X&confirm_delete=1 - Xóa an toàn (trả 409 nếu đang sử dụng mà chưa xác nhận)
 */
require_once __DIR__ . '/../../core/bootstrap.php';

require_admin_auth();

try {
    $pdo = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $adminId = (int)($_SESSION['user_id'] ?? 0);

    // =========================================================================
    // GET: Kiểm kê chất lượng ảnh hoặc liệt kê thư viện ảnh
    // =========================================================================
    if ($method === 'GET') {
        if (($_GET['audit'] ?? '0') === '1') {
            $audit = ImageLibraryService::buildQualityAuditReport($pdo);
            json_response(['success' => true, 'data' => $audit]);
        }

        $productId = (int)($_GET['product_id'] ?? 0);
        $categoryId = (int)($_GET['category_id'] ?? 0);
        $ptypeId = (int)($_GET['product_type_id'] ?? 0);
        $filter = trim((string)($_GET['filter'] ?? 'all')); // all, unverified, duplicates, broken
        $search = trim((string)($_GET['search'] ?? ''));

        $where = [];
        $params = [];

        if ($productId > 0) {
            $where[] = 'pi.product_id = :pid';
            $params[':pid'] = $productId;
        }
        if ($categoryId > 0) {
            $where[] = '(p.category_id = :cid1 OR c.parent_id = :cid2)';
            $params[':cid1'] = $categoryId;
            $params[':cid2'] = $categoryId;
        }
        if ($ptypeId > 0) {
            $where[] = 'p.product_type_id = :ptid';
            $params[':ptid'] = $ptypeId;
        }
        if ($filter === 'unverified') {
            $where[] = 'pi.license_verified = 0';
        }
        if ($search !== '') {
            $where[] = '(p.name LIKE :s1 OR p.sku LIKE :s2 OR pi.alt_text LIKE :s3 OR pi.source_platform LIKE :s4 OR pi.author LIKE :s5 OR c.name LIKE :s6)';
            $kw = "%{$search}%";
            $params[':s1'] = $kw;
            $params[':s2'] = $kw;
            $params[':s3'] = $kw;
            $params[':s4'] = $kw;
            $params[':s5'] = $kw;
            $params[':s6'] = $kw;
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $sql = "
            SELECT pi.*,
                   p.name AS product_name, p.sku AS product_sku, p.category_id, p.product_type_id,
                   c.name AS category_name, c.slug AS category_slug,
                   pt.code AS product_type_code, pt.name AS product_type_name,
                   pv.variant_name
            FROM product_images pi
            INNER JOIN products p ON p.id = pi.product_id
            LEFT JOIN categories c ON c.id = p.category_id
            LEFT JOIN product_types pt ON pt.id = p.product_type_id
            LEFT JOIN product_variants pv ON pv.id = pi.variant_id
            {$whereSql}
            ORDER BY pi.product_id ASC, pi.is_primary DESC, pi.sort_order ASC, pi.id ASC
        ";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);

        // Tính thống kê trùng file_hash và kiểm tra tệp tồn tại trên đĩa
        $hashCounts = [];
        foreach ($pdo->query("SELECT file_hash, COUNT(DISTINCT product_id) AS cnt FROM product_images WHERE file_hash IS NOT NULL AND file_hash != '' GROUP BY file_hash")->fetchAll(PDO::FETCH_ASSOC) as $hc) {
            $hashCounts[$hc['file_hash']] = (int)$hc['cnt'];
        }

        $rootDir = realpath(__DIR__ . '/../../');
        $result = [];
        foreach ($rows as $r) {
            $path = trim((string)$r['image_path']);
            $isRemote = (bool)preg_match('#^https?://#i', $path);
            $existsOnDisk = $isRemote ? false : is_file($rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($path, '/')));
            $isBroken = $isRemote || !$existsOnDisk;
            $dupCount = (!empty($r['file_hash']) && isset($hashCounts[$r['file_hash']])) ? $hashCounts[$r['file_hash']] : 0;
            $isDup = $dupCount > 1;

            if ($filter === 'duplicates' && !$isDup) continue;
            if ($filter === 'broken' && !$isBroken) continue;

            $r['id'] = (int)$r['id'];
            $r['product_id'] = (int)$r['product_id'];
            $r['category_id'] = $r['category_id'] !== null ? (int)$r['category_id'] : null;
            $r['product_type_id'] = $r['product_type_id'] !== null ? (int)$r['product_type_id'] : null;
            $r['prd_code'] = ImageLibraryService::getPrdCode($r['product_id']);
            $r['variant_id'] = $r['variant_id'] !== null ? (int)$r['variant_id'] : null;
            $r['is_primary'] = (int)$r['is_primary'];
            $r['sort_order'] = (int)$r['sort_order'];
            $r['license_verified'] = (int)$r['license_verified'];
            $r['width'] = $r['width'] !== null ? (int)$r['width'] : null;
            $r['height'] = $r['height'] !== null ? (int)$r['height'] : null;
            $r['file_size'] = $r['file_size'] !== null ? (int)$r['file_size'] : null;
            $r['is_remote_hotlink'] = $isRemote;
            $r['exists_on_disk'] = $existsOnDisk;
            $r['is_broken'] = $isBroken;
            $r['duplicate_product_count'] = $dupCount;
            $r['is_duplicate'] = $isDup;
            $result[] = $r;
        }

        $audit = ImageLibraryService::buildQualityAuditReport($pdo);
        json_response([
            'success' => true,
            'data'    => $result,
            'audit'   => $audit['summary'],
            'missing_products' => $audit['missing_products'],
        ]);
    }

    // =========================================================================
    // POST: Upload 1 hoặc nhiều ảnh vào thư mục PRDxxx/ hoặc thay thế ảnh cũ
    // =========================================================================
    if ($method === 'POST') {
        $productId = (int)($_POST['product_id'] ?? $_GET['product_id'] ?? 0);
        $replaceImageId = (int)($_POST['replace_image_id'] ?? $_GET['replace_image_id'] ?? 0);

        if ($replaceImageId > 0) {
            $exStmt = $pdo->prepare("SELECT * FROM product_images WHERE id = :id LIMIT 1");
            $exStmt->execute([':id' => $replaceImageId]);
            $existingImg = $exStmt->fetch(PDO::FETCH_ASSOC);
            if (!$existingImg) {
                json_response(['success' => false, 'message' => 'Bản ghi ảnh cần thay thế không tồn tại.'], 404);
            }
            $productId = (int)$existingImg['product_id'];
        }

        if ($productId <= 0) {
            json_response(['success' => false, 'message' => 'Vui lòng chọn sản phẩm cần gắn ảnh (thiếu product_id).'], 400);
        }

        $pChk = $pdo->prepare("SELECT id, name FROM products WHERE id = :id LIMIT 1");
        $pChk->execute([':id' => $productId]);
        $prodRow = $pChk->fetch(PDO::FETCH_ASSOC);
        if (!$prodRow) {
            json_response(['success' => false, 'message' => 'Sản phẩm không tồn tại.'], 404);
        }

        $imageType = ($_POST['image_type'] ?? 'detail') === 'main' ? 'main' : 'detail';
        $variantId = !empty($_POST['variant_id']) ? (int)$_POST['variant_id'] : null;
        $altText = sanitize_string($_POST['alt_text'] ?? $prodRow['name'], 255);
        $sourceUrl = trim((string)($_POST['source_url'] ?? ''));
        $sourcePlatform = trim((string)($_POST['source_platform'] ?? 'local_upload'));
        if (!in_array($sourcePlatform, ImageLibraryService::ALLOWED_PLATFORMS, true)) {
            $sourcePlatform = 'local_upload';
        }
        $author = sanitize_string($_POST['author'] ?? '', 150) ?: null;
        $licenseInfo = sanitize_string($_POST['license_info'] ?? '', 255) ?: null;
        $licenseVerified = !empty($_POST['license_verified']) ? 1 : 0;

        // Gom danh sách file tải lên từ images[] hoặc image
        $files = [];
        if (!empty($_FILES['images']) && is_array($_FILES['images']['name'])) {
            $cnt = count($_FILES['images']['name']);
            for ($i = 0; $i < $cnt; $i++) {
                if ((int)($_FILES['images']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                $files[] = [
                    'name'     => $_FILES['images']['name'][$i],
                    'tmp_name' => $_FILES['images']['tmp_name'][$i],
                    'error'    => $_FILES['images']['error'][$i],
                    'size'     => $_FILES['images']['size'][$i],
                ];
            }
        } elseif (!empty($_FILES['image'])) {
            $files[] = $_FILES['image'];
        }

        if (empty($files)) {
            json_response(['success' => false, 'message' => 'Không tìm thấy tệp ảnh tải lên.'], 400);
        }
        if (count($files) > 10) {
            json_response(['success' => false, 'message' => 'Chỉ được tải tối đa 10 ảnh mỗi lần.'], 400);
        }

        $dirInfo = ImageLibraryService::ensureProductUploadDir($pdo, $productId);
        $pdo->beginTransaction();

        $savedItems = [];
        $dupWarnings = [];

        if ($replaceImageId > 0) {
            $f = $files[0];
            if (($f['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || ($f['size'] ?? 0) > 8 * 1024 * 1024) {
                $pdo->rollBack();
                json_response(['success' => false, 'message' => 'Tệp thay thế bị lỗi hoặc vượt quá 8MB.'], 400);
            }
            $origExt = pathinfo((string)$f['name'], PATHINFO_EXTENSION);
            $imgTypeToUse = ($existingImg['is_primary'] == 1 || $existingImg['image_type'] === 'main') ? 'main' : $imageType;
            $baseName = $imgTypeToUse === 'main'
                ? 'main'
                : ImageLibraryService::allocateFileSlot($dirInfo['abs_dir'], 'detail', (int)$existingImg['sort_order']);

            $saved = ImageLibraryService::processAndSaveImage($f['tmp_name'], $dirInfo['rel_dir'], $baseName, $imgTypeToUse, $origExt);

            $pdo->prepare("
                UPDATE product_images
                SET image_path = :ip, thumbnail_path = :tp, alt_text = :alt, image_type = :itype,
                    source_url = COALESCE(NULLIF(:surl, ''), source_url),
                    source_platform = COALESCE(NULLIF(:splat, ''), source_platform),
                    author = COALESCE(:auth, author),
                    license_info = COALESCE(:lic, license_info),
                    license_verified = :lv,
                    width = :w, height = :h, file_size = :fs, mime_type = :mime, file_hash = :fh
                WHERE id = :id
            ")->execute([
                ':ip' => $saved['image_path'],
                ':tp' => $saved['thumbnail_path'],
                ':alt' => $altText ?: $existingImg['alt_text'],
                ':itype' => $imgTypeToUse,
                ':surl' => $sourceUrl,
                ':splat' => $sourcePlatform,
                ':auth' => $author,
                ':lic' => $licenseInfo,
                ':lv' => $licenseVerified,
                ':w' => $saved['width'],
                ':h' => $saved['height'],
                ':fs' => $saved['file_size'],
                ':mime' => $saved['mime_type'],
                ':fh' => $saved['file_hash'],
                ':id' => $replaceImageId,
            ]);
            $savedItems[] = array_merge(['id' => $replaceImageId], $saved);
        } else {
            $maxOrderStmt = $pdo->prepare("SELECT COALESCE(MAX(sort_order), 0) FROM product_images WHERE product_id = :pid");
            $maxOrderStmt->execute([':pid' => $productId]);
            $nextSort = (int)$maxOrderStmt->fetchColumn() + 1;

            foreach ($files as $idx => $f) {
                if (($f['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                    $pdo->rollBack();
                    json_response(['success' => false, 'message' => 'Có tệp tải lên bị lỗi.'], 400);
                }
                if (($f['size'] ?? 0) > 8 * 1024 * 1024) {
                    $pdo->rollBack();
                    json_response(['success' => false, 'message' => 'Mỗi tệp ảnh không được vượt quá 8MB.'], 400);
                }
                $origExt = pathinfo((string)$f['name'], PATHINFO_EXTENSION);
                $curType = ($imageType === 'main' && $idx === 0) ? 'main' : 'detail';
                $baseName = ImageLibraryService::allocateFileSlot($dirInfo['abs_dir'], $curType, $nextSort);
                $saved = ImageLibraryService::processAndSaveImage($f['tmp_name'], $dirInfo['rel_dir'], $baseName, $curType, $origExt);

                // Cảnh báo nếu ảnh trùng file_hash với sản phẩm khác
                $dupStmt = $pdo->prepare("SELECT p.sku, p.name FROM product_images pi INNER JOIN products p ON p.id = pi.product_id WHERE pi.file_hash = :fh AND pi.product_id != :pid LIMIT 1");
                $dupStmt->execute([':fh' => $saved['file_hash'], ':pid' => $productId]);
                if ($dupRow = $dupStmt->fetch(PDO::FETCH_ASSOC)) {
                    $dupWarnings[] = "Ảnh '{$f['name']}' trùng nội dung với sản phẩm {$dupRow['sku']} ({$dupRow['name']}).";
                }

                $isPrim = ($curType === 'main') ? 1 : 0;
                if ($isPrim === 1) {
                    $pdo->prepare("UPDATE product_images SET is_primary = 0, image_type = 'detail' WHERE product_id = :pid AND is_primary = 1")
                        ->execute([':pid' => $productId]);
                }

                $ins = $pdo->prepare("
                    INSERT INTO product_images (
                        product_id, variant_id, image_path, thumbnail_path, alt_text, image_type,
                        is_primary, sort_order, source_url, source_platform, author, license_info,
                        license_verified, width, height, file_size, mime_type, file_hash
                    ) VALUES (
                        :pid, :vid, :ip, :tp, :alt, :itype,
                        :prim, :sort, :surl, :splat, :auth, :lic,
                        :lv, :w, :h, :fs, :mime, :fh
                    )
                ");
                $ins->execute([
                    ':pid'   => $productId,
                    ':vid'   => $variantId,
                    ':ip'    => $saved['image_path'],
                    ':tp'    => $saved['thumbnail_path'],
                    ':alt'   => $altText,
                    ':itype' => $curType,
                    ':prim'  => $isPrim,
                    ':sort'  => $isPrim === 1 ? 1 : $nextSort++,
                    ':surl'  => $sourceUrl ?: null,
                    ':splat' => $sourcePlatform,
                    ':auth'  => $author,
                    ':lic'   => $licenseInfo,
                    ':lv'    => $licenseVerified,
                    ':w'     => $saved['width'],
                    ':h'     => $saved['height'],
                    ':fs'    => $saved['file_size'],
                    ':mime'  => $saved['mime_type'],
                    ':fh'    => $saved['file_hash'],
                ]);
                $savedItems[] = array_merge(['id' => (int)$pdo->lastInsertId(), 'image_type' => $curType, 'is_primary' => $isPrim], $saved);
            }
        }

        ImageLibraryService::syncProductPrimaryThumbnail($pdo, $productId);
        $pdo->commit();
        ImageLibraryService::exportImagesManifestJson($pdo);

        log_activity($adminId, 'upload_product_images', 'product_images', $productId, "Cập nhật thư viện ảnh SP #{$productId} (" . count($savedItems) . " ảnh)");

        json_response([
            'success'      => true,
            'message'      => 'Lưu và chuẩn hóa hình ảnh thành công!',
            'data'         => $savedItems,
            'dup_warnings' => $dupWarnings,
        ], 201);
    }

    // =========================================================================
    // PUT / PATCH: Cập nhật thông tin nguồn/giấy phép, đặt ảnh đại diện, sắp xếp thứ tự
    // =========================================================================
    if ($method === 'PUT' || $method === 'PATCH') {
        $in = get_json_input();
        $action = trim((string)($in['action'] ?? 'update_meta'));

        if ($action === 'export_manifest') {
            $manifest = ImageLibraryService::exportImagesManifestJson($pdo);
            json_response(['success' => true, 'message' => 'Đã đồng bộ manifest JSON thành công.', 'metadata' => $manifest['metadata']]);
        }

        if ($action === 'reorder') {
            $pid = (int)($in['product_id'] ?? 0);
            $orders = is_array($in['orders'] ?? null) ? $in['orders'] : [];
            if ($pid <= 0 || empty($orders)) {
                json_response(['success' => false, 'message' => 'Thiếu product_id hoặc danh sách thứ tự orders.'], 400);
            }
            $pdo->beginTransaction();
            $upd = $pdo->prepare("UPDATE product_images SET sort_order = :ord WHERE id = :id AND product_id = :pid");
            foreach ($orders as $idx => $item) {
                $imgId = is_array($item) ? (int)($item['id'] ?? 0) : (int)$item;
                $ord = is_array($item) && isset($item['sort_order']) ? (int)$item['sort_order'] : ($idx + 1);
                if ($imgId > 0) {
                    $upd->execute([':ord' => $ord, ':id' => $imgId, ':pid' => $pid]);
                }
            }
            ImageLibraryService::syncProductPrimaryThumbnail($pdo, $pid);
            $pdo->commit();
            ImageLibraryService::exportImagesManifestJson($pdo);
            json_response(['success' => true, 'message' => 'Đã cập nhật thứ tự hiển thị hình ảnh.']);
        }

        $id = (int)($_GET['id'] ?? ($in['id'] ?? 0));
        if ($id <= 0) {
            json_response(['success' => false, 'message' => 'Thiếu ID hình ảnh.'], 400);
        }

        $curStmt = $pdo->prepare("SELECT * FROM product_images WHERE id = :id LIMIT 1");
        $curStmt->execute([':id' => $id]);
        $cur = $curStmt->fetch(PDO::FETCH_ASSOC);
        if (!$cur) {
            json_response(['success' => false, 'message' => 'Hình ảnh không tồn tại.'], 404);
        }
        $pid = (int)$cur['product_id'];

        $pdo->beginTransaction();

        if ($action === 'set_primary') {
            $pdo->prepare("UPDATE product_images SET is_primary = 0, image_type = 'detail' WHERE product_id = :pid")
                ->execute([':pid' => $pid]);
            $pdo->prepare("UPDATE product_images SET is_primary = 1, image_type = 'main', sort_order = 1 WHERE id = :id")
                ->execute([':id' => $id]);
            ImageLibraryService::syncProductPrimaryThumbnail($pdo, $pid);
            $pdo->commit();
            ImageLibraryService::exportImagesManifestJson($pdo);
            json_response(['success' => true, 'message' => 'Đã đặt làm ảnh đại diện chính cho sản phẩm.']);
        }

        $altText = array_key_exists('alt_text', $in) ? sanitize_string($in['alt_text'], 255) : $cur['alt_text'];
        $imageType = array_key_exists('image_type', $in)
            ? (($in['image_type'] === 'main') ? 'main' : 'detail')
            : $cur['image_type'];
        $variantId = array_key_exists('variant_id', $in)
            ? (!empty($in['variant_id']) ? (int)$in['variant_id'] : null)
            : ($cur['variant_id'] !== null ? (int)$cur['variant_id'] : null);
        $sortOrder = array_key_exists('sort_order', $in) ? (int)$in['sort_order'] : (int)$cur['sort_order'];
        $sourceUrl = array_key_exists('source_url', $in) ? (trim((string)$in['source_url']) ?: null) : $cur['source_url'];
        $sourcePlatform = array_key_exists('source_platform', $in)
            ? (in_array($in['source_platform'], ImageLibraryService::ALLOWED_PLATFORMS, true) ? $in['source_platform'] : 'unknown')
            : $cur['source_platform'];
        $author = array_key_exists('author', $in) ? (sanitize_string($in['author'], 150) ?: null) : $cur['author'];
        $licenseInfo = array_key_exists('license_info', $in) ? (sanitize_string($in['license_info'], 255) ?: null) : $cur['license_info'];
        $licenseVerified = array_key_exists('license_verified', $in) ? (!empty($in['license_verified']) ? 1 : 0) : (int)$cur['license_verified'];
        $isPrimary = array_key_exists('is_primary', $in) ? (!empty($in['is_primary']) ? 1 : 0) : (int)$cur['is_primary'];

        if ($isPrimary === 1) {
            $pdo->prepare("UPDATE product_images SET is_primary = 0, image_type = 'detail' WHERE product_id = :pid AND id != :id")
                ->execute([':pid' => $pid, ':id' => $id]);
            $imageType = 'main';
        }

        $pdo->prepare("
            UPDATE product_images
            SET alt_text = :alt, image_type = :itype, variant_id = :vid, sort_order = :ord,
                is_primary = :prim, source_url = :surl, source_platform = :splat,
                author = :auth, license_info = :lic, license_verified = :lv
            WHERE id = :id
        ")->execute([
            ':alt'   => $altText,
            ':itype' => $imageType,
            ':vid'   => $variantId,
            ':ord'   => $sortOrder,
            ':prim'  => $isPrimary,
            ':surl'  => $sourceUrl,
            ':splat' => $sourcePlatform,
            ':auth'  => $author,
            ':lic'   => $licenseInfo,
            ':lv'    => $licenseVerified,
            ':id'    => $id,
        ]);

        ImageLibraryService::syncProductPrimaryThumbnail($pdo, $pid);
        $pdo->commit();
        ImageLibraryService::exportImagesManifestJson($pdo);

        log_activity($adminId, 'update_product_image', 'product_images', $id, "Cập nhật thông tin ảnh #{$id} của SP #{$pid}");
        json_response(['success' => true, 'message' => 'Đã cập nhật thông tin & bản quyền hình ảnh.']);
    }

    // =========================================================================
    // DELETE: Chặn xóa ảnh đang được sử dụng nếu chưa xác nhận (confirm_delete=1)
    // =========================================================================
    if ($method === 'DELETE') {
        $in = get_json_input();
        $id = (int)($_GET['id'] ?? ($in['id'] ?? 0));
        $confirm = (string)($_GET['confirm_delete'] ?? ($in['confirm_delete'] ?? '0')) === '1';
        if ($id <= 0) {
            json_response(['success' => false, 'message' => 'Thiếu ID hình ảnh cần xóa.'], 400);
        }

        $st = $pdo->prepare("SELECT * FROM product_images WHERE id = :id LIMIT 1");
        $st->execute([':id' => $id]);
        $img = $st->fetch(PDO::FETCH_ASSOC);
        if (!$img) {
            json_response(['success' => false, 'message' => 'Hình ảnh không tồn tại.'], 404);
        }

        $pid = (int)$img['product_id'];
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM product_images WHERE product_id = :pid");
        $cntStmt->execute([':pid' => $pid]);
        $totalForProd = (int)$cntStmt->fetchColumn();

        $inUseReasons = [];
        if ((int)$img['is_primary'] === 1) {
            $inUseReasons[] = 'đang là ảnh đại diện chính của sản phẩm';
        }
        if (!empty($img['variant_id'])) {
            $inUseReasons[] = 'đang gắn với biến thể sản phẩm';
        }
        if ($totalForProd <= 1) {
            $inUseReasons[] = 'là hình ảnh duy nhất của sản phẩm';
        }

        if (!empty($inUseReasons) && !$confirm) {
            json_response([
                'success'               => false,
                'code'                  => 'CONFIRM_DELETE_IN_USE',
                'requires_confirmation' => true,
                'reasons'               => $inUseReasons,
                'message'               => 'Hình ảnh này ' . implode(', ', $inUseReasons) . '. Vui lòng xác nhận trước khi xóa.'
            ], 409);
        }

        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM product_images WHERE id = :id")->execute([':id' => $id]);

        // Chỉ xóa file vật lý nếu là file local trong uploads/products/ và không còn bản ghi nào khác dùng chung
        $relPath = ltrim((string)$img['image_path'], '/');
        if (strpos($relPath, 'uploads/products/') === 0) {
            $refChk = $pdo->prepare("SELECT COUNT(*) FROM product_images WHERE image_path = :p");
            $refChk->execute([':p' => $img['image_path']]);
            if ((int)$refChk->fetchColumn() === 0) {
                $abs = realpath(__DIR__ . '/../../') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
                if (is_file($abs)) @unlink($abs);
                $thumbRel = ltrim((string)($img['thumbnail_path'] ?? ''), '/');
                if ($thumbRel !== '' && strpos($thumbRel, 'uploads/products/') === 0) {
                    $absThumb = realpath(__DIR__ . '/../../') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $thumbRel);
                    if (is_file($absThumb)) @unlink($absThumb);
                }
            }
        }

        ImageLibraryService::syncProductPrimaryThumbnail($pdo, $pid);
        $pdo->commit();
        ImageLibraryService::exportImagesManifestJson($pdo);

        log_activity($adminId, 'delete_product_image', 'product_images', $id, "Xóa ảnh #{$id} của SP #{$pid}");
        json_response(['success' => true, 'message' => 'Đã xóa hình ảnh thành công.']);
    }

    json_response(['success' => false, 'message' => 'Phương thức HTTP không được hỗ trợ.'], 405);
} catch (InvalidArgumentException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_response(['success' => false, 'message' => $e->getMessage()], 400);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[Admin Images API] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Lỗi hệ thống khi xử lý thư viện ảnh: ' . $e->getMessage()], 500);
}
