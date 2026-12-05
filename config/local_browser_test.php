<?php

return [
    'enabled' => (bool) env('LOCAL_BROWSER_TEST', false),
    'database' => env('LOCAL_BROWSER_TEST_DATABASE'),
    'mail_recipient' => env('LOCAL_BROWSER_TEST_MAIL_RECIPIENT'),
];
