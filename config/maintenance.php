<?php

return [
    /*
     * Site-wide mode controlled from the admin settings. Admins, /admin and
     * the health endpoint /up stay available while the mode is enabled.
     */
    'enabled' => false,
    'mode' => 'maintenance',
];
