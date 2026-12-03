<?php
declare(strict_types=1);

/**
 * BLOOMORA - DI TRÚ & CHUẨN HÓA THƯ VIỆN ẢNH 80 SẢN PHẨM (v5)
 * - Chuyển toàn bộ hotlink hiện có về lưu trữ cục bộ chuẩn WebP 1:1 + thumbnail theo cấu trúc:
 *   uploads/products/{type-folder}/PRDxxx/main.webp & thumb.webp
 * - Ghi nhận đầy đủ source_url, source_platform, width, height, file_size, mime_type, file_hash.
 * - Không tự bịa tác giả/giấy phép (đánh dấu license_verified = 0 để Admin xác minh).
 * - Xuất manifest JSON đồng bộ và báo cáo chất lượng ảnh.
 */

require_once __DIR__ . '/../core/bootstrap.php';

if (!extension_loaded('gd') || !function_exists('imagewebp')) {
    fwrite(STDERR, "Cần chạy script với PHP GD hỗ trợ WebP (ví dụ: php -d extension=gd ...)\n");
    exit(1);
}

$pdo = getDBConnection();
$tempCacheDir = sys_get_temp_dir() . '/bloomora_img_cache';
if (!is_dir($tempCacheDir)) {
    @mkdir($tempCacheDir, 0755, true);
}

function downloadUrlCached(string $url, string $cacheDir): ?string {
    $key = sha1($url);
    $cacheFile = $cacheDir . '/' . $key . '.img';
    if (is_file($cacheFile) && filesize($cacheFile) > 500) {
        return $cacheFile;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT      => 'BloomoraImageMigrator/5.0',
    ]);
    $bytes = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($httpCode >= 200 && $httpCode < 300 && is_string($bytes) && strlen($bytes) > 500) {
        file_put_contents($cacheFile, $bytes);
        return $cacheFile;
    }
    return null;
}

