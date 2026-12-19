<h1 align="center">OS AI Background Remover</h1>

<p align="center">
  <strong>Self-hosted background removal for WordPress and WooCommerce</strong>
</p>

<p align="center">
  <a href="#install-on-wordpress">Install</a> &middot;
  <a href="#woocommerce-gallery-workflow">WooCommerce</a> &middot;
  <a href="#run-it-locally">Run locally</a> &middot;
  <a href="#api-example">API example</a> &middot;
  <a href="CONTRIBUTING.md">Contribute</a>
</p>

<p align="center">
  <a href="docs/media/README.md#static-comparison">
    <img src="docs/media/background-removal-demo.gif" width="672" alt="An orange hiking shoe stays in place as its teal background changes to white">
  </a>
</p>

<p align="center">
  Real output from the U²-Net Lite backend &middot; <a href="docs/media/README.md#static-comparison">View the original and result side by side</a>
</p>

The project started with a WooCommerce catalog of 100+ products and 1,000+ photos. The client wanted to keep the main photo for each product and turn the other gallery backgrounds white. OS AI Background Remover lets you preview which gallery images will change, queue the work, and restore the originals if you need to.

## What you can do

| Workflow | Features |
| --- | --- |
| **One photo or a batch** | Upload or select up to 20 JPEG, PNG, or WebP photos. Choose a white, transparent, or custom background, compare results, then download or save them to the Media Library. |
| **One WooCommerce product** | Process eligible photos in one gallery while protecting the featured image and variation images. |
| **Store campaign** | Preview eligible photos across selected products, categories, or the whole store. Pause the queue, retry failures, and download a campaign report. |
| **Gallery automation** | Opt in to processing eligible product saves, imports, and REST updates. Exclude specific products or categories and restore earlier gallery versions. |

## Install on WordPress

You’ll need WordPress 6.5 or later, PHP 8.0 or later with cURL enabled, and a separately running AI backend. WooCommerce and its Action Scheduler runner are required for product gallery workflows. The [compatibility notes](docs/COMPATIBILITY_MATRIX.md) describe the tested configurations.

1. **Start the backend.** Set up the [Docker and HTTPS deployment](deployment/contabo/README.md) on a Linux VPS, or follow the [standalone Python guide](ai-backend/DEPLOYMENT.md). The backend runs inference on the CPU.
2. **Install the plugin.** [Download the WordPress ZIP (v1.5.5)](new-plugin/os-ai-background-remover-v1.5.5.zip?raw=true). Open **Plugins → Add New → Upload Plugin**, upload the ZIP, and activate it.
3. **Connect WordPress.** Open **OS Background Remover → Settings**. Enter the backend origin, such as `https://ai.example.com`, and its API key. Save, then click **Test Backend Connection**. The result shows model readiness and whether the key was verified.
4. **Try one photo.** Open **OS Background Remover → One photo**, select a photo and background, then click **Remove the background**. Choose PNG or WebP when you want a transparent cutout.

## WooCommerce gallery workflow

The plugin protects the WooCommerce featured image and variation images. It updates eligible gallery entries to point at new Media Library attachments and keeps the original files and gallery history for restoration.

