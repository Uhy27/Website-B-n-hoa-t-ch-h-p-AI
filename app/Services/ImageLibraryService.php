<?php
declare(strict_types=1);

/**
 * BLOOMORA - ImageLibraryService
 * Quản lý thư viện hình ảnh chuẩn hóa theo loại sản phẩm & PRDxxx,
 * chuyển đổi WebP (1:1 ảnh chính, 4:5 ảnh chi tiết, thumbnail nén nhẹ),
 * theo dõi nguồn/giấy phép, phát hiện ảnh trùng lặp & kiểm kê chất lượng ảnh.
 */
class ImageLibraryService
{
    public const TYPE_FOLDER_MAP = [
        'bouquet'       => 'bouquets',
        'basket'        => 'baskets',
        'box'           => 'flower-boxes',
        'vase'          => 'vases',
        'stand'         => 'flower-stands',
        'wreath'        => 'wreaths',
        'orchid_pot'    => 'orchid-pots',
        'combo'         => 'combos',
        'single_stem'   => 'single-flowers',
        'teddy'         => 'accessories',
        'greeting_card' => 'accessories',
        'accessory'     => 'accessories',
    ];

    public const ALLOWED_PLATFORMS = ['unsplash', 'pexels', 'pixabay', 'ai_generated', 'local_upload', 'unknown'];

    public static function getPrdCode(int $productId): string
    {
        return 'PRD' . str_pad((string)max(0, $productId), 3, '0', STR_PAD_LEFT);
    }

    public static function getFolderForTypeCode(?string $typeCode): string
    {
        $code = strtolower(trim((string)$typeCode));
        return self::TYPE_FOLDER_MAP[$code] ?? 'accessories';
    }

