<?php

declare(strict_types=1);

namespace IndianOpinion\FeaturedFromPrompt\Tests\Unit;

use IndianOpinion\FeaturedFromPrompt\Tests\Support\LockTableDouble;
use IndianOpinion\FeaturedFromPrompt\WpdbStorage;
use PHPUnit\Framework\TestCase;

/**
 * Issue 19: a holder whose lock expired and was taken over must not delete
 * the new holder's row when it releases. Each WpdbStorage stands for one PHP
 * process; they share one options table.
 */
final class LockOwnershipTest extends TestCase
{
    public function test_a_late_release_leaves_the_takeover_holders_lock(): void
    {
        $db = new LockTableDouble();
        $a = new WpdbStorage($db);
        $b = new WpdbStorage($db);
        $c = new WpdbStorage($db);

        $this->assertTrue($a->acquire_lock('batch', 60, 1000));
        $this->assertFalse($b->acquire_lock('batch', 60, 1030), 'held and not expired');
        $this->assertTrue($b->acquire_lock('batch', 60, 1061), 'an expired lock is taken over');

        $a->release_lock('batch');
        $this->assertArrayHasKey('_ffp_lock_batch', $db->options_rows, "A's late release keeps B's row");
        $this->assertFalse($c->acquire_lock('batch', 60, 1062), 'C is refused while B holds the lock');

        $b->release_lock('batch');
        $this->assertArrayNotHasKey('_ffp_lock_batch', $db->options_rows);
        $this->assertTrue($c->acquire_lock('batch', 60, 1063));
    }

    public function test_a_lock_row_from_the_old_format_still_expires(): void
    {
        $db = new LockTableDouble();
        $db->options_rows['_ffp_lock_post_7'] = '1100';
        $storage = new WpdbStorage($db);

        $this->assertFalse($storage->acquire_lock('post_7', 60, 1050));
        $this->assertTrue($storage->acquire_lock('post_7', 60, 1101));
        $this->assertStringStartsWith('1161:', $db->options_rows['_ffp_lock_post_7']);
    }

    public function test_releasing_a_lock_never_taken_deletes_nothing(): void
    {
        $db = new LockTableDouble();
        $holder = new WpdbStorage($db);
        $this->assertTrue($holder->acquire_lock('batch', 60, 1000));

        (new WpdbStorage($db))->release_lock('batch');

        $this->assertArrayHasKey('_ffp_lock_batch', $db->options_rows);
    }
}
