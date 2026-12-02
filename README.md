# Funkhaus Auto SEO

Automatically implement SEO best practices using the power of AI.

## Features

1. Converts PNG images to JPG (only if no transparency found)
1. Saves the primary color of the image
1. Automatically sets missing alt text, e.g. "Project Title: A group of people walking on a street" (requires API key)
1. Automatically set the focal point of the image (requires API key, can be turned off), allows user override.
1. Optionally captions the image (requires API key)
1. Optionally changes the filename to a description of the image (requires API key)

Existing alt text, captions and focal points are never overwritten.

## Usage

1. Instal this plugin into WordPress. Works best along with [fuxt-backend](https://github.com/funkhaus/fuxt-backend). Be sure to install the ACF custom fields that fuxt-backend requires.
1. Under "Settings > Auto SEO" you need to enter an API key and its endpoint. Contact Funkhaus to purchase one.
1. Upload an image and notice how it auto sets the alt text and focal points.
1. Click on the small focal point circle, and drag to the focal point. That's it, it saves automatically.

## Azure

Uses the Azure Image Analysis 4.0 API (`2024-02-01`), one request per image. Azure bills the caption and the focal point as one transaction each, and the plugin only asks for what an image is missing: an image that already has alt text and a focal point costs nothing. The key and endpoint must come from the same Computer Vision resource, in a region that supports captions. Microsoft retires this API on September 25, 2028.

Images Azure can't analyze are logged to the PHP error log and left unprocessed, so the next "Start regeneration" tries them again. Captions below 50% confidence are ignored; change that with the `fh_seo_caption_min_confidence` filter.

## TODO

1. Use this for focal point detect? Maybe as no-API fallback? https://github.com/xymak/smartcrop.php
1. Add "Settings" link to the plugin install page
