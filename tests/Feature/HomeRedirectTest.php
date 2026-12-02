<?php

namespace Tests\Feature;

use App\Http\Middleware\BlockBusinessDuringTransition;
use Tests\TestCase;

class HomeRedirectTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
    }

    public function test_home_redirects_to_login_for_guests(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }
}
