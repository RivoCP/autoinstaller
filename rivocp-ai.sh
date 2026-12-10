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

# Animated Braille spinner with live elapsed seconds (falls back cleanly on non-TTY)
run_with_spinner() {
	local label="$1"
	local logfile="$2"
	shift 2

	if [ ! -t 1 ]; then
		info "${label}..."
		"$@" >>"$logfile" 2>&1 || return $?
		ok "${label}"
		return 0
	fi

	local frames=('⠋' '⠙' '⠹' '⠸' '⠼' '⠴' '⠦' '⠧' '⠇' '⠏')
	local start_ts
	start_ts="$(date +%s)"
	"$@" >>"$logfile" 2>&1 &
	local pid=$!
	local i=0

	while kill -0 "$pid" 2>/dev/null; do
		local elapsed=$(( $(date +%s) - start_ts ))
		printf "\r  %s%s%s %s %s(%ds)%s   " "$C_CYAN" "${frames[$i]}" "$C_RESET" "$label" "$C_DIM" "$elapsed" "$C_RESET"
		i=$(( (i + 1) % ${#frames[@]} ))
		sleep 0.12
	done

	wait "$pid"
	local rc=$?
	local total=$(( $(date +%s) - start_ts ))
	if [ "$rc" -eq 0 ]; then
		printf "\r  %s✓%s %s %s(%ds)%s          \n" "$C_GREEN" "$C_RESET" "$label" "$C_DIM" "$total" "$C_RESET"
	else
		printf "\r  %s✗%s %s %s(failed after %ds)%s\n" "$C_RED" "$C_RESET" "$label" "$C_RED" "$total" "$C_RESET" >&2
	fi
	return "$rc"
}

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

if ! command -v apt-get >/dev/null 2>&1 && ! command -v dnf >/dev/null 2>&1; then
	fail "Neither apt-get nor dnf found. Supported OS: Debian 11/12/13, Ubuntu 22.04/24.04/26.04 LTS, and Enterprise Linux 9/10 (AlmaLinux/Rocky/RHEL)."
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
command -v curl   >/dev/null 2>&1 || MISSING_PKGS="$MISSING_PKGS curl"
command -v wget   >/dev/null 2>&1 || MISSING_PKGS="$MISSING_PKGS wget"
command -v tar    >/dev/null 2>&1 || MISSING_PKGS="$MISSING_PKGS tar"
command -v dialog >/dev/null 2>&1 || MISSING_PKGS="$MISSING_PKGS dialog"
command -v php    >/dev/null 2>&1 || MISSING_PKGS="$MISSING_PKGS php-cli php-mbstring php-xml php-curl"
[ -f /etc/ssl/certs/ca-certificates.crt ] || MISSING_PKGS="$MISSING_PKGS ca-certificates"

if [ -n "$MISSING_PKGS" ]; then
	run_with_spinner "Updating apt package index" "$BOOTSTRAP_LOG" apt-get update -qq \
		|| fail "apt-get update failed. Check ${BOOTSTRAP_LOG}"
	# shellcheck disable=SC2086
	run_with_spinner "Installing bootstrap packages:${MISSING_PKGS}" "$BOOTSTRAP_LOG" \
		apt-get install -y -qq -o Dpkg::Use-Pty=0 $MISSING_PKGS \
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

# 4. Interactive TUI Selection Wizard when launched without CLI flags
ROLE_ARGS=()
FORWARD_ARGS=()

run_tui_wizard() {
	local TUI_BIN=""
	if command -v dialog >/dev/null 2>&1; then
		TUI_BIN="dialog"
	elif command -v whiptail >/dev/null 2>&1; then
		TUI_BIN="whiptail"
	else
		warn "Neither dialog nor whiptail available; continuing with default all-in-one setup."
		FORWARD_ARGS+=(--use-hybrid --ids=crowdsec --use-php=8.3,8.4 --lang=de)
		return 0
	fi

	local ROLE
	ROLE=$("$TUI_BIN" --backtitle "RivoCP AutoInstaller — Interactive Setup" \
		--title "1/5 Server-Rolle wählen" \
		--menu "Welche Rolle soll dieser Server im RivoCP-Cluster übernehmen?" 16 74 7 \
		"all"    "All-in-One Server (Panel v2 + Web + Mail + DNS + DB + FTP)" \
		"master" "Control Panel v2 + Master DB (kein Mail/DNS/FTP)" \
		"web"    "Webserver Node (Web + PHP-FPM + FTP)" \
		"mail"   "Mailserver Node (Postfix + Dovecot + Rspamd)" \
		"dns"    "DNS Node (BIND9 + DNSSEC)" \
		"db"     "Datenbank Node (MariaDB / PostgreSQL)" \
		"ftp"    "FTP / Storage Node (Pure-FTPd FTPS)" \
		3>&1 1>&2 2>&3 < /dev/tty) || fail "Installation vom Benutzer abgebrochen."

	local WEB_MODE="none"
	local NGINX_REPO="mainline"
	if [ "$ROLE" = "all" ] || [ "$ROLE" = "master" ] || [ "$ROLE" = "web" ]; then
		WEB_MODE=$("$TUI_BIN" --backtitle "RivoCP AutoInstaller — Interactive Setup" \
			--title "2/5 Webserver-Architektur" \
			--menu "Welcher Webserver soll eingerichtet werden?" 14 76 4 \
			"hybrid" "Hybrid: NGINX HTTP/2+3 QUIC -> Apache2 Backend (Empfohlen)" \
			"nginx"  "NGINX nativ + PHP-FPM" \
			"caddy"  "Caddy (Auto-HTTPS & HTTP/3 QUIC, kein acme.sh nötig)" \
			"apache" "Apache2 nativ + PHP-FPM" \
			3>&1 1>&2 2>&3 < /dev/tty) || fail "Installation vom Benutzer abgebrochen."
		if [ "$WEB_MODE" = "hybrid" ] || [ "$WEB_MODE" = "nginx" ]; then
			NGINX_REPO=$("$TUI_BIN" --backtitle "RivoCP AutoInstaller — Interactive Setup" \
				--title "NGINX Paketquelle (nginx.org)" \
				--menu "Welche NGINX-Paketquelle soll verwendet werden?" 13 76 3 \
				"mainline" "Offiziell: nginx.org Mainline (HTTP/3 QUIC — Empfohlen)" \
				"stable"   "Offiziell: nginx.org Stable" \
				"distro"   "Distribution-Standardpaket (Debian / Ubuntu / EL)" \
				3>&1 1>&2 2>&3 < /dev/tty) || fail "Installation vom Benutzer abgebrochen."
		fi
	fi

	local IDS_MODE
	IDS_MODE=$("$TUI_BIN" --backtitle "RivoCP AutoInstaller — Interactive Setup" \
		--title "3/5 Intrusion Prevention (IDS/IPS)" \
		--menu "Welches Intrusion-Prevention-System soll installiert werden?" 13 74 3 \
		"crowdsec" "CrowdSec + nftables Firewall Bouncer (Empfohlen)" \
		"fail2ban" "Fail2Ban (Legacy)" \
		"none"     "Kein IDS/IPS installieren" \
		3>&1 1>&2 2>&3 < /dev/tty) || fail "Installation vom Benutzer abgebrochen."

	local PHP_VERS="8.3,8.4"
	if [ "$WEB_MODE" != "none" ]; then
		local PHP_SEL
		PHP_SEL=$("$TUI_BIN" --backtitle "RivoCP AutoInstaller — Interactive Setup" \
			--title "4/5 PHP-FPM Versionen (Leertaste = Auswahl)" \
			--checklist "Welche PHP-Versionen sollen installiert werden?" 15 68 6 \
			"8.5" "PHP 8.5 (Aktuellste Version)" OFF \
			"8.4" "PHP 8.4 (Empfohlen / LTS-Standard)" ON \
			"8.3" "PHP 8.3 (Empfohlen / Stabil)" ON \
			"8.2" "PHP 8.2 (Kompatibilität)" OFF \
			"8.1" "PHP 8.1 (Legacy)" OFF \
			3>&1 1>&2 2>&3 < /dev/tty) || fail "Installation vom Benutzer abgebrochen."
		PHP_VERS="$(echo "$PHP_SEL" | tr -d '"' | tr ' ' ',')"
		[ -n "$PHP_VERS" ] || PHP_VERS="8.3,8.4"
	fi

	local WEBMAIL_MODE="none"
	if [ "$ROLE" = "all" ] || [ "$ROLE" = "mail" ] || [ "$ROLE" = "web" ]; then
		WEBMAIL_MODE=$("$TUI_BIN" --backtitle "RivoCP AutoInstaller — Interactive Setup" \
			--title "Webmail-Client auswählen" \
			--menu "Welcher Webmail-Client soll unter /webmail installiert werden?" 13 74 3 \
			"snappymail" "SnappyMail (Schnell, modern, Sieve, Dark-Mode — Empfohlen)" \
			"roundcube"  "Roundcube (Klassischer Webmail-Client)" \
			"none"       "Keinen Webmail-Client installieren" \
			3>&1 1>&2 2>&3 < /dev/tty) || fail "Installation vom Benutzer abgebrochen."
	fi

	local EXTRAS
	EXTRAS=$("$TUI_BIN" --backtitle "RivoCP AutoInstaller — Interactive Setup" \
		--title "Komponenten & Extras (Leertaste = Auswahl)" \
		--checklist "Zusätzliche Module auswählen:" 16 74 7 \
		"panel"     "RivoCP Panel v2 (Laravel + Filament 5)" ON \
		"firewall"  "UFW Firewall verwalten" ON \
		"pma"       "phpMyAdmin installieren" ON \
		"ftp"       "Pure-FTPd (FTPS TLS=2)" ON \
		"jailkit"   "Jailkit SSH-Chroot" ON \
		"quota"     "Dateisystem-Quota aktivieren" OFF \
		"beszel"    "Beszel Monitoring (Moderne Web-UI + Agent, Port 8090)" OFF \
		3>&1 1>&2 2>&3 < /dev/tty) || fail "Installation vom Benutzer abgebrochen."

	clear 2>/dev/null || true

	# Translate wizard selections into CLI flags (set -e safe, works with quoted or unquoted dialog/whiptail output)
	case "$ROLE" in
		master) ROLE_ARGS+=(--no-mail --no-dns --no-local-dns --no-ftp --no-roundcube --no-quota) ;;
		web)    ROLE_ARGS+=(--no-mail --no-dns --no-local-dns --no-roundcube) ;;
		ftp)    ROLE_ARGS+=(--no-web --no-mail --no-dns --no-local-dns --no-roundcube --no-pma --no-panel) ;;
		db)     ROLE_ARGS+=(--no-web --no-mail --no-dns --no-local-dns --no-ftp --no-roundcube --no-quota --no-panel) ;;
		mail)   ROLE_ARGS+=(--no-web --no-dns --no-local-dns --no-ftp --no-pma --no-quota --no-panel) ;;
		dns)    ROLE_ARGS+=(--no-web --no-mail --no-ftp --no-roundcube --no-pma --no-quota --no-panel) ;;
	esac

	if [ "$WEB_MODE" = "hybrid" ]; then
		FORWARD_ARGS+=(--use-hybrid "--nginx-repo=${NGINX_REPO}")
	elif [ "$WEB_MODE" = "nginx" ]; then
		FORWARD_ARGS+=(--use-nginx "--nginx-repo=${NGINX_REPO}")
	elif [ "$WEB_MODE" = "caddy" ]; then
		FORWARD_ARGS+=(--use-caddy)
	fi
	if [ "$WEB_MODE" != "none" ]; then
		FORWARD_ARGS+=("--use-php=${PHP_VERS}")
	fi
	FORWARD_ARGS+=("--ids=${IDS_MODE}" "--webmail=${WEBMAIL_MODE}" "--lang=de")

	local EXTRAS_NORM=" $(echo "$EXTRAS" | tr -d '"' | tr '\n' ' ') "
	case "$EXTRAS_NORM" in *" panel "*)     ;; *) FORWARD_ARGS+=(--no-panel) ;; esac
	case "$EXTRAS_NORM" in *" firewall "*)  ;; *) FORWARD_ARGS+=(--no-firewall) ;; esac
	case "$EXTRAS_NORM" in *" pma "*)       ;; *) FORWARD_ARGS+=(--no-pma) ;; esac
	case "$EXTRAS_NORM" in *" ftp "*)       ;; *) FORWARD_ARGS+=(--no-ftp) ;; esac
	case "$EXTRAS_NORM" in *" jailkit "*)   ;; *) FORWARD_ARGS+=(--no-jailkit) ;; esac
	case "$EXTRAS_NORM" in *" quota "*)     ;; *) FORWARD_ARGS+=(--no-quota) ;; esac
	case "$EXTRAS_NORM" in *" beszel "*)    FORWARD_ARGS+=(--beszel) ;; esac
	return 0
}

if [ $# -eq 0 ] && { [ -t 0 ] || ( : </dev/tty ) 2>/dev/null; }; then
	run_tui_wizard
else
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
fi

# 5. Launch PHP installer with safe TTY handling
if [ -t 0 ]; then
	"$PHP_BIN" -q "$INSTALL_DIR/rivocp.ai.php" "${ROLE_ARGS[@]}" "${FORWARD_ARGS[@]}"
elif ( : </dev/tty ) 2>/dev/null; then
	"$PHP_BIN" -q "$INSTALL_DIR/rivocp.ai.php" "${ROLE_ARGS[@]}" "${FORWARD_ARGS[@]}" < /dev/tty
else
	warn "No interactive TTY detected. Ensure --i-know-what-i-am-doing is passed for unattended runs."
	"$PHP_BIN" -q "$INSTALL_DIR/rivocp.ai.php" "${ROLE_ARGS[@]}" "${FORWARD_ARGS[@]}"
fi

cd "$CURDIR" || true
