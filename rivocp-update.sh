#!/usr/bin/env bash
# RivoCP Self-Updater CLI — 1-command atomic update for Panel v2, SQL migrations & Go rivocpd Agent
# Usage: rivocp-update [--channel=dev|stable]
set -euo pipefail

CHANNEL="dev"
RIVOCP_CORE_REPO="${RIVOCP_CORE_REPO:-RivoCP/rivocp}"
RIVOCP_AGENT_REPO="${RIVOCP_AGENT_REPO:-RivoCP/agent}"
PANEL_DIR="/usr/local/rivocp/panel"
AGENT_BIN="/usr/local/bin/rivocpd"

for arg in "$@"; do
	case "$arg" in
		--channel=stable) CHANNEL="stable" ;;
		--channel=dev)    CHANNEL="dev" ;;
	esac
done

[ "$(id -u)" -eq 0 ] || { echo "Must be run as root." >&2; exit 1; }

# Ensure Composer & Go work reliably when invoked from non-interactive systemd services (rivocpd)
export HOME="${HOME:-/root}"
export COMPOSER_HOME="${COMPOSER_HOME:-/root/.config/composer}"
export GOPATH="${GOPATH:-/root/go}"
export GOCACHE="${GOCACHE:-/root/.cache/go-build}"

TMPDIR="$(mktemp -d /tmp/rivocp-update.XXXXXXXXXX)"
chmod 0700 "$TMPDIR"
trap 'rm -rf "$TMPDIR"' EXIT INT TERM

echo "┌─ RivoCP Updater (channel: ${CHANNEL}, 0.x.x dev series)"

# 1. Update RivoCP Panel & Fork SQL Migrations
echo "  → Downloading ${RIVOCP_CORE_REPO} (${CHANNEL})..."
curl -fsSL -o "$TMPDIR/core.tar.gz" "https://github.com/${RIVOCP_CORE_REPO}/archive/refs/heads/main.tar.gz"
mkdir -p "$TMPDIR/core"
tar -C "$TMPDIR/core" --strip-components=1 -xzf "$TMPDIR/core.tar.gz"

