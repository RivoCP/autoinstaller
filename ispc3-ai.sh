#!/usr/bin/env sh

# Ensure correct default permissions for created files and directories
umask 0022

CURDIR=$(pwd)
BASEDIR=$(dirname "$0")
BASEDIR=$(realpath "${BASEDIR}" 2>/dev/null || pwd)

ISPCONFIG_REPO="${ISPCONFIG_REPO:-RivoCP/rivocp}"
CURL=$(command -v curl || true)
WGET=$(command -v wget || true)
PHP=$(command -v php || true)
APT=$(command -v apt-get || true)

if [ -z "$APT" ] ; then
	echo "It seems you are using a distribution that has no apt-get available. This is not supported."
	exit 1
fi

if [ -z "$CURL" ] && [ -z "$WGET" ] ; then
	echo "Curl and Wget missing, trying to install."
	apt-get update -qq && apt-get -y -qq install wget
	WGET=$(command -v wget || true)
	if [ -z "$WGET" ] ; then
		echo "Wget and curl are missing. Please install either wget or curl package."
		exit 1
	fi
fi

if [ -z "$PHP" ] ; then
	echo "PHP cli missing, trying to install."
	apt-get update -qq && apt-get -y -qq install dialog php-cli php-mbstring php-xml
	PHP=$(command -v php || true)
fi
if [ -z "$PHP" ] ; then
	echo "PHP cli is missing. Please install package php-cli."
	exit 1
fi

INSTALL_DIR=""
TMPDIR=""
if [ -f "$BASEDIR/ispconfig.ai.php" ] ; then
	INSTALL_DIR="$BASEDIR"
else
	TMPDIR=$(mktemp -d /tmp/ispconfig-ai.XXXXXXXXXX)
	chmod 0700 "$TMPDIR"
	trap 'rm -rf "$TMPDIR"' EXIT INT TERM

	URL="https://github.com/${ISPCONFIG_REPO}/archive/refs/heads/main.tar.gz"
	if [ -n "$CURL" ] ; then
		if [ -n "${GITHUB_TOKEN:-}" ] ; then
			"$CURL" -fsSL -H "Authorization: Bearer ${GITHUB_TOKEN}" -o "$TMPDIR/repo.tar.gz" "$URL"
		else
			"$CURL" -fsSL -o "$TMPDIR/repo.tar.gz" "$URL"
		fi
	else
		if [ -n "${GITHUB_TOKEN:-}" ] ; then
			"$WGET" -q --header="Authorization: Bearer ${GITHUB_TOKEN}" -O "$TMPDIR/repo.tar.gz" "$URL"
		else
			"$WGET" -q -O "$TMPDIR/repo.tar.gz" "$URL"
		fi
	fi

	if [ ! -f "$TMPDIR/repo.tar.gz" ] ; then
		echo "Failed downloading Autoinstaller from GitHub (${ISPCONFIG_REPO})."
		exit 1
	fi

	mkdir -p "$TMPDIR/src"
	tar -C "$TMPDIR/src" --strip-components=1 -xzf "$TMPDIR/repo.tar.gz" || { echo "Failed extracting Autoinstaller"; exit 1; }
	rm -f "$TMPDIR/repo.tar.gz"
	INSTALL_DIR="$TMPDIR/src/autoinstaller"
fi

# Translate RivoCP multi-server --role=<role> shortcut into autoinstaller flags
ROLE_ARGS=""
FORWARD_ARGS=""
for arg in "$@"; do
	case "$arg" in
		--role=master)
			ROLE_ARGS="--no-mail --no-dns --no-local-dns --no-ftp --no-roundcube --no-quota"
			;;
		--role=web)
			ROLE_ARGS="--no-mail --no-dns --no-local-dns --no-roundcube"
			;;
		--role=ftp)
			ROLE_ARGS="--no-web --no-mail --no-dns --no-local-dns --no-roundcube --no-pma"
			;;
		--role=db)
			ROLE_ARGS="--no-web --no-mail --no-dns --no-local-dns --no-ftp --no-roundcube --no-quota"
			;;
		--role=mail)
			ROLE_ARGS="--no-web --no-dns --no-local-dns --no-ftp --no-pma --no-quota"
			;;
		--role=dns)
			ROLE_ARGS="--no-web --no-mail --no-ftp --no-roundcube --no-pma --no-quota"
			;;
		--role=all)
			ROLE_ARGS=""
			;;
		*)
			FORWARD_ARGS="$FORWARD_ARGS $arg"
			;;
	esac
done

TTY=$(ps ax | grep "^[ ]*"$$ | head -n 1 | awk '{ print $2 }' 2>/dev/null)
if [ -n "$TTY" ] && [ -e "/dev/${TTY}" ] ; then
	# shellcheck disable=SC2086
	"${PHP}" -q "$INSTALL_DIR/ispconfig.ai.php" $ROLE_ARGS $FORWARD_ARGS < "/dev/${TTY}"
else
	echo "It seems you are not using a TTY. Please add --i-know-what-i-am-doing to the arguments."
	# shellcheck disable=SC2086
	"${PHP}" -q "$INSTALL_DIR/ispconfig.ai.php" $ROLE_ARGS $FORWARD_ARGS
fi

cd "${CURDIR}" || true
