<?php

namespace Tests;

use App\Http\Middleware\BlockBusinessDuringTransition;
use App\Http\Middleware\ResolveTenant;

abstract class LegacyBusinessTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([BlockBusinessDuringTransition::class, ResolveTenant::class]);
    }
}
