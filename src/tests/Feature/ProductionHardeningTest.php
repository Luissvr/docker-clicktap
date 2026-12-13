<?php

namespace Tests\Feature;

use Tests\TestCase;

class ProductionHardeningTest extends TestCase
{
    public function test_every_response_carries_the_security_headers(): void
    {
        $response = $this->get('/admin/login')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeaderMissing('Strict-Transport-Security');
        $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('camera=()', $response->headers->get('Permissions-Policy'));
    }

    public function test_hsts_is_sent_only_in_production_over_https(): void
    {
        $this->app['env'] = 'production';

        $this->get('https://localhost/admin/login')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $this->get('http://localhost/admin/login')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_https_from_the_tunnel_reaches_the_theme_through_a_trusted_proxy(): void
    {
        $html = $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.7'])
            ->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->get('/admin/login')
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('~href="https://[^"]+/build/admin/theme\.css\?v=~', $html);
        $this->assertStringContainsString('href="/build/admin/fonts.css"', $html);
    }

    public function test_forwarded_https_from_an_untrusted_address_is_ignored(): void
    {
        $html = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->get('/admin/login')
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('~href="http://[^"]+/build/admin/theme\.css\?v=~', $html);
    }
}
