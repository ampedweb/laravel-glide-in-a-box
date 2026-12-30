---
layout: page
title: Encode
parent: Glide URL Helper (Image API)
permalink: /glide-url-helper/encode
nav_order: 6
---

# Encode
{: .no_toc }

See original Glide PHP encode docs [here](https://glide.thephpleague.com/4.0/api/encode/)

---------------------

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}
---

## Quality

Defines the quality of the image. Use values between 0 and 100. Defaults to 85. It has no effect on PNG and GIF images.

```php
glide_url('/path/to/your_amazing_image.jpeg')->quality(25)->url()
```

----------------------

## Format

Encodes the image to a specific format. With no format, the image keeps the format of its source file, or becomes a JPEG when
Glide cannot write that format.

Each method takes an optional quality:

```php
//JPEG
glide_url('/path/to/your_amazing_image.jpeg')->jpeg(80)->url()

//Progressive JPEG
glide_url('/path/to/your_amazing_image.jpeg')->pjpeg(80)->url()

//WebP
glide_url('/path/to/your_amazing_image.jpeg')->webp(80)->url()

//AVIF
glide_url('/path/to/your_amazing_image.jpeg')->avif(80)->url()

//PNG and GIF, where a quality has no effect
glide_url('/path/to/your_amazing_image.jpeg')->png()->url()
glide_url('/path/to/your_amazing_image.jpeg')->gif()->url()
```

GD cannot write these three, so they need a server with `'driver' => 'imagick'`, and an Imagick that supports the format. With
GD, the image is a 404:

```php
//HEIC
glide_url('/path/to/your_amazing_image.jpeg')->heic(80)->url()

//JPEG XL
glide_url('/path/to/your_amazing_image.jpeg')->jxl(80)->url()

//TIFF
glide_url('/path/to/your_amazing_image.jpeg')->tiff(80)->url()
```

`format()` sets the format from an enum case or its value, and keeps the quality:

```php
use AmpedWeb\GlideUrl\Enums\Format;

glide_url('/path/to/your_amazing_image.jpeg')->format('webp')->url()
//OR
glide_url('/path/to/your_amazing_image.jpeg')->format(Format::Webp)->url()
```

#### Format Enum Cases

```php
use AmpedWeb\GlideUrl\Enums\Format;

Format::Jpeg // same as "jpg"
Format::ProgressiveJpeg // same as "pjpg"
Format::Webp // same as "webp"
Format::Avif // same as "avif"
Format::Png // same as "png"
Format::Gif // same as "gif"
Format::Heic // same as "heic"
Format::JpegXl // same as "jxl"
Format::Tiff // same as "tiff"
```

The value for JPEG is `jpg`. `jpeg` is not a format to Glide: in a preset or `custom()`, it gives a 404.
