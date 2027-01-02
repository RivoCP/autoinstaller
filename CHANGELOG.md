# Changelog

All notable changes to **RivoCP AutoInstaller** will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).

## [Unreleased]

## [1.0.1] - 2027-01-02

### Added
- **Automatic Micro-Patch Application on Fresh Install & Stable Updates (`class.RivoCPDebianOS.inc.php`, `rivocp-update.sh`):** Invokes `php artisan rivocp:patches:apply --no-interaction` automatically at the end of fresh panel installations and `stable` channel updates so newly provisioned servers start 100% patched with all signed `RivoCP/registry/patches.json` hotfixes applied.

## [1.0.0] - 2027-01-02

### Changed
- **English Default Language & TUI Wizard (`rivocp-ai.sh`, `README.md`):** Translated the interactive TUI setup wizard to English and switched the default `--lang` flag from `de` to `en`.

### Fixed
- **Non-Interactive `systemd` Environment in `rivocp-update.sh`:** Exported default `HOME=/root`, `COMPOSER_HOME=/root/.config/composer`, `GOPATH=/root/go`, and `GOCACHE=/root/.cache/go-build` so `composer install` and `go build` succeed reliably when `rivocp-update` is triggered by `rivocpd.service` (`rivo_update_jobs`), preventing `The HOME or COMPOSER_HOME environment variable must be set` failures.
- **Filament JS/CSS/Font Assets Preserved & Published During Install/Update (`rivocp-update.sh`, `class.RivoCPDebianOS.inc.php`):** Excluded `public/js/filament/`, `public/css/filament/`, `public/fonts/filament/`, and `public/storage` from `rsync --delete` in `rivocp-update.sh` and explicitly invoked `php artisan filament:assets --no-interaction` (independent of `composer install` exit status) in both `rivocp-update.sh` and `installRivoCPPanel()`, preventing 404 errors on Filament JS/font assets that broke Alpine dropdowns, sidebar state, and live charts.
- **Official `nginx.org` Package Name (`class.RivoCPDebianOS.inc.php`):** Install `nginx` instead of `nginx-full` when the official `nginx.org` repository (`/etc/apt/sources.list.d/nginx.list`) is enabled, preventing APT dependency conflicts with distro `nginx-full` / `nginx-common` on Ubuntu 24.04/26.04 and Debian 12/13.

## [0.0.3] - 2026-12-11

### Changed
- **Licensing (`LICENSE`, `THIRD_PARTY_NOTICES.md`, `README.md`):** Switched RivoCP AutoInstaller to **GNU Affero General Public License v3.0 or later (`AGPL-3.0-or-later`)** while preserving the original ISPConfig AutoInstaller BSD-3-Clause copyright notice in `THIRD_PARTY_NOTICES.md`.

### Added
- **Panel v2 Caddy VHost, CrowdSec Collection, HTTP/3 QUIC Firewall Port & TUI Wizard Options (`class.RivoCPDebianOS.inc.php`, `rivocp-ai.sh`):** Added automatic `/etc/caddy/sites-enabled/000-rivocp-panel.caddy` (Port `:8080`, `/webmail` via `/var/lib/snappymail`, `/phpmyadmin`), `crowdsecurity/caddy` collection when CrowdSec is enabled, automatic `ufw allow 443/udp` for HTTP/3 QUIC on NGINX/Hybrid/Caddy nodes, and interactive TUI wizard selection for Caddy (`--use-caddy`) and NGINX package source (`--nginx-repo=mainline|stable|distro`).
- **Caddy Webserver Support (`--use-caddy`, `RIVOCP_WEBSERVER_CADDY`, `class.RivoCP.inc.php`, `class.RivoCPDebianOS.inc.php`, `class.RivoCPElOS.inc.php`):** Added `--use-caddy` CLI option configuring the official Caddy stable APT repository (Cloudsmith GPG keyring + fallback) on Debian/Ubuntu and official `@caddy/caddy` COPR repository on Enterprise Linux 9 & 10, creating `/etc/caddy/sites-{available,enabled}` & `/etc/caddy/Caddyfile` (`auto_https on` + `import /etc/caddy/sites-enabled/*.caddy`), adding `caddy` to `www-data`, skipping external `acme.sh`/Certbot installation so Caddy manages Auto-HTTPS natively, and passing `http_server=caddy` / `configure_caddy=y`.
- **Official `nginx.org` Packages Support (`--nginx-repo=mainline|stable|distro`, `class.RivoCP.inc.php`, `class.RivoCPDebianOS.inc.php`, `class.RivoCPElOS.inc.php`):** Automatically configures the official `nginx.org` Mainline or Stable APT repository (with GPG keyring, `99nginx` Pin-Priority 900, codename availability check with clean distro fallback, and `sites-enabled`/`www-data` layout alignment) as well as official `/etc/yum.repos.d/nginx.repo` on Enterprise Linux 9 & 10.

