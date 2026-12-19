# Changelog

This file tracks the public WordPress plugin packages. The [backend API reference](docs/API_DOCUMENTATION.md) documents the service separately.

## 1.5.5

- Added in-page processing while a store whitening campaign is open. The WordPress cron runner continues scheduled jobs after the page closes.
- Improved campaign, queue, and gallery progress messages so store owners can see what is waiting, what has finished, and what needs attention.
- Updated the disk-space checks to use both available bytes and disk usage when deciding whether to pause.

[Download the 1.5.5 plugin](new-plugin/os-ai-background-remover-v1.5.5.zip?raw=true)

## 1.5.1

- Added **Fast + Clean — Product Photos** for opaque products that benefit from tighter masks and less background spill.
- Documented first-time backend deployment with Docker and Caddy on Contabo.

[Download the 1.5.1 plugin](new-plugin/os-ai-background-remover-v1.5.1.zip?raw=true)

## 1.5.0

- Added U²-Net Lite for faster CPU background removal.
- Added manual uploads and Media Library selection for batches of up to 20 images.
- Improved WooCommerce queue throughput and retry timing.

## 1.0.0

First packaged release with manual background removal, WooCommerce gallery processing, campaigns and automation, restoration, queue recovery, and system health. See the [original release notes](releases/v1.0.0/RELEASE_NOTES.md) and [archived packages](releases/v1.0.0/).
