<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Route
    |--------------------------------------------------------------------------
    |
    | The path that printers poll. Enter its full URL in the CloudPRNT settings
    | of the printer, e.g. https://your-app.example/cloudprnt. Do not use the
    | "web" middleware group: printers have no session or CSRF token.
    |
    */

    'route' => '/cloudprnt',
    'middleware' => [],

    /*
    |--------------------------------------------------------------------------
    | Login
    |--------------------------------------------------------------------------
    |
    | The user name and password entered in the printer, at most 63 characters
    | each. To give every printer its own login, set "authenticator" to your own
    | PrinterAuthenticatorInterface class instead.
    |
    | Without a login anyone who can reach the route can download print jobs, so
    | requests fail until you set one. Only allow it when something else, such as
    | your web server, protects the route.
    |
    */

    'username' => env('CLOUDPRNT_USERNAME'),
    'password' => env('CLOUDPRNT_PASSWORD'),
    'authenticator' => null,
    'allow_without_login' => (bool) env('CLOUDPRNT_ALLOW_WITHOUT_LOGIN', false),

    /*
    |--------------------------------------------------------------------------
    | Jobs
    |--------------------------------------------------------------------------
    |
    | Where jobs wait for the printer: "database", "filesystem", or your own
    | PrintJobQueueInterface class.
    |
    */

    'queue' => 'database',
    'queue_dir' => null, // for "filesystem"; null is storage/app/cloudprnt

    /*
    |--------------------------------------------------------------------------
    | Printers
    |--------------------------------------------------------------------------
    |
    | Where printers that poll are remembered: "database", "none", or your own
    | PrinterRepositoryInterface class. Null is "database" with the database
    | queue, and otherwise "none".
    |
    */

    'printers' => null,

    /*
    |--------------------------------------------------------------------------
    | Database
    |--------------------------------------------------------------------------
    |
    | Set these before you run the migrations. Null is the default connection.
    |
    */

    'connection' => null,
    'tables' => [
        'printer' => 'cloudprnt_printers',
        'print_job' => 'cloudprnt_print_jobs',
    ],

];
