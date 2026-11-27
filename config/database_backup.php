<?php

declare(strict_types=1);

return [

    'retention' => [
        // Keep a short recent window + hard floor of N newest ZIPs (lean disk: ~3 full bundles).
        'recent_days' => (int) env('DB_BACKUP_RETENTION_RECENT_DAYS', 3),
        'weekly_days' => (int) env('DB_BACKUP_RETENTION_WEEKLY_DAYS', 3),
        'minimum_count' => (int) env('DB_BACKUP_RETENTION_MINIMUM', 3),
        // Within the recent window, keep only the newest backup per calendar day (app timezone).
        // Prevents multi‑GB ZIP sprawl when several full bundles run on the same day.
        'recent_deduplicate_by_day' => filter_var(env('DB_BACKUP_RETENTION_RECENT_DEDUPE_BY_DAY', true), FILTER_VALIDATE_BOOL),
    ],

    // Full DB + external asset image bundles are multi‑GB; fail fast when the volume is too full.
    'min_free_bytes' => (int) env('DB_BACKUP_MIN_FREE_BYTES', 12_000_000_000),

    // Optional override for preflight SQL size estimate (bytes). When 0, uses newest storage/backups/*.sql or 128 MiB.
    'estimated_sql_bytes' => (int) env('DB_BACKUP_ESTIMATED_SQL_BYTES', 0),

    'schedule' => [
        'enabled' => filter_var(env('DB_BACKUP_SCHEDULE_ENABLED', true), FILTER_VALIDATE_BOOL),
        'host_orchestrator' => filter_var(env('DB_BACKUP_HOST_ORCHESTRATOR', false), FILTER_VALIDATE_BOOL),
        'backup_time' => env('DB_BACKUP_SCHEDULE_TIME', '02:30'),
        'purge_time' => env('DB_BACKUP_PURGE_TIME', '03:30'),
    ],

];
