<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Code Length
    |--------------------------------------------------------------------------
    |
    | How many digits each sign-in code carries. Longer codes are harder to
    | guess but more tedious to type; six is the usual compromise.
    |
    */

    'length' => (int) env('OTP_LENGTH', 6),

    /*
    |--------------------------------------------------------------------------
    | Lifetime
    |--------------------------------------------------------------------------
    |
    | The number of minutes a code stays usable after it is issued.
    |
    */

    'ttl' => (int) env('OTP_TTL', 10),

    /*
    |--------------------------------------------------------------------------
    | Maximum Attempts
    |--------------------------------------------------------------------------
    |
    | How many wrong guesses a single code tolerates before it is burnt. With
    | no limit on how often a code may be asked for, this is what keeps a
    | short numeric code out of reach of brute force. A burnt code costs
    | nobody a wait: a new one can be requested straight away.
    |
    */

    'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),

    /*
    |--------------------------------------------------------------------------
    | Delivery Log Channel
    |--------------------------------------------------------------------------
    |
    | Codes are emailed. Enabling "log_codes" additionally writes each code in
    | the clear to the channel below, which is convenient while developing and
    | a plain credential leak anywhere else. It defaults to off on purpose.
    |
    */

    'log_codes' => (bool) env('OTP_LOG_CODES', false),

    'log_channel' => env('OTP_LOG_CHANNEL', 'otp'),

];
