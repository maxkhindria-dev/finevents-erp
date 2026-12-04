<?php

namespace App\Database;

/**
 * Permission layer 3 (decided 2 Dec 2026, "Option A"): sensitive tables live in
 * their own MySQL database. The app's normal login has no access to it, and
 * the sensitive login has access to nothing else. Laravel Cloud manages each
 * login's access per database (it does not allow table-level grants).
 *
 * Locally and in ordinary tests everything is one database: no sensitive
 * connection is configured, and these helpers return null (= the default).
 */
final class SensitiveDatabase
{
    /** Every table holding sensitive values. A new one is created with migrationConnection(). */
    public const TABLES = ['project_financials', 'deal_financials'];

    /** The connection the running app reads and writes sensitive tables through. */
    public static function connection(): ?string
    {
        $name = config('finevents.sensitive_connection');

        return is_string($name) && $name !== '' ? $name : null;
    }

    /** True when sensitive tables are in their own database (staging and production). */
    public static function isSeparate(): bool
    {
        return self::connection() !== null;
    }

    /** The connection migrations use to create sensitive tables (the migrator, on the sensitive database). */
    public static function migrationConnection(): ?string
    {
        return self::isSeparate() ? 'mysql_sensitive_migrator' : null;
    }
}
