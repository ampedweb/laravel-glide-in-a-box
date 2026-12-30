---
layout: page
title: Examples
permalink: /examples
nav_order: 4
---

# Examples

## Using a preset

```php
// Presets live in a server's 'presets' array in config/glideinabox.php

$presets = [
    'list' => [
        'w'   => 300,
        'h'   => 300,
        'fit' => 'max',
        'fm'  => 'jpg'
    ]
];
```

### The basic image

```php
// Here's the image as defined in the preset
$jpegImage = (string)glide_url('/path/to/your/image.jpg')->preset('list');
```

### Change the encoding

```php
// I want it in WebP for modern times!
$webpImage = (string)glide_url('/path/to/your/image.jpg')->preset('list')->webp();

// Now in PNG
$pngImage = (string)glide_url('/path/to/your/image.jpg')->preset('list')->png();

// Or as a lower quality JPEG
$lowQualityJpegImage = (string)glide_url('/path/to/your/image.jpg')->preset('list')->quality(40);
```

### Manipulate the image

#### Resize

```php
// A larger WebP
$largerImage = (string)glide_url('/path/to/your/image.jpg')->preset('list')->size(640, 480)->webp();
```

#### Brighten
```php
$brighterImage = (string)glide_url('/path/to/your/image.jpg')->preset('list')->bri(75);
```

#### Darken
```php
$darkerImage = (string)glide_url('/path/to/your/image.jpg')->preset('list')->bri(-75);
```

#### Chain as many manipulations as you want

```php
use AmpedWeb\GlideUrl\Enums\Border;
use AmpedWeb\GlideUrl\Enums\Crop;
use AmpedWeb\GlideUrl\Enums\Filter;

$image = (string)glide_url('/path/to/your/image.jpg')->preset('list')
                                                     ->cropToPosition(400, 400, Crop::BottomLeft)
                                                     ->sharpen(20)
                                                     ->brightness(3)
                                                     ->contrast(20)
                                                     ->border(2, 'AABBCC', Border::Overlay)
                                                     ->filter(Filter::Sepia)
                                                     ->webp();
```

## Working without a preset

### Basic resized image

```php
$image = glide_url('/path/to/your/image.jpg')->size(300, 300)->fit('max')->jpeg();
```

### Using several manipulations
```php
use AmpedWeb\GlideUrl\Enums\Border;
use AmpedWeb\GlideUrl\Enums\Crop;
use AmpedWeb\GlideUrl\Enums\Filter;

$image = (string)glide_url('/path/to/your/image.jpg')->cropToPosition(400, 400, Crop::BottomLeft)
                                                     ->sharpen(20)
                                                     ->brightness(3)
                                                     ->contrast(20)
                                                     ->border(2, 'AABBCC', Border::Overlay)
                                                     ->filter(Filter::Sepia)
                                                     ->webp();
```
          
## In Blade Templates

### The basic image

{% raw %}
```php
{{ glide_url('/path/to/your/image.jpg')->preset('list') }}
```
{% endraw %}

### Change the encoding

{% raw %}
```php
{{-- I want it in WebP for modern times! --}}
{{ glide_url('/path/to/your/image.jpg')->preset('list')->webp() }}

{{-- Now in PNG --}}
{{ glide_url('/path/to/your/image.jpg')->preset('list')->png() }}

{{-- Or as a lower quality JPEG --}}
{{ glide_url('/path/to/your/image.jpg')->preset('list')->quality(40) }}
```
{% endraw %}


## Do I need to call `url()`?

Only where you need a real string, for example to store the URL or to encode it as JSON. Blade, `print` and a `(string)` cast
turn the builder into its URL by themselves.
