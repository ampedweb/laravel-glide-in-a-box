<?php

return [
    //'controller' => \App\Http\Controllers\ImageController::class,

    // The route prefix. Every server shares it, because there is one route.
    'base_url' => 'img',

    /*
     * The image servers. Each entry holds all of its own settings; only base_url and controller are set outside
     * this list.
     *
     * Exactly one entry must have 'is_default' => true. A server_key can contain only letters, digits, '-' and
     * '_', and cannot be '0'. A setting the package does not know is refused.
     *
     * glide_url($path, 'otherserver') adds server=otherserver to the URL's query after signing, so give each server
     * its own signature_key, and keep each server's source outside the others'. A server other than the
     * default caches under <cache_path_prefix>/<server_key>. Two servers with the same cache folder are refused.
     *
     * A signature_key of null turns signing off for that server, so that anyone can request any version of its images.
     * Turn it on in production. An empty string is refused.
     */
    'servers' => [
        [
            'server_key'        => 'default',
            'is_default'        => true,
            'signature_key'     => null,
            'cache_path_prefix' => '.cache',
            'source'            => public_path('storage'),
            // The prefix is a folder inside watermarks, and is '.watermarks' when left out. '' means watermarks itself.
            //'watermarks'             => storage_path('app/watermarks'),
            //'watermarks_path_prefix' => '',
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
        ],
    ],
];
