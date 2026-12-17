<?php

/*
|--------------------------------------------------------------------------
| Platform operator
|--------------------------------------------------------------------------
|
| The company that owns and operates the Inventra platform, as shown on the public website and
| in its legal pages. This is published identity, not tenant data: a subscribing Business's own
| name, address and receipt details live in BusinessSettings and are never read from here.
|
*/

return [

    'product_name' => 'Inventra',

    'legal_name' => 'DANCHO RESOURCE LTD',

    'country' => 'Nigeria',

    'registered_office' => [
        'No. 20, Safety Covenant Estate',
        'Festac, Amuwo-Odofin',
        'Lagos State 102102',
        'Nigeria',
    ],

    'email' => 'info@getinventra.app',

    // E.164 for tel: links; the display form is grouped for reading.
    'phone' => '+2348131695846',
    'phone_display' => '+234 813 169 5846',

    'website' => 'https://getinventra.app',

    // Shown as "Last updated" on the Privacy Policy and Terms of Service. Change it whenever the
    // wording of either document changes.
    'legal_updated_at' => '2026-12-14',

];
