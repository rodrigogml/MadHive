<?php

declare(strict_types=1);

namespace Tests\Unit;

use BigHeads\Executor\SpecialistCatalog;
use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;

final class SpecialistIdentityTest extends TestCase
{
    public function test_local_packages_identify_both_specialist_and_role(): void
    {
        $packages = (new SpecialistCatalog(__DIR__.'/../../../specialists'))->listSpecialists();
        self::assertNotEmpty($packages);
        foreach ($packages as $package) {
            $prefix = 'mh-'.Str::slug($package->name).'-';
            self::assertStringStartsWith($prefix, $package->id);
            self::assertMatchesRegularExpression('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D', substr($package->id, strlen($prefix)));
        }
    }
}
