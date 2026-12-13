<?php

return [
    // The release this code is, from the VERSION file.
    'version' => trim(file_get_contents(base_path('VERSION'))),

    // First site and admin, created by `php artisan migrate --seed`.
    'initial' => [
        'site' => env('STOCKR_SITE_NAME', 'Main site'),
        'name' => env('STOCKR_ADMIN_NAME', 'Administrator'),
        'email' => env('STOCKR_ADMIN_EMAIL', 'admin@stockr.test'),
        'password' => env('STOCKR_ADMIN_PASSWORD'),
    ],

    // Put in front of the SKUs StockR makes up for parts saved without one.
    // An admin can change it on the Settings page; this is the starting value.
    'sku_prefix' => env('STOCKR_SKU_PREFIX', 'STKR-'),

    // Barcodes and scanning. false hides every barcode field, scan box, the
    // phone scanner and the barcodes on printed labels; codes can still be typed.
    'barcodes' => (bool) env('STOCKR_BARCODES', true),

    // Tags on items. false hides the Tags list in Setup, the tag picker on
    // items, tag filters and tags in the API. Tags already set are kept.
    'tags' => (bool) env('STOCKR_TAGS', true),

    // Where passwords are checked: "local" (StockR's own accounts) or "ldap"
    // (your directory; the server is set with LDAP_* in .env, see config/ldap.php).
    'auth' => env('STOCKR_AUTH', 'local'),

    'ldap' => [
        // The attribute people type to sign in: uid on OpenLDAP, sAMAccountName on Active Directory.
        'login_attribute' => env('LDAP_LOGIN_ATTRIBUTE', 'uid'),
        'email_attribute' => env('LDAP_EMAIL_ATTRIBUTE', 'mail'),
        'name_attribute' => env('LDAP_NAME_ATTRIBUTE', 'cn'),
        // Optional extra LDAP filter, to limit sign-in to a group, for example
        // (memberOf=cn=stockr,ou=groups,dc=example,dc=com)
        'filter' => env('LDAP_USER_FILTER'),
        // Without an invite, a directory account gets a StockR account only if
        // this is true, and then with this role and no sites until an admin adds some.
        'auto_create' => (bool) env('LDAP_AUTO_CREATE', false),
        'default_role' => env('LDAP_DEFAULT_ROLE', 'staff'),
    ],
];
