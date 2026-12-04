# Changelog

All notable changes to **RivoCP AutoInstaller** will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).

## [Unreleased]

### Added
- Split out from `RivoCP/rivocp` (commit `bfcea5a`) into dedicated `RivoCP/autoinstaller` repository.
- Included `cloudflare-worker/` (`get.rivocp.com` bootstrapper) directly in the installer repository.
- Added GitHub Actions CI (`quality.yml`) with PHP 8.2–8.5 syntax lint, ShellCheck, and installer security audit (HTTPS-only downloads, no `apt-key`).
