---
layout: page
title: Pixel Density
parent: Glide URL Helper (Image API)
permalink: /glide-url-helper/pixel-density
nav_order: 9
---

# Pixel Density
{: .no_toc }

See original Glide PHP pixel density docs [here](https://glide.thephpleague.com/4.0/api/pixel-density/)

## Pixel Density

The device pixel ratio is used to easily convert between CSS pixels and device pixels. This makes it possible to display
images at the correct pixel density on a variety of devices such as Apple devices with Retina Displays and Android
devices. It multiplies the width and height you set, or the image's own size when you set neither. Use values between 1 and 8,
such as 2 or 1.5. The default is 1.

```php 
glide_url('/path/to/your_amazing_image.jpeg')->width(250)->dpr(2)->url()
```
