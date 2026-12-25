<?php
declare(strict_types=1);

namespace App\Services;

class UploadService
{
    public const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    public const DOC_EXT = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'jpg', 'jpeg', 'png', 'webp', 'zip'];
    public const IMAGE_MIME = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
    ];
    public const DOC_MIME = [
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'text/csv' => 'csv', 'text/plain' => 'txt',
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
        'application/zip' => 'zip', 'application/x-zip-compressed' => 'zip',
    ];

    public function image(array $file, string $folder = 'products', int $maxBytes = 5_242_880): string
    {
        return $this->store($file, self::IMAGE_EXT, self::IMAGE_MIME, $folder, $maxBytes, true);
    }

    public function document(array $file, string $folder = 'documents', int $maxBytes = 10_485_760): array
    {
        $path = $this->store($file, self::DOC_EXT, self::DOC_MIME, $folder, $maxBytes, false);
        return [
            'path' => $path,
            'name' => basename((string)$file['name']),
            'type' => (string)($file['type'] ?? ''),
            'size' => (int)($file['size'] ?? 0),
        ];
    }

    public function signatureDataUrl(string $dataUrl): string
    {
        if (!preg_match('#^data:image/png;base64,(.+)$#s', $dataUrl, $m)) {
            throw new \RuntimeException('Dữ liệu chữ ký không hợp lệ.');
        }
        $bin = base64_decode($m[1], true);
        if ($bin === false || strlen($bin) < 40) {
            throw new \RuntimeException('Chữ ký rỗng, vui lòng ký lại.');
        }
        if (strlen($bin) > 2_097_152) {
            throw new \RuntimeException('File chữ ký quá lớn.');
        }
        $dir = PUBLIC_PATH . '/uploads/signatures/' . gmdate('Y/m');
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new \RuntimeException('Không tạo được thư mục lưu chữ ký.');
        }
        $name = bin2hex(random_bytes(12)) . '.png';
        file_put_contents($dir . '/' . $name, $bin);
        return 'uploads/signatures/' . gmdate('Y/m') . '/' . $name;
    }

    protected function store(array $file, array $allowedExt, array $mimeMap, string $folder, int $maxBytes, bool $resize): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Tải file thất bại (mã lỗi ' . ($file['error'] ?? '?') . ').');
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            throw new \RuntimeException('File tải lên không hợp lệ.');
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            throw new \RuntimeException('Dung lượng file vượt quá giới hạn cho phép (' . round($maxBytes / 1048576, 1) . 'MB).');
        }
        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            throw new \RuntimeException('Định dạng file .' . $ext . ' không được phép.');
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($file['tmp_name']);
        if (!isset($mimeMap[$mime])) {
            throw new \RuntimeException('MIME file không hợp lệ (' . $mime . ').');
        }
        $safeExt = $mimeMap[$mime];
        $folder = preg_replace('/[^a-z0-9_\-\/]/i', '', $folder) ?: 'misc';
        $relDir = 'uploads/' . trim($folder, '/') . '/' . gmdate('Y/m');
        $dir = PUBLIC_PATH . '/' . $relDir;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new \RuntimeException('Không tạo được thư mục lưu file.');
        }
        $name = bin2hex(random_bytes(14)) . '.' . $safeExt;
        $dest = $dir . '/' . $name;
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            throw new \RuntimeException('Không thể lưu file tải lên.');
        }
        @chmod($dest, 0664);
        if ($resize && in_array($safeExt, ['jpg', 'jpeg', 'png', 'webp'], true) && function_exists('imagecreatefromstring')) {
            $this->resizeImage($dest, $safeExt, 1600);
        }
        return $relDir . '/' . $name;
    }

    protected function resizeImage(string $path, string $ext, int $max): void
    {
        try {
            $info = @getimagesize($path);
            if (!$info) return;
            [$w, $h] = $info;
            if ($w <= $max && $h <= $max) return;
            $src = @imagecreatefromstring((string)file_get_contents($path));
            if (!$src) return;
            $ratio = min($max / $w, $max / $h);
            $nw = (int)round($w * $ratio);
            $nh = (int)round($h * $ratio);
            $dst = imagecreatetruecolor($nw, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            match ($ext) {
                'png' => imagepng($dst, $path, 6),
                'webp' => function_exists('imagewebp') ? imagewebp($dst, $path, 82) : null,
                default => imagejpeg($dst, $path, 82),
            };
            imagedestroy($src);
            imagedestroy($dst);
        } catch (\Throwable) {
            // keep original on any GD failure
        }
    }

    public function delete(?string $relPath): void
    {
        if (!$relPath || !str_starts_with($relPath, 'uploads/')) return;
        if (str_contains($relPath, '..')) return;
        $full = PUBLIC_PATH . '/' . $relPath;
        if (is_file($full)) @unlink($full);
    }
}
