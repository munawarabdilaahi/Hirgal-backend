<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_home_displays_workspace_pricing_and_sign_in(): void
    {
        $this->withoutVite();

        $this->get('/')->assertOk()
            ->assertSee('Pricing per workspace')
            ->assertSee('$15')
            ->assertSee('$39')
            ->assertSee('14-day trial')
            ->assertSee('href="'.route('login').'"', false);
    }
}
