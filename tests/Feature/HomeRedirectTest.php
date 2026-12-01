<?php

namespace Tests\Feature;

use Tests\LegacyBusinessTestCase as TestCase;

class HomeRedirectTest extends TestCase
{
    public function test_home_redirects_to_login_for_guests(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }
}
