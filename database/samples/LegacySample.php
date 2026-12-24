<?php

namespace Database\Samples;

/**
 * An invented file in the format of the predecessor program, for trying out and testing the import.
 * Everything in it is made up; the networks come from the ranges reserved for documentation.
 */
class LegacySample
{
    /**
     * Without any fault: 3 units, 3 categories, 7 links, 4 badges, 3 quick links, 2 footer links, 2 messages.
     *
     * @return array<string, mixed>
     */
    public static function good(): array
    {
        return [
            'settings' => [
                'branding' => ['title' => 'Sample start', 'subtitle' => 'Links of the sample company'],
                'theme' => ['primaryColor' => '#225588', 'headerGradient' => 'linear-gradient(red, blue)'],
                'layout' => ['columns' => 3, 'mode' => 'masonry'],
                'features' => ['disable_export' => false],
                'default_lang' => 'en',
            ],
            'units' => [
                'red' => ['name' => 'Red workshop', 'shortName' => 'RW', 'urlCode' => 'rw', 'contacts' => 'Extension 100', 'facebook' => 'https://social.example.com/red', 'mainPage' => 'https://red.example.com', 'ipPrefixes' => ['192.0.2', '198.51.100']],
                'blue' => ['name' => 'Blue warehouse', 'shortName' => 'BW', 'urlCode' => 'BW', 'contacts' => 'Extension 200', 'facebook' => '', 'mainPage' => '', 'ipPrefixes' => ['203.0.113.']],
                'green' => ['name' => 'Green garden', 'shortName' => '', 'urlCode' => 'green', 'ipPrefixes' => []],
            ],
            'messages' => [
                ['id' => 'm1', 'title' => 'Inventory', 'content' => 'The warehouse is closed.', 'severity' => 'danger', 'valid_from' => '2027-01-10', 'valid_to' => '2027-01-12', 'is_active' => true, 'units' => ['blue']],
                ['id' => 'm2', 'title' => 'New printer', 'content' => '', 'severity' => 'success', 'is_active' => false, 'units' => ['all']],
            ],
            'pinned' => [
                ['label' => 'Mail', 'url' => 'https://mail.example.com', 'icon' => 'bi-envelope', 'units' => ['all']],
                ['label' => 'Machines', 'url' => 'https://machines.example.com', 'icon' => 'bi-gear-fill', 'units' => ['red']],
                ['label' => 'Phone book', 'url' => 'https://phone.example.com', 'icon' => 'bi bi-telephone'],
            ],
            'categories' => [
                ['id' => 'daily', 'title' => 'Daily', 'icon' => 'bi-sun', 'column' => 1, 'links' => [
                    ['title' => 'Timesheet', 'url' => ['red' => 'https://time.example.com/red', 'blue' => 'https://time.example.com/blue'], 'units' => ['all'], 'notes' => '', 'relatedLinks' => []],
                    ['title' => 'Canteen', 'url' => 'http://canteen.example.com', 'urlLabel' => 'today', 'units' => ['all'], 'notes' => 'Order before ten', 'notesPerUnit' => ['red' => 'Second floor', 'blue' => "Ground floor\nNext to the gate"], 'relatedLinks' => [
                        ['label' => 'Menu', 'url' => 'https://canteen.example.com/menu', 'hint' => 'This week', 'units' => ['all']],
                        ['label' => 'Allergens', 'url' => '', 'hint' => ''],
                        ['label' => 'Red table', 'url' => 'https://canteen.example.com/red', 'units' => ['red']],
                    ]],
                    ['title' => 'Helpdesk', 'url' => '', 'units' => ['all'], 'notes' => 'Extension 555', 'helpUrl' => 'mailto:helpdesk@example.com', 'important' => true],
                ]],
                ['id' => 'work', 'title' => 'Árvíztűrő tools', 'icon' => 'bi-wrench-adjustable', 'column' => 2, 'links' => [
                    ['title' => 'Drawings', 'url' => 'https://drawings.example.com', 'units' => ['red'], 'helpUrl' => ''],
                    ['title' => 'Stock', 'url' => 'https://stock.example.com', 'units' => ['blue', 'green'], 'notesPerUnit' => [], 'extraLinks' => [
                        ['label' => 'Scanner', 'url' => 'https://stock.example.com/scan', 'units' => ['blue']],
                    ]],
                ]],
                ['id' => 'other', 'title' => 'Other', 'column' => 3, 'links' => [
                    ['title' => 'Weather', 'url' => 'https://weather.example.com'],
                    ['title' => 'Watering', 'url' => 'https://water.example.com', 'units' => ['green']],
                ]],
            ],
            'footer' => ['links' => [
                ['label' => 'Rules', 'url' => 'https://rules.example.com'],
                ['label' => 'Contact', 'url' => 'mailto:office@example.com'],
            ]],
        ];
    }

    /**
     * The same with one of every usual fault. The comments give the code the report has to show.
     *
     * @return array<string, mixed>
     */
    public static function faulty(): array
    {
        $data = self::good();

        $data['units']['grey'] = ['name' => 'Grey office', 'urlCode' => 'rw', 'ipPrefixes' => []]; // unit-code-taken
        $data['units']['green']['ipPrefixes'] = ['192.0.2', '192.0.2.300', 'x']; // network-taken, bad-network, bad-network
        $data['messages'][] = ['title' => 'Backwards', 'valid_from' => '2027-02-02', 'valid_to' => '2027-02-01', 'is_active' => true, 'units' => ['all']]; // refused
        $data['pinned'][] = ['label' => 'Script', 'url' => 'javascript:alert(1)', 'units' => ['all']]; // bad-address
        $data['categories'][0]['links'][] = ['title' => '', 'url' => 'https://example.com', 'units' => ['all']]; // missing-name
        $data['categories'][0]['links'][] = ['title' => 'No scheme', 'url' => 'www.example.com', 'units' => ['all'], 'relatedLinks' => [['label' => 'Child', 'url' => 'https://example.com']]]; // bad-address, parent-skipped
        $data['categories'][0]['links'][] = ['title' => 'Bad help', 'url' => 'https://example.com', 'helpUrl' => 'file:///x', 'units' => ['all']]; // bad-address
        $data['categories'][1]['links'][] = ['title' => 'Unknown unit', 'url' => 'https://example.com', 'units' => ['purple']]; // unknown-unit
        $data['categories'][1]['links'][] = ['title' => 'Unknown address', 'url' => ['purple' => 'https://example.com'], 'units' => ['all']]; // unknown-unit
        $data['categories'][1]['links'][] = ['title' => 'Nowhere', 'url' => 'https://example.com', 'units' => []]; // no-unit (only a remark)
        $data['categories'][1]['links'][1]['extraLinks'][] = 'not a badge'; // bad-structure
        $data['categories'][] = ['id' => 'bad', 'title' => '', 'column' => 1, 'links' => [['title' => 'Lost', 'url' => 'https://example.com']]]; // missing-name, parent-skipped
        $data['footer']['links'][] = ['label' => 'Empty', 'url' => '']; // bad-address

        return $data;
    }
}
