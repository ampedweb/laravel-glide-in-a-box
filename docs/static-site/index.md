---
layout: page
title: Home
permalink: /
nav_order: 1
---

# Laravel Glide In A Box
Out of the box solution for Glide PHP for Laravel
{: .fs-6 .fw-300 }
[![Latest Stable Version](https://poser.pugx.org/ampedweb/laravel-glide-in-a-box/v)](//packagist.org/packages/ampedweb/laravel-glide-in-a-box) [![License](https://poser.pugx.org/ampedweb/laravel-glide-in-a-box/license)](//packagist.org/packages/ampedweb/laravel-glide-in-a-box)


[View On Github](https://github.com/ampedweb/laravel-glide-in-a-box){: .btn }

---------------------------------------



## Requirements

* Laravel 12 or 13
* PHP >= 8.4 with the following extensions:
    * Fileinfo
    * Mbstring
    * GD **or** Imagick. GD is the default: to use Imagick, set `'driver' => 'imagick'` on each server
    * Exif (optional), to rotate images by their Exif orientation
* [league/glide](https://packagist.org/packages/league/glide) ^4.2, which Composer installs for you

## Features

* Signed URLs from the [`glide_url()`]({{ '/glide-url-helper' | relative_url }}) helper function.
  Signing is off by default: set a `signature_key` to turn it on, as [Signing]({{ '/configuration' | relative_url }}#signing) describes.
* A fluent interface for the [Glide image API](https://glide.thephpleague.com/4.0/api/quick-reference/), with
  [presets]({{ '/glide-url-helper' | relative_url }}#presets).
* [Several image servers]({{ '/configuration' | relative_url }}#multiple-image-servers) in one app, each with its own source
  folder, signing key and presets.
* [Your own signature, controller, or answer to a missing image]({{ '/configuration' | relative_url }}#extension), where you
  need one.

## Getting Started

### Installation

```bash
composer require ampedweb/laravel-glide-in-a-box
```

Publish the config file:

```bash
php artisan vendor:publish --tag=glideinabox  
```

Create the storage link, if your app does not have it yet:

```bash
php artisan storage:link
```

By default, images are read from `public/storage`, which this command links to `storage/app/public`. Without the link,
every image is a 404. You do not need it if you set `source` to another folder.

### Basic Usage

The base url "out of the box" for all glide image url requests is "/img/".  You can adjust this in the glideinabox.php config file once you have published it.

Using the [`glide_url()`]({{ '/glide-url-helper' | relative_url }}) helper function should make building your image urls simple.

The path is relative to the server's `source`. A URL from `Storage::url()` or `Storage::disk('public')->url()` works too.

An example using a preset as a base and then making a few alterations using the fluent methods:
```php
glide_url($pathToYourImageFile)->preset('medium')->filter('sepia')->url();
```
There are also enum cases if you prefer using those rather than strings, e.g:
```php
use AmpedWeb\GlideUrl\Enums\Filter;

glide_url($pathToYourImageFile)->preset('medium')->filter(Filter::Sepia)->url();
```
You can also build a completely custom image with no preset.
Below is a 200x100 px cropped webp image at 50% quality:
```php
use AmpedWeb\GlideUrl\Enums\Fit;

glide_url($pathToYourImageFile)->size(200,100)->fit(Fit::Crop)->webp(50)->url();
```

Call `->url()` where you need a real string, for example to store the URL. In Blade you can leave it out.

### Before you go live

[Turn signing on]({{ '/configuration' | relative_url }}#signing). Without it, anyone can request any size and effect of every
image, which can keep your server busy and fill its disk. Read how [the image cache]({{ '/configuration' | relative_url }}#the-image-cache) works too,
before you replace an image under the same name.
