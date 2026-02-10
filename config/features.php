<?php

return [
    /*
     |--------------------------------------------------------------------------
     | Feature Flags
     |--------------------------------------------------------------------------
     |
     | Toggle experimental/optional features via .env.
     |
     */

    // Enable creating one or more DDT from an existing invoice
    'ddt_from_invoice' => (bool) env('FEATURE_DDT_FROM_INVOICE', false),
];
