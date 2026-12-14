---
layout: page 
title: Configuration 
permalink: /configuration 
nav_order: 2
---

# Configuration
{: .no_toc }

Glide In A Box directly maps to the server factory configuration from the original [Glide PHP docs](https://glide.thephpleague.com/). 
{: .fs-6 .fw-300 }

-------------------------

First, publish the config file:

```bash
php artisan vendor:publish --tag=glideinabox  
```

The following file will appear in `/config/glideinabox.php`:

````php
//config/glideinabox.php

use League\Flysystem\Adapter\Local;

return [
    'signature_key'     => '9e83e05bbf9b5db17ac0deec3b7ce6cba983f6dc50531c7a919f28d5fb3696c3',
    'cache_path_prefix' => '.cache',
    'base_url'          => 'img',
    'source'            => new Local(public_path('storage')),
    //Example for watermarks
    //'watermarks' => new Local(public_path('storage/watermarks')),
    // watermarks_path_prefix =>'.watermarks'
    'max_image_size'    => 2000 * 2000,
    'presets'           => [
    /*
     * @see https://glide.thephpleague.com/1.0/config/defaults-and-presets/
     * for further documentation about how presets are defined
     */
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
    ]
];
````

Feel free to configure these much in the same way you would a [server factory in Glide PHP](https://glide.thephpleague.com/1.0/config/setup/#setup-with-factory)

## Multiple image servers

You can define several image servers, for example one per storage folder, each with its own source, cache prefix,
signature key and presets. Add a `servers` list to `config/glideinabox.php`:

```php
'servers' => [
    [
        'server_key'    => 'default',
        'is_default'    => true,
        'signature_key' => env('GLIDE_KEY'),
        'source'        => public_path('storage'),
        'presets'       => ['small' => ['w' => 200, 'h' => 200, 'fit' => 'crop']],
    ],
    [
        'server_key'    => 'avatars',
        'signature_key' => env('GLIDE_AVATARS_KEY'),
        'source'        => storage_path('app/avatars'),
        'presets'       => ['small' => ['w' => 64, 'h' => 64, 'fit' => 'crop']],
    ],
],
```

Pass the server's key as the second argument to `glide_url()`:

```php
glide_url('jane.png', 'avatars')->preset('small')->url();
// https://example.com/img/jane.png?p=small&s=...&server=avatars
```

The rules:

* Exactly one server has `'is_default' => true`. `glide_url()` without a second argument, and any request without a
  `server` parameter, use it.
* A `server_key` can contain only letters, digits, `-` and `_`.
* Each entry holds all of its own settings. When `servers` is present, the server settings at the top level of the
  file are ignored. `base_url` and `imageController` stay at the top level, because every server shares one route,
  and a `base_url` inside an entry has no effect.
* Without a `servers` list, the top-level settings form one server keyed `default`, so existing config files keep
  working.
* A server other than the default caches under `<cache_path_prefix>/<server_key>`, so servers that share a
  `cache_path_prefix` never serve each other's cached images. The default server uses its `cache_path_prefix` as it
  is, so do not give the default server a prefix of the form `<another server's prefix>/<that server's key>`, such as
  `.cache/avatars` beside a server `avatars` on `.cache`, because the two then share cached images.
* A request for an unknown `server` returns 404, or calls your file-not-found callback.
  `glide_url($path, 'unknown')` throws `AmpedWeb\GlideInABox\Exceptions\UnknownServerException`.

The `server` parameter is added after the URL is signed, so it is not part of the signature. Give each server its own
`signature_key`: if two servers share a key, a signed URL for one also works for the other by changing `server=`. An
unsigned server whose `source` overlaps a signed server's source lets anyone request any manipulation of the shared
files, so keep an unsigned server's source apart from signed ones.

A server other than the default validates signatures with a plain `GlideSignatureValidationService` built from its
own `signature_key`. If you rebind `GlideSignatureValidationService` or `Signature`, or pass your own validation
service to a controller subclass, for example to add expiry checks, those checks apply to the default server only.

For a server other than the default, `glide_url()` builds its own `FluentUrlBuilder` rather than resolving one from
the container, and it adds `server=` in the URL closure. If you replace that closure with `setUrlClosure()`, append
the `server` parameter yourself.

With `group_cache_in_folders` on, a folder in the default server's source named like another server's key shares
cache folders with that server. No wrong image is served, but Glide's `Server::deleteCache()` clears both. The package
itself never calls `deleteCache()`.
