<?php

namespace Tests\Feature;

use Filament\Facades\Filament;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentColor;
use Filament\Support\View\Components\ButtonComponent;
use Tests\TestCase;

class BrandColourTest extends TestCase
{
    public function test_buttons_have_the_brand_colour_in_light_and_in_dark(): void
    {
        Filament::setCurrentPanel('admin');
        Filament::bootCurrentPanel();
        $primary = FilamentColor::getColor('primary');
        $shades = ButtonComponent::make()->getColorMap($primary);

        // #0e7490, which is Cyan 700 in the usual palette.
        $this->assertSame([Color::Cyan[700], Color::Cyan[700]], [$primary[$shades['bg']], $primary[$shades['dark:bg']]]);
    }
}
