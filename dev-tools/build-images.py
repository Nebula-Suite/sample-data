#!/usr/bin/env python3
"""Rebuilds src/nebula-sample-data/assets from the Construction media archive.

Usage: build-images.py <extracted archive dir>
The archive is the release media-construction-d2daa65d24ec of Siteation/nebula-demos, extracted so that
product/, category/ and theme/ sit directly under the given directory. Needs ImageMagick (magick).
Product images: the first four of each product, longest edge 900, WebP q72, named by their archive file name.
Slot images: cut to the slot size from content/media/slots.json, WebP q78.
"""
import json
import os
import subprocess
import sys

root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
source = sys.argv[1]
data = root + '/src/nebula-sample-data'
assets = data + '/assets'
content = data + '/content'


def convert(src, dest, size, quality):
    subprocess.run(['magick', source + '/' + src, '-resize', size + '>', '-quality', str(quality), dest], check=True)


os.makedirs(assets + '/products', exist_ok=True)
os.makedirs(assets + '/media', exist_ok=True)
for product in json.load(open(content + '/catalog/products.json'))['products']:
    for image in product.get('images', [])[:4]:
        convert(image, assets + '/products/' + os.path.basename(image), '900x900', 72)
for slot in json.load(open(content + '/media/slots.json'))['slots']:
    path = slot['source'].replace('catalog/', '').replace('import/seed/construction/', '')
    convert(path, assets + '/media/' + slot['slot'] + '.webp', str(slot['width']) + 'x' + str(slot['height']), 78)
