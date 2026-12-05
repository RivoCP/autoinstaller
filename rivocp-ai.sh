#!/usr/bin/env bash
# RivoCP AutoInstaller — Modern Bare-Metal & VM Bootstrapper
# https://github.com/RivoCP/autoinstaller
set -euo pipefail

umask 0022

CURDIR="$(pwd)"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]:-$0}")" 2>/dev/null && pwd || pwd)"

RIVOCP_AI_REPO="${RIVOCP_AI_REPO:-RivoCP/autoinstaller}"
RIVOCP_CORE_REPO="${RIVOCP_CORE_REPO:-RivoCP/rivocp}"
RIVOCP_AGENT_REPO="${RIVOCP_AGENT_REPO:-RivoCP/agent}"
export RIVOCP_AI_REPO RIVOCP_CORE_REPO RIVOCP_AGENT_REPO

# Terminal color helpers with graceful fallback
if [ -t 1 ] && command -v tput >/dev/null 2>&1 && [ "$(tput colors 2>/dev/null || echo 0)" -ge 8 ]; then
	C_RESET="$(tput sgr0)"
	C_BOLD="$(tput bold)"
	C_CYAN="$(tput setaf 6)"
	C_GREEN="$(tput setaf 2)"
	C_YELLOW="$(tput setaf 3)"
	C_RED="$(tput setaf 1)"
	C_DIM="$(tput dim 2>/dev/null || true)"
else
	C_RESET="" C_BOLD="" C_CYAN="" C_GREEN="" C_YELLOW="" C_RED="" C_DIM=""
fi

ok()   { printf "  %s✓%s %s\n" "$C_GREEN" "$C_RESET" "$*"; }
info() { printf "  %s→%s %s\n" "$C_CYAN" "$C_RESET" "$*"; }
warn() { printf "  %s⚠%s %s\n" "$C_YELLOW" "$C_RESET" "$*"; }
fail() { printf "  %s✗%s %s\n" "$C_RED" "$C_RESET" "$*" >&2; exit 1; }

printf "\n%s╔══════════════════════════════════════════════════════════════╗%s\n" "$C_CYAN$C_BOLD" "$C_RESET"
printf "%s║             RivoCP AutoInstaller (Modern Edition)            ║%s\n" "$C_CYAN$C_BOLD" "$C_RESET"
printf "%s║   Panel v2 (Filament 5) • Go rivocpd Agent • Multi-Server    ║%s\n" "$C_CYAN$C_BOLD" "$C_RESET"
printf "%s╚══════════════════════════════════════════════════════════════╝%s\n\n" "$C_CYAN$C_BOLD" "$C_RESET"

# 1. Pre-flight system checks
printf "%s┌─ Pre-Flight System Checks%s\n" "$C_CYAN$C_BOLD" "$C_RESET"

if [ "$(id -u)" -ne 0 ]; then
	fail "This installer must be run as root (use sudo or login as root)."
fi
ok "Running as root"

if ! command -v apt-get >/dev/null 2>&1; then
	fail "apt-get not found. Supported OS: Debian 11/12/13 and Ubuntu 22.04/24.04/26.04 LTS."
fi

if [ -r /etc/os-release ]; then
	# shellcheck disable=SC1091
	. /etc/os-release
	ok "Detected OS: ${PRETTY_NAME:-unknown} ($(dpkg --print-architecture 2>/dev/null || uname -m))"
else
	fail "/etc/os-release not found."
fi

MEM_MB="$(awk '/MemTotal/ { printf "%d", $2/1024 }' /proc/meminfo 2>/dev/null || echo 0)"
if [ "$MEM_MB" -gt 0 ] && [ "$MEM_MB" -lt 1500 ]; then
	warn "Low RAM detected (${MEM_MB} MB). Recommended minimum: 2048 MB."
else
	ok "Memory: ${MEM_MB} MB RAM"
fi

DISK_GB="$(df -BG / 2>/dev/null | awk 'NR==2 { gsub(/G/, "", $4); print $4 }' || echo 0)"
if [ "$DISK_GB" -gt 0 ] && [ "$DISK_GB" -lt 10 ]; then
	warn "Low free disk space on / (${DISK_GB} GB). Recommended minimum: 20 GB."
else
	ok "Free disk space on /: ${DISK_GB} GB"
fi

FQDN="$(hostname -f 2>/dev/null || hostname)"
case "$FQDN" in
	*.*) ok "Hostname (FQDN): ${FQDN}" ;;
	*)   warn "Hostname '${FQDN}' is not a valid FQDN (e.g. panel.example.com). ACME SSL may fail." ;;
esac
printf "%s└─ Pre-flight complete%s\n\n" "$C_DIM" "$C_RESET"

# 2. Ensure required bootstrap packages (curl, ca-certificates, tar, php-cli)
printf "%s┌─ Bootstrapping Dependencies%s\n" "$C_CYAN$C_BOLD" "$C_RESET"
export DEBIAN_FRONTEND=noninteractive
export NEEDRESTART_MODE=a
export NEEDRESTART_SUSPEND=1

mkdir -p /root/rivocp-install-log
BOOTSTRAP_LOG="/root/rivocp-install-log/bootstrap.log"

