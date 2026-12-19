# Compatibility matrix

The plugin declares WordPress 6.5 and PHP 8.0 as minimums. The checks below record the configurations exercised in testing.

## Local Compose and backend checks

| Configuration | Verified behavior |
| --- | --- |
| WordPress 6.9 and PHP 8.3 with MariaDB 11.4 | Fresh installation, plugin activation, and successful backend readiness and API key checks |
| Python 3.11 on Linux | Backend tests and real CPU inference with U²-Net Lite and BiRefNet General Lite |

## Historical reliability checks

| Component | Version exercised | Result |
|---|---|---|
| PHP | 8.1.2 (extracted Ubuntu packages, mysqli, gd, curl, mbstring, zip) | Disposable site ran the reliability suite and the real-image request |
| PHP | 8.0, 8.2, 8.3 as the WordPress runtime | Not Tested. The plugin header allows 8.0 because the code uses PHP 8 syntax, not because those binaries were installed |
| WordPress | The current package downloaded on 16 December 2026 into the disposable site | Activated and used for the suite |
| WordPress | 6.5 minimum and any newer release other than that package | Not Tested. The header says 6.5 because `%i` SQL placeholders need 6.2 or newer and the plugin uses current admin APIs |
| WooCommerce | 11.3.2 | Simple, variable, and shared-image cases in the reliability suite |
| WooCommerce HPOS on and off | Not Tested. The plugin does not read orders |
| MariaDB | 10.6.23 on the disposable datadir | Passed for the suite and backups |
| MySQL | Not Tested |
| Python | 3.10 in `ai-backend/venv` | 38 pytest cases passed on 17 December 2026, excluding the real-model file |
| Themes | Storefront, the default theme, Astra, Flatsome, WoodMart, Elementor | Not Tested. None of those themes were installed |
| Action Scheduler | The copy loaded by WooCommerce 11.3.2 | Heartbeat and queue groups ran on the disposable site |

Gallery output is a normal WordPress attachment. A theme that reads `_product_image_gallery` through WooCommerce will show the processed attachment IDs. A theme that stores its own gallery field will not.
