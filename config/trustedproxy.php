<?php

return [

    /*
     * Only these proxies are believed when they forward the visitor's address. By default none: otherwise anyone could
     * claim any address and get another unit's page, or slip past the login limit.
     */
    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