## [0.0.1] - 2026-12-08

> **First Public Beta (`0.x.x` development series)** — Bare-metal & VM Multi-Server AutoInstaller for Debian 11–13, Ubuntu 22.04–26.04 LTS, and Enterprise Linux 9–10.

### Security
- **Beszel Registration Disabled by Default (`installBeszel`):** Configures `USER_CREATION=false` in `beszel-hub.service`, provisions a local sync superuser (`/etc/rivocpd/beszel-superuser.json`, `0640 root:rivocp`), locks PocketBase `users.createRule`, and syncs active RivoCP admins automatically so no public Beszel sign-up is exposed.
- Added [`SECURITY.md`](SECURITY.md), [`.github/CODEOWNERS`](.github/CODEOWNERS), [`.github/dependabot.yml`](.github/dependabot.yml), and dedicated [`.github/workflows/security.yml`](.github/workflows/security.yml) (CodeQL `actions` & `javascript-typescript`, Trivy SARIF vuln/misconfig/secret scan, OpenSSF Scorecard) with `step-security/harden-runner@v2` and least-privilege permissions.
- Upgraded branding assets ([`.github/assets/logo.png`](.github/assets/logo.png), [`.github/assets/logo.svg`](.github/assets/logo.svg), [`.github/assets/social-banner.png`](.github/assets/social-banner.png)) to the new RivoCP flowing-R multi-server cluster identity (< 1 MB).

### Changed
- **Full Runtime Cutover to 100% RivoCP Paths, Users & Constants:** Replaced all remaining `/usr/local/ispconfig`, `/var/log/ispconfig`, `ispconfig`/`ispapps` users, `ispserver.*` SSL certs, `ispconfig.vhost`/`ispconfig.sock`/`ispconfig.conf`, `ISPC_WEBSERVER_*` constants, and `autoinstall.ini` keys with `/usr/local/rivocp`, `rivocp`/`rivoapps`, `rivoserver.*`, `rivocp.vhost`/`rivocp.sock`/`rivocp.conf`, and `RIVOCP_WEBSERVER_*`.
- **Default Database Renamed to `dbrivocp`:** Updated `autoinstall.ini`, `installRivoCPPanel()`, and `rivocp-update.sh` to use `dbrivocp` by default while reading `$conf['db_database']` dynamically for backwards-compatibility.
- **Animated Braille Spinner & Visual ANSI Progress Bar (`rivocp-ai.sh`, `class.RivoCPLog.inc.php`):** Added a live Braille spinner (`⠋⠙⠹⠸⠼⠴⠦⠧⠇⠏`) with elapsed timer for bootstrap operations and a colored `[█████████░░░░░░░░░] 50%` progress bar on every installation phase header.
- **Compact 1-Line Package Summaries, 6-Phase Dividers & Final Summary Box (`class.RivoCPLog.inc.php`, `class.RivoCPDebianOS.inc.php`):** Replaced verbose 60-package terminal walls with crisp 1-line summaries (`Installing 58 packages: ... (+54 more)` + duration in seconds), added 6 colorized `[1/6]`–`[6/6]` phase headers, and added a bordered green completion summary box with Panel, Webmail, and Beszel URLs.
- **Go Agent (`rivocpd`) Sole Standard Daemon:** Removed `--daemon=php|both` option and the Daemon wizard step (now a streamlined 5-step TUI wizard); `rivocpd` is always installed and legacy PHP daemon crons (`server.sh`/`cron.sh`) are automatically disabled.
- **Cleaner, Full-Color Terminal UX (`rivocp-ai.sh`, `class.RivoCPLog.inc.php`, `class.RivoCP.inc.php`):** Silenced noisy `apt-get`/`needrestart` bootstrap output into `/root/rivocp-install-log/bootstrap.log`, added a structured colorized `Installation Plan` summary tree, and upgraded `RivoCPLog` with color-coded `✓` (green), `→` (cyan/white), `⚠` (yellow), and `✗` (red) status output.

