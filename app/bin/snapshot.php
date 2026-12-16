<?php
declare(strict_types=1);

/**
 * Daily cron: record storage usage for every domain.
 * cPanel → Cron Jobs, once a day, e.g.:
 *   15 23 * * *  /usr/local/bin/php /home/USER/email-portal/app/bin/snapshot.php >/dev/null 2>&1
 * Running it more than once a day is harmless (same-day row is updated).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';

Db::migrate(app_db());
$today = date('Y-m-d');
$failed = 0;

foreach (app_domains()->all() as $domain) {
    try {
        $usage = app_emails()->overview($domain);
        app_snapshots()->record($usage, $today);
        printf("%s  %-28s used %s / quota %s / max %s\n",
            $today, $domain->name, fmt_bytes($usage->usedBytes), fmt_mb($usage->allocatedMb), fmt_mb($usage->maxMb()));
    } catch (Throwable $ex) {
        $failed++;
        error_log("[email-portal snapshot] {$domain->name}: " . $ex->getMessage());
        fwrite(STDERR, "FAILED {$domain->name}: {$ex->getMessage()}\n");
    }
}

exit($failed > 0 ? 1 : 0);
