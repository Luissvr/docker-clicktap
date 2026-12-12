<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class CtSelectComponentTest extends TestCase
{
    public function test_it_renders_every_option_with_its_label_hint_and_typed_value(): void
    {
        $html = Blade::render('<x-ct-select model="targetAlbum" label="Agregar al álbum" placeholder="Elegir álbum" :options="$options" />', [
            'options' => [
                'a1' => ['label' => 'Ruta Concepción', 'hint' => 'Centro · 12/12/2026'],
                25 => '25 por vista',
            ],
        ]);

        $this->assertStringContainsString('role="listbox"', $html);
        $this->assertStringContainsString('aria-label="Agregar al álbum"', $html);
        $this->assertStringContainsString('Ruta Concepción', $html);
        $this->assertStringContainsString('Centro · 12/12/2026', $html);
        $this->assertStringContainsString('data-value="&quot;a1&quot;"', $html);
        $this->assertStringContainsString('data-value="25"', $html);
        $this->assertStringContainsString('data-search="ruta concepcion centro', $html);
        $this->assertStringContainsString('Elegir álbum', $html);
    }

    public function test_live_and_deferred_binding_follow_the_live_flag(): void
    {
        $live = Blade::render('<x-ct-select model="sort" label="Ordenar" :options="[\'a\' => \'A\']" />');
        $deferred = Blade::render('<x-ct-select model="targetAlbum" label="Álbum" :live="false" :options="[\'a\' => \'A\']" />');

        $this->assertStringContainsString("\$wire.entangle('sort').live", $live);
        $this->assertStringContainsString("\$wire.entangle('targetAlbum')", $deferred);
        $this->assertStringNotContainsString("\$wire.entangle('targetAlbum').live", $deferred);
    }

    public function test_search_appears_automatically_with_more_than_eight_options(): void
    {
        $few = Blade::render('<x-ct-select model="m" label="Pocas" :options="range(1, 8)" />');
        $many = Blade::render('<x-ct-select model="m" label="Muchas" :options="range(1, 9)" />');

        $this->assertStringNotContainsString('class="ct-select-search"', $few);
        $this->assertStringContainsString('class="ct-select-search"', $many);
    }

    public function test_filter_select_wraps_the_shared_selector_and_applies_changes_live(): void
    {
        $html = Blade::render('<x-filter-select model="estado" label="Estado" :options="[\'todos\' => \'Todos\']" />');

        $this->assertStringContainsString('ct-select ct-select--field', $html);
        $this->assertStringContainsString("\$wire.entangle('estado').live", $html);
        $this->assertStringNotContainsString('<select', $html);
    }
}
