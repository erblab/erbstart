<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Models\Unit;
use App\Models\UnitNetwork;
use App\StartPage\VisitorAddress;
use App\Support\Labels;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * What the program knows about the computer that asks: its address, its unit, and whether the request came through a
 * listed proxy. Most mistakes of the network settings can be seen here at once.
 */
class NetworkCheck extends Page
{
    protected static ?string $slug = 'network-check';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?int $navigationSort = 15;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', UnitNetwork::class) ?? false;
    }

    public static function getNavigationGroup(): string
    {
        return __('System');
    }

    public static function getNavigationLabel(): string
    {
        return __('Network check');
    }

    public function getTitle(): string
    {
        return __('Network check');
    }

    public function getSubheading(): string
    {
        return __('It is about the computer you are looking at this page from. Open it on a computer of the unit to see which page that one gets.');
    }

    public function content(Schema $schema): Schema
    {
        $server = request()->server->all();
        $proxies = config('trustedproxy.proxies');
        // The same code as on the start page, so both see the same.
        $address = VisitorAddress::of($server, $proxies);
        $unit = Unit::forAddress($address);
        $setting = Setting::current();
        $caller = (string) ($server['REMOTE_ADDR'] ?? '');
        $isForwarded = filled($server['HTTP_X_FORWARDED_FOR'] ?? null);
        $isBelieved = VisitorAddress::comesThroughProxy($server, $proxies);
        $isThroughProxy = $isForwarded && $isBelieved;

        return $schema->components([
            Callout::make(__('There is a proxy that is not listed'))->warning()
                ->description(__('The request was forwarded by :address, but the program does not believe it, so every visitor seems to come from there. If this is your own reverse proxy, this has to be set for the program: TRUSTED_PROXIES=:address', ['address' => $caller]))
                ->visible($isForwarded && ! $isBelieved),
            Callout::make(__('Every direct caller is believed'))->warning()
                ->description(__('TRUSTED_PROXIES is *. This is only right where nobody can reach the program without the proxy, for example on your own computer.'))
                ->visible(in_array($proxies, ['*', '**'], true)),
            Section::make()->columns(['default' => 1, 'sm' => 2])->schema([
                TextEntry::make('address')->label(__('Address of this computer'))->state($address)->copyable()->weight('bold'),
                TextEntry::make('unit')->label(Labels::field('unit_id'))->weight('bold')
                    ->state($unit === null ? __('None of them') : $unit->name)
                    ->helperText(match (true) {
                        Unit::query()->count() === 1 => __('There is a single unit, so everybody gets its page, whatever the network is.'),
                        $unit === null && $setting->isLimitedToOwnNetwork() => __('It gets the message instead of a start page, and the page of no unit opens here, because that is how it is set at the look. To change this, add a network with this address to a unit.'),
                        $unit === null && $setting->isChoosingOff() => __('It gets the message instead of a start page, because choosing is switched off at the look. To change this, add a network with this address to a unit.'),
                        $unit === null => __('It gets the page for choosing. To change this, add a network with this address to a unit.'),
                        default => __('The start page shows this unit here.').($setting->isLimitedToOwnNetwork() ? ' '.__('The pages of the other units do not open here.') : ''),
                    }),
                TextEntry::make('proxy')->label(__('Came through a listed proxy'))->state($isThroughProxy ? __('yes') : __('no')),
                TextEntry::make('caller')->label(__('Direct caller'))->state($caller)
                    ->helperText($isThroughProxy ? __('This is the proxy. The address of the computer comes from what it has forwarded.') : __('Nobody is in between, or the program does not know about it.')),
            ]),
        ]);
    }
}
