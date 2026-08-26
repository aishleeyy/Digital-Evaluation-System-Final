<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Authorization QR View Password
    |--------------------------------------------------------------------------
    |
    | Keep the real password in des-api/.env so it is never compiled into the
    | Angular frontend bundle or committed with normal source files.
    |
    */

    'qr_view_password' =>
        env(
            'ADMIN_AUTH_QR_VIEW_PASSWORD'
        ),
];