<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Service Account
    |--------------------------------------------------------------------------
    |
    | Path to the Firebase service account JSON downloaded from the Firebase
    | console. A relative path is resolved from the application base path.
    | The file is never logged; only its path appears in error messages.
    |
    */

    'credentials' => env('FIREBASE_CREDENTIALS', 'storage/app/firebase-service-account.json'),

    /*
    |--------------------------------------------------------------------------
    | Project ID
    |--------------------------------------------------------------------------
    |
    | Optional override. When empty, the project_id inside the service account
    | file is used.
    |
    */

    'project_id' => env('FIREBASE_PROJECT_ID'),

    /*
    |--------------------------------------------------------------------------
    | Synchronous Delivery
    |--------------------------------------------------------------------------
    |
    | Pushes are queued so an API response never waits on Firebase. When no
    | queue worker is running, set FCM_SYNC=true (or QUEUE_CONNECTION=sync) and
    | the notification is delivered inside the request instead.
    |
    */

    'sync' => (bool) env('FCM_SYNC', false),

];
