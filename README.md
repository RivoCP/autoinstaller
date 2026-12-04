<div align="center">
  <img src=".github/assets/social-banner.png" alt="RivoCP AutoInstaller Banner" width="100%" />

  # RivoCP AutoInstaller

  **Zero-Config Multi-Server Bare-Metal & VM Installer for [RivoCP](https://github.com/RivoCP/rivocp)**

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

Dedicated bare-metal and VM installer for **[RivoCP](https://github.com/RivoCP/rivocp)** supporting **Debian 12–13**, **Ubuntu 22.04–26.04 LTS**, and **AlmaLinux / Rocky Linux 8–10**, with native multi-server role provisioning and Cloudflare Worker bootstrapper (`cloudflare-worker/` for `get.rivocp.com`).

## 🚀 Quick Start

```bash
git clone https://github.com/RivoCP/autoinstaller.git /opt/rivocp-autoinstaller
cd /opt/rivocp-autoinstaller
./rivocp-ai.sh --role=all --use-php=8.2,8.3,8.4,8.5
```

### Multi-Server Roles (`--role=...`)
- `--role=all` — Single-server full stack (Panel + Web + Mail + DNS + DB + FTP)
- `--role=master` — Control Panel + Master DB
- `--role=web` — Apache2 / NGINX + multi-PHP-FPM
- `--role=mail` — Postfix + Dovecot + Rspamd
- `--role=dns` — BIND9 / PowerDNS
- `--role=db` — MariaDB / PostgreSQL / Valkey
- `--role=ftp` — Pure-FTPd FTPS (`TLS=2`) / SFTP

## 📚 Related Repositories & Documentation
- **Core & Panel:** [RivoCP/rivocp](https://github.com/RivoCP/rivocp)
- **Docker & E2E Harness:** [RivoCP/docker](https://github.com/RivoCP/docker)
- **Security Policy:** [SECURITY.md](SECURITY.md)
- **Changelog:** [CHANGELOG.md](CHANGELOG.md)
- **Contributors:** [CONTRIBUTORS.md](CONTRIBUTORS.md)
- **Changelog:** [CHANGELOG.md](CHANGELOG.md)
- **Contributors:** [CONTRIBUTORS.md](CONTRIBUTORS.md)