    /**
     * Đảm bảo tồn tại thư mục uploads/products/{type-folder}/PRDxxx và file .htaccess an toàn.
     */
    public static function ensureProductUploadDir(PDO $pdo, int $productId): array
    {
        $st = $pdo->prepare("
            SELECT pt.code AS type_code
            FROM products p
            LEFT JOIN product_types pt ON pt.id = p.product_type_id
            WHERE p.id = :pid
            LIMIT 1
        ");
        $st->execute([':pid' => $productId]);
        $typeCode = (string)($st->fetchColumn() ?: 'bouquet');
        $typeFolder = self::getFolderForTypeCode($typeCode);
        $prdCode = self::getPrdCode($productId);

        $relDir = "uploads/products/{$typeFolder}/{$prdCode}";
        $absDir = __DIR__ . '/../../' . $relDir;
        if (!is_dir($absDir)) {
            @mkdir($absDir, 0755, true);
        }

        $rootHtaccess = __DIR__ . '/../../uploads/products/.htaccess';
        if (!file_exists($rootHtaccess)) {
            @file_put_contents(
                $rootHtaccess,
                "<FilesMatch \"\\.(php|phtml|php3|php4|php5|phps|phar|sh|pl|cgi)$\">\nOrder Deny,Allow\nDeny from all\n</FilesMatch>\nOptions -ExecCGI\n"
            );
        }

        return [
            'type_code'   => $typeCode,
            'type_folder' => $typeFolder,
            'prd_code'    => $prdCode,
            'rel_dir'     => $relDir,
            'abs_dir'     => $absDir,
        ];
    }

    /**
     * Tạo tên tệp chuẩn theo loại ảnh (main.webp / detail-XX.webp).
     */
    public static function allocateFileSlot(string $absDir, string $imageType, int $indexHint = 1): string
    {
        if ($imageType === 'main') {
            return 'main';
        }
        $idx = max(1, $indexHint);
        while (
            file_exists($absDir . '/detail-' . str_pad((string)$idx, 2, '0', STR_PAD_LEFT) . '.webp')
            || file_exists($absDir . '/detail-' . str_pad((string)$idx, 2, '0', STR_PAD_LEFT) . '.jpg')
            || file_exists($absDir . '/detail-' . str_pad((string)$idx, 2, '0', STR_PAD_LEFT) . '.png')
        ) {
            $idx++;
        }
        return 'detail-' . str_pad((string)$idx, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Chuẩn hóa và lưu ảnh từ tệp tạm/nguồn sang thư mục đích:
     * - Tỷ lệ 1:1 (tối đa 1000x1000) cho ảnh 'main' + sinh thumb.webp (400x400)
     * - Tỷ lệ 4:5 (tối đa 960x1200) cho ảnh 'detail' + sinh detail-XX-thumb.webp (360x450)
     * - Center-crop không kéo giãn/bóp méo khi PHP GD khả dụng; fallback an toàn nếu chưa bật GD.
     */
    public static function processAndSaveImage(
        string $sourceFile,
        string $relDir,
        string $baseName,
        string $imageType = 'detail',
        ?string $origExt = null
    ): array {
        if (!is_file($sourceFile)) {
            throw new InvalidArgumentException('Không tìm thấy tệp ảnh nguồn để xử lý.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($sourceFile);
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!in_array($mime, $allowedMimes, true)) {
            throw new InvalidArgumentException("Định dạng nội dung tệp không phải ảnh hợp lệ ({$mime}).");
        }

        $imgInfo = @getimagesize($sourceFile);
        if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
            throw new InvalidArgumentException('Tệp ảnh bị hỏng hoặc không đọc được kích thước.');
        }

        $absDir = __DIR__ . '/../../' . trim($relDir, '/');
        if (!is_dir($absDir)) {
            @mkdir($absDir, 0755, true);
        }

        $canWebp = extension_loaded('gd') && function_exists('imagewebp') && function_exists('imagecopyresampled');
        if ($canWebp) {
            $srcImg = self::loadGdImage($sourceFile, $mime);
            if ($srcImg !== null) {
                $srcW = imagesx($srcImg);
                $srcH = imagesy($srcImg);

                if ($imageType === 'main') {
                    // Tỷ lệ 1:1 cho ảnh chính (main.webp) và thumbnail (thumb.webp)
                    $mainTarget = min(1000, max(400, min($srcW, $srcH)));
                    $mainRes = self::centerCropResize($srcImg, $srcW, $srcH, $mainTarget, $mainTarget);
                    $mainFile = "{$baseName}.webp";
                    $mainAbs = "{$absDir}/{$mainFile}";
                    imagewebp($mainRes, $mainAbs, 84);
                    imagedestroy($mainRes);

                    $thumbTarget = min(400, $mainTarget);
                    $thumbRes = self::centerCropResize($srcImg, $srcW, $srcH, $thumbTarget, $thumbTarget);
                    $thumbFile = 'thumb.webp';
                    $thumbAbs = "{$absDir}/{$thumbFile}";
                    imagewebp($thumbRes, $thumbAbs, 80);
                    imagedestroy($thumbRes);
                } else {
                    // Tỷ lệ 4:5 cho ảnh chi tiết (detail-XX.webp) và thumbnail chi tiết
                    [$cropW, $cropH] = self::computeAspectCropBox($srcW, $srcH, 4, 5);
                    $targetW = min(960, $cropW);
                    $targetH = (int)round($targetW * 5 / 4);
                    $mainRes = self::centerCropResize($srcImg, $srcW, $srcH, $targetW, $targetH, 4, 5);
                    $mainFile = "{$baseName}.webp";
                    $mainAbs = "{$absDir}/{$mainFile}";
                    imagewebp($mainRes, $mainAbs, 82);
                    imagedestroy($mainRes);

                    $thumbW = min(360, $targetW);
                    $thumbH = (int)round($thumbW * 5 / 4);
                    $thumbRes = self::centerCropResize($srcImg, $srcW, $srcH, $thumbW, $thumbH, 4, 5);
                    $thumbFile = "{$baseName}-thumb.webp";
                    $thumbAbs = "{$absDir}/{$thumbFile}";
                    imagewebp($thumbRes, $thumbAbs, 78);
                    imagedestroy($thumbRes);
                }

                imagedestroy($srcImg);

                $outInfo = @getimagesize($mainAbs);
                return [
                    'image_path'     => trim($relDir, '/') . '/' . $mainFile,
                    'thumbnail_path' => trim($relDir, '/') . '/' . $thumbFile,
                    'width'          => $outInfo ? (int)$outInfo[0] : (int)$imgInfo[0],
                    'height'         => $outInfo ? (int)$outInfo[1] : (int)$imgInfo[1],
                    'file_size'      => (int)filesize($mainAbs),
                    'mime_type'      => 'image/webp',
                    'file_hash'      => (string)hash_file('sha256', $mainAbs),
                ];
            }
        }

        // Fallback an toàn nếu server Apache PHP chưa bật php_gd.dll
        $ext = $origExt ? strtolower($origExt) : self::extFromMime($mime);
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            $ext = self::extFromMime($mime);
        }
        $mainFile = "{$baseName}.{$ext}";
        $mainAbs = "{$absDir}/{$mainFile}";
        if (!@copy($sourceFile, $mainAbs)) {
            throw new RuntimeException('Không thể lưu tệp ảnh vào thư mục đích.');
        }

        return [
            'image_path'     => trim($relDir, '/') . '/' . $mainFile,
            'thumbnail_path' => trim($relDir, '/') . '/' . $mainFile,
            'width'          => (int)$imgInfo[0],
            'height'         => (int)$imgInfo[1],
            'file_size'      => (int)filesize($mainAbs),
            'mime_type'      => $mime,
            'file_hash'      => (string)hash_file('sha256', $mainAbs),
        ];
    }

    private static function extFromMime(string $mime): string
    {
        return match ($mime) {
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
            default      => 'jpg',
        };
    }

    private static function loadGdImage(string $path, string $mime)
    {
        $img = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png'  => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            'image/gif'  => @imagecreatefromgif($path),
            default      => false,
        };
        if (!$img) {
            return null;
        }
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $ori = (int)($exif['Orientation'] ?? 1);
            if ($ori === 3) $img = imagerotate($img, 180, 0);
            elseif ($ori === 6) $img = imagerotate($img, -90, 0);
            elseif ($ori === 8) $img = imagerotate($img, 90, 0);
        }
        return $img;
    }

