<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_existing_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_dashboard_uses_the_same_filament_panel_as_content_screens(): void
    {
        $user = User::factory()->make(['activo' => true]);

        $this->actingAs($user)->get('/admin')
            ->assertOk()
            ->assertSee('ct-topnav', false)
            ->assertSee('ct-wordmark', false)
            ->assertSee('aria-label="ClickTap"', false)
            ->assertSee('Registrar venta')
            ->assertSee('/admin/paginas', false)
            ->assertSee('/admin/clientes', false)
            ->assertDontSee('ct-shell', false);
    }

    public function test_demo_navigation_is_removed(): void
    {
        $user = User::factory()->make(['activo' => true]);

        $this->actingAs($user)->get('/admin/ui?section=locales')->assertNotFound();
    }

    public function test_root_redirects_to_the_panel_without_a_public_frontend(): void
    {
        $this->get('/')->assertRedirect('/admin')->assertDontSee('build/admin/');
    }

    public function test_top_bar_displays_five_sections_without_removed_screens(): void
    {
        $user = User::factory()->make(['activo' => true]);

        $response = $this->actingAs($user)->get('/admin');

        $response->assertOk()
            ->assertSee('ctNavMotion', false)
            ->assertSee('Cerrar sesión')
            ->assertDontSee('fi-main-sidebar', false)
            ->assertSeeInOrder(['ct-topnav', 'Inicio', 'Clientes', 'Páginas', 'Inventario', 'Finanzas'], false)
            ->assertDontSee('Stock de tarjetas')
            ->assertDontSee('Placas NFC')
            ->assertDontSee('Solicitudes')
            ->assertSee('/admin/clientes', false)
            ->assertSee('/admin/publicaciones-sitio', false)
            ->assertSee('/admin/inventario', false)
            ->assertSee('/admin/contabilidad/resumen', false)
            ->assertDontSee('/admin/ventas', false)
            ->assertDontSee('/admin/placas-nfc', false)
            ->assertDontSee('/admin/solicitudes-cambio', false)
            ->assertDontSee('/admin/cobros"', false);

        $this->assertSame(5, substr_count($response->getContent(), "'ct-nav-link'") + preg_match_all('/class="ct-nav-link[ "]/', $response->getContent()));
    }

    public function test_finance_views_are_grouped_in_four_tabs(): void
    {
        $user = User::factory()->make(['activo' => true]);

        $this->actingAs($user)->get('/admin/configuracion-precios')
            ->assertOk()
            ->assertSeeInOrder(['ct-tabs', 'Impuestos', 'Movimientos', 'Libros', 'Ajustes', 'ct-subtabs', 'Precios', 'Plan de cuentas', 'Clientes y proveedores'], false);
    }

    public function test_stock_tarjetas_and_contabilidad_screens_load_in_admin_panel(): void
    {
        $user = User::factory()->make(['activo' => true]);

        $this->actingAs($user)->get('/admin/inventario')
            ->assertOk()
            ->assertSee('ct-topnav', false)
            ->assertSee('Inventario');

        $this->actingAs($user)->get('/admin/contabilidad')->assertRedirect('/admin/contabilidad/resumen');

        $this->actingAs($user)->followingRedirects()->get('/admin/contabilidad')
            ->assertOk()
            ->assertSee('ct-topnav', false)
            ->assertSee('IVA y F29')
            ->assertSee('Caja y márgenes');
    }

    public function test_theme_css_uses_the_clicktap_celeste_palette_and_top_bar_rules(): void
    {
        $themeCss = file_get_contents(public_path('build/admin/theme.css'));

        $this->assertStringContainsString('--ct-blue:#1559ee', $themeCss);
        $this->assertStringContainsString('--ct-celeste:#edf2fb', $themeCss);
        $this->assertStringContainsString('ct-topnav', $themeCss);
        $this->assertStringContainsString('ct-nav-link', $themeCss);
        $this->assertStringContainsString('ct-nav-indicator', $themeCss);
        $this->assertStringNotContainsString('#b6ff00', $themeCss);
    }
}
