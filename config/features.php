<?php

return [
    /*
     |--------------------------------------------------------------------------
     | Feature Flags
     |--------------------------------------------------------------------------
     |
     | Legacy defaults retained for test fixtures. Runtime feature state is
     | stored per tenant and managed by the platform.
     |
     */

    // Enable creating one or more DDT from an existing invoice
    'ddt_from_invoice' => (bool) env('FEATURE_DDT_FROM_INVOICE', false),

    // Enable/disable the WorkOrder engine (worker portal, workforce management, DDT workorders, and ticket workorders when Assistance is enabled)
    'workorder' => (bool) env('FEATURE_WORKORDER', true),

    // Enable/disable the Assistance module (subscriptions, customer subscriptions, tickets, notifications)
    'assistance' => (bool) env('FEATURE_ASSISTANCE', true),

    // Enable/disable the Accounting module (prima nota, scadenze, pagamenti, piano dei conti)
    'accounting' => (bool) env('FEATURE_ACCOUNTING', true),

    // Enable/disable sending invoices to FatturaPA (UI links + send endpoints)
    'fatturapa_send' => (bool) env('FEATURE_FATTURAPA_SEND', true),

    // Enable/disable the whole Third-Party Processing module (price lists, inbound DDTS, third-party outbound logic)
    'third_party' => (bool) env('FEATURE_THIRD_PARTY', false),

    // Enable/disable the sales agent module (agent registry, assigned sales cases, agent portal, outcome reporting)
    'sales_agents' => (bool) env('FEATURE_SALES_AGENTS', false),

    // Enable/disable the agenda commitments module (admin, agents, workers, reminders)
    'agenda' => (bool) env('FEATURE_AGENDA', true),
];
