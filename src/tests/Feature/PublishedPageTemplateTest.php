<?php

namespace Tests\Feature;

use Tests\TestCase;

class PublishedPageTemplateTest extends TestCase
{
    public function test_the_panel_server_does_not_render_a_public_home_page(): void
    {
        $this->get('/')->assertRedirect('/admin');
    }
}