$prods = $pdo->query("
    SELECT p.id, p.sku, p.name, p.thumbnail, pt.code AS type_code
    FROM products p
    LEFT JOIN product_types pt ON pt.id = p.product_type_id
    ORDER BY p.id ASC
")->fetchAll(PDO::FETCH_ASSOC);

$migrated = 0;
$skippedAlreadyLocal = 0;
$failedDownloads = 0;

foreach ($prods as $p) {
    $pid = (int)$p['id'];
    $dirInfo = ImageLibraryService::ensureProductUploadDir($pdo, $pid);

    $imgStmt = $pdo->prepare("
        SELECT * FROM product_images
        WHERE product_id = :pid
        ORDER BY is_primary DESC, sort_order ASC, id ASC
    ");
    $imgStmt->execute([':pid' => $pid]);
    $piRows = $imgStmt->fetchAll(PDO::FETCH_ASSOC);

    $primaryRow = $piRows[0] ?? null;
    $rawPath = $primaryRow ? trim((string)$primaryRow['image_path']) : trim((string)$p['thumbnail']);

    // Nếu đã chuẩn hóa thành file local tồn tại trên đĩa rồi thì chỉ cần đồng bộ metadata nếu thiếu
    if ($rawPath !== '' && !preg_match('#^https?://#i', $rawPath)) {
        $absExisting = __DIR__ . '/../' . ltrim($rawPath, '/');
        if (is_file($absExisting)) {
            $skippedAlreadyLocal++;
            ImageLibraryService::syncProductPrimaryThumbnail($pdo, $pid);
            continue;
        }
    }

    // Lấy nguồn URL gốc (từ source_url hoặc từ image_path/thumbnail nếu đang là hotlink)
    $remoteUrl = '';
    if ($primaryRow && !empty($primaryRow['source_url']) && preg_match('#^https?://#i', (string)$primaryRow['source_url'])) {
        $remoteUrl = (string)$primaryRow['source_url'];
    } elseif (preg_match('#^https?://#i', $rawPath)) {
        $remoteUrl = $rawPath;
    }

    if ($remoteUrl === '') {
        $failedDownloads++;
        echo "[WARN] SP #{$pid} ({$p['sku']}) không có URL nguồn hợp lệ để di trú.\n";
        continue;
    }

    $downloaded = downloadUrlCached($remoteUrl, $tempCacheDir);
    if (!$downloaded) {
        $failedDownloads++;
        echo "[ERR] SP #{$pid} ({$p['sku']}) tải thất bại: {$remoteUrl}\n";
        continue;
    }

    $saved = ImageLibraryService::processAndSaveImage(
        $downloaded,
        $dirInfo['rel_dir'],
        'main',
        'main'
    );

    $platform = stripos($remoteUrl, 'unsplash.com') !== false
        ? 'unsplash'
        : (stripos($remoteUrl, 'pexels.com') !== false
            ? 'pexels'
            : (stripos($remoteUrl, 'pixabay.com') !== false ? 'pixabay' : 'unknown'));

    $licenseNote = $platform === 'unsplash'
        ? 'URL Unsplash từ dữ liệu gốc - cần xác minh tác giả & điều khoản ảnh'
        : 'URL từ dữ liệu gốc - chưa xác minh giấy phép';

    if ($primaryRow) {
        $upd = $pdo->prepare("
            UPDATE product_images
            SET image_path = :ip,
                thumbnail_path = :tp,
                alt_text = COALESCE(NULLIF(alt_text, ''), :alt),
                image_type = 'main',
                is_primary = 1,
                sort_order = 1,
                source_url = COALESCE(NULLIF(source_url, ''), :surl),
                source_platform = COALESCE(NULLIF(source_platform, ''), :splat),
                license_info = COALESCE(NULLIF(license_info, ''), :lic),
                width = :w,
                height = :h,
                file_size = :fsize,
                mime_type = :mime,
                file_hash = :fhash
            WHERE id = :id
        ");
        $upd->execute([
            ':ip'    => $saved['image_path'],
            ':tp'    => $saved['thumbnail_path'],
            ':alt'   => $p['name'],
            ':surl'  => $remoteUrl,
            ':splat' => $platform,
            ':lic'   => $licenseNote,
            ':w'     => $saved['width'],
            ':h'     => $saved['height'],
            ':fsize' => $saved['file_size'],
            ':mime'  => $saved['mime_type'],
            ':fhash' => $saved['file_hash'],
            ':id'    => (int)$primaryRow['id'],
        ]);
    } else {
        $ins = $pdo->prepare("
            INSERT INTO product_images (
                product_id, image_path, thumbnail_path, alt_text, image_type,
                is_primary, sort_order, source_url, source_platform, license_info,
                license_verified, width, height, file_size, mime_type, file_hash
            ) VALUES (
                :pid, :ip, :tp, :alt, 'main',
                1, 1, :surl, :splat, :lic,
                0, :w, :h, :fsize, :mime, :fhash
            )
        ");
        $ins->execute([
            ':pid'   => $pid,
            ':ip'    => $saved['image_path'],
            ':tp'    => $saved['thumbnail_path'],
            ':alt'   => $p['name'],
            ':surl'  => $remoteUrl,
            ':splat' => $platform,
            ':lic'   => $licenseNote,
            ':w'     => $saved['width'],
            ':h'     => $saved['height'],
            ':fsize' => $saved['file_size'],
            ':mime'  => $saved['mime_type'],
            ':fhash' => $saved['file_hash'],
        ]);
    }

    ImageLibraryService::syncProductPrimaryThumbnail($pdo, $pid);
    $migrated++;
}

// Xuất manifest JSON đồng bộ với DB
$manifest = ImageLibraryService::exportImagesManifestJson($pdo);
$audit = ImageLibraryService::buildQualityAuditReport($pdo);

echo "MIGRATE_IMAGES_V5: migrated={$migrated} skipped_local={$skippedAlreadyLocal} failed={$failedDownloads}\n";
echo "MANIFEST_COUNT=" . count($manifest['products']) . " TOTAL_IMAGES=" . $manifest['metadata']['total_images'] . "\n";
echo "AUDIT_SUMMARY=" . json_encode($audit['summary'], JSON_UNESCAPED_UNICODE) . "\n";
