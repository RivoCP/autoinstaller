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
			return RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_APACHE
				? array('httpd', 'mod_ssl')
				: array('nginx');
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
		$this->exec('systemctl enable --now mariadb php-fpm nginx 2>/dev/null || true');
		RivoCPLog::info('Enterprise Linux base stack configured via DNF.', true);
	}
}
