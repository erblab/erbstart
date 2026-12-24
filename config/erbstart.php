<?php

use App\Support\Places;

return [

    /*
     * The folder of the ready-made start pages. The start page is served without reading the settings file, so if it is
     * somewhere else, that has to be a real environment variable (ERBSTART_PAGES, or ERBSTART_DATA for the folder of all
     * the data) of the web server and of the command line too.
     */
    'pages' => Places::pages(),

    /*
     * The folder of the full backups. By default next to the database.
     */
    'backups' => env('ERBSTART_BACKUPS'),

    /*
     * The language of the start page and of the login, as long as nobody has chosen another one.
     */
    'locale' => env('APP_LOCALE', 'en'),

    /*
     * Languages that belong to this installation, not to the program: an update leaves them alone.
     */
    'languages' => Places::data().'/lang',

    /*
     * The line at the bottom of every page: the address of the program, the years, and the address of its maker. Fixed
     * on purpose; nothing is loaded from these addresses.
     */
    'credit' => [
        'program' => 'https://start.erb.hu',
        'years' => '2026–2027',
        'maker' => 'https://erb.hu',
    ],

];