### Added
- **Enterprise Linux 9 & 10 (`dnf`) Support (`class.RivoCPElOS.inc.php`, `class.RivoCPEl9OS.inc.php`, `class.RivoCPEl10OS.inc.php`, `class.RivoCPBaseOS.inc.php`, `rivocp-ai.sh`):** Added AlmaLinux, Rocky Linux, and RHEL 9 & 10 OS detection and `dnf` provisioning classes (EPEL + Remi PHP 8.5, MariaDB, NGINX/Apache, Postfix, Dovecot, Rspamd, Redis, Trivy cache).
- **Full Live Parity for Security Scanners & Beszel Zero-Login SSO (`installGoAgent`, `installBeszel` in `class.RivoCPDebianOS.inc.php`):**
  - Automatically installs `lynis`, `testssl.sh` (with `/usr/local/bin/testssl.sh` symlink), and `trivy` (official Aqua Security APT repo), creates `/var/cache/trivy`, sets `Environment="TRIVY_CACHE_DIR=/var/cache/trivy"` in `rivocpd.service`, and removes `MemoryMax=128M` so Trivy's 1.8 GB vulnerability database never OOM-kills.
  - Binds Beszel Hub internally to `127.0.0.1:8091` behind an NGINX TLS reverse proxy on `:8090` (`/etc/nginx/sites-available/beszel.vhost`) with `frame-ancestors` CSP + zero-login SSO bridge (`/var/www/rivocp-beszel-sso/rivocp-sso.html`), installs & starts `beszel-agent`, and automatically registers the local host in Beszel during install.
- **Beszel Registration Lock-Down & Automatic RivoCP Admin Sync (`installBeszel`):** Sets `USER_CREATION=false` in `beszel-hub.service`, provisions `/etc/rivocpd/beszel-superuser.json` (`0640 root:rivocp`) via `beszel superuser upsert`, and immediately locks PocketBase `users.createRule` while syncing active RivoCP admins so public signup is completely disabled.
- **1-Command Self-Updater CLI (`/usr/local/bin/rivocp-update` via `rivocp-update.sh`):** Atomically updates Panel v2 (preserving `.env`/`storage`), applies fork SQL migrations, updates `rivocpd` with `--version` check and automatic rollback on failure.
- **Auto-Registration of SnappyMail & Beszel SSO in RivoCP Panel:** Deploys `/var/lib/snappymail/rivocp-sso.php` (HMAC-SHA256 bridge) and automatically registers SnappyMail & Beszel in `rivo_integrated_services` with encrypted secrets during Panel v2 bootstrap.
- **SnappyMail Modern Webmail (`--webmail=snappymail|roundcube|none`, default `snappymail`):** Added full SnappyMail support (`https://github.com/the-djmaze/snappymail`) with pre-configured local IMAP/SMTP/ManageSieve profile, Apache2 & NGINX `/webmail` configs (blocking `/webmail/data`), TUI wizard selection, and `System & Installation Overview` display.
- **Beszel Lightweight Monitoring Hub (`--beszel` & TUI Wizard):** Added optional Beszel Hub (`beszel-hub.service`, port `8090`) alongside native `rivocpd` Auto-Heal as the modern replacement for Monit.

