<?php

namespace App\Services\System;

use Illuminate\Support\Facades\DB;

/**
 * The "clean database" settings screen (doc section 61).
 *
 * The filter list is the point of this class. The form only ever offers the clearable tables, but
 * a request can name any table at all, so `clean()` intersects what was posted with what is
 * clearable -- that is what keeps a posted `admins` or `oauth_clients` out of the delete loop.
 */
class DatabaseMaintenanceService
{
    /** Tables the screen must never offer and `clean()` must never empty. */
    private const PROTECTED_TABLES = [
        'module_types', 'admin_roles', 'admins', 'business_settings', 'colors', 'currencies',
        'failed_jobs', 'migrations', 'oauth_access_tokens', 'oauth_auth_codes',
        'oauth_clients', 'oauth_personal_access_clients', 'oauth_refresh_tokens',
        'password_resets', 'personal_access_tokens', 'phone_or_email_verifications',
        'social_medias', 'soft_credentials', 'users', 'jobs', 'data_settings',
    ];

    /** @return array<int, string> */
    public function clearableTables(): array
    {
        // SHOW TABLES hands back stdClass rows whose one column is named after the database, so
        // cast before current() -- PHP 8.1 deprecates it on objects.
        $tables = array_map(static fn ($row) => current((array) $row), DB::select('SHOW TABLES'));

        return array_values(array_diff($tables, self::PROTECTED_TABLES));
    }

    /**
     * Each clearable table with its row count, in the order the screen lists them.
     *
     * @return array{tables: array<int, string>, rows: array<int, int>}
     */
    public function tableCounts(): array
    {
        $tables = $this->clearableTables();

        return [
            'tables' => $tables,
            'rows' => array_map(fn ($table) => DB::table($table)->count(), $tables),
        ];
    }

    /**
     * Empties the posted tables, refusing any that is not clearable.
     *
     * @param  mixed  $requested  whatever the form posted
     * @return array{type: string, message: string}
     */
    public function clean(mixed $requested): array
    {
        $tables = array_values(array_intersect(
            array_filter((array) $requested, 'is_string'),
            $this->clearableTables()
        ));

        if (count($tables) === 0) {
            return ['type' => 'error', 'message' => translate('No Table Updated')];
        }

        try {
            DB::transaction(function () use ($tables) {
                foreach ($tables as $table) {
                    DB::table($table)->delete();
                }
            });
        } catch (\Exception) {
            return ['type' => 'error', 'message' => translate('Failed to update!')];
        }

        return ['type' => 'success', 'message' => translate('messages.Updated successfully')];
    }
}
