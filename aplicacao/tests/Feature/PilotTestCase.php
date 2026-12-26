<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class PilotTestCase extends TestCase
{
    use RefreshDatabase;

    /** A verificação deve ocorrer antes do migrate:fresh do Laravel. */
    protected function beforeRefreshingDatabase(): void
    {
        self::assertSame('sqlite', config('database.default'));
        self::assertSame('sqlite', config('database.connections.sqlite.driver'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        self::assertEmpty(config('database.connections.sqlite.url'));
        self::assertSame('database', config('queue.default'));
        self::assertSame('simulated', config('madhive.transport'));

        config(['queue.connections.database.connection' => 'sqlite', 'queue.failed.database' => 'sqlite']);
    }
}
