<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_root_sends_visitors_to_the_panel(): void
    {
        $this->get('/')->assertRedirect('/admin');
    }

    public function test_the_health_check_responds_without_a_session(): void
    {
        $this->get('/up')->assertOk();
    }
}
