<?php

declare(strict_types=1);

namespace IndianOpinion\FeaturedFromPrompt\Tests\Unit;

use IndianOpinion\FeaturedFromPrompt\Plugin;
use IndianOpinion\FeaturedFromPrompt\Tests\TestCase;
use IndianOpinion\FeaturedFromPrompt\WpdbStorage;
use WP;

/**
 * A failed or partial schema upgrade must not be stamped as done, and must be
 * retried on a later load once the DDL works again (issue #20).
 */
final class SchemaUpgradeTest extends TestCase
{
    private const ADMIN = 7;

    protected function setUp(): void
    {
        parent::setUp();
        WP::add_user(self::ADMIN, ['activate_plugins', 'manage_options'], 'admin@example.org');
    }

    public function test_wpdb_storage_stamps_the_version_only_when_every_column_is_there(): void
    {
        $db = new class () {
            public string $prefix = 'wp_';
            /** @var array<string, list<string>> */
            public array $columns = [];

            public function get_charset_collate(): string
            {
                return '';
            }

            public function suppress_errors(bool $suppress = true): bool
            {
                return false;
            }

            public function prepare(string $query, mixed ...$args): string
            {
                return str_replace('%i', (string) $args[0], $query);
            }

            /** @return list<string> */
            public function get_col(string $sql, int $x = 0): array
            {
                $table = substr($sql, strlen('SHOW COLUMNS FROM '));
                return $this->columns[$table] ?? [];
            }
        };
        $db->columns = [
            'wp_ffp_requests' => array_values(array_diff(WpdbStorage::COLUMNS, ['runner'])),
            'wp_ffp_counters' => WpdbStorage::COUNTER_COLUMNS,
        ];
        update_option(WpdbStorage::SCHEMA_OPTION, 0);
        $storage = new WpdbStorage($db);

        $storage->install();
        $this->assertSame(['wp_ffp_requests.runner'], $storage->missing_columns());
        $this->assertSame(0, get_option(WpdbStorage::SCHEMA_OPTION), 'a partial upgrade must not stamp the version');

        $db->columns['wp_ffp_requests'] = WpdbStorage::COLUMNS;
        $storage->install();
        $this->assertSame(WpdbStorage::SCHEMA_VERSION, get_option(WpdbStorage::SCHEMA_OPTION));
    }

    public function test_a_failed_upgrade_is_retried_and_stamped_only_once_it_succeeds(): void
    {
        update_option(WpdbStorage::SCHEMA_OPTION, 0);
        $this->storage->missing = ['wp_ffp_requests.runner'];
        $this->storage->ddl_fails = true;
        $this->storage->installs = 0;
        WP::$context['admin'] = true;
        WP::$current_user = self::ADMIN;

        Plugin::maybe_install();
        $this->assertSame(1, $this->storage->installs);
        $this->assertSame(0, get_option(WpdbStorage::SCHEMA_OPTION));
        $this->assertSame(['wp_ffp_requests.runner'], Plugin::schema_missing());

        // DDL works again: the next administrator load repairs and stamps.
        $this->storage->ddl_fails = false;
        Plugin::maybe_install();
        $this->assertSame(2, $this->storage->installs);
        $this->assertSame([], Plugin::schema_missing());
        $this->assertSame(WpdbStorage::SCHEMA_VERSION, get_option(WpdbStorage::SCHEMA_OPTION));

        // Current and complete: nothing more runs.
        Plugin::maybe_install();
        $this->assertSame(2, $this->storage->installs);
    }

    public function test_a_version_stamped_over_a_missing_column_is_repaired_from_an_admin_load(): void
    {
        // What 0.1.x left behind: version current, column missing.
        update_option(WpdbStorage::SCHEMA_OPTION, WpdbStorage::SCHEMA_VERSION);
        $this->storage->missing = ['wp_ffp_requests.runner'];
        Plugin::schema_missing(true);
        $this->storage->installs = 0;

        // A front-end request does not run DDL for a stamped version.
        Plugin::maybe_install();
        $this->assertSame(0, $this->storage->installs);

        WP::$context['admin'] = true;
        WP::$current_user = self::ADMIN;
        Plugin::maybe_install();
        $this->assertSame(1, $this->storage->installs);
        $this->assertSame([], Plugin::schema_missing());
    }

    public function test_requests_without_an_administrator_retry_at_most_every_few_minutes(): void
    {
        update_option(WpdbStorage::SCHEMA_OPTION, 0);
        $this->storage->missing = ['wp_ffp_requests.runner'];
        $this->storage->ddl_fails = true;
        $this->storage->installs = 0;
        WP::$current_user = 0;

        Plugin::maybe_install();
        Plugin::maybe_install();
        Plugin::maybe_install();
        $this->assertSame(1, $this->storage->installs, 'failing DDL must not run on every request');
        $this->assertNotFalse(get_transient(Plugin::INSTALL_RETRY_TRANSIENT));

        // An administrator's admin load is not held back by the pause.
        WP::$context['admin'] = true;
        WP::$current_user = self::ADMIN;
        $this->storage->ddl_fails = false;
        Plugin::maybe_install();
        $this->assertSame(2, $this->storage->installs);
        $this->assertSame(WpdbStorage::SCHEMA_VERSION, get_option(WpdbStorage::SCHEMA_OPTION));
    }
}
