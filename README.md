<div align="center">
  <img src=".github/assets/social-banner.png" alt="RivoCP AutoInstaller Banner" width="100%" />

  # RivoCP AutoInstaller

  **Zero-Config Multi-Server Bare-Metal & VM Installer for [RivoCP](https://github.com/RivoCP/rivocp) — `v0.0.1` Beta**

  [![Code Quality & Security](https://github.com/RivoCP/autoinstaller/actions/workflows/quality.yml/badge.svg)](https://github.com/RivoCP/autoinstaller/actions/workflows/quality.yml)
  [![Security Scanning](https://github.com/RivoCP/autoinstaller/actions/workflows/security.yml/badge.svg)](https://github.com/RivoCP/autoinstaller/actions/workflows/security.yml)
  [![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/RivoCP/autoinstaller/badge)](https://scorecard.dev/viewer/?uri=github.com/RivoCP/autoinstaller)
  [![GitHub Release](https://img.shields.io/github/v/release/RivoCP/autoinstaller?include_prereleases&label=Version&color=brightgreen&logo=github)](https://github.com/RivoCP/autoinstaller/releases/latest)
  [![PHP](https://img.shields.io/badge/PHP-8.2%20%7C%208.3%20%7C%208.4%20%7C%208.5-777bb4?logo=php&logoColor=white)](https://github.com/RivoCP/rivocp)
  [![License](https://img.shields.io/badge/License-BSD--3--Clause-blue.svg)](LICENSE)
  [![Support](https://img.shields.io/badge/Support-donate.goover.dev-ff69b4?logo=ko-fi&logoColor=white)](https://donate.goover.dev)
</div>

---

## ✨ Overview

Dedicated bare-metal and VM installer for **[RivoCP](https://github.com/RivoCP/rivocp)** supporting **Debian 11–13**, **Ubuntu 22.04–26.04 LTS**, and **AlmaLinux / Rocky Linux / RHEL 9–10 (`dnf`)**, with native multi-server role provisioning, full Security Audit Suite (`lynis`, `testssl.sh`, `trivy` + `/var/cache/trivy`), Beszel Zero-Login SSO + `beszel-agent`, and Cloudflare Worker bootstrapper (`cloudflare-worker/` for `get.rivocp.com`).

## 🚀 Quick Start

```bash
# Interactive TUI Wizard (launches automatically when started without flags)
curl -fsSL https://raw.githubusercontent.com/RivoCP/autoinstaller/main/rivocp-ai.sh | bash

# Unattended one-liner (Debian 11–13 / Ubuntu 22.04–26.04 LTS)
curl -fsSL https://raw.githubusercontent.com/RivoCP/autoinstaller/main/rivocp-ai.sh | bash -s -- \
  --role=all --use-hybrid --ids=crowdsec --use-php=8.3,8.4 --lang=de --i-know-what-i-am-doing
```

### Modern Options
- **Go Agent (`rivocpd`)**: Always installed as the sole node daemon (`RivoCP/agent` + hardened systemd unit; legacy PHP daemon crons are disabled automatically)
- `--ids=crowdsec|fail2ban|none` — Intrusion Prevention (default: `crowdsec` + `crowdsec-firewall-bouncer-nftables`)
- `--webmail=snappymail|roundcube|none` — Modern Webmail at `/webmail` (default: `snappymail` — pre-configured for local IMAP/SMTP/Sieve)
- `--beszel` — Optional Beszel Monitoring Hub (port `8090`) alongside native `rivocpd` Auto-Heal
- `--use-hybrid` — NGINX HTTP/2+3 QUIC frontend reverse proxy → Apache2 backend (`127.0.0.1:8088`)
- `--use-nginx` — Native NGINX + PHP-FPM
- `--nginx-repo=mainline|stable|distro` — NGINX package source (default: `mainline` from official `nginx.org` repo with HTTP/3 QUIC, GPG keyring & APT pinning; automatic fallback to distro package if codename is not yet published)
- `--use-php=8.3,8.4` — Multi-PHP-FPM versions (default: `8.3,8.4`; available: `7.4`–`8.5` or `system`)
- `--no-panel` — Skip installing the Laravel / Filament 5 Panel v2 (`/usr/local/rivocp/panel`)

### Multi-Server Roles (`--role=...`)
- `--role=all` — Single-server full stack (Panel v2 + Go `rivocpd` + Web + Mail + DNS + DB + FTP)
- `--role=master` — Control Panel v2 + Master DB + Go `rivocpd`
- `--role=web` — Apache2 / NGINX / Caddy / Hybrid + multi-PHP-FPM + Go `rivocpd` (`--use-caddy`, `--use-nginx`, `--use-hybrid`, `--nginx-repo=mainline|stable|distro`)
- `--role=mail` — Postfix + Dovecot + Rspamd + Go `rivocpd`
- `--role=dns` — BIND9 / PowerDNS + Go `rivocpd`
- `--role=db` — MariaDB / PostgreSQL + Go `rivocpd`
- `--role=ftp` — Pure-FTPd FTPS (`TLS=2`) / SFTP + Go `rivocpd`

## 📚 Related Repositories & Documentation
- **Core & Panel:** [RivoCP/rivocp](https://github.com/RivoCP/rivocp)
- **Go Node Agent (`rivocpd`):** [RivoCP/agent](https://github.com/RivoCP/agent)
- **Docker & E2E Harness:** [RivoCP/docker](https://github.com/RivoCP/docker)
- **Extension & Theme Registry:** [RivoCP/registry](https://github.com/RivoCP/registry)
- **Security Policy:** [SECURITY.md](SECURITY.md)
- **Changelog:** [CHANGELOG.md](CHANGELOG.md)
- **Contributors:** [CONTRIBUTORS.md](CONTRIBUTORS.md)
