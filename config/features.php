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

    // Enable/disable the whole WorkOrder module (worker portal, DDT linkage, workforce management UI)
    'workorder' => (bool) env('FEATURE_WORKORDER', true),

    // Enable/disable the Assistance module (subscriptions, customer subscriptions, tickets, notifications)
    'assistance' => (bool) env('FEATURE_ASSISTANCE', true),

    // Enable/disable sending invoices to FatturaPA (UI links + send endpoints)
    'fatturapa_send' => (bool) env('FEATURE_FATTURAPA_SEND', true),
];