MISSING_PKGS=""
command -v curl >/dev/null 2>&1 || MISSING_PKGS="$MISSING_PKGS curl"
command -v wget >/dev/null 2>&1 || MISSING_PKGS="$MISSING_PKGS wget"
command -v tar  >/dev/null 2>&1 || MISSING_PKGS="$MISSING_PKGS tar"
command -v php  >/dev/null 2>&1 || MISSING_PKGS="$MISSING_PKGS php-cli php-mbstring php-xml php-curl dialog"
[ -f /etc/ssl/certs/ca-certificates.crt ] || MISSING_PKGS="$MISSING_PKGS ca-certificates"

if [ -n "$MISSING_PKGS" ]; then
	info "Installing bootstrap packages:${MISSING_PKGS} (log: ${BOOTSTRAP_LOG})"
	apt-get update -qq >>"$BOOTSTRAP_LOG" 2>&1
	# shellcheck disable=SC2086
	apt-get install -y -qq -o Dpkg::Use-Pty=0 $MISSING_PKGS >>"$BOOTSTRAP_LOG" 2>&1 \
		|| fail "Bootstrap package install failed. Check ${BOOTSTRAP_LOG}"
fi

PHP_BIN="$(command -v php || true)"
[ -n "$PHP_BIN" ] || fail "PHP CLI installation failed. Please install php-cli manually."
ok "PHP CLI ready: $($PHP_BIN -r 'echo PHP_VERSION;')"
printf "%s└─ Dependencies ready%s\n\n" "$C_DIM" "$C_RESET"

# 3. Resolve autoinstaller source directory (local checkout or GitHub download)
printf "%s┌─ Preparing AutoInstaller%s\n" "$C_CYAN$C_BOLD" "$C_RESET"
INSTALL_DIR=""
TMPDIR=""
if [ -f "$SCRIPT_DIR/rivocp.ai.php" ]; then
	INSTALL_DIR="$SCRIPT_DIR"
	ok "Using local AutoInstaller checkout: ${INSTALL_DIR}"
else
	TMPDIR="$(mktemp -d /tmp/rivocp-ai.XXXXXXXXXX)"
	chmod 0700 "$TMPDIR"
	trap 'rm -rf "$TMPDIR"' EXIT INT TERM

	URL="https://github.com/${RIVOCP_AI_REPO}/archive/refs/heads/main.tar.gz"
	info "Downloading AutoInstaller from ${RIVOCP_AI_REPO}..."
	if [ -n "${GITHUB_TOKEN:-}" ]; then
		curl -fsSL -H "Authorization: Bearer ${GITHUB_TOKEN}" -o "$TMPDIR/repo.tar.gz" "$URL"
	else
		curl -fsSL -o "$TMPDIR/repo.tar.gz" "$URL"
	fi
	mkdir -p "$TMPDIR/src"
	tar -C "$TMPDIR/src" --strip-components=1 -xzf "$TMPDIR/repo.tar.gz"
	rm -f "$TMPDIR/repo.tar.gz"
	INSTALL_DIR="$TMPDIR/src"
	ok "AutoInstaller ready"
fi
printf "%s└─ Launching setup%s\n\n" "$C_DIM" "$C_RESET"

# 4. Translate RivoCP multi-server --role=<role> shortcut into autoinstaller flags
ROLE_ARGS=()
FORWARD_ARGS=()
for arg in "$@"; do
	case "$arg" in
		--role=master)
			ROLE_ARGS+=(--no-mail --no-dns --no-local-dns --no-ftp --no-roundcube --no-quota)
			;;
		--role=web)
			ROLE_ARGS+=(--no-mail --no-dns --no-local-dns --no-roundcube)
			;;
		--role=ftp)
			ROLE_ARGS+=(--no-web --no-mail --no-dns --no-local-dns --no-roundcube --no-pma --no-panel)
			;;
		--role=db)
			ROLE_ARGS+=(--no-web --no-mail --no-dns --no-local-dns --no-ftp --no-roundcube --no-quota --no-panel)
			;;
		--role=mail)
			ROLE_ARGS+=(--no-web --no-dns --no-local-dns --no-ftp --no-pma --no-quota --no-panel)
			;;
		--role=dns)
			ROLE_ARGS+=(--no-web --no-mail --no-ftp --no-roundcube --no-pma --no-quota --no-panel)
			;;
		--role=all)
			;;
		*)
			FORWARD_ARGS+=("$arg")
			;;
	esac
done

# 5. Launch PHP installer with safe TTY handling
if [ -t 0 ]; then
	"$PHP_BIN" -q "$INSTALL_DIR/rivocp.ai.php" "${ROLE_ARGS[@]}" "${FORWARD_ARGS[@]}"
elif [ -r /dev/tty ]; then
	"$PHP_BIN" -q "$INSTALL_DIR/rivocp.ai.php" "${ROLE_ARGS[@]}" "${FORWARD_ARGS[@]}" < /dev/tty
else
	warn "No interactive TTY detected. Ensure --i-know-what-i-am-doing is passed for unattended runs."
	"$PHP_BIN" -q "$INSTALL_DIR/rivocp.ai.php" "${ROLE_ARGS[@]}" "${FORWARD_ARGS[@]}"
fi

cd "$CURDIR" || true
