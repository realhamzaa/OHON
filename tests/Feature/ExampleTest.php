<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_redirects_to_pos(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/pos'); // / now redirects to the distribution screen
    }
}
