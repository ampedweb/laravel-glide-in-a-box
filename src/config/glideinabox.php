<?php

return [
    //'imageController' => YourImageController::class,
    'signature_key'     => null,
    'cache_path_prefix' => '.cache',
    'base_url'          => 'img',
    'source'            => public_path('storage'),
    //Example for watermarks
    //'watermarks' => new Local(public_path('storage/watermarks')),
    // watermarks_path_prefix =>'.watermarks'
    'max_image_size'    => 2000 * 2000,
    'presets'           => [
        'small'  => [
            'w'   => 200,
            'h'   => 200,
            'fit' => 'crop',
        ],
        'medium' => [
            'w'   => 600,
            'h'   => 400,
            'fit' => 'crop',
        ]
    ],

    /*
     * Multiple image servers. Without a 'servers' list, the settings above form one server keyed 'default'.
     * With a list, each entry holds all of its own settings and the server settings above are ignored. Only
     * base_url and imageController stay top-level, because every server shares one route.
     *
     * Exactly one entry must have 'is_default' => true. A server_key can contain only letters, digits, '-' and
     * '_'. glide_url($path, 'otherserver') adds server=otherserver to the URL's query after signing, so give each
     * server its own signature_key, and keep each server's source outside the others'. A server other than the
     * default caches under <cache_path_prefix>/<server_key>.
     *
     * servers-example-start
    'servers' => [
        [
            'server_key'        => 'default',
            'is_default'        => true,
            'signature_key'     => null,
            'cache_path_prefix' => '.cache',
            'source'            => public_path('storage'),
            'max_image_size'    => 2000 * 2000,
            'presets'           => [
                'small' => ['w' => 200, 'h' => 200, 'fit' => 'crop'],
            ],
        ],
        [
            'server_key'        => 'otherserver',
            'signature_key'     => null,
            'cache_path_prefix' => '.cache',
            'source'            => storage_path('app/otherserver'),
            'max_image_size'    => 2000 * 2000,
            'presets'           => [
                'small' => ['w' => 200, 'h' => 200, 'fit' => 'crop'],
            ],
        ],
    ],
     * servers-example-end
     */
];