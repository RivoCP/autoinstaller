# Changelog

All notable changes to **RivoCP AutoInstaller** will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).

## [Unreleased]

### Security
- Added [`SECURITY.md`](SECURITY.md), [`.github/CODEOWNERS`](.github/CODEOWNERS), [`.github/dependabot.yml`](.github/dependabot.yml), and dedicated [`.github/workflows/security.yml`](.github/workflows/security.yml) (CodeQL `actions` & `javascript-typescript`, Trivy SARIF vuln/misconfig/secret scan, OpenSSF Scorecard) with `step-security/harden-runner@v2` and least-privilege permissions.
- Upgraded branding assets ([`.github/assets/logo.png`](.github/assets/logo.png), [`.github/assets/logo.svg`](.github/assets/logo.svg), [`.github/assets/social-banner.png`](.github/assets/social-banner.png)) to the new RivoCP flowing-R multi-server cluster identity (< 1 MB).

### Added
- Split out from `RivoCP/rivocp` (commit `bfcea5a`) into dedicated `RivoCP/autoinstaller` repository.
- Included `cloudflare-worker/` (`get.rivocp.com` bootstrapper) directly in the installer repository.
- Added GitHub Actions CI (`quality.yml`) with PHP 8.2–8.5 syntax lint, ShellCheck, and installer security audit (HTTPS-only downloads, no `apt-key`).
