---
layout: page
title: Flip
parent: Glide URL Helper (Image API)
permalink: /glide-url-helper/flip
nav_order: 7
---

# Flip
{: .no_toc }

See original Glide PHP flip docs [here](https://glide.thephpleague.com/2.0/api/flip/)

All descriptions are directly quoted from the above docs.

---------------------

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}
---

## Flip

Flips the image. Accepts v, h and both.

Vertically flip the image

```php 
use AmpedWeb\GlideUrl\Enums\Flip;

glide_url('/path/to/your_amazing_image.jpeg')->flip('v')->url()
//OR
glide_url('/path/to/your_amazing_image.jpeg')->flip(Flip::Vertical)->url()
```

#### Flip Enum Cases

```php
use AmpedWeb\GlideUrl\Enums\Flip;

Flip::Vertical // same as "v"
Flip::Horizontal // same as "h"
Flip::Both // same as 'both'
```