<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Online payment gateways
    |--------------------------------------------------------------------------
    |
    | Owner-authorized payments are OFF by default. A production deployment
    | must explicitly opt in with PAYMENTS_ENABLED=true AND configure the
    | Stripe/Flutterwave keys. While disabled, every checkout, verification,
    | invoice-creation and webhook route is rejected server-side; no order,
    | subscription or payout can be created and no payment UI is shown.
    |
    | Enabling payments is a separate owner decision; no paid resource or
    | gateway is provisioned by this codebase.
    |
    */

    'enabled' => (bool) env('PAYMENTS_ENABLED', false),

];