1. **Set up the runner.** Configure [WordPress cron](deployment/contabo/README.md#connect-wordpress) on the WordPress host. In **OS Background Remover → System health**, check for a recent worker heartbeat.
2. **Scan a small selection.** Open **Whiten the store → Choose a few products instead**, choose **Selected products**, and pick a few items. Click **Scan Selected Products** to review the gallery photos before changing them.
3. **Run and review.** Click **Whiten these gallery photos**. The campaign page shows front photos kept, completed gallery photos, waiting jobs, and photos that need attention. Review the results before expanding to more products or a category.
4. **Restore if needed.** Use **Put the original photos back** from the campaign page, or preview a restoration from **Backups**. See [backups and restoration](docs/BACKUP_AND_RESTORE.md) for the available scopes.

Manual photo batches need an open tab. WooCommerce jobs can continue after the tab closes when the WordPress cron runner is active.

## Run it locally

Use the [local setup guide](docs/LOCAL_DEVELOPMENT.md) to create development credentials, boot the Docker Compose stack, and activate the plugin on a disposable WordPress site.

```bash
git clone https://github.com/syedowaisalishah/OS-bg-remover.git
cd OS-bg-remover
```

The stack includes WordPress 6.9 with PHP 8.3, MariaDB, a Python 3.11 backend, and a cron runner. WordPress is available at [127.0.0.1:8080](http://127.0.0.1:8080) after setup. The first run downloads the images and warms the default model.

## How it works

```mermaid
flowchart LR
    subgraph WP["WordPress host"]
        A["WordPress admin / WooCommerce"] --> B["OS AI Background Remover"]
        B <-->|"Gallery jobs"| Q["Action Scheduler"]
        B --> F["Media Library / gallery history"]
    end
    subgraph VPS["Docker deployment"]
        C["Caddy HTTPS"] <--> D["Flask / Gunicorn"]
        D <-->|"Image / foreground mask"| E["rembg + ONNX Runtime on CPU"]
    end
    B -->|"Image + API key"| C
    C -->|"Processed image"| B
```

WordPress sends the image to the backend you configure. The Flask API asks the model for a foreground mask, then uses Pillow to render the chosen background, output size, and format. WordPress manages the queue, attachments, and gallery history. The VPS deployment keeps the model cache on a Docker volume and uses Caddy to serve HTTPS.

### Choose a model

| Model | API identifier | When to use it |
| --- | --- | --- |
| **U²-Net Lite** | `u2netp` | The backend default and the quickest option for CPU batches. |
| **Fast + Clean — Product Photos** | `u2net-product` | Uses full U²-Net with tighter edge cleanup for opaque products. |
| **U²-Net** | `u2net` | General-purpose removal with the full U²-Net model. |
| **BiRefNet General Lite** | `birefnet-general-lite` | A higher-detail option to compare on your own product photos. |
| **BiRefNet General** | `birefnet-general` | The larger BiRefNet model when your server has room for it. |

## API example

Replace the URL with your backend origin. This Bash example checks model readiness and sends one photo for white-background processing. Use `background=transparent` with WebP or PNG to return a cutout.

```bash
OSBG_API_ORIGIN=https://ai.example.com
curl --fail --silent --show-error "$OSBG_API_ORIGIN/api/v1/health"

read -rsp 'API key: ' OSBG_SAMPLE_KEY
printf '\n'
curl --fail --silent --show-error \
  --header @<(printf 'X-API-Key: %s\n' "$OSBG_SAMPLE_KEY") \
  --form 'image=@product.jpg' \
  --form 'model=u2netp' \
  --form 'background=#FFFFFF' \
  --form 'format=WEBP' \
  --output product-white.webp \
  "$OSBG_API_ORIGIN/api/v1/remove-background"
unset OSBG_SAMPLE_KEY
```

The processing endpoint accepts one image per request. The WordPress plugin submits separate requests when you select a batch or run a gallery campaign. See the [API reference](docs/API_DOCUMENTATION.md) for model discovery, upload limits, and error responses.

## Troubleshooting

| Symptom | First check |
| --- | --- |
| **WordPress can’t connect** | Open the backend’s `/api/v1/health` from the WordPress host and confirm the HTTPS origin is saved in Settings. |
| **API key rejected** | Update the key in WordPress to match the one configured on the backend, then rerun **Test Backend Connection**. |
| **Gallery jobs stay waiting** | Check the scheduler heartbeat in **System health** and verify the [WordPress cron runner](deployment/contabo/README.md#connect-wordpress). |
| **Backend is busy** | The API returns `429` with a `Retry-After` header when it reaches a concurrency or rate limit. |

## Documentation

| I want to… | Start here |
| --- | --- |
| Set up a store and train staff | [User guide](docs/USER_GUIDE.md) · [Connect WordPress](docs/WORDPRESS_CONNECTION_GUIDE.md) |
| Deploy or maintain the backend | [Deployment options](deployment/README.md) · [Contabo first deployment](deployment/contabo/FIRST-DEPLOY.md) |
| Call the backend directly | [API reference](docs/API_DOCUMENTATION.md) · [Backend configuration](ai-backend/README.md) |
| Configure automation or recover work | [Automation](docs/AUTOMATION_GUIDE.md) · [Queue recovery](docs/QUEUE_RECOVERY.md) · [Backups and restoration](docs/BACKUP_AND_RESTORE.md) |
| Develop, test, or report an issue | [Contributing](CONTRIBUTING.md) · [Testing](docs/TESTING_GUIDE.md) · [GitHub issues](https://github.com/syedowaisalishah/OS-bg-remover/issues) |

See the [changelog](CHANGELOG.md) for release details and the [security policy](SECURITY.md) for private vulnerability reporting.

## License and credits

The [WordPress plugin](wordpress-plugin/os-ai-background-remover/LICENSE) is licensed under GPL-2.0-or-later. The original Python backend code has no declared license yet. See [license scope](LICENSE.md) and the [third-party notices](ai-backend/THIRD_PARTY_NOTICES.md).

The backend builds on [rembg](https://github.com/danielgatis/rembg), Flask, Pillow, and ONNX Runtime.
