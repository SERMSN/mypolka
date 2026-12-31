<?php

return [
    'default_country' => env('PHONE_DEFAULT_COUNTRY', 'RU'),

    /**
     * Supported country codes for the phone input. "digits" is the number of
     * national digits after the dial code; "groups" describes the mask.
     */
    'countries' => [
        ['code' => 'RU', 'dial' => '7', 'digits' => 10, 'groups' => [3, 3, 2, 2]],
        ['code' => 'KZ', 'dial' => '7', 'digits' => 10, 'groups' => [3, 3, 2, 2]],
        ['code' => 'BY', 'dial' => '375', 'digits' => 9, 'groups' => [2, 3, 2, 2]],
        ['code' => 'UA', 'dial' => '380', 'digits' => 9, 'groups' => [2, 3, 2, 2]],
        ['code' => 'UZ', 'dial' => '998', 'digits' => 9, 'groups' => [2, 3, 2, 2]],
        ['code' => 'KG', 'dial' => '996', 'digits' => 9, 'groups' => [2, 3, 2, 2]],
        ['code' => 'TJ', 'dial' => '992', 'digits' => 9, 'groups' => [2, 3, 2, 2]],
        ['code' => 'AM', 'dial' => '374', 'digits' => 8, 'groups' => [2, 3, 3]],
        ['code' => 'AZ', 'dial' => '994', 'digits' => 9, 'groups' => [2, 3, 2, 2]],
        ['code' => 'MD', 'dial' => '373', 'digits' => 8, 'groups' => [2, 3, 3]],
        ['code' => 'GE', 'dial' => '995', 'digits' => 9, 'groups' => [2, 3, 2, 2]],
    ],
];
