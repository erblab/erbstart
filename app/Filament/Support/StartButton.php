<?php

namespace App\Filament\Support;

use App\Models\Setting;
use App\Models\Unit;
use App\StartPage\VisitorAddress;
use Illuminate\Contracts\View\View;

/**
 * The way from the editor to the start page: one click to what this computer gets, and a list of the pages of the units.
 * The list has only what opens from here, by the same rules as App\StartPage\Front.
 */
class StartButton
{
    public static function view(): View
    {
        $count = Unit::query()->count();
        $setting = Setting::current();
        $here = Unit::forAddress(VisitorAddress::of(request()->server->all(), config('trustedproxy.proxies')));

        return view('filament.start-button', [
            'isShown' => $count > 0,
            // With a single unit the button leads to it already.
            'units' => ContentResource::units()->filter(fn (Unit $unit): bool => $count > 1 && (! $setting->isLimitedToOwnNetwork() || $unit->is($here))),
            'canChoose' => $count > 1 && $here === null && ! $setting->isChoosingOff(),
        ]);
    }
}
