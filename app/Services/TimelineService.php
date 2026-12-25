<?php
declare(strict_types=1);

namespace App\Services;

/** Centralized timeline/attachment/signature helper used by transaction controllers. */
class TimelineService
{
    public static function log(string $refType, int $refId, ?string $status, string $title, string $note = ''): void
    {
        try {
            $pdo = \App\Core\Database::pdo();
            $st = $pdo->prepare('INSERT INTO transaction_timelines (ref_type, ref_id, status, title, note, created_by, created_at)
                                 VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())');
            $st->execute([$refType, $refId, $status, $title, $note, \App\Core\Auth::id() ?: null]);
        } catch (\Throwable $e) {
            \App\Core\Logger::error('timeline log failed', ['message' => $e->getMessage()]);
        }
    }
}
