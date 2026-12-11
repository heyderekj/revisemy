<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Paid pricing (Plus + credit packs, sold through Polar)
    |--------------------------------------------------------------------------
    |
    | When false, create_checkout is disabled and public/agent copy steers
    | people to the free monthly credit pack.
    |
    */

    'pricing_enabled' => (bool) env('REVISEMY_PRICING_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Plans & credit grants
    |--------------------------------------------------------------------------
    |
    | Try (internal key `free`) refills lazily each month. Plus refills when
    | Polar bills the subscription (order.paid webhook), so `renews` only
    | describes the plan to agents — the refill itself is webhook-driven.
    |
    */

    'plans' => [
        'free' => [
            'name' => 'Try',
            'credits' => (int) env('REVISEMY_FREE_CREDITS', 40),
            'renews' => (bool) env('REVISEMY_FREE_CREDITS_RENEW', true),
            'review_retention_days' => (int) env('REVISEMY_FREE_RETENTION_DAYS', 7),
            'token_days' => (int) env('REVISEMY_FREE_TOKEN_DAYS', 90),
        ],
        'pro' => [
            'name' => 'Plus',
            'credits' => (int) env('REVISEMY_PRO_CREDITS', 150),
            'renews' => true,
            'review_retention_days' => (int) env('REVISEMY_PRO_RETENTION_DAYS', 90),
            'token_days' => (int) env('REVISEMY_PRO_TOKEN_DAYS', 365),
            'price_usd' => 10,
            // The yearly Plus product (polar.products.plus_yearly): nine months' price.
            'price_yearly_usd' => 90,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Credit packs (one-time Polar purchases)
    |--------------------------------------------------------------------------
    |
    | Any plan can buy one. Purchased credits never expire and are spent only
    | after the monthly grant runs out. The key is the product key below.
    |
    */

    'packs' => [
        'credits_100' => [
            'name' => '100 credits',
            'credits' => 100,
            'price_usd' => 10,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Polar
    |--------------------------------------------------------------------------
    |
    | Polar is merchant of record. `products` maps our product keys to Polar
    | product IDs; webhooks arrive at /polar/webhook.
    |
    */

    'polar' => [
        'server' => env('POLAR_SERVER', 'production'), // production | sandbox
        'access_token' => env('POLAR_ACCESS_TOKEN'),
        'webhook_secret' => env('POLAR_WEBHOOK_SECRET'),
        'products' => [
            'plus' => env('POLAR_PRODUCT_PLUS'),
            // Optional: Plus billed yearly. When set, the Plus checkout offers
            // both, and either one makes a workspace Plus.
            'plus_yearly' => env('POLAR_PRODUCT_PLUS_YEARLY'),
            // The same Polar product as the old 50-credit pack, repriced to
            // $10 on 2026-11-12, so either variable name finds it.
            'credits_100' => env('POLAR_PRODUCT_CREDITS_100', env('POLAR_PRODUCT_CREDITS_50')),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Try-token mint limits (shared API + homepage Livewire)
    |--------------------------------------------------------------------------
    |
    | Caps new workspaces per client IP so Try packs cannot be farmed forever.
    |
    | Both windows are checked, whichever trips first. Keep per_day above
    | per_hour or the hourly gate is dead code: an equal pair means the daily
    | counter always binds first and the hourly one can never fire.
    |
    | 3/hour shapes the burst; 12/day is the ceiling. A shared office or campus
    | NAT is one IP to us, so a flat 3/day turned every colleague after the
    | third into a support question.
    |
    */

    'try_token' => [
        'per_hour' => (int) env('REVISEMY_TRY_TOKEN_PER_HOUR', 3),
        'per_day' => (int) env('REVISEMY_TRY_TOKEN_PER_DAY', 12),
        // New workspaces from Connect (an assistant signing in), counted apart.
        'connect_per_hour' => (int) env('REVISEMY_CONNECT_PER_HOUR', 6),
        'connect_per_day' => (int) env('REVISEMY_CONNECT_PER_DAY', 20),
        // Reviews started on the site at /new, every attempt counted —
        // a capture that fails still makes a board.
        'submit_per_hour' => (int) env('REVISEMY_SUBMIT_PER_HOUR', 10),
        'submit_per_day' => (int) env('REVISEMY_SUBMIT_PER_DAY', 30),
        // Every new workspace from one address in a day, across all three
        // paths above, so their allowances can't add up to ~60 free months.
        'workspaces_per_day' => (int) env('REVISEMY_WORKSPACES_PER_DAY', 20),
    ],

    /*
    |--------------------------------------------------------------------------
    | Credit burn table (create_review sources)
    |--------------------------------------------------------------------------
    */

    'costs' => [
        'images' => 1,
        'pdf' => 1,
        'html' => 3,
        'capture_url' => 5,
    ],

];
