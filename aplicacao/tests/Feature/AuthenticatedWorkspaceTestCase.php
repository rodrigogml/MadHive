<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use Illuminate\Support\Str;

abstract class AuthenticatedWorkspaceTestCase extends WorkspaceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create([
            'name' => 'Teste', 'email' => 'teste@example.test', 'password' => Str::random(),
        ]));
    }
}
