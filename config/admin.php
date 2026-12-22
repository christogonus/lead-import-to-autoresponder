<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Lead2Crm administrators
    |--------------------------------------------------------------------------
    |
    | The email addresses allowed into the admin area, comma-separated in
    | ADMIN_EMAILS. An address only counts once its owner has verified it, so
    | nobody can claim admin rights by registering an admin's address first.
    |
    */

    'emails' => array_values(array_filter(array_map(
        fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('ADMIN_EMAILS', '')),
    ))),

];
