<?php

/**
 * Enterprise Linux (AlmaLinux / Rocky Linux / RHEL 9 & 10) DNF installer base class.
 */
class RivoCPElOS extends RivoCPBaseOS
{
	protected function getElMajorVersion(): int
	{
		return 9;
	}

	protected function getSystemPHPVersion(): string
	{
		return '8.5';
	}

	protected function getPackagesToInstall($section): array
	{
		if($section === 'first') {
			return array(
				'epel-release',
				'dnf-plugins-core',
				'mariadb-server',
				'mariadb',
				'postfix',
				'dovecot',
				'openssl',
				'git',
				'curl',
				'unzip',
				'tar',
				'sudo',
				'redis',
			);
		} elseif($section === 'web') {
			return match(RivoCP::$WEBSERVER) {
				RIVOCP_WEBSERVER_APACHE => array('httpd', 'mod_ssl'),
				RIVOCP_WEBSERVER_CADDY => array('caddy'),
				default => array('nginx'),
			};
		} elseif($section === 'mail') {
			return array('rspamd', 'clamav', 'clamd', 'bind-utils');
		} elseif($section === 'base') {
			return array('php-cli', 'php-fpm', 'php-intl', 'php-mbstring', 'php-xml', 'php-mysqlnd', 'php-gd', 'php-zip', 'php-bcmath', 'php-pecl-redis');
		}

		return array();
	}

	protected function enableRepositories(): void
	{
		$major = $this->getElMajorVersion();
		RivoCPLog::info("Enabling EPEL & Remi PHP 8.5 repositories for EL {$major}.", true);
		$this->exec('dnf -y install epel-release dnf-plugins-core');
		$this->exec("dnf -y install https://rpms.remirepo.net/enterprise/remi-release-{$major}.rpm");
		$this->exec('dnf -y module reset php 2>/dev/null || true');
		$this->exec('dnf -y module enable php:remi-8.5 2>/dev/null || true');

		if(RivoCP::shallInstall('web') && (RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_NGINX || RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_HYBRID)) {
			$this->addOfficialNginxRepo();
		} elseif(RivoCP::shallInstall('web') && RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_CADDY) {
			$this->addOfficialCaddyRepo();
		}
	}

	protected function addOfficialCaddyRepo(): void
	{
		RivoCPLog::info('Enabling official Caddy COPR DNF repository (@caddy/caddy).', true);
		$this->exec('dnf -y copr enable @caddy/caddy 2>/dev/null || true');
	}

	protected function addOfficialNginxRepo(): void
	{
		$channel = RivoCP::getNginxRepo();
		if($channel === 'distro') {
			return;
		}
		RivoCPLog::info("Enabling official nginx.org ({$channel}) DNF repository.", true);
		$repo = <<<'REPO'
[nginx-stable]
name=nginx stable repo
baseurl=https://nginx.org/packages/centos/$releasever/$basearch/
gpgcheck=1
enabled=1
gpgkey=https://nginx.org/keys/nginx_signing.key
module_hotfixes=true

[nginx-mainline]
name=nginx mainline repo
baseurl=https://nginx.org/packages/mainline/centos/$releasever/$basearch/
gpgcheck=1
enabled=0
gpgkey=https://nginx.org/keys/nginx_signing.key
module_hotfixes=true
REPO;
		file_put_contents('/etc/yum.repos.d/nginx.repo', $repo . "\n");
		if($channel === 'mainline') {
			$this->exec('dnf config-manager --enable nginx-mainline 2>/dev/null || true');
		}
	}

	protected function installPackages($packages)
	{
		if(!is_array($packages)) {
			$packages = array($packages);
		}
		if(empty($packages)) {
			return;
		}
		$list = implode(' ', array_map('escapeshellarg', $packages));
		RivoCPLog::info('Installing ' . count($packages) . ' DNF packages...', true);
		$result = $this->exec('dnf -y install ' . $list);
		if($result === false) {
			throw new RivoCPOSException('DNF package installation failed.');
		}
	}

	public function runPerfectSetup(): void
	{
		$this->enableRepositories();
		$this->installPackages($this->getPackagesToInstall('first'));
		$this->installPackages($this->getPackagesToInstall('base'));
		if(RivoCP::shallInstall('web')) {
			$this->installPackages($this->getPackagesToInstall('web'));
		}
		if(RivoCP::shallInstall('mail')) {
			$this->installPackages($this->getPackagesToInstall('mail'));
		}
		$this->exec('mkdir -p /var/cache/trivy /etc/rivocpd /usr/local/rivocp');
		if(RivoCP::shallInstall('web') && RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_CADDY) {
			$this->exec('mkdir -p /etc/caddy/sites-available /etc/caddy/sites-enabled');
			$caddyfile = "/etc/caddy/Caddyfile";
			if(!is_file($caddyfile) || strpos((string) file_get_contents($caddyfile), 'sites-enabled') === false) {
				file_put_contents($caddyfile, "# Managed by RivoCP AutoInstaller\n{\n\tauto_https on\n}\n\nimport /etc/caddy/sites-enabled/*.caddy\n");
			}
			$this->exec('systemctl enable --now mariadb php-fpm caddy 2>/dev/null || true');
		} else {
			$webSvc = RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_APACHE ? 'httpd' : 'nginx';
			$this->exec("systemctl enable --now mariadb php-fpm {$webSvc} 2>/dev/null || true");
		}
		RivoCPLog::info('Enterprise Linux base stack configured via DNF.', true);
	}
}
