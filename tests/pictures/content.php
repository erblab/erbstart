<?php

/*
 * Invented content for the pictures of the handbooks, in English and in Hungarian. Runs in "artisan tinker" of a throwaway
 * installation; LANGUAGE and PASSWORD come from the environment. Everything in it is made up.
 */

use App\Enums\Role;
use App\Enums\Severity;
use App\Models\Badge;
use App\Models\Category;
use App\Models\FooterLink;
use App\Models\Link;
use App\Models\Message;
use App\Models\QuickLink;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;

$isHungarian = getenv('LANGUAGE') === 'hu';
$t = fn (string $english, string $hungarian): string => $isHungarian ? $hungarian : $english;

Setting::current()->update(['title' => $t('Sample company', 'Minta cég'), 'columns' => 3, 'locale' => getenv('LANGUAGE')]);

$office = Unit::create(['name' => $t('Office', 'Iroda'), 'short_name' => $t('Office', 'Iroda'), 'slug' => $t('office', 'iroda'), 'icon' => 'building', 'description' => $t('Papers, letters', 'Ügyintézés, iratok')]);
$workshop = Unit::create(['name' => $t('Workshop', 'Műhely'), 'short_name' => $t('Workshop', 'Műhely'), 'slug' => $t('workshop', 'muhely'), 'icon' => 'tools', 'description' => $t('Machines, materials', 'Gépek, anyagok')]);
$office->networks()->create(['cidr' => '192.0.2.0/24']);
$office->networks()->create(['cidr' => '2001:db8:1::/64']);
$workshop->networks()->create(['cidr' => '198.51.100.0/24']);

$categories = [
    [1, 'sun', $t('Daily', 'Naponta'), [
        [$t('Timesheet', 'Jelenléti ív'), 'time', $t('Until **Friday noon**.', '**Péntek délig** kell leadni.'), []],
        [$t('Canteen', 'Étkezde'), 'canteen', $t('Order before ten.', 'Rendelés tíz óráig.'), [$t('Menu', 'Étlap')]],
        [$t('Room booking', 'Teremfoglalás'), 'rooms', null, []],
        [$t('Holiday request', 'Szabadságkérés'), 'holiday', null, [$t('Rules', 'Szabályok')]],
    ]],
    [1, 'truck', $t('Travel', 'Utazás'), [
        [$t('Company cars', 'Céges autók'), 'cars', null, []],
        [$t('Train tickets', 'Vonatjegy'), 'trains', null, []],
    ]],
    [2, 'tools', $t('Tools', 'Eszközök'), [
        [$t('Stock list', 'Készletlista'), 'stock', null, [$t('Shortages', 'Hiánycikkek'), $t('Orders', 'Rendelések')]],
        [$t('Drawings', 'Tervrajzok'), 'drawings', null, []],
        [$t('Printers', 'Nyomtatók'), 'printers', $t('Paper is in the cupboard on the first floor.', 'Papír az első emeleti szekrényben.'), []],
    ]],
    [3, 'question-circle', $t('Help', 'Segítség'), [
        [$t('Report a fault', 'Hibabejelentés'), 'faults', null, []],
        [$t('Forgotten password', 'Elfelejtett jelszó'), 'password', null, []],
        [$t('First day at work', 'Első munkanap'), 'first-day', null, [$t('Checklist', 'Teendők')]],
    ]],
];

foreach ($categories as [$column, $icon, $title, $links]) {
    $category = Category::create(['title' => $title, 'icon' => $icon, 'column' => $column]);

    foreach ($links as [$name, $address, $note, $badges]) {
        $link = Link::create(['category_id' => $category->id, 'name' => $name, 'url' => "https://{$address}.example.com", 'note' => $note, 'is_shared' => true, 'is_highlighted' => $address === 'faults',
            'help_text' => $address === 'stock' ? $t('Ask the storekeeper for the right to change it.', 'Módosítási jogot a raktáros ad.') : null]);

        foreach ($badges as $label) {
            Badge::create(['link_id' => $link->id, 'label' => $label, 'url' => "https://{$address}.example.com/more", 'is_shared' => true]);
        }
    }
}

foreach ([[$t('Mail', 'Levelezés'), 'envelope', 'mail'], [$t('Calendar', 'Naptár'), 'calendar3', 'calendar'], [$t('Phone book', 'Telefonkönyv'), 'telephone', 'phone']] as [$label, $icon, $address]) {
    QuickLink::create(['label' => $label, 'icon' => $icon, 'url' => "https://{$address}.example.com", 'is_shared' => true]);
}

FooterLink::create(['label' => $t('About us', 'Rólunk'), 'icon' => 'building', 'url' => 'https://www.example.com', 'is_shared' => true]);
Message::create(['title' => $t('Stocktaking', 'Leltár'), 'body' => $t('The storehouse is closed until Wednesday.', 'A raktár szerdáig zárva tart.'), 'severity' => Severity::Warning, 'is_active' => true, 'is_shared' => true]);

User::create(['name' => $t('Sample Admin', 'Minta Admin'), 'username' => 'admin', 'password' => getenv('PASSWORD'), 'role' => Role::Admin, 'locale' => getenv('LANGUAGE')]);
$editor = User::create(['name' => $t('Sample Editor', 'Minta Szerkesztő'), 'username' => 'editor', 'password' => getenv('PASSWORD'), 'role' => Role::Editor, 'locale' => getenv('LANGUAGE')]);
$editor->units()->attach($workshop);
