<?php

return [
    // What we charge users on top of Pixelforge's cost, in whole percent.
    'markup_percent' => (int) env('PIXELFORGE_MARKUP_PERCENT', 25),

    // Credit granted to every new account, in USD (decimal string).
    'signup_credit_usd' => env('SIGNUP_CREDIT_USD', '2.00'),

    // Amounts offered by the (fake) "Buy credits" action, in USD.
    'top_up_options_usd' => ['5.00', '10.00', '25.00'],
];
