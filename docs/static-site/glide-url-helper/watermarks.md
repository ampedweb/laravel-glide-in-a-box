---
layout: page 
title: Watermarks 
parent: Glide URL Helper (Image API)
permalink: /glide-url-helper/watermarks 
nav_order: 11
---

# Watermarks

{: .no_toc }

See original Glide PHP watermarks docs [here](https://glide.thephpleague.com/4.0/api/watermarks/)

---------------------

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}
---

## Path

Adds a watermark to the image. The path is relative to the server's watermark folder, which you must set up first: see
[Watermarks]({{ '/configuration' | relative_url }}#watermarks) on the configuration page. A watermark that is not found is left
out, with no error.

```php 
glide_url('/path/to/your_amazing_image.jpeg')->mark('your_amazing_watermark.png')->url()
```

----------------------

## Mark Width

Sets the width of the watermark in pixels, or
using [relative dimensions](https://glide.thephpleague.com/4.0/api/relative-dimensions/).

```php 
glide_url('/path/to/your_amazing_image.jpeg')->mark('your_amazing_watermark.png')->markWidth(100)->url()
```

----------------------

## Mark Height

Sets the height of the watermark in pixels, or
using [relative dimensions](https://glide.thephpleague.com/4.0/api/relative-dimensions/).

```php 
glide_url('/path/to/your_amazing_image.jpeg')->mark('your_amazing_watermark.png')->markHeight(100)->url()
```

----------------------

## Mark Fit

Sets how the watermark is fitted to its target dimensions. Takes a case below, or a
[crop position]({{ '/glide-url-helper/crop' | relative_url }}#crop-position). Any other fit throws `InvalidMarkFitException`.

```php 
use AmpedWeb\GlideUrl\Enums\Fit;

glide_url('/path/to/your_amazing_image.jpeg')->mark('your_amazing_watermark.png')->markFit('crop')->url()
//OR
glide_url('/path/to/your_amazing_image.jpeg')->mark('your_amazing_watermark.png')->markFit(Fit::Crop)->url()
```

#### Mark Fit Enum Cases

```php 
use AmpedWeb\GlideUrl\Enums\Fit;

/**
 * @var string Default.  Resize the image to fit within the width and height boundaries without cropping,
 * distorting or altering the aspect ratio.
 */  
 Fit::Contain //same as "contain"

/**
 * Resizes the image to fill the width and height boundaries and crops any excess image data. The
 * resulting image will match the width and height constraints without distorting the image. See the crop page
 * for more information.
 */    
Fit::Crop //same as "crop"


/**
 * Resizes the image to fit within the width and height boundaries without cropping, distorting or
 * altering the aspect ratio, and will also not increase the size of the image if it is smaller than the
 * output size.
 */     
Fit::Max //same as "max"

/**
 * Stretches the image to fit the constraining dimensions exactly. The resulting image will fill the
 * dimensions, and will not maintain the aspect ratio of the input image.
 */
Fit::Stretch //same as "stretch"
```

## X-offset

Sets how far the watermark is away from the left and right edges of the image. Set in pixels, or
using [relative dimensions](https://glide.thephpleague.com/4.0/api/relative-dimensions/). Ignored if markpos is set to
center.

```php 
glide_url('/path/to/your_amazing_image.jpeg')->mark('your_amazing_watermark.png')->markX(25)->url()
```

----------------------

## Y-offset

Sets how far the watermark is away from the top and bottom edges of the image. Set in pixels, or
using [relative dimensions](https://glide.thephpleague.com/4.0/api/relative-dimensions/). Ignored if markpos is set to
center.

```php 
glide_url('/path/to/your_amazing_image.jpeg')->mark('your_amazing_watermark.png')->markY(25)->url()
```

----------------------

## Padding

Sets how far the watermark is away from edges of the image. Basically a shortcut for using both markx and marky. Set in
pixels, or using [relative dimensions](https://glide.thephpleague.com/4.0/api/relative-dimensions/). Ignored if markpos
is set to center.

```php 
glide_url('/path/to/your_amazing_image.jpeg')->mark('your_amazing_watermark.png')->markPad(25)->url()
```

----------------------

## Position

Sets where the watermark is positioned. Accepts top-left, top, top-right, left, center, right, bottom-left, bottom,
bottom-right. Default is bottom-right.

```php 
use AmpedWeb\GlideUrl\Enums\Position;

glide_url('/path/to/your_amazing_image.jpeg')
         ->mark('your_amazing_watermark.png')
         ->markPos('top-left')->url()
//OR
glide_url('/path/to/your_amazing_image.jpeg')
         ->mark('your_amazing_watermark.png')
         ->markPos(Position::TopLeft)->url()
```

----------------------

#### Position Enum Cases

```php
use AmpedWeb\GlideUrl\Enums\Position;

Position::TopLeft // same as "top-left"
Position::Top // same as "top"
Position::TopRight  // same as "top-right"
Position::Left // same as "left"
Position::Center // same as "center"
Position::Right // same as "right"
Position::BottomLeft // same as "bottom-left"
Position::Bottom // same as "bottom"
Position::BottomRight // same as "bottom-right"
```
----------------------

## Alpha

Sets the opacity of the watermark. Use values between 0 and 100, where 100 is fully opaque, and 0 is fully transparent.
The default value is 100.

Watermark is 50% Transparent

```php 
glide_url('/path/to/your_amazing_image.jpeg')->mark('your_amazing_watermark.png')->markAlpha(50)->url()
```

----------------------
