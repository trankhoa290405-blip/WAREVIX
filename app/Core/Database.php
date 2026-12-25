<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;

class Database
{
    protected static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) return self::$pdo;
        $cfg = $GLOBALS['config']['database'] ?? require BASE_PATH . '/config/database.php';
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $cfg['host'], $cfg['port'], $cfg['database'], $cfg['charset']
        );
        try {
            self::$pdo = new PDO($dsn, $cfg['username'], $cfg['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            Logger::error('Database connection failed', ['message' => $e->getMessage()]);
            http_response_code(503);
            if (PHP_SAPI !== 'cli') {
                echo '<!doctype html><meta charset="utf-8"><title>Service unavailable</title>'
                    . '<div style="font-family:system-ui;max-width:520px;margin:80px auto;text-align:center">'
                    . '<h2>Hệ thống tạm thời không khả dụng</h2>'
                    . '<p>Không thể kết nối cơ sở dữ liệu. Vui lòng thử lại sau hoặc liên hệ quản trị viên.</p></div>';
            }
            exit(1);
        }
        return self::$pdo;
    }

    public static function transaction(callable $callback): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $callback($pdo);
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