### Fixed
- **5 Real Bugs Discovered & Fixed by the New AutoInstaller Stress Test Suite:**
  - `RivoCP::autoload()` (`class.RivoCP.inc.php`): stopped throwing `RivoCPClassException` for non-`RivoCP` classes so it cleanly coexists with Composer/SPL autoloaders, and fixed `preg_match('/^\w+$/', $class_name) !== 1`.
  - `class.RivoCPDebian11OS.inc.php`, `class.RivoCPDebian12OS.inc.php`, `class.RivoCPDebian13OS.inc.php`: switched `require` to `require_once` to prevent fatal `Cannot redeclare class` crashes when loading multiple OS classes in one process.
  - `getMySQLUserQueries()` (`class.RivoCPDebianOS.inc.php`, `class.RivoCPDebian11OS.inc.php`, `class.RivoCPDebian12OS.inc.php`, `class.RivoCPUbuntu2204OS.inc.php`): fixed broken `preg_replace('/[\'\\\\]/', '\\$1', ...)` (missing capture group `$1` corrupted `'` and `\` in MySQL root passwords) to safe `str_replace(array('\\', '\''), array('\\\\', '\\\''), $mysql_root_pw)`.
  - `RivoCPDebianOS::getPackagesToInstall()`: initialized `$packages = array()` to prevent PHP 8.x `Undefined variable $packages` on unknown sections, and split `'dns-root-data unbound-anchor unbound'` into 3 clean array elements.
  - `RivoCPUbuntu2004OS::getPackagesToInstall()` (inherited by Ubuntu 22.04/24.04/26.04): removed obsolete EOL packages `mcrypt` and `libruby` from the `base` section.
- **CrowdSec Port 8080 Conflict, Panel v2 Vhost & SnappyMail Socket (`class.RivoCPDebianOS.inc.php`, `rivocp-update.sh`):**
  - Reconfigured CrowdSec LAPI (`config.yaml`, `local_api_credentials.yaml`, and `crowdsec-firewall-bouncer.yaml`) from `127.0.0.1:8080` to `127.0.0.1:8085` so port `8080` stays free for RivoCP Panel.
  - Configured NGINX/Apache `:8080` vhost to serve RivoCP Panel v2 (`/usr/local/ispconfig/panel/public`) with `try_files`, `TLSv1.2`/`TLSv1.3`, `http2 on;`, and `ispconfig:ispconfig` ownership for `.env`, `storage/`, and `bootstrap/cache/`.
  - Auto-detected the active PHP-FPM socket for SnappyMail NGINX `/webmail` and included `snippets/snappymail.conf` in the default NGINX vhost.
- **Hybrid Mode & Clean `autoinstall.ini` Fixes (`class.RivoCPDebianOS.inc.php`):** Enabled Apache2 modules (`mpm_event`/`proxy_fcgi`/`httpoxy.conf`), `phpmyadmin.conf`, and NGINX Roundcube permissions in `ISPC_WEBSERVER_HYBRID` mode, and stripped leading tab indentation from generated `autoinstall.ini` sections.
- **Safe `PXBashColor` Fallback in `RivoCPLog`:** Prevented `unknown tag: ENTER` exceptions when logging raw installer stdout containing `<...>` placeholders and printed `install.php` failure tails cleanly to `STDERR`.

### Removed
- **Legacy Bloat & EOL OS Cleanup:** Removed EOL `RivoCPDebian10OS` and `RivoCPUbuntu2004OS` classes, dropped obsolete packages (`mcrypt`, `libruby`, `awstats`, `postgrey`, `resolvconf`, `update-inetd`, and Amavis-only Perl/archive unpackers when using Rspamd), and replaced legacy `howtoforge.com` help text.
- **Interactive TUI Setup Wizard, CrowdSec Default IDS & Hybrid Mode Fixes (`rivocp-ai.sh`, `class.RivoCP.inc.php`, `class.RivoCPDebianOS.inc.php`):**
  - Launched automatically when running `rivocp-ai.sh` without CLI flags (`dialog`/`whiptail` 6-step wizard for Server Role, Webserver mode, Go/PHP Daemon, CrowdSec/Fail2Ban IDS, PHP-FPM versions, and extra components).
  - Replaced legacy Fail2Ban default with **CrowdSec + `crowdsec-firewall-bouncer-nftables`** (`--ids=crowdsec|fail2ban|none`, default `crowdsec`) with automatic collection registration (`linux`, `sshd`, `nginx`/`apache2`, `postfix`, `dovecot`).
  - Fixed `--use-hybrid` (`configure_apache=y`, `configure_nginx=y`, Apache bound to `127.0.0.1:8088` so NGINX owns `:80`/`:443`) and added clear error output when `install.php` fails to produce `config.inc.php`.
- **Modern Bare-Metal Installer Overhaul (`rivocp-ai.sh`, `class.RivoCP.inc.php`, `class.RivoCPDebianOS.inc.php`):**
  - Rewrote `rivocp-ai.sh` in Bash (`set -euo pipefail`) with modern box-header UI, pre-flight root/OS/arch/RAM/disk/FQDN checks, automatic bootstrap dependency installation, safe TTY detection, and separate `RIVOCP_AI_REPO` / `RIVOCP_CORE_REPO` / `RIVOCP_AGENT_REPO` variables.
  - Integrated automatic **Go Agent (`rivocpd`)** installation (`--daemon=go|php|both`, default `go`) downloading prebuilt static `linux/amd64` or `linux/arm64` binaries from `RivoCP/agent` (with automatic `go build` fallback) + hardened `/etc/systemd/system/rivocpd.service` & `/etc/rivocpd/config.json`.
  - Integrated automatic **RivoCP Panel v2 (Laravel + Filament 5)** deployment (`--no-panel` to skip): applies `install/sql/fork/*.sql` migrations, installs Composer if missing, generates `.env`, runs `composer install --no-dev`, `artisan key:generate`, and `filament:optimize`.
  - Added **Hybrid Webserver Mode (`--use-hybrid`)** installing both NGINX (HTTP/2+3 QUIC frontend) and Apache2 (backend), dropped legacy `mod_python`/`mod_passenger`, changed default PHP versions from 12 EOL versions to modern `8.3,8.4` (`7.4–8.5` selectable), and added graceful `stable` → `main` tarball fallback when no GitHub release asset exists yet.
- Split out from `RivoCP/rivocp` (commit `bfcea5a`) into dedicated `RivoCP/autoinstaller` repository.
- Included `cloudflare-worker/` (`get.rivocp.com` bootstrapper) directly in the installer repository.
- Added GitHub Actions CI (`quality.yml`) with PHP 8.2–8.5 syntax lint, ShellCheck, and installer security audit (HTTPS-only downloads, no `apt-key`).
