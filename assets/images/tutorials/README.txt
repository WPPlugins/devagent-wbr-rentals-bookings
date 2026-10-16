DevAgent WBR — Official Tutorial Thumbnails (1.2.6)

PURPOSE
Locally hosted thumbnail images for DevAgent WBR > Settings > Video Tutorials.
These are distributed with the plugin so the WordPress admin makes no external
image requests. YouTube videos open only when an administrator clicks a link.

PACKAGE ASSETS
- WBR-video-part1.webp through WBR-video-part9.webp
- Size: 1200 x 675 px (16:9), WebP quality 82, LANCZOS resize
- Optimized image size: approximately 60–69 KB each
- All nine WebP images MUST be included in every installation ZIP.
- The first image is used both for the hero and the episode-one card.

ORIGINAL MASTERS
The author's nine PNG master files are archived in Google Drive under:
DEVAGENT - VIDEOS / WBR BASE / Placas de vídeos para Youtube

The version-specific compressed archive of all nine WebP files is also there:
DevAgent-WBR-1.2.6-optimized-video-thumbnails.zip
https://drive.google.com/file/d/1GkbxryCvOP9w16rcpP71vscStfaZAlmK/view

This GitHub directory contains DISTRIBUTION ASSETS (WebP), not the PNG masters.
Update the corresponding GitHub WebP files and the Google Drive archive
together whenever thumbnails are changed in future releases.

This folder is automatically included by .github/scripts/build_distribution.py.
The Settings code uses an accessible branded text fallback if an image is
missing from an incomplete/stale installation package.
