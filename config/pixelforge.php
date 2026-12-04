<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pixelforge API
    |--------------------------------------------------------------------------
    |
    | Use one API key per environment (local and deployed). Each key has its
    | own webhook URL and signing secret, but rate limits are shared by the
    | whole Pixelforge account.
    |
    */

    'base_url' => env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1'),

    'api_key' => env('PIXELFORGE_API_KEY'),

    'webhook_secret' => env('PIXELFORGE_WEBHOOK_SECRET'),

    /*
    | Webhooks signed more than this many seconds before or after "now" are
    | rejected, which stops an old captured request from being replayed.
    */

    'webhook_tolerance_seconds' => 300,

    /*
    |--------------------------------------------------------------------------
    | Pricing
    |--------------------------------------------------------------------------
    |
    | Users pay Pixelforge's cost plus this markup. The markup is applied to
    | the exact provider cost and rounded half up to a whole nanodollar.
    |
    */

    'markup_percent' => 25,

    /*
    | Pixelforge allows 3 generations queued or processing at once per account.
    | We check our own count first so we don't spend a request on a sure 429.
    */

    'max_concurrent_generations' => 3,

    /*
    |--------------------------------------------------------------------------
    | Credits
    |--------------------------------------------------------------------------
    |
    | Credits are US dollars. New users start with a signup credit, so they can
    | generate straight away. "Buy credits" is a fake purchase of one of these
    | packs, in whole dollars; any other amount is rejected.
    |
    */

    'signup_credit_nanos' => 1_000_000_000,

    'credit_packs_usd' => [5, 10, 25],

    /*
    | Used for estimates only when GET /v1/pricing cannot be reached. Same
    | shape as that response. Actual charges always use the rates stored on
    | each generation, never this list.
    */

    'fallback_price_list' => [
        'rates' => [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ],
        'tokens' => [
            'characters_per_text_token' => 4,
            'text_token_variance' => '0.15',
            'per_reference_image' => 765,
            'output' => [
                'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
            ],
            'reasoning' => [
                'low' => ['min' => 0, 'max' => 500],
                'medium' => ['min' => 200, 'max' => 2000],
                'high' => ['min' => 1000, 'max' => 8000],
            ],
        ],
    ],

];