    private static function computeAspectCropBox(int $srcW, int $srcH, int $ratioW, int $ratioH): array
    {
        $targetRatio = $ratioW / $ratioH;
        $srcRatio = $srcW / max(1, $srcH);
        if ($srcRatio > $targetRatio) {
            $cropH = $srcH;
            $cropW = (int)round($srcH * $targetRatio);
        } else {
            $cropW = $srcW;
            $cropH = (int)round($srcW / $targetRatio);
        }
        return [max(1, $cropW), max(1, $cropH)];
    }

    private static function centerCropResize($srcImg, int $srcW, int $srcH, int $dstW, int $dstH, int $ratioW = 1, int $ratioH = 1)
    {
        [$cropW, $cropH] = self::computeAspectCropBox($srcW, $srcH, $ratioW, $ratioH);
        $srcX = (int)floor(($srcW - $cropW) / 2);
        $srcY = (int)floor(($srcH - $cropH) / 2);

        $dst = imagecreatetruecolor($dstW, $dstH);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 255, 255, 255, 127);
        imagefilledrectangle($dst, 0, 0, $dstW, $dstH, $transparent);

        imagecopyresampled($dst, $srcImg, 0, 0, $srcX, $srcY, $dstW, $dstH, $cropW, $cropH);
        return $dst;
    }

    /**
     * Đồng bộ lại `products.thumbnail`, `products.thumbnail_small` và `products.gallery` từ `product_images`.
     */
    public static function syncProductPrimaryThumbnail(PDO $pdo, int $productId): void
    {
        $st = $pdo->prepare("
            SELECT id, image_path, thumbnail_path, image_type, is_primary, sort_order
            FROM product_images
            WHERE product_id = :pid
            ORDER BY is_primary DESC, sort_order ASC, id ASC
        ");
        $st->execute([':pid' => $productId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) {
            return;
        }

        // Đảm bảo luôn có đúng 1 ảnh đại diện chính
        $hasPrim = false;
        foreach ($rows as $r) {
            if ((int)$r['is_primary'] === 1) {
                $hasPrim = true;
                break;
            }
        }
        if (!$hasPrim) {
            $pdo->prepare("UPDATE product_images SET is_primary = 1, image_type = 'main' WHERE id = :id")
                ->execute([':id' => (int)$rows[0]['id']]);
            $rows[0]['is_primary'] = 1;
        }

        $primaryPath = $rows[0]['image_path'];
        $smallThumb  = $rows[0]['thumbnail_path'] ?: $primaryPath;
        $gallery = [];
        foreach ($rows as $r) {
            if ((int)$r['is_primary'] === 1) {
                $primaryPath = $r['image_path'];
                $smallThumb  = $r['thumbnail_path'] ?: $primaryPath;
            } else {
                $gallery[] = $r['image_path'];
            }
        }

        $pdo->prepare("UPDATE products SET thumbnail = :th, thumbnail_small = :ths, gallery = :gal WHERE id = :pid")
            ->execute([
                ':th'  => $primaryPath,
                ':ths' => $smallThumb,
                ':gal' => !empty($gallery) ? json_encode($gallery, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                ':pid' => $productId,
            ]);
    }

    /**
     * Xuất toàn bộ dữ liệu hình ảnh sản phẩm từ MySQL ra tệp JSON đồng bộ.
     */
    public static function exportImagesManifestJson(PDO $pdo, ?string $targetPath = null): array
    {
        $path = $targetPath ?: (__DIR__ . '/../../database/bloomora_images_manifest.json');
        $prods = $pdo->query("
            SELECT p.id, p.sku, p.name, p.slug, p.thumbnail, p.thumbnail_small,
                   pt.code AS product_type_code, pt.name AS product_type_name
            FROM products p
            LEFT JOIN product_types pt ON pt.id = p.product_type_id
            ORDER BY p.id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $imgsByProd = [];
        $imgRows = $pdo->query("
            SELECT id, product_id, variant_id, image_path, thumbnail_path, alt_text,
                   image_type, is_primary, sort_order, source_url, source_platform,
                   author, license_info, license_verified, width, height, file_size, mime_type, file_hash, created_at
            FROM product_images
            ORDER BY product_id ASC, is_primary DESC, sort_order ASC, id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($imgRows as $im) {
            $pid = (int)$im['product_id'];
            $imgsByProd[$pid][] = [
                'id'               => (int)$im['id'],
                'variant_id'       => $im['variant_id'] !== null ? (int)$im['variant_id'] : null,
                'image_url'        => $im['image_path'],
                'thumbnail_url'    => $im['thumbnail_path'] ?: $im['image_path'],
                'image_alt'        => $im['alt_text'],
                'image_type'       => $im['image_type'],
                'display_order'    => (int)$im['sort_order'],
                'is_primary'       => (int)$im['is_primary'] === 1,
                'source_url'       => $im['source_url'],
                'source_platform'  => $im['source_platform'],
                'author'           => $im['author'],
                'license_info'     => $im['license_info'],
                'license_verified' => (int)$im['license_verified'] === 1,
                'width'            => $im['width'] !== null ? (int)$im['width'] : null,
                'height'           => $im['height'] !== null ? (int)$im['height'] : null,
                'file_size'        => $im['file_size'] !== null ? (int)$im['file_size'] : null,
                'mime_type'        => $im['mime_type'],
                'file_hash'        => $im['file_hash'],
                'created_at'       => $im['created_at'],
            ];
        }

        $items = [];
        foreach ($prods as $p) {
            $pid = (int)$p['id'];
            $items[] = [
                'product_id'        => $pid,
                'prd_code'          => self::getPrdCode($pid),
                'sku'               => $p['sku'],
                'name'              => $p['name'],
                'slug'              => $p['slug'],
                'product_type_code' => $p['product_type_code'],
                'product_type_name' => $p['product_type_name'],
                'thumbnail'         => $p['thumbnail'],
                'thumbnail_small'   => $p['thumbnail_small'] ?: $p['thumbnail'],
                'images'            => $imgsByProd[$pid] ?? [],
            ];
        }

        $manifest = [
            'metadata' => [
                'system'       => 'Bloomora Product Image Library',
                'version'      => '5.0.0',
                'generated_at' => (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d H:i:s'),
                'total_products' => count($items),
                'total_images'   => count($imgRows),
            ],
            'products' => $items,
        ];

        @file_put_contents($path, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $manifest;
    }

    /**
     * Kiểm kê chất lượng ảnh toàn hệ thống (ảnh thiếu, ảnh trùng hash, ảnh lỗi, giấy phép chưa xác minh).
     */
    public static function buildQualityAuditReport(PDO $pdo): array
    {
        $prods = $pdo->query("
            SELECT p.id, p.sku, p.name, p.thumbnail, p.thumbnail_small, p.is_active,
                   p.category_id, c.name AS category_name, c.parent_id AS parent_category_id,
                   pt.code AS product_type_code, pt.name AS product_type_name
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id
            LEFT JOIN product_types pt ON pt.id = p.product_type_id
            ORDER BY p.id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $imgs = $pdo->query("
            SELECT * FROM product_images ORDER BY product_id ASC, is_primary DESC, sort_order ASC, id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $imgsByProd = [];
        $hashGroups = [];
        $brokenImages = [];
        $unverifiedLicenseCount = 0;
        $hotlinkCount = 0;
        $lowResCount = 0;

        $rootDir = realpath(__DIR__ . '/../../');

        foreach ($imgs as $im) {
            $pid = (int)$im['product_id'];
            $imgsByProd[$pid][] = $im;
            $path = trim((string)$im['image_path']);
            $isRemote = (bool)preg_match('#^https?://#i', $path);

            if ($isRemote) {
                $hotlinkCount++;
            } else {
                $abs = $rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($path, '/'));
                if (!is_file($abs)) {
                    $brokenImages[] = [
                        'image_id'   => (int)$im['id'],
                        'product_id' => $pid,
                        'image_path' => $path,
                        'reason'     => 'Tệp ảnh không tồn tại trên máy chủ',
                    ];
                }
            }

            $w = (int)($im['width'] ?? 0);
            $h = (int)($im['height'] ?? 0);
            if (($w > 0 && $w < 300) || ($h > 0 && $h < 300)) {
                $lowResCount++;
            }

            if ((int)($im['license_verified'] ?? 0) !== 1) {
                $unverifiedLicenseCount++;
            }

            $hash = trim((string)($im['file_hash'] ?? ''));
            if ($hash !== '') {
                $hashGroups[$hash][] = [
                    'image_id'   => (int)$im['id'],
                    'product_id' => $pid,
                    'image_path' => $path,
                ];
            }
        }

        $duplicateGroups = [];
        $duplicateImageRows = 0;
        foreach ($hashGroups as $hash => $list) {
            $uniqueProds = array_unique(array_column($list, 'product_id'));
            if (count($uniqueProds) > 1) {
                $duplicateGroups[] = [
                    'file_hash'     => $hash,
                    'product_count' => count($uniqueProds),
                    'image_count'   => count($list),
                    'sample_path'   => $list[0]['image_path'],
                    'product_ids'   => array_values($uniqueProds),
                ];
                $duplicateImageRows += count($list);
            }
        }

        $withPrimary = 0;
        $withSufficientDetails = 0;
        $missingProducts = [];

        foreach ($prods as $p) {
            $pid = (int)$p['id'];
            $pImgs = $imgsByProd[$pid] ?? [];
            $hasMain = false;
            $detailCount = 0;
            foreach ($pImgs as $im) {
                if ((int)$im['is_primary'] === 1 || $im['image_type'] === 'main') {
                    $hasMain = true;
                } else {
                    $detailCount++;
                }
            }
            if ($hasMain) $withPrimary++;
            if ($detailCount >= 3) $withSufficientDetails++;

            if (!$hasMain || $detailCount < 3) {
                $missingProducts[] = [
                    'product_id'         => $pid,
                    'prd_code'           => self::getPrdCode($pid),
                    'sku'                => $p['sku'],
                    'name'               => $p['name'],
                    'category_id'        => $p['category_id'] !== null ? (int)$p['category_id'] : null,
                    'parent_category_id' => $p['parent_category_id'] !== null ? (int)$p['parent_category_id'] : null,
                    'category_name'      => $p['category_name'],
                    'product_type_code'  => $p['product_type_code'],
                    'product_type_name'  => $p['product_type_name'],
                    'has_main'           => $hasMain,
                    'detail_count'       => $detailCount,
                    'missing_details'    => max(0, 3 - $detailCount),
                ];
            }
        }

        return [
            'summary' => [
                'total_products'          => count($prods),
                'total_images'            => count($imgs),
                'with_primary_image'      => $withPrimary,
                'with_sufficient_details' => $withSufficientDetails,
                'duplicate_hash_groups'   => count($duplicateGroups),
                'duplicate_image_rows'    => $duplicateImageRows,
                'broken_image_count'      => count($brokenImages),
                'hotlink_image_count'     => $hotlinkCount,
                'low_res_image_count'     => $lowResCount,
                'unverified_license_count'=> $unverifiedLicenseCount,
                'products_missing_count'  => count($missingProducts),
            ],
            'duplicate_groups' => $duplicateGroups,
            'broken_images'    => $brokenImages,
            'missing_products' => $missingProducts,
        ];
    }
}
