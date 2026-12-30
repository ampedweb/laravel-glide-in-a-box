---
layout: page
title: Glide URL Helper (Image API)
has_children: true
permalink: /glide-url-helper
nav_order: 3
---

# Glide URL Helper
{: .no_toc }

The `glide_url()` helper provides a fluent interface for the [Glide PHP Image API](https://glide.thephpleague.com/4.0/api/quick-reference/).
{: .fs-6 .fw-300 }

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---------------------

## How a URL is built

`glide_url($path)` starts a URL for one image. Call the methods on the pages below to describe the image, in a class or in a
Blade template. Used as a string, the builder gives the URL, and `url()` gives the same string:

```php
$url = glide_url('cat.jpg')->width(300)->url();
```

The path is relative to the server's `source`. To use a server other than the default, pass its key as the second argument,
as [Multiple image servers]({{ '/configuration' | relative_url }}#multiple-image-servers) describes.

A value Glide cannot use either throws an exception, such as `InvalidSizeException` for a width of 0, or is changed to the
nearest value it can use, such as 100 for a brightness of 150.

## Presets

A preset is a named set of parameters in a server's `presets` setting. A method called after `preset()` wins over the
preset's own value:

```php
glide_url('cat.jpg')->preset('small')->width(300)->url();
```

The second argument does the same with Glide's own parameter names:

```php
glide_url('cat.jpg')->preset('small', ['w' => 300])->url();
```

Give several names to combine presets. Where two set the same parameter, the later one wins:

```php
glide_url('cat.jpg')->preset(['small', 'medium'])->url();
```

A name the server does not have is ignored, with no error. For parameters that every image on a server gets, preset or not,
use the server's `defaults` setting.

## The order of calls

Call `preset()` first, and `quality()` after the format:

* `preset()` removes everything set before it. `width(300)->preset('small')` drops the width.
* A format method such as `webp()` replaces the quality. `quality(40)->webp()` drops the 40. Use `webp(40)` or
  `webp()->quality(40)`.

## Parameters by name

`custom()` takes Glide's own parameter names, and returns the URL as a string. It ignores the methods called before it:

```php
$url = glide_url('cat.jpg')->custom(['w' => 300, 'fm' => 'webp']);
```

See the [Glide quick reference](https://glide.thephpleague.com/4.0/api/quick-reference/) for every name.
