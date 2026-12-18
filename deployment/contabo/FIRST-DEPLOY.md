# First Contabo deployment from GitHub

This deploys the AI backend to Contabo and connects an existing WordPress installation to it. Your public shop stays on its WordPress host. The local WordPress at 127.0.0.1:8080 is for testing. The Contabo Compose file runs the API and Caddy HTTPS proxy.

## 1. Choose the VPS

Open the Contabo VPS page and look at **Cloud VPS 4**, listed with **4 vCPUs and 8 GB RAM**. This is a reasonable starting point for the CPU backend serving one inference at a time. Choose **Ubuntu 24.04 LTS**, an IPv4 address, and a location near your WordPress host if available. An Ubuntu image is sufficient for these commands. A cPanel license is unnecessary for this backend deployment. [Contabo VPS plans](https://contabo.com/en-us/vps/)

Compare the total at checkout, contract length, taxes, location charges, and renewal price before buying. Contabo lists Cloud VPS 4 at **US$7.70/month on a monthly term** or **US$6.93/month on a 24-month term**, before tax. An offer near US$6 may depend on currency or term. A monthly term is easier to evaluate before committing to a longer term. [Contabo pricing and contract terms](https://help.contabo.com/en/support/solutions/articles/103000428079-contabo-cloud-server-pricing-overview)

Have a domain you can edit in your DNS provider. Use a dedicated hostname such as api.yourdomain.com. In all commands below, replace api.yourdomain.com and YOUR_SERVER_IP with your own values.

## 2. Sign in to the new server

Find the server's IPv4 address and SSH login information in the Contabo welcome email or Customer Panel. On your computer, open Terminal or PowerShell and connect. On a standard Linux image, the initial user is usually root. Use the password you set at checkout or the SSH key you configured there. Verify the server's SSH host fingerprint through the Contabo console on first connection. A password typed into SSH will stay invisible while you type. [Contabo first SSH connection](https://help.contabo.com/en/support/solutions/articles/103000271271-how-do-i-connect-to-my-contabo-server-for-the-first-time-)

    ssh root@YOUR_SERVER_IP

Run the rest of the server commands inside that SSH session. They assume root on a fresh VPS. If your image uses another administrator account, use its sudo access. For ongoing administration, set up SSH-key access and test it in a second terminal before removing any existing login method. [Contabo SSH key setup](https://help.contabo.com/en/support/solutions/articles/103000271398-how-do-i-setup-a-ssh-connection-)

## 3. Configure DNS and the firewall

Create an **A** record for api.yourdomain.com pointing to the VPS IPv4 address. If your DNS provider also offers a traffic proxy, keep this new record DNS-only for the first certificate setup. Leave your existing shop DNS records in place.

In the Contabo firewall and any firewall already active in Ubuntu, allow incoming TCP **22** for SSH, or the actual SSH port you use, and incoming TCP **80** and **443** for Caddy. If restricting SSH by source IP, keep the current SSH session open and confirm a second session connects. The Compose file keeps the backend port 5000 private. [Contabo firewall and port access](https://help.contabo.com/en/support/solutions/articles/103000406861-managing-port-access-and-os-level-firewall-on-your-server)

## 4. Install Docker and clone main

In the server terminal, install Docker Engine and the Compose plugin from the Ubuntu instructions. On a fresh Ubuntu VPS you can use the following sequence. [Official Docker Engine installation on Ubuntu](https://docs.docker.com/engine/install/ubuntu/)

    apt update
    apt install -y ca-certificates curl git openssl
    install -m 0755 -d /etc/apt/keyrings
    curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
    chmod a+r /etc/apt/keyrings/docker.asc
    cat > /etc/apt/sources.list.d/docker.sources <<EOF_DOCKER
    Types: deb
    URIs: https://download.docker.com/linux/ubuntu
    Suites: $(. /etc/os-release && echo "$VERSION_CODENAME")
    Components: stable
    Architectures: $(dpkg --print-architecture)
    Signed-By: /etc/apt/keyrings/docker.asc
    EOF_DOCKER
    apt update
    apt install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
    systemctl enable --now docker
    docker compose version

Clone the project from GitHub. If GitHub requires credentials, configure a repo-scoped read-only deploy key and clone via SSH. The VPS only needs to read the repo. [GitHub deploy keys](https://docs.github.com/en/authentication/connecting-to-github-with-ssh/managing-deploy-keys)

    git clone --branch main https://github.com/syedowaisalishah/OS-bg-remover.git /opt/osbg
    cd /opt/osbg
    git log -1 --oneline

Make sure the log includes the Fast + Clean change, or that a newer commit includes it. If your development computer's push is still pending, finish the GitHub sign-in and push there before deploying this version.

## 5. Create the private configuration and start

On the VPS, replace api.yourdomain.com on the first line. The following commands create an API key without echoing it. They refuse to replace an existing environment file.

    cd /opt/osbg
    API_DOMAIN=api.yourdomain.com
    (
      set -e
      umask 077
      set -o noclobber
      printf 'OSBG_API_DOMAIN=%s\nOSBG_API_KEY=%s\nOSBG_DEFAULT_MODEL=u2net-product\nOSBG_CPU_THREADS=2\nOSBG_MODEL_CACHE_SIZE=1\nOSBG_RATE_LIMIT_PER_MINUTE=60\n' \
        "$API_DOMAIN" "$(openssl rand -hex 32)" > deployment/contabo/.env
    )

If you get a message that the file already exists, use nano deployment/contabo/.env to review the existing configuration and keep its key. The local WordPress password and API key stay on your computer.

In the same SSH session, run these commands. The first build downloads the Python image and dependencies. The Fast + Clean preset uses the full U²-Net weights, so the prefetch command uses `u2net` and saves the weights in a persistent Docker volume.

    stack=(docker compose --env-file deployment/contabo/.env -f deployment/contabo/compose.yaml)
    "${stack[@]}" config --quiet
    "${stack[@]}" build backend
    "${stack[@]}" run --rm --no-deps backend python -m app.models_cli u2net
    "${stack[@]}" up -d --wait
    "${stack[@]}" ps
    curl --fail --silent --show-error "https://$API_DOMAIN/api/v1/health"

The health check should report healthy and u2net-product. HTTPS depends on the hostname pointing to this VPS and ports 80 and 443 reaching Caddy. If it fails, first run docker compose logs using the stack command below, then verify DNS and firewall settings. [Caddy automatic HTTPS](https://caddyserver.com/docs/automatic-https)

    "${stack[@]}" logs --tail=80 backend proxy

## 6. Install or upgrade the WordPress plugin

On the WordPress host, use **Plugins → Add New → Upload Plugin** and select os-ai-background-remover-v1.5.1.zip from the new-plugin folder on your computer. If WordPress asks whether to replace the old plugin, back up your site and use the replace option. Start the new backend before upgrading the plugin.

Open **OS Background Remover → Settings**. Use https://api.yourdomain.com as the backend origin. Open the VPS configuration file in your private SSH session and copy the OSBG_API_KEY value into the plugin settings or your site's configured secret. Save, then click **Test Connection**. Select **Fast + Clean — Product Photos** as the manual and WooCommerce gallery defaults if desired. Test one image before running a campaign. Use the real WordPress site's cron for WooCommerce galleries. See the [runner setup](README.md#connect-wordpress).

## 7. Update from GitHub later

After pushing a new version from your computer, SSH into the VPS again. For production upgrades, back up the WordPress database and uploads first, and retain the private API file and Caddy volumes. Then pull and start the rebuilt backend.

    cd /opt/osbg
    git status --short
    git pull --ff-only origin main
    stack=(docker compose --env-file deployment/contabo/.env -f deployment/contabo/compose.yaml)
    "${stack[@]}" up -d --build --wait
    "${stack[@]}" ps

The backend and proxy restart with Docker after a VPS reboot. Update the plugin ZIP on WordPress separately when its version changes. VPS latency depends on current CPU load and image size. Compare a few real product photos before tuning inference threads or increasing the plan.
