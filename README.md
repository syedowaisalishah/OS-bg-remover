<h1 align="center">OS AI Background Remover</h1>

<p align="center">
  <strong>Self-hosted background removal for WordPress and WooCommerce</strong>
</p>

<p align="center">
  <a href="#install-on-wordpress">Install</a> &middot;
  <a href="docs/LOCAL_DEVELOPMENT.md">Run locally</a> &middot;
  <a href="docs/API_DOCUMENTATION.md">API</a> &middot;
  <a href="CONTRIBUTING.md">Contribute</a>
</p>

| Original photo | White background |
| :---: | :---: |
| ![Orange hiking shoe photographed against a teal backdrop](docs/media/background-removal-before.webp) | ![The same orange hiking shoe isolated on a white background](docs/media/background-removal-after.webp) |

*The project’s CPU backend processed the sample with U²-Net Lite. [About the demo image](docs/media/README.md).*

Use the WordPress Media Library to remove the background from one photo or a batch of up to 20. For WooCommerce, run a product gallery campaign in the background, review its progress, and restore the original gallery if needed.

## What you can do

| Workflow | Features |
| --- | --- |
| **Photo editing** | Upload photos or choose existing Media Library items. Pick a white, transparent, or custom-colored background. Download the results or save them as new attachments. |
| **Store campaigns** | Dry-scan eligible galleries, process selected products or categories, and pause or retry the jobs. Featured images and variation images are protected. |
| **Gallery automation** | Opt in to background processing for eligible product saves, imports, and REST updates. Set category and product exclusions and restore earlier gallery versions. |

## Install on WordPress

1. **Start your AI backend.** Follow the [Docker and HTTPS guide](deployment/contabo/README.md) for a Linux VPS or the [backend deployment guide](ai-backend/DEPLOYMENT.md) for other setups.
2. **Install the plugin.** [Download the WordPress plugin ZIP (v1.5.5)](new-plugin/os-ai-background-remover-v1.5.5.zip?raw=true). In WordPress, go to **Plugins → Add New → Upload Plugin**, upload the ZIP, and activate it.
3. **Connect the two.** In **OS Background Remover → Settings**, save your backend HTTPS URL and its API key. Click **Test Connection**.
4. **Process a sample.** Open **OS Background Remover → One photo** and try an image. For store campaigns and automation, follow the [WordPress cron setup](deployment/contabo/README.md#connect-wordpress).

The plugin declares WordPress 6.5+ and PHP 8.0+ as minimums. Store workflows require WooCommerce and its Action Scheduler runner. The included local stack uses WordPress 6.9, PHP 8.3, and a Python 3.11 backend. See the [compatibility notes](docs/COMPATIBILITY_MATRIX.md) for the versions exercised in testing.

## Run it locally

The [local setup guide](docs/LOCAL_DEVELOPMENT.md) starts WordPress, MariaDB, the AI backend, and a cron runner with Docker Compose. It walks through creating a local admin and trying the plugin. The first start downloads the model and container images.

## How it works

```mermaid
flowchart LR
    A["WordPress admin"] --> B["WordPress plugin"]
    C["WooCommerce / Action Scheduler"] --> B
    B -->|"Image + API key over HTTPS"| D["Flask AI backend"]
    D --> E["rembg + ONNX Runtime on CPU"]
    E -->|"Foreground mask"| D
    D -->|"Processed image"| B
    B --> F["Media Library or download"]
```

The plugin manages attachments, gallery changes, history, and queues in WordPress. WordPress sends image bytes to the backend you configure. The backend generates a mask, renders the requested output, and returns the image. U²-Net Lite is the backend default. **Fast + Clean — Product Photos** uses full U²-Net with tighter edge cleanup for opaque subjects.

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