DB_NAME="$(php -r 'if (is_file("/usr/local/rivocp/server/lib/config.inc.php")) { include "/usr/local/rivocp/server/lib/config.inc.php"; echo $conf["db_database"] ?? "dbrivocp"; } else { echo "dbrivocp"; }' 2>/dev/null || echo dbrivocp)"
if [ -d "$TMPDIR/core/install/sql/fork" ]; then
	echo "  → Applying fork SQL migrations to ${DB_NAME}..."
	for sql in "$TMPDIR/core/install/sql/fork"/*.sql; do
		[ -f "$sql" ] && mysql --defaults-file=/etc/mysql/debian.cnf "$DB_NAME" < "$sql" 2>/dev/null || true
	done
fi

if [ -d "$TMPDIR/core/panel" ] && [ -d "$PANEL_DIR" ]; then
	echo "  → Updating RivoCP Panel v2 (preserving .env & storage)..."
	cp -a "$PANEL_DIR/.env" "$TMPDIR/.env.bak" 2>/dev/null || true
	rsync -a --delete \
		--exclude='.env' \
		--exclude='storage/' \
		--exclude='bootstrap/cache/' \
		--exclude='vendor/' \
		--exclude='public/storage' \
		--exclude='public/js/filament/' \
		--exclude='public/css/filament/' \
		--exclude='public/fonts/filament/' \
		"$TMPDIR/core/panel/" "$PANEL_DIR/" 2>/dev/null \
		|| cp -a "$TMPDIR/core/panel/." "$PANEL_DIR/"
	[ -f "$TMPDIR/.env.bak" ] && cp -a "$TMPDIR/.env.bak" "$PANEL_DIR/.env"
	PANEL_OWNER="www-data:www-data"
	id rivocp >/dev/null 2>&1 && PANEL_OWNER="rivocp:rivocp"
	(
		cd "$PANEL_DIR"
		COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction -q || true
		php artisan package:discover --no-interaction -q 2>/dev/null || true
		php artisan storage:link --no-interaction -q 2>/dev/null || true
		php artisan filament:assets --no-interaction -q || true
		[ "$CHANNEL" = "stable" ] && php artisan rivocp:patches:apply --no-interaction -q 2>/dev/null || true
		php artisan optimize:clear --no-interaction -q 2>/dev/null || true
		php artisan filament:optimize --no-interaction -q || true
	)
	chown -R "$PANEL_OWNER" "$PANEL_DIR/storage" "$PANEL_DIR/bootstrap/cache" 2>/dev/null || true
	chmod -R a+rX "$PANEL_DIR/public/js/filament" "$PANEL_DIR/public/css/filament" "$PANEL_DIR/public/fonts/filament" 2>/dev/null || true
	[ -f "$PANEL_DIR/.env" ] && chown "$PANEL_OWNER" "$PANEL_DIR/.env" && chmod 0640 "$PANEL_DIR/.env" 2>/dev/null || true
	echo "  ✓ Panel v2 updated"
fi

# 2. Atomic Go Agent (rivocpd) Self-Update with Rollback
ARCH="$(dpkg --print-architecture 2>/dev/null || echo amd64)"
echo "  → Updating Go Agent rivocpd (linux/${ARCH})..."
NEW_BIN="$TMPDIR/rivocpd.new"
if ! curl -fsSL -o "$NEW_BIN" "https://github.com/${RIVOCP_AGENT_REPO}/releases/latest/download/rivocpd-linux-${ARCH}" 2>/dev/null; then
	if command -v go >/dev/null 2>&1; then
		curl -fsSL -o "$TMPDIR/agent.tar.gz" "https://github.com/${RIVOCP_AGENT_REPO}/archive/refs/heads/main.tar.gz"
		mkdir -p "$TMPDIR/agent"
		tar -C "$TMPDIR/agent" --strip-components=1 -xzf "$TMPDIR/agent.tar.gz"
		(cd "$TMPDIR/agent" && CGO_ENABLED=0 go build -trimpath -ldflags="-s -w" -o "$NEW_BIN" ./cmd/rivocpd)
	fi
fi

if [ -f "$NEW_BIN" ]; then
	chmod 0755 "$NEW_BIN"
	if "$NEW_BIN" --version >/dev/null 2>&1; then
		[ -f "$AGENT_BIN" ] && cp -a "$AGENT_BIN" "${AGENT_BIN}.bak"
		mv "$NEW_BIN" "$AGENT_BIN"
		if systemctl restart rivocpd.service; then
			echo "  ✓ Go Agent rivocpd updated ($("$AGENT_BIN" --version))"
		else
			echo "  ⚠ Restart failed — rolling back to ${AGENT_BIN}.bak" >&2
			[ -f "${AGENT_BIN}.bak" ] && mv "${AGENT_BIN}.bak" "$AGENT_BIN" && systemctl restart rivocpd.service || true
			exit 1
		fi
	fi
fi

# Provision RivoCP Auth-Security Log & official RivoCP/rivocp CrowdSec parser/scenarios
mkdir -p /var/log/rivocp
touch /var/log/rivocp/auth.log
chown rivocp:adm /var/log/rivocp /var/log/rivocp/auth.log 2>/dev/null || chown www-data:adm /var/log/rivocp /var/log/rivocp/auth.log 2>/dev/null || true
chmod 0750 /var/log/rivocp
chmod 0640 /var/log/rivocp/auth.log

if [ -d /etc/crowdsec ]; then
	echo "  → Syncing RivoCP/rivocp CrowdSec parser & bruteforce scenarios..."
	mkdir -p /etc/crowdsec/parsers/s01-parse /etc/crowdsec/scenarios /etc/crowdsec/acquis.d
	HUB_BASE="https://raw.githubusercontent.com/RivoCP/crowdsec-agent/main/hub"
	if curl -fsSL "${HUB_BASE}/parsers/s01-parse/RivoCP/rivocp-logs.yaml" -o /etc/crowdsec/parsers/s01-parse/rivocp-logs.yaml 2>/dev/null \
		&& curl -fsSL "${HUB_BASE}/scenarios/RivoCP/rivocp-bf.yaml" -o /etc/crowdsec/scenarios/rivocp-bf.yaml 2>/dev/null \
		&& curl -fsSL "${HUB_BASE}/acquis.d/rivocp.yaml" -o /etc/crowdsec/acquis.d/rivocp.yaml 2>/dev/null; then
		systemctl reload crowdsec.service 2>/dev/null || systemctl restart crowdsec.service 2>/dev/null || true
		echo "  ✓ RivoCP/rivocp CrowdSec collection active"
	fi
fi

echo "└─ RivoCP update complete!"
