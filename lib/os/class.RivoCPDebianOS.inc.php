<?php
/**
 * Description of class
 *
 * @author croydon
 */
class RivoCPDebianOS extends RivoCPBaseOS {
	protected $sshPort = '22';

	public function getPackageVersion($package) {
		$cmd = 'dpkg --list ' . $package . ' 2>&1';
		$result = $this->exec($cmd);
		$version = false;
		$matches = array();
		if(preg_match_all('/^ii\s+\S+\s+(\S+)(?:\s|$)/m', $result, $matches, PREG_SET_ORDER)) {
			for($i = 0; $i < count($matches); $i++) {
				$tmp_version = $matches[$i][1];
				if(!$version || ISPProtectFunctions::version_compare($version, $tmp_version, '<')) {
					$version = $tmp_version;
				}
			}
		}

		return $version;
	}

	public function getPackageAlias($package) {
		switch($package) {
			case 'libssl':
				$package = 'libssl[0-9]*';
				break;
			case 'kernel':
				$package = 'linux-image-[0-9]*';
				break;
		}

		return $package;
	}

	public function getUpdateCommand($mode = 'update') {
		$cmd = false;

		if($mode == 'prepare') {
			$cmd = 'DEBIAN_FRONTEND="noninteractive" apt-get update -qq -y';
		} elseif($mode == 'update') {
			// for updating all updatable packages
			$cmd = 'DEBIAN_FRONTEND="noninteractive" apt-get dist-upgrade -o Dpkg::Options::="--force-overwrite" -qq -y';
		} elseif($mode == 'install' || $mode == 'partly_update') {
			// for installing / updating specific packages
			$cmd = 'DEBIAN_FRONTEND="noninteractive" apt-get install -o Dpkg::Options::="--force-overwrite" -qq -y';
			$cmd .= ' <PACKAGES>';
		}

		$cmd = 'while fuser /var/lib/dpkg/lock >/dev/null 2>&1 || fuser /var/lib/apt/lists/lock >/dev/null 2>&1 ; do sleep 2; done; ' . $cmd . ' 2>&1';

		return $cmd;
	}

	public function getUpdatePackageRegex() {
		$regex = '^\w+\s+(?P<package>\S+)\s+(?:\[(?P<oldversion>\S+)\]\s*)?(?:\((?P<newversion>\S+))?(?:\s|$)';

		return $regex;
	}

	public function getInstallPackageRegex($mode = '') {
		if($mode == 'oldversion') {
			$regex = '(?P<package>\S+)\s+(?:(?P<oldversion>\d\S+)\s+)?\(.*\.deb';
		} elseif($mode == 'newversion') {
			$regex = '(?:^|\s+)(?P<package>\S+)\s+\((?P<newversion>\d\S*)\)\s+';
		} else {
			$regex = ''; // not on debian!
		}

		return $regex;
	}

	public function getRestartServiceCommand($service, $command = 'restart') {
		if($command != 'start' && $command != 'stop' && $command != 'status') {
			$command = 'restart';
		}

		switch($service) {
			case 'apache':
				$service = 'apache2';
				break;
			case 'pureftpd':
				$service = 'pure-ftpd-mysql';
				break;
		}

		return 'service ' . escapeshellarg($service) . ' ' . $command . ' 2>&1';
	}

	protected function updateMySQLConfig($mysql_root_pw) {
		RivoCPLog::info('Writing MySQL config files.', true);
		$this->replaceContents('/etc/mysql/debian.cnf', array('/^password\s*=.*$/m' => 'password = ' . $mysql_root_pw));
		$this->replaceContents('/etc/mysql/mariadb.conf.d/50-server.cnf', array('/^bind-address/m' => '#bind-address', '/^sql-mode\s*=.*?$/m' => 'sql-mode = "NO_ENGINE_SUBSTITUTION"'), true, 'mysqld');
	}

	protected function getMySQLUserQueries($mysql_root_pw) {
		$escaped_pw = str_replace(array('\\', '\''), array('\\\\', '\\\''), $mysql_root_pw);
		$queries = array(
			'DELETE FROM mysql.user WHERE User=\'\';',
			'DELETE FROM mysql.user WHERE User=\'root\' AND Host NOT IN (\'localhost\', \'127.0.0.1\', \'::1\');',
			'DROP DATABASE IF EXISTS test;',
			'DELETE FROM mysql.db WHERE Db=\'test\' OR Db=\'test\\_%\';',
			'UPDATE mysql.user SET Password=PASSWORD(\'' . $escaped_pw . '\') WHERE User=\'root\';',
			'UPDATE mysql.user SET plugin = \'mysql_native_password\' WHERE User=\'root\';',
			'FLUSH PRIVILEGES;'
		);

		return $queries;
	}

	protected function getWebserverPackages() {
		$nginxPkg = is_file('/etc/apt/sources.list.d/nginx.list') ? 'nginx' : 'nginx-full';
		if(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_APACHE) {
			$packages = array(
				'apache2',
				'apache2-utils',
				'libapache2-mod-fcgid',
				'apache2-suexec-pristine'
			);
		} elseif(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_NGINX) {
			$packages = array(
				$nginxPkg,
				'fcgiwrap'
			);
		} elseif(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_CADDY) {
			$packages = array(
				'caddy'
			);
		} elseif(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_HYBRID) {
			$packages = array(
				$nginxPkg,
				'fcgiwrap',
				'apache2',
				'apache2-utils',
				'libapache2-mod-fcgid',
				'apache2-suexec-pristine'
			);
		} else {
			$packages = array();
		}
		return $packages;
	}

	protected function getInitialPackages() {
		$packages = array(
			'ssh',
			'openssh-server',
			'nano',
			'vim-nox',
			'lsb-release',
			'apt-transport-https',
			'ca-certificates',
			'wget',
			'git',
			'gnupg',
			'software-properties-common',
			'curl',
			'cron'
		);
		if(RivoCP::shallInstall('ntp')) {
			$packages[] = 'ntp';
		}
		return $packages;
	}

	protected function getPackagesToInstall($section) {
		$packages = array();
		if($section === 'first') {
			$packages = array(
				'dbconfig-common',
				'postfix',
				'postfix-mysql',
				'mariadb-client',
				'mariadb-server',
				'openssl',
				'getmail4',
				'rkhunter',
				'binutils',
				'sudo'
			);
		} elseif($section === 'mail') {
			$packages = array(
				'software-properties-common',
				'dnsutils',
				'clamav',
				'clamav-daemon',
				'zip',
				'unzip',
				'bzip2',
				'xz-utils',
				'borgbackup',
				'apt-listchanges',
				'daemon'
			);

			if(RivoCP::wantsAmavis()) {
				$packages = array_merge($packages, array(
					'arj', 'nomarch', 'lzop', 'cabextract', 'lzip',
					'libnet-ldap-perl', 'libauthen-sasl-perl', 'libio-string-perl',
					'libio-socket-ssl-perl', 'libnet-ident-perl', 'libnet-dns-perl', 'libdbd-mysql-perl'
				));
			}

			if(RivoCP::shallInstall('local-dns')) {
				if(RivoCP::wantsUnbound()) {
					$packages[] = 'dns-root-data';
					$packages[] = 'unbound-anchor';
					$packages[] = 'unbound';
				} else {
					$packages[] = 'bind9';
				}
			}

			if(RivoCP::shallInstall('mail')) {
				$packages[] = 'rspamd';
				$packages[] = 'redis-server';
			}
		} elseif($section === 'ftp') {
			$packages = array(
				'pure-ftpd-common',
				'pure-ftpd-mysql'
			);
		} elseif($section === 'stats') {
			$packages = array(
				'goaccess'
			);
		} elseif($section === 'base') {
			$packages = array(
				'php-pear',
				'php-memcache',
				'php-imagick',
				'php-gettext',
				'imagemagick',
				'memcached',
				'php-apcu'
			);
		}

		return $packages;
	}

	protected function getApacheModulesToDisable() {
		$modules = array(
			'mpm_prefork',
			'php' . $this->getSystemPHPVersion()
		);

		return $modules;
	}

	protected function getApacheModulesToEnable() {
		$modules = array('suexec', 'rewrite', 'ssl', 'actions', 'include', 'dav_fs', 'dav', 'auth_digest', 'cgi', 'headers', 'proxy_fcgi', 'proxy_http',  'alias', 'http2', 'mpm_event');

		return $modules;
	}

	protected function setDefaultPHP() {
		RivoCPLog::info('Setting default system PHP version.', true);
		$cmd = 'update-alternatives --set php /usr/bin/php' . $this->getSystemPHPVersion();
		$result = $this->exec($cmd);
		if($result === false) {
			throw new RivoCPOSException('Command ' . $cmd . ' failed.');
		}

		if(RivoCP::shallInstall('web')) {
			$cmd = 'update-alternatives --set php-cgi /usr/bin/php-cgi' . $this->getSystemPHPVersion() . ' ; update-alternatives --set php-cgi-bin /usr/lib/cgi-bin/php' . $this->getSystemPHPVersion();
			$result = $this->exec($cmd);
			if($result === false) {
				throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			}
			// Only set php-fpm.sock alternative if it exists (may not be present on some distributions or configurations)
			if($this->hasUpdateAlternative('php-fpm.sock')) {
				$cmd = 'update-alternatives --set php-fpm.sock /run/php/php' . $this->getSystemPHPVersion() . '-fpm.sock';
				$result = $this->exec($cmd);
				if($result === false) {
					throw new RivoCPOSException('Command ' . $cmd . ' failed.');
				}
			}
		}
	}

	protected function hasUpdateAlternative($name) {
		$cmd = 'update-alternatives --query ' . escapeshellarg($name) . ' >/dev/null 2>&1';
		$result = $this->exec($cmd);
		return $result !== false;
	}

	protected function addPhpFpmSystemdOverride($php_versions) {
		if(!RivoCP::shallInstall('web')) {
			return;
		}

		RivoCPLog::info('Adding PHP-FPM systemd override for RivoCP.', true);

		$override_content = "[Service]\nReadWritePaths=/usr/local/rivocp/interface/temp /usr/local/rivocp/panel/storage /usr/local/rivocp/panel/bootstrap/cache\n";

		$all_versions = is_array($php_versions) ? $php_versions : array();
		$installed_fpm = glob('/etc/php/*/fpm');
		if(is_array($installed_fpm)) {
			foreach($installed_fpm as $fpm_dir) {
				$ver = basename(dirname($fpm_dir));
				if($ver !== '' && !in_array($ver, $all_versions, true)) {
					$all_versions[] = $ver;
				}
			}
		}

		foreach($all_versions as $curver) {
			$override_dir = '/etc/systemd/system/php' . $curver . '-fpm.service.d';
			if(!is_dir($override_dir)) {
				mkdir($override_dir, 0755, true);
			}
			file_put_contents($override_dir . '/rivocp.conf', $override_content);
		}

		$this->exec('systemctl daemon-reload 2>&1');
		foreach($all_versions as $curver) {
			$this->exec('systemctl is-active php' . $curver . '-fpm >/dev/null 2>&1 && systemctl restart php' . $curver . '-fpm 2>&1 || true');
		}
	}

	protected function installPHPMyAdmin($mysql_root_pw) {
		if(!RivoCP::shallInstall('web') || !RivoCP::shallInstall('pma')) {
			return;
		}

		RivoCPLog::info('Installing phpMyAdmin', true);

		if(!is_dir('/usr/share/phpmyadmin')) {
			mkdir('/usr/share/phpmyadmin', 0755, true);
		}
		if(!is_dir('/etc/phpmyadmin')) {
			mkdir('/etc/phpmyadmin', 0755);
		}
		if(!is_dir('/var/lib/phpmyadmin/tmp')) {
			mkdir('/var/lib/phpmyadmin/tmp', 0770, true);
		}
		touch('/etc/phpmyadmin/htpasswd.setup');

		// Get latest download URL for phpMyAdmin
		$versionfile = RivoCPFunctions::url_get_contents("https://www.phpmyadmin.net/home_page/version.txt");
		if($versionfile === false) {
			throw new RivoCPOSException('Failed to fetch phpMyAdmin version information.');
		}
		preg_match("/[0-9]{1,2}\.[0-9]{1,2}\.[0-9]{1,3}/", $versionfile, $matches);
		if(!isset($matches[0])) {
			throw new RivoCPOSException('Failed to parse phpMyAdmin version.');
		}
		$latestversion = $matches[0];

		// Download and unpack phpMyAdmin
		$cmd = 'chown -R www-data:www-data ' . escapeshellarg('/var/lib/phpmyadmin') . ' ; cd /tmp ; rm -f phpMyAdmin-' . $latestversion . '-all-languages.tar.gz ; wget https://files.phpmyadmin.net/phpMyAdmin/' . $latestversion . '/phpMyAdmin-' . $latestversion . '-all-languages.tar.gz 2>/dev/null && tar xfz  phpMyAdmin-' . $latestversion . '-all-languages.tar.gz && cp -a phpMyAdmin-' . $latestversion . '-all-languages/* /usr/share/phpmyadmin/ && rm -f phpMyAdmin-' . $latestversion . '-all-languages.tar.gz && rm -rf phpMyAdmin-' . $latestversion . '-all-languages';
		$result = $this->exec($cmd);
		if($result === false) {
			throw new RivoCPOSException('Command ' . $cmd . ' failed.');
		}

		copy('/usr/share/phpmyadmin/config.sample.inc.php', '/usr/share/phpmyadmin/config.inc.php');

		$replacements = array(
			'/^(?:\s*\/\/)?\s*\$cfg\[\'blowfish_secret\'\]\s*=.*$/m' => '$cfg[\'blowfish_secret\'] = \'' . substr(sha1(uniqid('pre', true)), 0, 32) . '\';',
			'/^(?:\s*\/\/)?\s*\$cfg\[\'TempDir\'\]\s*=.*$/m' => '$cfg[\'TempDir\'] = \'/var/lib/phpmyadmin/tmp\';'
		);
		$this->replaceContents('/usr/share/phpmyadmin/config.inc.php', $replacements, true);

		$contents = '# phpMyAdmin default Apache configuration

Alias /phpmyadmin /usr/share/phpmyadmin

<Directory /usr/share/phpmyadmin>
	Options SymLinksIfOwnerMatch
	DirectoryIndex index.php

	# limit libapache2-mod-php to files and directories necessary by pma
	<IfModule mod_php7.c>
		php_admin_value upload_tmp_dir /var/lib/phpmyadmin/tmp
		php_admin_value open_basedir /usr/share/phpmyadmin/:/etc/phpmyadmin/:/var/lib/phpmyadmin/:/usr/share/php/:/usr/share/javascript/
	</IfModule>

	# PHP 8+
	<IfModule mod_php.c>
		php_admin_value upload_tmp_dir /var/lib/phpmyadmin/tmp
		php_admin_value open_basedir /usr/share/phpmyadmin/:/etc/phpmyadmin/:/var/lib/phpmyadmin/:/usr/share/php/:/usr/share/javascript/
	</IfModule>

</Directory>

# Authorize for setup
<Directory /usr/share/phpmyadmin/setup>
	<IfModule mod_authz_core.c>
		<IfModule mod_authn_file.c>
			AuthType Basic
			AuthName "phpMyAdmin Setup"
			AuthUserFile /etc/phpmyadmin/htpasswd.setup
		</IfModule>
		Require valid-user
	</IfModule>
</Directory>

# Disallow web access to directories that don\'t need it
<Directory /usr/share/phpmyadmin/templates>
	Require all denied
</Directory>
<Directory /usr/share/phpmyadmin/libraries>
	Require all denied
</Directory>
<Directory /usr/share/phpmyadmin/setup/lib>
	Require all denied
</Directory>';
		if(in_array(RivoCP::$WEBSERVER, array(RIVOCP_WEBSERVER_APACHE, RIVOCP_WEBSERVER_HYBRID), true)) {
			file_put_contents('/etc/apache2/conf-available/phpmyadmin.conf', $contents);

			$cmd = 'a2enconf phpmyadmin';
			$result = $this->exec($cmd);
			if($result === false) {
				throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			}

			$this->restartService('apache2');
		}

		$pma_pass = RivoCPFunctions::generatePassword(15);
		$pma_pass_enc = preg_replace('/[\'\\\\]/', '\\$1', $pma_pass);

		$queries = array(
			'CREATE DATABASE IF NOT EXISTS phpmyadmin;',
			'CREATE USER IF NOT EXISTS \'pma\'@\'localhost\';',
			'ALTER USER \'pma\'@\'localhost\' IDENTIFIED BY \'' . $pma_pass_enc . '\';',
			'GRANT ALL PRIVILEGES ON phpmyadmin.* TO \'pma\'@\'localhost\' IDENTIFIED BY \'' . $pma_pass_enc . '\' WITH GRANT OPTION;',
			'FLUSH PRIVILEGES;'
		);

		foreach($queries as $query) {
			$cmd = 'mysql --defaults-file=/etc/mysql/debian.cnf -e ' . escapeshellarg($query) . ' 2>&1';
			$result = $this->exec($cmd);
			if($result === false) {
				RivoCPLog::warn('Query ' . $query . ' failed.', true);
			}
		}

		$cmd = 'mysql --defaults-file=/etc/mysql/debian.cnf -D phpmyadmin < /usr/share/phpmyadmin/sql/create_tables.sql';
		$result = $this->exec($cmd);
		if($result === false) {
			RivoCPLog::warn('Command ' . $cmd . ' failed.', true);
		}

		$uncomment = array(
			array(
				'first_line' => '/^(?:\s*\/\/)?\s*\$cfg\[\'Servers\'\]\[\$i\]/',
				'last_line' => '/####nomatch###/',
				'search' => '/^(?:\s*\/\/)?\s*\$cfg\[\'Servers\'\]\[\$i\]/'
			)
		);
		$this->uncommentLines('/usr/share/phpmyadmin/config.inc.php', $uncomment, '//');

		$replacements = array(
			'/^(?:\s*\/\/)?\s*(\$cfg\[\'Servers\'\]\[\$i\]\[\'controlhost\'\])\s*=.*$/m' => '$1 = \'localhost\';',
			'/^(?:\s*\/\/)?\s*(\$cfg\[\'Servers\'\]\[\$i\]\[\'controlport\'\])\s*=.*$/m' => '$1 = \'\';',
			'/^(?:\s*\/\/)?\s*(\$cfg\[\'Servers\'\]\[\$i\]\[\'controluser\'\])\s*=.*$/m' => '$1 = \'pma\';',
			'/^(?:\s*\/\/)?\s*(\$cfg\[\'Servers\'\]\[\$i\]\[\'controlpass\'\])\s*=.*$/m' => '$1 = \'' . $pma_pass_enc . '\';',
		);
		$this->replaceContents('/usr/share/phpmyadmin/config.inc.php', $replacements, false);
	}

	protected function fixDbconfigCommon() {
		RivoCPLog::info('Fixing dbconfig-common if neccessary');
		$replacements = array(
			'/_dbc_nodb="yes" dbc_mysql_exec/' => '_dbc_nodb="yes"; dbc_mysql_exec'
		);
		$this->replaceContents('/usr/share/dbconfig-common/internal/mysql', $replacements, false);
	}

	protected function setPHPTimezone() {
		if(!is_file('/etc/timezone')) {
			return;
		}
		$tz = trim(file_get_contents('/etc/timezone'));
		if(!in_array($tz, timezone_identifiers_list())) {
			return;
		}

		// set in all php inis
		$ini_files = array(
			'/etc/php/5.6/cgi/php.ini',
			'/etc/php/5.6/cli/php.ini',
			'/etc/php/5.6/fpm/php.ini',
			'/etc/php/5.6/apache2/php.ini',
			'/etc/php/7.0/cgi/php.ini',
			'/etc/php/7.0/cli/php.ini',
			'/etc/php/7.0/fpm/php.ini',
			'/etc/php/7.0/apache2/php.ini',
			'/etc/php/7.1/cgi/php.ini',
			'/etc/php/7.1/cli/php.ini',
			'/etc/php/7.1/fpm/php.ini',
			'/etc/php/7.1/apache2/php.ini',
			'/etc/php/7.2/cgi/php.ini',
			'/etc/php/7.2/cli/php.ini',
			'/etc/php/7.2/fpm/php.ini',
			'/etc/php/7.2/apache2/php.ini',
			'/etc/php/7.3/cgi/php.ini',
			'/etc/php/7.3/cli/php.ini',
			'/etc/php/7.3/fpm/php.ini',
			'/etc/php/7.3/apache2/php.ini',
			'/etc/php/7.4/cgi/php.ini',
			'/etc/php/7.4/cli/php.ini',
			'/etc/php/7.4/fpm/php.ini',
			'/etc/php/7.4/apache2/php.ini',
			'/etc/php/8.0/cgi/php.ini',
			'/etc/php/8.0/cli/php.ini',
			'/etc/php/8.0/fpm/php.ini',
			'/etc/php/8.0/apache2/php.ini',
			'/etc/php/8.1/cgi/php.ini',
			'/etc/php/8.1/cli/php.ini',
			'/etc/php/8.1/fpm/php.ini',
			'/etc/php/8.1/apache2/php.ini',
			'/etc/php/8.2/cgi/php.ini',
			'/etc/php/8.2/cli/php.ini',
			'/etc/php/8.2/fpm/php.ini',
			'/etc/php/8.2/apache2/php.ini',
			'/etc/php/8.3/cgi/php.ini',
			'/etc/php/8.3/cli/php.ini',
			'/etc/php/8.3/fpm/php.ini',
			'/etc/php/8.3/apache2/php.ini'
		);

		$replace = array(
			'/^;?\s*date\.timezone\s+=.*$/' => 'date.timezone = ' . $tz
		);

		foreach($ini_files as $ini) {
			if(is_file($ini)) {
				$this->replaceContents($ini, $replace);
			}
		}
	}

	protected function configureApt() {
		// enable contrib and non-free
		RivoCPLog::info('Enabling contrib and non-free repositories.', true);
		$replacements = array(
			'/^(deb.*\s+?main)\b(.*?)$/m' => [
				'replace' => '$1 $2 contrib',
				'ifnot' => ' contrib'
			],
			'/^(deb.*\s+?main\b)(.*?)$/m' => [
				'replace' => '$1 $2 non-free',
				'ifnot' => ' non-free'
			]
		);

		$this->replaceContents('/etc/apt/sources.list', $replacements);
	}

	protected function addSuryRepo() {
		RivoCPLog::info('Activating sury php repository.', true);
		$cmd = 'wget -O /etc/apt/trusted.gpg.d/php.gpg https://packages.sury.org/php/apt.gpg >/dev/null 2>&1 ; echo "deb https://packages.sury.org/php/ $(lsb_release -c -s) main" > /etc/apt/sources.list.d/php.list';
		$result = $this->exec($cmd);
		if($result === false) {
			throw new RivoCPOSException('Command ' . $cmd . ' failed.');
		}
	}

	protected function addOfficialNginxRepo() {
		$channel = RivoCP::getNginxRepo();
		if($channel === 'distro') {
			return;
		}

		$os = RivoCPBaseOS::getOSVersion();
		$osId = strtolower((string) ($os['ID'] ?? 'debian'));
		if(!in_array($osId, array('debian', 'ubuntu'), true)) {
			return;
		}

		$codename = trim((string) $this->exec('lsb_release -cs 2>/dev/null || (. /etc/os-release && echo "$VERSION_CODENAME")'));
		if($codename === '' || !preg_match('/^[a-z0-9_-]+$/', $codename)) {
			return;
		}

		$basePath = ($channel === 'mainline') ? "https://nginx.org/packages/mainline/{$osId}" : "https://nginx.org/packages/{$osId}";
		$check = $this->exec('curl -fsI ' . escapeshellarg("{$basePath}/dists/{$codename}/Release") . ' >/dev/null 2>&1');
		if($check === false) {
			RivoCPLog::warn("Official nginx.org ({$channel}) repo not yet published for {$osId}/{$codename} — falling back to distro nginx.", true);
			return;
		}

		RivoCPLog::info("Enabling official nginx.org ({$channel}) repository for {$osId}/{$codename}.", true);
		$this->exec('curl -fsSL https://nginx.org/keys/nginx_signing.key | gpg --dearmor --yes -o /usr/share/keyrings/nginx-archive-keyring.gpg');
		$this->exec('chmod 644 /usr/share/keyrings/nginx-archive-keyring.gpg');

		$listLine = "deb [signed-by=/usr/share/keyrings/nginx-archive-keyring.gpg] {$basePath} {$codename} nginx\n";
		file_put_contents('/etc/apt/sources.list.d/nginx.list', $listLine);

		$pin = "Package: *\nPin: origin nginx.org\nPin: release o=nginx\nPin-Priority: 900\n";
		file_put_contents('/etc/apt/preferences.d/99nginx', $pin);
	}

	protected function ensureNginxSitesLayout() {
		$this->exec('mkdir -p /etc/nginx/sites-available /etc/nginx/sites-enabled /etc/nginx/snippets');
		$nginxConf = '/etc/nginx/nginx.conf';
		if(is_file($nginxConf)) {
			$content = (string) file_get_contents($nginxConf);
			// Official nginx.org package defaults to "user nginx;" — align with Debian/Ubuntu www-data for PHP-FPM socket access
			if(preg_match('/^\s*user\s+nginx\s*;/m', $content)) {
				$content = preg_replace('/^\s*user\s+nginx\s*;/m', 'user www-data;', $content);
			}
			// Ensure sites-enabled vhosts are included alongside conf.d
			if(strpos($content, '/etc/nginx/sites-enabled') === false) {
				$content = preg_replace(
					'/(include\s+\/etc\/nginx\/conf\.d\/\*\.conf\s*;)/',
					"$1\n    include /etc/nginx/sites-enabled/*;",
					$content,
					1
				);
			}
			file_put_contents($nginxConf, $content);
		}
	}

	/**
	 * Configure the official Caddy APT repository (Cloudsmith stable) with GPG keyring.
	 */
	protected function addOfficialCaddyRepo() {
		RivoCPLog::info('Activating official Caddy stable APT repository.', true);
		$cmd = 'curl -1sLf "https://dl.cloudsmith.io/public/caddy/stable/gpg.key" | gpg --dearmor --yes -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg 2>/dev/null'
			. ' && curl -1sLf "https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt" | tee /etc/apt/sources.list.d/caddy-stable.list >/dev/null'
			. ' && chmod o+r /usr/share/keyrings/caddy-stable-archive-keyring.gpg /etc/apt/sources.list.d/caddy-stable.list';
		$result = $this->exec($cmd);
		if($result === false) {
			RivoCPLog::warn('Official Caddy APT repository could not be added; falling back to distribution caddy package.', true);
		}
	}

	/**
	 * Ensure RivoCP Caddy sites layout (/etc/caddy/sites-available, /etc/caddy/sites-enabled)
	 * and root Caddyfile import directive exist.
	 */
	protected function ensureCaddySitesLayout() {
		$this->exec('mkdir -p /etc/caddy/sites-available /etc/caddy/sites-enabled');
		$caddyfile = '/etc/caddy/Caddyfile';
		if(!is_file($caddyfile) || strpos((string) file_get_contents($caddyfile), 'sites-enabled') === false) {
			$content = "# Managed by RivoCP AutoInstaller\n{\n\tauto_https on\n}\n\nimport /etc/caddy/sites-enabled/*.caddy\n";
			file_put_contents($caddyfile, $content);
		}
	}

	protected function addGoAccessRepo() {
		RivoCPLog::info('Activating GoAccess repository.', true);
		$cmd = 'mkdir -p /etc/apt/keyrings ; wget -q -O - https://deb.goaccess.io/gnugpg.key | gpg --dearmor | tee /etc/apt/keyrings/goaccess.gpg > /dev/null ; echo "deb [signed-by=/etc/apt/keyrings/goaccess.gpg] https://deb.goaccess.io/ $(lsb_release -cs) main" | tee /etc/apt/sources.list.d/goaccess.list >/dev/null 2>&1';
		$result = $this->exec($cmd);
		if($result === false) {
			throw new RivoCPOSException('Command ' . $cmd . ' failed.');
		}
	}

	protected function addRspamdRepo() {
		RivoCPLog::info('Activating rspamd repository.', true);
		$cmd = 'mkdir -p /etc/apt/keyrings ; wget -q -O- https://rspamd.com/apt-stable/gpg.key | gpg --dearmor | tee /etc/apt/keyrings/rspamd.gpg > /dev/null ; echo "deb [arch=amd64 signed-by=/etc/apt/keyrings/rspamd.gpg] https://rspamd.com/apt-stable/ $(lsb_release -c -s) main" | tee /etc/apt/sources.list.d/rspamd.list ; echo "deb-src [arch=amd64 signed-by=/etc/apt/keyrings/rspamd.gpg] https://rspamd.com/apt-stable/ $(lsb_release -c -s) main"  | tee -a /etc/apt/sources.list.d/rspamd.list';
		$result = $this->exec($cmd);
		if($result === false) {
			throw new RivoCPOSException('Command ' . $cmd . ' failed.');
		}
	}

	protected function installMonit() {
		RivoCPLog::info('Installing Monit', true);

		$packages = array(
			'monit'
		);
		$this->installPackages($packages);

		// Stop Monit to prevent it from interfering with other services being down on purpose
		$this->stopService('monit');

		RivoCPLog::info('Configuring Monit.', true);
		// Set up main config
		$conf='set daemon 60';
		file_put_contents('/etc/monit/conf.d/config', $conf);

		// Set up config files for each service that shall be monitored
		$servicesInstalled = array(
			'mariadb',
			'memcached',
			'fail2ban',
			'sshd',
			'crond',
			'filesystem',
			'resources'
		);

		// Get all PHP versions to be installed
		if(RivoCP::wantsPHP() === 'system') {
			$php_versions = array($this->getSystemPHPVersion());
		} else {
			//RivoCP::run() validations prevent sending here null values
			$php_versions = RivoCP::wantsPHP();
			if (!in_array($this->getSystemPHPVersion(), $php_versions)) {
				$php_versions[] = $this->getSystemPHPVersion();
			}
		}

		// Add all services that are installed and we want to monitor to services array
		foreach($php_versions as $curver) {
			$phpfpm = 'php' . $curver . '-fpm';
			array_push($servicesInstalled, $phpfpm);
		}

		if(RivoCP::shallInstall('web')) {
			if(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_APACHE) {
				array_push($servicesInstalled, "apache2");
			} elseif(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_NGINX) {
				array_push($servicesInstalled, "nginx");
			}
		}

		if(RivoCP::shallInstall('local-dns') && !RivoCP::wantsUnbound()) {
			array_push($servicesInstalled, "named");
		}

		if (RivoCP::shallInstall('mail')) {
			array_push($servicesInstalled, "postfix", "dovecot");
			if(!RivoCP::wantsAmavis()) {
				array_push($servicesInstalled, "rspamd", "redis-server");
			}
		}

		if(!RivoCP::shallInstall('ftp')) {
			array_push($servicesInstalled, "pure-ftpd-mysql");
		}

		$services = array_unique($servicesInstalled);

		// Set config directories
		$confAvailableDir = '/etc/monit/conf-available/';
		$confEnabledDir = '/etc/monit/conf-enabled/';
		// Put config files in conf available directory
		foreach ($services as $service) {
			if ($service == 'apache2') {
				$conf='check process apache with pidfile /var/run/apache2/apache2.pid
	group apache
	start program = "/usr/bin/systemctl start apache2" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop apache2"
	if failed port 80 protocol http then restart
	if failed port 443 then restart
	if 5 restarts within 5 cycles then timeout
	depend apache_bin

check file apache_bin with path /usr/sbin/apache2
	group apache
	include /etc/monit/templates/rootbin';
			}

			if ($service == 'nginx') {
				$conf='check process nginx with pidfile /var/run/nginx.pid
	group nginx
	start program = "/usr/bin/systemctl start nginx" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop nginx"
	if failed port 80 protocol http then restart
	if failed port 443 then restart
	if 5 restarts within 5 cycles then timeout
	depend nginx_bin
 
check file nginx_bin with path /usr/sbin/nginx
	group nginx
	include /etc/monit/templates/rootbin';
			}

			if ($service == 'mariadb') {
				if (file_exists('/etc/init.d/mariadb') && file_exists('/usr/sbin/mariadbd')) {
					$conf='check process mariadb with pidfile /var/run/mysqld/mysqld.pid
	group mariadb
	start program = "/usr/bin/systemctl start mariadb" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop mariadb"
	if failed host 127.0.0.1 port 3306 protocol mysql then restart
	if failed unixsocket /var/run/mysqld/mysqld.sock protocol mysql for 3 times within 4 cycles then restart
	if 5 restarts within 5 cycles then timeout
	depend mariadb_bin

check file mariadb_bin with path /usr/sbin/mariadbd
	group mariadb
	include /etc/monit/templates/rootbin';
				} elseif (file_exists('/etc/init.d/mysql') && file_exists('/usr/sbin/mysqld')) {
					$conf='check process mariadb with pidfile /var/run/mysqld/mysqld.pid
	group mysql
	start program = "/usr/bin/systemctl start mariadb" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop mariadb"
	if failed host 127.0.0.1 port 3306 protocol mysql then restart
	if failed unixsocket /var/run/mysqld/mysqld.sock protocol mysql for 3 times within 4 cycles then restart
	if 5 restarts within 5 cycles then timeout
	depend mysql_bin

check file mysql_bin with path /usr/sbin/mysqld
	group mysql
	include /etc/monit/templates/rootbin';
				} else {
					$conf='check process mariadb with pidfile /var/run/mysqld/mysqld.pid
	group mariadb
	start program = "/usr/bin/systemctl start mariadb" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop mariadb"
	if failed host 127.0.0.1 port 3306 protocol mysql then restart
	if failed unixsocket /var/run/mysqld/mysqld.sock protocol mysql for 3 times within 4 cycles then restart
	if 5 restarts within 5 cycles then timeout';
				}
			}

			foreach($php_versions as $curver) {
				$phpfpm = 'php' . $curver . '-fpm';
				if ($service == $phpfpm) {
					$conf='check process ' . $phpfpm . ' with pidfile /var/run/php/' . $phpfpm . '.pid
	group php-fpm
	start program = "/usr/bin/systemctl start ' . $phpfpm . '" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop ' . $phpfpm . '"
	if failed unixsocket /var/run/php/' . $phpfpm . '.sock then restart
	if 5 restarts within 5 cycles then timeout
	depend ' . $phpfpm . '_bin

check file ' . $phpfpm . '_bin with path /usr/sbin/php-fpm' . $curver . '
	group php-fpm
	include /etc/monit/templates/rootbin';
				}
			}

			if ($service == 'memcached') {
				$conf='check process memcached with pidfile /var/run/memcached/memcached.pid
	group memcached
	start program = "/usr/bin/systemctl start memcached" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop memcached"
	if failed host 127.0.0.1 port 11211 protocol memcache then restart
	if 5 restarts within 5 cycles then timeout
	depend memcache_bin

check file memcache_bin with path /usr/bin/memcached
	group memcached
	include /etc/monit/templates/rootbin';
			}

			if ($service == 'pure-ftpd-mysql') {
				$conf='check process pure-ftpd-mysql with pidfile /var/run/pure-ftpd/pure-ftpd.pid
	group pure-ftpd
	start program = "/usr/bin/systemctl start pure-ftpd-mysql" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop pure-ftpd-mysql"
	if failed port 21 protocol ftp then restart
	if 5 restarts within 5 cycles then timeout
	depend pure-ftpd_bin

check file pure-ftpd_bin with path /usr/sbin/pure-ftpd-mysql
	group pure-ftpd
	include /etc/monit/templates/rootbin';
			}

			if ($service == 'fail2ban') {
				$conf='check process fail2ban with pidfile /var/run/fail2ban/fail2ban.pid
	group fail2ban
	start program = "/usr/bin/systemctl start fail2ban" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop fail2ban"
	if failed unixsocket /var/run/fail2ban/fail2ban.sock then restart
	if 5 restarts within 5 cycles then timeout

check file fail2ban_log with path /var/log/fail2ban.log
	group fail2ban
	if match "ERROR|WARNING" then alert';
			}

			if ($service == 'sshd') {
				$conf='check process sshd with pidfile /var/run/sshd.pid
	group sshd
	start program = "/usr/bin/systemctl start ssh" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop ssh"
	if failed host localhost port ' . $this->sshPort . ' with proto ssh then restart
	if 5 restarts with 5 cycles then timeout
	depend on sshd_bin
	depend on sftp_bin
';
				if (!RivoCP::wantsSecureShellHardened()) {
					$conf.='	depend on sshd_rsa_key
';
					if (file_exists('/etc/ssh/ssh_host_dsa_key')) {
						$conf.='	depend on sshd_dsa_key
';
					}
					$conf.='	depend on sshd_ecdsa_key
';
				}
				$conf.='	depend on sshd_ed25519_key

check file sshd_bin with path /usr/sbin/sshd
	group sshd
	include /etc/monit/templates/rootbin

check file sftp_bin with path /usr/lib/openssh/sftp-server
	group sshd
	include /etc/monit/templates/rootbin

';
				if (!RivoCP::wantsSecureShellHardened()) {
					$conf.='check file sshd_rsa_key with path /etc/ssh/ssh_host_rsa_key
	group sshd
	include /etc/monit/templates/rootstrict

';
					if (file_exists('/etc/ssh/ssh_host_dsa_key')) {
						$conf.='check file sshd_dsa_key with path /etc/ssh/ssh_host_dsa_key
	group sshd
	include /etc/monit/templates/rootstrict

';
					}
					$conf.='check file sshd_ecdsa_key with path /etc/ssh/ssh_host_ecdsa_key
	group sshd
	include /etc/monit/templates/rootstrict

';
				}
				$conf.='check file sshd_ed25519_key with path /etc/ssh/ssh_host_ed25519_key
	group sshd
	include /etc/monit/templates/rootstrict';
			}

			if ($service == 'crond') {
				$conf='check process crond with pidfile /var/run/crond.pid
	group crond
	start program = "/usr/bin/systemctl start cron" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop cron"
	if 5 restarts with 5 cycles then timeout
	depend cron_bin
	depend cron_spool

check file cron_bin with path /usr/sbin/cron
	group crond
	include /etc/monit/templates/rootbin

check directory cron_spool with path /var/spool/cron/crontabs
	group crond
	if failed permission 1730 then unmonitor
	if failed uid root        then unmonitor
	if failed gid crontab     then unmonitor';
			}

			if ($service == 'named') {
				$conf='check process named with pidfile /var/run/named/named.pid
	group named
	start program = "/usr/bin/systemctl start named" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop named"
	if failed host localhost port 53 type udp protocol dns then restart
	if 5 restarts within 5 cycles then timeout
	depend named_bin
	depend named_rndc

check file named_bin with path /usr/sbin/named
	group named
	include /etc/monit/templates/rootbin

check file named_rndc with path /etc/bind/rndc.key
	group named
	if failed checksum       then unmonitor
	if failed permission 640 then unmonitor
	if failed uid bind       then unmonitor
	if failed gid bind       then unmonitor';
			}

			if ($service == 'postfix') {
				$conf='check process postfix with pidfile /var/spool/postfix/pid/master.pid
	group postfix
	start program = "/usr/bin/systemctl start postfix" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop postfix"
	if failed host localhost port 25 with protocol smtp for 2 times within 2 cycles then restart
	if 5 restarts with 5 cycles then timeout
	depend master_bin
	depend postdrop_bin
	depend postqueue_bin
	depend master_cf
	depend main_cf

check file master_bin with path /usr/lib/postfix/sbin/master
	group postfix
	include /etc/monit/templates/rootbin

check file postdrop_bin with path /usr/sbin/postdrop
	group postfix
	if failed checksum        then unmonitor
	if failed permission 2555 then unmonitor
	if failed uid root        then unmonitor
	if failed gid postdrop    then unmonitor

check file postqueue_bin with path /usr/sbin/postqueue
	group postfix
	if failed checksum        then unmonitor
	if failed permission 2555 then unmonitor
	if failed uid root        then unmonitor
	if failed gid postdrop    then unmonitor

check file master_cf with path /etc/postfix/master.cf
	group postfix
	include /etc/monit/templates/rootrc

check file main_cf with path /etc/postfix/main.cf
	group postfix
	include /etc/monit/templates/rootrc';

			}
				
			if ($service == 'dovecot') {
				$conf='check process dovecot with pidfile /var/run/dovecot/master.pid
	group dovecot
	start program = "/usr/bin/systemctl start dovecot" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop dovecot"
	#if failed host mail.yourdomain.tld port 993 type tcpssl sslauto protocol imap then restart
	if failed host localhost port 143 protocol imap then restart
	if 5 restarts within 5 cycles then timeout
	depend dovecot_bin

check file dovecot_bin with path /usr/sbin/dovecot
	group dovecot
	include /etc/monit/templates/rootbin';
			}

			if ($service == 'rspamd') {
				$conf='check process rspamd
	matching \'rspamd: main process\'
	start program = "/usr/bin/systemctl start rspamd" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop rspamd"
	if cpu is greater than 40% then alert
	if cpu > 60% for 4 cycles then alert
	if memory > 80% for 4 cycles then alert
	if totalmem > 1024 MB for 4 cycles then alert
	depend rspamd_bin

check file rspamd_bin with path /usr/bin/rspamd
	group rspamd
	include /etc/monit/templates/rootbin';
			}

			if ($service == 'redis-server') {
				$conf='check process redis-server with pidfile /var/run/redis/redis-server.pid
	group redis-server
	start program = "/usr/bin/systemctl start redis-server" with timeout 60 seconds
	stop program = "/usr/bin/systemctl stop redis-server"
	if failed host 127.0.0.1 port 6379 protocol redis then restart
	if 5 restarts within 5 cycles then timeout
	depend redis-server_bin

check file redis-server_bin with path /usr/bin/redis-server
	group redis-server
	include /etc/monit/templates/rootbin';
			}

			if ($service == 'filesystem') {
				$conf='check filesystem rootfs with path /
	group server
	if space usage > 90% then alert
	if inode usage > 80% then alert';
			}

			if ($service == 'resources') {
				$conf='check system $HOST
	group server
	if loadavg (5min) > 3 then alert
	if loadavg (15min) > 1 then alert
	if memory usage > 80% for 4 cycles then alert
	if swap usage > 20% for 6 cycles then alert
	# Test the user part of CPU usage 
	if cpu usage (user) > 80% for 6 cycles then alert
	# Test the system part of CPU usage 
	if cpu usage (system) > 20% for 6 cycles then alert
	# Test the i/o wait part of CPU usage 
	if cpu usage (wait) > 80% for 4 cycles then alert
	# Test CPU usage including user, system and wait. Note that 
	# multi-core systems can generate 100% per core
	# so total CPU usage can be more than 100%
	if cpu usage > 200% for 4 cycles then alert';
			}

			file_put_contents($confAvailableDir . $service, $conf);
		}

		// Set up alert config
		$monitEmail = RivoCP::getMonitAlertEmail();
		$service = 'alerts';
		$conf = '#set mailserver localhost
#set mailserver smtp.example.com port 587
	#username "user@example.com" password "welcome"
	#using tls

#set alert admin@example.com

#set mail-format {
#	from:    Monit <monit@$HOST>
#	subject: Monit alert on $HOST -- $EVENT $SERVICE
#	message: $EVENT Service $SERVICE
#
#Date:        $DATE
#Action:      $ACTION
#Host:        $HOST
#Description: $DESCRIPTION
#
#Your faithful employee,
#Monit
#}';
		if (!empty($monitEmail)) {
			if (filter_var($monitEmail, FILTER_VALIDATE_EMAIL)) {
				$conf = 'set mailserver localhost
#set mailserver smtp.example.com port 587
	#username "user@example.com" password "welcome"
	#using tls

set alert ' . $monitEmail . '

#set mail-format {
#	from:    Monit <monit@$HOST>
#	subject: Monit alert on $HOST -- $EVENT $SERVICE
#	message: $EVENT Service $SERVICE
#
#Date:        $DATE
#Action:      $ACTION
#Host:        $HOST
#Description: $DESCRIPTION
#
#Your faithful employee,
#Monit
#}';
			} else {
				RivoCPLog::warn('E-mail address for Monit alerts is invalid. Set up alerts manually in /etc/monit/conf-available/alerts', true);
			};
		}
		file_put_contents($confAvailableDir . $service, $conf);
		$services[] = $service;

		// Configure main config with UI and admin + pass
		$service = "webui";
		$monitpw = '';
		$monitpw = RivoCPFunctions::generatePassword(12);
		$conf='set httpd port 2812 and
	#SSL ENABLE
	#PEMFILE /usr/local/rivocp/interface/ssl/rivoserver.pem
	allow admin:' . $monitpw;
		file_put_contents($confAvailableDir . $service, $conf);
		$services[] = $service;

		foreach ($services as $confFile) {
			if(!is_link($confEnabledDir . $confFile) && !is_file($confEnabledDir . $confFile)) {
				$cmd = 'ln -s ' . $confAvailableDir . $confFile . ' ' . $confEnabledDir;
				$result = $this->exec($cmd);
				if($result === false) {
					throw new RivoCPOSException('Command ' . $cmd . ' failed.');
				}
			}
		}

		return $monitpw;
	}

	protected function configureSecureShell() {
		RivoCPLog::info('Configuring SSHd', true);

		$secureShellCustomConfig = '';

		// Set Port
		$sshOption = RivoCP::getSecureShellPort();
		if ($sshOption != '') {
			if (!($sshOption > 0 && $sshOption < 65536)) {
				RivoCPLog::warn($sshOption . 'is not a valid option for --ssh-port. The port number must be between 1 and 65536. Ignoring option.');
			} else
			$invalidOptions = array(
				'68', // dhclient
				'123', // ntpd
				'3306', // MySQL/MariaDB
				'4190', // dovecot
				'6379', // redis
				'10023', // postgrey
				'11333', // rspamd
				'11333', // rspamd
				'11334', // rspamd
				'20', // ftp
				'21', // ftp
				'25', // postfix
				'80', // httpd
				'443', // httpd
				'110', // dovecot
				'143', // dovecot
				'465', // postfix
				'587', // postfix
				'993', // dovecot
				'995', // dovecot
				'53', // named
				'8080', // RivoCP UI
				'8081' // RivoCP apps vhost
			);
			if (!in_array($sshOption, $invalidOptions)) {
				$this->sshPort = $sshOption;
				$secureShellCustomConfig .= '
Port ' . $sshOption;
				RivoCPLog::info('Configuring custom port for the SSH daemon. After install, you can login through SSH on port ' . $sshOption);
			} else {
				RivoCPLog::warn($sshOption . ' is not a valid option for --ssh-port. These ports are not allowed as they are used for other services: ' . implode(", ", $invalidOptions) . '. Ignoring option.');
			}
		}

		// Set PermitRootLogin
		$sshOption = RivoCP::getSecureShellPermitRoot();
		if ($sshOption != '') {
			$validOptions = array(
				'yes',
				'without-password',
				'no'
			);
			if (in_array($sshOption, $validOptions)) {
				$secureShellCustomConfig .= '
PermitRootLogin ' . $sshOption;
				$replacements = array(
					'/^(\s*ALLOW_SSH_ROOT_USER\s*=).*$/m' => '$1' . $sshOption,
				);
				$this->replaceContents('/etc/rkhunter.conf.local', $replacements);
			} else {
				RivoCPLog::warn($sshOption . ' is not a valid option for --ssh-permit-root. Allowed values: ' . implode(", ", $validOptions) . '. Ignoring option.');
			}
		}

		// Set PasswordAuthentication
		$sshOption = RivoCP::getSecureShellPasswordAuthentication();
		if ($sshOption != '') {
			$validOptions = array(
				'yes',
				'no'
			);
			if (in_array($sshOption, $validOptions)) {
				$secureShellCustomConfig .= '
PasswordAuthentication ' . $sshOption;
			} else {
				RivoCPLog::warn($sshOption . ' is not a valid option for --ssh-password-authentication. Allowed values: ' . implode(", ", $validOptions) . '. Ignoring option.');
			}
		}

		// Harden SSHd config
		if (RivoCP::wantsSecureShellHardened()) {
			$secureShellCustomConfig .= '
HostKey /etc/ssh/ssh_host_ed25519_key
KexAlgorithms curve25519-sha256@libssh.org
Ciphers chacha20-poly1305@openssh.com,aes256-gcm@openssh.com,aes128-gcm@openssh.com,aes256-ctr,aes192-ctr,aes128-ctr
MACs hmac-sha2-512-etm@openssh.com,hmac-sha2-256-etm@openssh.com,umac-128-etm@openssh.com
PermitEmptyPasswords no
X11Forwarding no';
		}

		if(!empty($secureShellCustomConfig)) {
			$secureShellCustomConfig = '# Created by the RivoCP autoinstaller on ' . date("Y-m-d") . $secureShellCustomConfig;

			// Put the config file in place
			file_put_contents('/etc/ssh/sshd_config.d/custom.conf', $secureShellCustomConfig);

			// It's safe to restart the SSH daemon as the existing session will be kept alive.
			$this->restartService('sshd');
		}
	}

	protected function installUnattendedUpgrades() {
		RivoCPLog::info('Installing UnattendedUpgrades', true);

		$packages = array(
			'unattended-upgrades',
			'apt-listchanges'
		);
		$this->installPackages($packages);

		// Enable UnattendedUpgrades to run every day
		$unattendedupgrades = 'APT::Periodic::Update-Package-Lists "1";' . "\n" . 'APT::Periodic::Unattended-Upgrade "1";';
		file_put_contents('/etc/apt/apt.conf.d/20auto-upgrades', $unattendedupgrades);

		// Enable extra options if set in the arguments
		$unattendedupgrades_options = RivoCP::getUnattendedUpgradesOptions();
		if (!empty($unattendedupgrades_options)) {
			if (in_array("autoclean", $unattendedupgrades_options)) {
				$unattendedupgrades = "\n" . 'APT::Periodic::AutocleanInterval "7";'  . "\n" . 'Unattended-Upgrade::Remove-Unused-Kernel-Packages "true";'  . "\n" . 'Unattended-Upgrade::Remove-Unused-Dependencies "true";';
				file_put_contents('/etc/apt/apt.conf.d/20auto-upgrades', $unattendedupgrades, FILE_APPEND | LOCK_EX);
			}
			if (in_array("reboot", $unattendedupgrades_options)) {
				$unattendedupgrades = "\n" . 'Unattended-Upgrade::Automatic-Reboot "true";' . "\n" . 'Unattended-Upgrade::Automatic-Reboot-Time "03:30";';
				file_put_contents('/etc/apt/apt.conf.d/20auto-upgrades', $unattendedupgrades, FILE_APPEND | LOCK_EX);
			}
		}

		// Enable repositories
		$unattendedupgrades = '';

		// rspam repository
		if(RivoCP::shallInstall('mail') && !RivoCP::wantsAmavis()) {
			$unattendedupgrades .= '        "origin=Rspamd";' . "\n";
		}

		// sury php repository
		if(RivoCP::wantsPHP() !== 'system') {
			$unattendedupgrades .= '        "origin=deb.sury.org";' . "\n";
		}

		// GoAccess repository
		if(RivoCP::shallInstall('web')) {
			$unattendedupgrades .= '        "origin=GoAccess Repository";' . "\n";
		}

		// Enable repositories & {distro_codename}-updates
		$unattendedupgrades  = 'Unattended-Upgrade::Origins-Pattern {' . "\n" . $unattendedupgrades;
		$unattendedupgrades .= '        "origin=Debian,codename=${distro_codename}-updates";' . "\n";
		$unattendedupgrades .= '}' . "\n";

		// Enable mail to root
		$unattendedupgrades .= 'Unattended-Upgrade::Mail "root";';

		file_put_contents('/etc/apt/apt.conf.d/51unattended-upgrades', $unattendedupgrades);
	}

	protected function shallCompileJailkit() {
		return RivoCP::shallInstall('jailkit');
	}

	protected function getFail2BanJail() {
		$jk_jail = '';
		if(RivoCP::shallInstall('ftp')) {
			$jk_jail .= '[pure-ftpd]
enabled = true
port = ftp
filter = pure-ftpd
logpath = /var/log/syslog
maxretry = 3

';
		}
		$jk_jail .= '[dovecot]
enabled = true
filter = dovecot
logpath = /var/log/mail.log
maxretry = 5

[postfix-sasl]
enabled = true
port = smtp
filter = postfix-sasl
logpath = /var/log/mail.log
maxretry = 3';
		return $jk_jail;
	}

	protected function installMailman($host_name) {
		if(!RivoCP::shallInstall('mail') || !RivoCP::shallInstall('mailman')) {
			return;
		}

		RivoCPLog::info('Installing Mailman', true);

		$cmd = 'echo "mailman mailman/site_languages multiselect de (German), en (English)" | debconf-set-selections 2>&1' . "\n";
		if(isset($_GET['lang']) && $_GET['lang'] === 'de') {
			$cmd .= 'echo "mailman mailman/default_server_language select de (German)" | debconf-set-selections 2>&1';
		} else {
			$cmd .= 'echo "mailman mailman/default_server_language select en (English)" | debconf-set-selections 2>&1';
		}
		$result = $this->exec($cmd);
		if($result === false) {
			throw new RivoCPOSException('Command ' . $cmd . ' failed.');
		}

		$package = 'mailman';
		$this->installPackages($package);

		$listpw = '';
		if(!is_dir('/var/lib/mailman/lists/mailman')) {
			$listpw = RivoCPFunctions::generatePassword(12);
			$cmd = 'newlist -q -e ' . escapeshellarg($host_name) . ' mailman ' . escapeshellarg('root@' . $host_name) . ' ' . escapeshellarg($listpw);
			$result = $this->exec($cmd);
			if($result === false) {
				throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			}
		}

		$add_content = '## mailman mailing list
mailman:              "|/var/lib/mailman/mail/mailman post mailman"
mailman-admin:        "|/var/lib/mailman/mail/mailman admin mailman"
mailman-bounces:      "|/var/lib/mailman/mail/mailman bounces mailman"
mailman-confirm:      "|/var/lib/mailman/mail/mailman confirm mailman"
mailman-join:         "|/var/lib/mailman/mail/mailman join mailman"
mailman-leave:        "|/var/lib/mailman/mail/mailman leave mailman"
mailman-owner:        "|/var/lib/mailman/mail/mailman owner mailman"
mailman-request:      "|/var/lib/mailman/mail/mailman request mailman"
mailman-subscribe:    "|/var/lib/mailman/mail/mailman subscribe mailman"
mailman-unsubscribe:  "|/var/lib/mailman/mail/mailman unsubscribe mailman"';
		$fp = fopen('/etc/aliases', 'r+');
		if(!$fp) {
			throw new RivoCPOSException('Opening /etc/aliases failed.');
		}
		$found = false;
		while(!feof($fp)) {
			$line = trim(fgets($fp));
			if($line === '## mailman mailing list') {
				$found = true;
				break;
			}
		}
		if($found === false) {
			fseek($fp, 0, SEEK_END);
			fwrite($fp, "\n\n" . $add_content);
		}
		fclose($fp);

		$cmd = 'newaliases';
		$result = $this->exec($cmd);
		if($result === false) {
			throw new RivoCPOSException('Command ' . $cmd . ' failed.');
		}

		if(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_APACHE) {
			if(!is_link('/etc/apache2/conf-enabled/mailman.conf') && !is_file('/etc/apache2/conf-enabled/mailman.conf')) {
				symlink('/etc/mailman/apache.conf', '/etc/apache2/conf-enabled/mailman.conf');
			}
		}

		$this->restartService('postfix');
		$this->restartService('mailman');
		if(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_APACHE) {
			$this->restartService('apache2');
		}

		return $listpw;
	}

	protected function getRoundcubePackages() {
		return array(
			'roundcube',
			'roundcube-core',
			'roundcube-mysql',
			'roundcube-plugins'
		);
	}

	protected function installRoundcube($mysql_root_pw) {
		RivoCPLog::info('Installing roundcube.', true);

		$cmd  = 'ROOT_PASS="' . $mysql_root_pw . '"' . "\n";
		$cmd .= 'APP_DB_PASS="' . RivoCPFunctions::generatePassword(15) . '"' . "\n";
		$cmd .= 'echo "roundcube-core roundcube/dbconfig-install boolean true" | debconf-set-selections 2>&1' . "\n";
		$cmd .= 'echo "roundcube-core roundcube/database-type select mysql" | debconf-set-selections 2>&1' . "\n";
		$cmd .= 'echo "roundcube-core roundcube/mysql/admin-user string root" | debconf-set-selections 2>&1' . "\n";
		$cmd .= 'echo "roundcube-core roundcube/mysql/admin-pass password $ROOT_PASS" | debconf-set-selections 2>&1' . "\n";
		$cmd .= 'echo "roundcube-core roundcube/mysql/app-pass password $APP_DB_PASS" | debconf-set-selections 2>&1' . "\n";
		$cmd .= 'echo "roundcube-core roundcube/reconfigure-webserver multiselect apache2" | debconf-set-selections 2>&1' . "\n";
		$result = $this->exec($cmd);
		if($result === false) {
			throw new RivoCPOSException('Command ' . $cmd . ' failed.');
		}

		$packages = $this->getRoundcubePackages();
		$this->installPackages($packages);

		$replacements = array(
			'/^\s*\$config\s*\[["\']default_host["\']\]\s*=.*$/m' => '$config[\'default_host\'] = \'localhost\';',
			'/^\s*\$config\s*\[["\']smtp_server["\']\]\s*=.*$/m' => '$config[\'smtp_server\'] = \'%h\';',
			'/^\s*\$config\s*\[["\']smtp_port["\']\]\s*=.*$/m' => '$config[\'smtp_port\'] = 25;',
			'/^\s*\$config\s*\[["\']smtp_user["\']\]\s*=.*$/m' => '$config[\'smtp_user\'] = \'%u\';',
			'/^\s*\$config\s*\[["\']smtp_pass["\']\]\s*=.*$/m' => '$config[\'smtp_pass\'] = \'%p\';'
		);
		$this->replaceContents('/etc/roundcube/config.inc.php', $replacements);

		if(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_APACHE) {
			$replacements = array(
				'/^\s*#*\s*Alias\s+\/roundcube\s+\/var\/lib\/roundcube\/public\_html\s*$/m' => 'Alias /webmail /var/lib/roundcube/public_html' . "\n",
				'/^\s*#*\s*Alias\s+\/roundcube\s+\/var\/lib\/roundcube\s*$/m' => 'Alias /webmail /var/lib/roundcube' . "\n",
				'/(<Directory \/var\/lib\/roundcube\/public\_html\/>\n)(.*\n)(.*)/' => [
					'replace' => '$1$2  DirectoryIndex index.php' . "\n" . '$3',
					'ifnot' => 'DirectoryIndex'
				],
			);
			$this->replaceContents('/etc/roundcube/apache.conf', $replacements);
		} elseif(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_NGINX) {
			symlink('/usr/share/roundcube', '/usr/share/squirrelmail');
		}
	}

	protected function installPackages($packages) {
		if(is_string($packages)) {
			$packages = array($packages);
		}
		$packages = array_values(array_filter(array_map('trim', $packages)));
		$count = count($packages);
		if($count === 0) {
			return '';
		}

		// Full package list goes to the setup logfile; terminal shows an animated 1-line Braille spinner
		RivoCPLog::info('Installing packages: ' . implode(', ', $packages), false);
		if($count <= 4) {
			$summary = implode(', ', $packages);
		} else {
			$summary = implode(', ', array_slice($packages, 0, 4)) . ' <darkgrey>(+' . ($count - 4) . ' more)</darkgrey>';
		}
		$noun = ($count === 1 ? 'package' : 'packages');
		$cmd = $this->getInstallCommand($packages);
		$result = $this->execWithSpinner(
			$cmd,
			'<white>Installing ' . $count . ' ' . $noun . ':</white> ' . $summary,
			'Installed ' . $count . ' ' . $noun,
			3
		);

		if($result !== false) {
			RivoCPLog::info('Installed ' . $count . ' ' . $noun, false);
		} else {
			throw new RivoCPOSException('Installing packages failed (' . implode(', ', array_slice($packages, 0, 6)) . ').');
		}

		return $result;
	}

	public function runPerfectSetup() {
		$log_filename = 'setup-' . date('YmdHis') . '.log';
		RivoCPLog::setLogFile($log_filename);

		if(is_file('/usr/local/rivocp/server/lib/config.inc.php')) {
			RivoCPLog::error('The server already has RivoCP installed. Aborting.', true);
			return false;
		}

		// TODO: Revert to error+abort once all supported OS versions have a stable RivoCP release
		if(!$this->isStableSupported() && RivoCP::getRivoCPChannel() === 'stable') {
			RivoCPLog::info('The stable version of RivoCP does not yet support this OS. Switching to dev channel automatically. You can upgrade to stable later once a release with support for this OS is available.', true);
			RivoCP::setRivoCPChannel('dev');
		}

		if(RivoCP::wantsUnbound() && RivoCP::shallInstall('dns')) {
			RivoCPLog::error('You can only use --use-unbound together with --no-dns as RivoCP requires Bind when dns is enabled.', true);
			return false;
		}

		RivoCPLog::phase(1, 6, 'Base System & Repositories');
		RivoCPLog::info('Checking hostname.', true);

		$host_name = false;
		$cmd = 'hostname -f 2>&1';
		$check = $this->exec($cmd);
		if($check === false) {
			throw new RivoCPOSException('Command ' . $cmd . ' failed.');
		} else {
			$host_name = $check;
		}/* elseif(trim($check) !== $host_name) {
			RivoCPLog::warn('Hostname mismatch: ' . $check . ' != ' . $host_name);
		}*/

		$cmd = 'hostname 2>&1';
		$check = $this->exec($cmd);
		if($check === false) {
			throw new RivoCPOSException('Command ' . $cmd . ' failed.');
		}/* elseif(trim($check) !== $short_hostname) {
			RivoCPLog::warn('Short hostname mismatch: ' . $check . ' != ' . $short_hostname);
		}*/

		if($host_name == '') {
			RivoCPLog::error('Could not read the host name of your server. Please check it is correctly set.', true);
			throw new RivoCPOSException('Invalid host name or host name not found.');
		} elseif(substr_count($host_name, '.') < 2) {
			RivoCPLog::error('The host name ' . $host_name . ' of your server is no fully qualified domain name (xyz.domain.com). Please check it is correctly set.', true);
			throw new RivoCPOSException('Host name is no FQDN.');
		}

		$this->configureApt();
		$this->updatePackageList();

		RivoCPLog::info('Updating packages', true);
		$cmd = $this->getUpdateCommand('update');
		$result = $this->exec($cmd);
		if($result !== false) {
			RivoCPLog::info('Updated packages', true);
		} else {
			throw new RivoCPOSException('Command ' . $cmd . ' failed.');
		}

		try {
			$this->beforePackageInstall();
		} catch (Exception $ex) {
			throw $ex;
		}

		$packages = $this->getInitialPackages();
		$this->installPackages($packages);

		if(RivoCP::shallInstall('mail') && !RivoCP::wantsAmavis()) {
			$this->addRspamdRepo();
		}

		if(RivoCP::wantsPHP() !== 'system') {
			$this->addSuryRepo();
		}

		if(RivoCP::shallInstall('web')) {
			$this->addGoAccessRepo();
			if(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_NGINX || RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_HYBRID) {
				$this->addOfficialNginxRepo();
			} elseif(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_CADDY) {
				$this->addOfficialCaddyRepo();
			}
		}

		$this->updatePackageList();

		RivoCPLog::info('Updating packages (after enabling 3rd party repos).', true);
		$cmd = $this->getUpdateCommand('update');
		$result = $this->exec($cmd);
		if($result !== false) {
			RivoCPLog::info('Updated packages', true);
		} else {
			throw new RivoCPOSException('Command ' . $cmd . ' failed.');
		}

		/*$hostname_changed = false;

		RivoCPLog::info('Setting hostname to ' . $host_name, true);
		$dotpos = strpos($host_name, '.');
		if($dotpos !== false) {
			$short_hostname = substr($host_name, 0, $dotpos);
		} else {
			$short_hostname = '';
		}
		$hosts_entry = $this->ip_address . "\t" . $host_name . ($short_hostname ? ' ' . $short_hostname : '');
		if(is_file('/etc/cloud/templates/hosts.tmpl')) {
			$use_hosts_file = '/etc/cloud/templates/hosts.tmpl';
		} else {
			$use_hosts_file = '/etc/hosts';
		}

		$content = file_get_contents($use_hosts_file);
		if(preg_match('/^\s*' . preg_quote($this->ip_address, '/') . ' (.*?)$/m', $content, $matches)) {
			RivoCPLog::info('Hostname is currently set to ' . $matches[1]);
			$content = str_replace($matches[0], $hosts_entry, $content);
			if($matches[0] != $hosts_entry) {
				$hostname_changed = true;
			}
		} else {
			RivoCPLog::info('Hostname not found in hosts file.');
			$content .= "\n" . $hosts_entry;
			$hostname_changed = true;
		}
		file_put_contents($use_hosts_file, $content);

		$content = trim(file_get_contents('/etc/hostname'));
		if($content != $short_hostname) {
			RivoCPLog::info('/etc/hostname is currently set to ' . $content, true);
			$hostname_changed = true;
			file_put_contents('/etc/hostname', $short_hostname);
		}

		RivoCPLog::info('Hostname saved.', true);

		if($hostname_changed) {
			RivoCPLog::info('Rebooting server.', true);
			$ok = $this->exec('shutdown -r now >/dev/null 2>&1', array(0, 255));
			if($ok === false) {
				throw new RivoCPOSException('Command for server reboot failed.');
			}

			$ok = $this->waitForReboot(30, 1200);
			if(!$ok) {
				throw new RivoCPOSException('Timeout waiting for server to come up.');
			}

			RivoCPLog::info('Server online again.', true);
		}*/

		// Dash to bash change only possible until Debian 11
		$os = self::getOSVersion();
		if($os['VERSION'] <= 11) {
			$cmd = 'readlink /bin/sh 2>&1';
			$check = trim($this->exec($cmd));
			if($check === false) {
				throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			} elseif($check !== 'bash') {
				//debconf-show dash

				RivoCPLog::info('Default shell is currently ' . $check . '.', true);

				RivoCPLog::info('Setting bash as default shell.', true);
				$cmd = 'echo "dash dash/sh boolean false" | debconf-set-selections && DEBIAN_FRONTEND=noninteractive dpkg-reconfigure dash 2>&1';
				$result = $this->exec($cmd);
				if($result === false) {
					throw new RivoCPOSException('Command ' . $cmd . ' failed.');
				}

				$cmd = 'readlink /bin/sh 2>&1';
				$check = trim($this->exec($cmd));
				RivoCPLog::info('Default shell is now ' . $check . '.', true);
			}
		}

		$cmd = 'echo "postfix postfix/mailname string ' . $host_name . '" | debconf-set-selections 2>&1' . "\n";
		$cmd .= 'echo "postfix postfix/main_mailer_type select Internet Site" | debconf-set-selections 2>&1';
		$result = $this->exec($cmd);
		if($result === false) {
			throw new RivoCPOSException('Command ' . $cmd . ' failed.');
		}

		RivoCPLog::phase(2, 6, 'Database, Mail & DNS Stack');
		$packages = $this->getPackagesToInstall('first');
		$this->installPackages($packages);

		if(in_array('rsyslog', $packages)) {
			if(is_dir('/var/log/journal')) {
				$this->exec('rm -rf /var/log/journal');
				$this->restartService('systemd-journald');
			}
		}

		if(RivoCP::shallInstall('mail')) {
			$packages = array(
				'dovecot-imapd',
				'dovecot-pop3d',
				'dovecot-mysql',
				'dovecot-sieve',
				'dovecot-managesieved',
				'dovecot-lmtpd'
			);
			$this->installPackages($packages);
		} else {
			$cmd = 'postconf -e "inet_interfaces = loopback-only"';
			$result = $this->exec($cmd);
			if($result === false) {
				RivoCPLog::warn('Command ' . $cmd . ' failed.', true);
			}
		}


		RivoCPLog::info('Generating MySQL password.', true);
		// generate random password
		$mysql_root_pw = RivoCPFunctions::generatePassword(20);
		$queries = $this->getMySQLUserQueries($mysql_root_pw);

		foreach($queries as $query) {
			$cmd = 'mysql --defaults-file=/etc/mysql/debian.cnf -e ' . escapeshellarg($query) . ' 2>&1';
			$result = $this->exec($cmd);
			if($result === false) {
				RivoCPLog::warn('Query ' . $query . ' failed.', true);
			}
		}

		$this->updateMySQLConfig($mysql_root_pw);

		if(RivoCP::shallInstall('mail')) {
			RivoCPLog::info('Configuring postfix.', true);
			$entries = array(
				array(
					'first_line' => '/^submission\s+inet/',
					'last_line' => '/^[a-z]/',
					'skip_last_line' => true,
					'search' => '/^\s+-o/'
				),
				array(
					'first_line' => '/^smtps\s+inet/',
					'last_line' => '/^[a-z]/',
					'skip_last_line' => true,
					'search' => '/^\s+-o/'
				),
				array(
					'first_line' => '/^submissions\s+inet/',
					'last_line' => '/^[a-z]/',
					'skip_last_line' => true,
					'search' => '/^\s+-o/'
				)
			);
			$this->commentLines('/etc/postfix/master.cf', $entries);

			$entries = array(
				array(
					'first_line' => '/^#?submission\s+inet/',
					'last_line' => null,
					'search' => null,
					'add_lines' => array(
						' -o syslog_name=postfix/submission',
						' -o smtpd_tls_security_level=encrypt',
						' -o smtpd_sasl_auth_enable=yes',
						' -o smtpd_client_restrictions=permit_sasl_authenticated,reject'
					)
				),
				array(
					'first_line' => '/^#?smtps\s+inet/',
					'last_line' => null,
					'search' => null,
					'add_lines' => array(
						' -o syslog_name=postfix/smtps',
						' -o smtpd_tls_wrappermode=yes',
						' -o smtpd_sasl_auth_enable=yes',
						' -o smtpd_client_restrictions=permit_sasl_authenticated,reject'
					)
				),
				array(
					'first_line' => '/^#?submissions\s+inet/',
					'last_line' => null,
					'search' => null,
					'add_lines' => array(
						' -o syslog_name=postfix/submissions',
						' -o smtpd_tls_wrappermode=yes',
						' -o smtpd_sasl_auth_enable=yes',
						' -o smtpd_client_restrictions=permit_sasl_authenticated,reject'
					)
				)
			);
			$this->uncommentLines('/etc/postfix/master.cf', $entries);
		}

		RivoCPLog::info('Restarting postfix', true);
		$this->restartService('postfix');

		$replacements = array(
			'/^mysql\s+soft\s+nofile\s+.*/' => 'mysql soft nofile 65535',
			'/^mysql\s+hard\s+nofile\s+.*/' => 'mysql hard nofile 65535'
		);
		$this->replaceContents('/etc/security/limits.conf', $replacements, true);

		if(!is_dir('/etc/systemd/system/mysql.service.d/')) {
			mkdir('/etc/systemd/system/mysql.service.d/', 0777, true);
		}

		$replacements = array(
			'/^\s*LimitNOFILE\s*=.*?$/m' => 'LimitNOFILE=infinity'
		);
		$this->replaceContents('/etc/systemd/system/mysql.service.d/limits.conf', $replacements, true, 'Service');

		$this->exec('systemctl daemon-reload 2>&1');
		$this->restartService('mysql');

		RivoCPLog::info('Configuring rkhunter.', true);
		$contents = 'MAIL-ON-WARNING=root
ALLOW_SSH_ROOT_USER=unset
SCRIPTWHITELIST=/usr/bin/lwp-request';
		file_put_contents('/etc/rkhunter.conf.local', $contents);

		$packages = $this->getPackagesToInstall('mail');
		$this->installPackages($packages);

		if(RivoCP::shallInstall('mail') && !RivoCP::wantsAmavis()) {
			RivoCPLog::info('Stopping Rspamd.', true);
			$this->stopService('rspamd');

			$replacements = array(
				'/^\s*nrows\s*=.*$/m'           => 'nrows = 2500;',
				'/^\s*compress\s*=.*$/m'        => 'compress = true;',
				'/^\s*subject_privacy\s*=.*$/m' => 'subject_privacy = true;',
			);
			$this->replaceContents('/etc/rspamd/local.d/history_redis.conf', $replacements, true);
		}

		if(RivoCP::wantsUnbound()) {
			RivoCPLog::info('(Re)starting unbound.', true);
			$this->restartService('unbound');
		} else {
			RivoCPLog::info('(Re)starting Bind.', true);
			$this->restartService('bind9');
		}

		RivoCPLog::info('Disabling spamassassin daemon.', true);
		$this->stopService('spamassassin');
		$this->exec('systemctl disable spamassassin 2>&1');

		$this->afterPackageInstall('mail');

		//$cmd = 'sudo -u unbound unbound-anchor -a /var/lib/unbound/root.key';
		/*$result = $this->exec($cmd);
		if($result === false) {
			throw new RivoCPOSException('Command ' . $cmd . ' failed.');
		}
		$this->restartService('unbound');
		*/

		if(RivoCP::shallInstall('local-dns')) {
			if(!is_dir('/etc/resolvconf/resolv.conf.d')) {
				mkdir('/etc/resolvconf/resolv.conf.d', 0755);
			}
			$this->addLines('/etc/resolvconf/resolv.conf.d/head', 'nameserver 127.0.0.1', false);
			$cmd = 'resolvconf -u 2>&1';
			$result = $this->exec($cmd);
			if($result === false) {
				throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			}

			RivoCPLog::info('Checking local dns resolver.', true);
			$cmd = 'nslookup denic.de | grep Server';
			$result = $this->exec($cmd);
			if($result === false) {
				throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			} elseif(strpos($result, '127.0.0.1') === false && strpos($result, '127.0.0.53') === false) {
				RivoCPLog::warn('Unexpected resolver response: ' . $result, true);
			}
		} else {
			$cmd = 'resolvconf -u 2>&1';
			$result = $this->exec($cmd);
			if($result === false) {
				throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			}
		}

		RivoCPLog::phase(3, 6, 'Webserver, PHP-FPM & SSL');
		if(RivoCP::shallInstall('web')) {
			$this->stopService('apache2');
			$this->stopService('nginx');
			$this->stopService('caddy');

			$packages = $this->getWebserverPackages();
			$this->installPackages($packages);

			if(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_NGINX || RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_HYBRID) {
				$this->ensureNginxSitesLayout();
			} elseif(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_CADDY) {
				$this->ensureCaddySitesLayout();
			}

			if(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_NGINX) {
				$this->stopService('apache2');
				$cmd = 'systemctl disable apache2 >/dev/null 2>&1';
				$this->exec($cmd); // ignore if this fails
				$this->startService('nginx');
			} elseif(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_CADDY) {
				$this->stopService('apache2');
				$this->stopService('nginx');
				$this->exec('systemctl disable apache2 nginx >/dev/null 2>&1 || true');
				$this->exec('usermod -aG www-data caddy >/dev/null 2>&1 || true');
				$this->exec('systemctl enable --now caddy >/dev/null 2>&1 || true');
			}
		}

		$packages = $this->getPackagesToInstall('base');

		if(RivoCP::wantsPHP() === 'system') {
			$php_versions = array($this->getSystemPHPVersion());
		} else {
			//RivoCP::run() validations prevent sending here null values
			$php_versions = RivoCP::wantsPHP();
			if (!in_array($this->getSystemPHPVersion(), $php_versions)) {
				$php_versions[] = $this->getSystemPHPVersion();
			}
		}

		$php_modules = array(
			'common',
			'gd',
			'mysql',
			'imap',
			'cli',
			'mcrypt',
			'curl',
			'intl',
			'pspell',
			'recode',
			'sqlite3',
			'tidy',
			'xmlrpc',
			'xsl',
			'zip',
			'mbstring',
			'soap',
			'opcache'
		);
		if(RivoCP::shallInstall('web')) {
			$php_modules[] = 'cgi';
			$php_modules[] = 'fpm';
		}

		foreach($php_versions as $curver) {
			$packages[] = 'php' . $curver;
			reset($php_modules);
			foreach($php_modules as $curmod) {
				if(version_compare($curver, '7.2', '>=') && in_array($curmod, array('mcrypt'), true)) {
					continue;
				} elseif(version_compare($curver, '7.4', '>=') && in_array($curmod, array('mcrypt', 'recode'), true)) {
					continue;
				} elseif(version_compare($curver, '8.0', '>=') && in_array($curmod, array('mcrypt', 'recode', 'json', 'xmlrpc'), true)) {
					continue;
				} elseif(version_compare($curver, '8.5', '>=') && in_array($curmod, array('opcache'), true)) {
					continue;
				}
				$packages[] = 'php' . $curver . '-' . $curmod;
			}
		}
		$this->installPackages($packages);

		if(RivoCP::shallInstall('web') && in_array(RivoCP::$WEBSERVER, array(RIVOCP_WEBSERVER_APACHE, RIVOCP_WEBSERVER_HYBRID), true)) {
			// Disable conflicting modules so mpm_event can be used with http2
			RivoCPLog::info('Disabling conflicting apache modules.', true);
			$modules = $this->getApacheModulesToDisable();
			$cmd = 'a2dismod ' . implode(' ', $modules) . ' 2>&1';
			$result = $this->exec($cmd);
			if($result === false) {
				// throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			}

			RivoCPLog::info('Enabling apache modules.', true);
			$modules = $this->getApacheModulesToEnable();
			$cmd = 'a2enmod ' . implode(' ', $modules) . ' 2>&1';
			$result = $this->exec($cmd);
			if($result === false) {
				throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			}

			RivoCPLog::info('Enabling default PHP-FPM config.', true);
			$conf = 'php' . $this->getSystemPHPVersion() . '-fpm';
			$cmd = 'a2enconf ' . $conf . ' 2>&1';
			$result = $this->exec($cmd);
			if($result === false) {
				throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			}

			$this->restartService('apache2');
		}

		try {
			$this->setPHPTimezone();
			$this->setDefaultPHP();
		} catch (Exception $ex) {
			throw $ex;
		}

		foreach($php_versions as $curver) {
			$this->restartService('php' . $curver . '-fpm');
		}

		try{
			$this->installPHPMyAdmin($mysql_root_pw);
		} catch(Exception $ex) {
			throw $ex;
		}

		if(RivoCP::shallInstall('web') && in_array(RivoCP::$WEBSERVER, array(RIVOCP_WEBSERVER_APACHE, RIVOCP_WEBSERVER_HYBRID), true)) {
			RivoCPLog::info('HTTPoxy config.', true);
			$httpoxy = '<IfModule mod_headers.c>' . "\n" . '    RequestHeader unset Proxy early' . "\n" . '</IfModule>';
			file_put_contents('/etc/apache2/conf-available/httpoxy.conf', $httpoxy);
			$cmd = 'a2enconf httpoxy 2>&1';
			$result = $this->exec($cmd);
			if($result === false) {
				throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			}

			$this->restartService('apache2');
		}

		if (RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_CADDY) {
			RivoCPLog::info('Skipping acme.sh/Certbot installation (Caddy manages Auto-HTTPS natively).', true);
		} elseif (RivoCP::wantsCertbot()) {
			RivoCPLog::info('Installing Certbot (Let\'s Encrypt).', true);
			$this->installPackages('certbot');
		} else {
			RivoCPLog::info('Installing acme.sh (Let\'s Encrypt).', true);
			$cmd = 'cd /tmp ; wget -O -  https://get.acme.sh 2>/dev/null | sh 2>/dev/null';
			$result = $this->exec($cmd);
			if($result === false) {
				RivoCPLog::warn('Installation of acme.sh (Let\'s Encrypt) failed.', true);
			} else {
				RivoCPLog::info('acme.sh (Let\'s Encrypt) installed.', true);
			}
		}

		$packages = array(
			'haveged',
			'geoip-database',
			'libclass-dbi-mysql-perl',
			'libtimedate-perl',
			'build-essential',
			'autoconf',
			'automake',
			'libtool',
			'flex',
			'bison',
			'debhelper',
			'binutils'
		);
		$this->installPackages($packages);

		if(RivoCP::shallInstall('quota')) {
			$packages = array(
				'quota',
				'quotatool'
			);
			$this->installPackages($packages);

			// check kernel if it is virtual
			$check = $this->getPackageVersion('linux-image-virtual');
			if($check) {
				RivoCPLog::info('Installing extra quota package for virtual kernel.', true);
				$this->installPackages('linux-image-extra-virtual');

				// check kernel version from dpkg vs version running
				$check = $this->getPackageVersion('linux-image-extra-virtual');
				$running_version = php_uname('r');
				if(!is_dir('/lib/modules/' . $running_version . '/kernel/fs/quota/') || !is_file('/lib/modules/' . $running_version . '/kernel/fs/quota/quota_v2.ko')) {
					$running_version = preg_replace('/^([0-9\.]+(?:-\d+)?)(?:-.*?)?$/', '$1', $running_version);
					try {
						$this->installPackages('linux-image-extra-virtual=' . $running_version . '*');
					} catch (Exception $ex) {
						// ignore it
					}

					// check if quota module is available
					if(!$this->exec('modinfo quota_v1 quota_v2 2>&1')) {
						RivoCPLog::error('The running kernel version (' . $running_version . ') does not match your installed kernel modules (' . $check . '). Currently there is no quota available! Please reboot your server to load the new kernel and run the autoinstaller again or start it with --no-quota to disable quota completely.', true);
						throw new RivoCPOSException('Installation aborted due to missing dependencies.');
					}
				}

				RivoCPLog::info('Enabling quota modules for virtual kernel.', true);
				$cmd = 'modprobe quota_v2 quota_v1 2>&1';
				$result = $this->exec($cmd);
				if($result === false) {
					throw new RivoCPOSException('Enabling quota modules failed.');
				}
			}

			RivoCPLog::info('Adding quota to fstab.', true);
			$replacements = array(
				'/^(\S+\s+\/\s+ext\d)\s+(\S+)\s+(\d\s+\d)\s*$/m' => array(
					'replace' => '$1 $2,usrjquota=quota.user,grpjquota=quota.group,jqfmt=vfsv0 $3',
					'ifnot' => 'usrjquota='
				)
			);
			$this->replaceContents('/etc/fstab', $replacements);

			$cmd = 'mount -o remount / 2>&1 && quotaoff -avug 2>&1 && quotacheck -avugm 2>&1 && quotaon -avug 2>&1';
			$result = $this->exec($cmd);
			if($result === false) {
				throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			}
		}

		RivoCPLog::phase(4, 6, 'FTP, Firewall, IDS & Webmail');
		if(RivoCP::shallInstall('ftp')) {
			$cmd = 'echo "pure-ftpd-common pure-ftpd/standalone-or-inetd select standalone" | debconf-set-selections 2>&1' . "\n";
			$cmd .= 'echo "pure-ftpd-common pure-ftpd/virtualchroot boolean true" | debconf-set-selections 2>&1';
			$result = $this->exec($cmd);
			if($result === false) {
				throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			}

			$packages = $this->getPackagesToInstall('ftp');
			$this->installPackages($packages);

			RivoCPLog::info('Enabling TLS for pureftpd', true);
			if(!is_dir('/etc/pure-ftpd/conf')) {
				mkdir('/etc/pure-ftpd/conf', 0755);
			}
			file_put_contents('/etc/pure-ftpd/conf/TLS', '1');
			if(!is_dir('/etc/ssl/private')) {
				mkdir('/etc/ssl/private', 0755, true);
			}

			$ssl_subject = '/C=DE/ST=None/L=None/O=IT/CN=' . $host_name;
			$cmd = 'rm -f /etc/ssl/private/pure-ftpd.pem && openssl req -x509 -nodes -days 7300 -newkey rsa:2048 -subj ' . escapeshellarg($ssl_subject) . ' -keyout /etc/ssl/private/pure-ftpd.pem -out /etc/ssl/private/pure-ftpd.pem > /dev/null 2>&1';
			$result = $this->exec($cmd);
			if($result === false) {
				throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			}
			chmod('/etc/ssl/private/pure-ftpd.pem', 0600);

			// set passive port range if needed
			$ftp_ports = RivoCP::getFTPPassivePorts();
			if($ftp_ports) {
				file_put_contents('/etc/pure-ftpd/conf/PassivePortRange', $ftp_ports['from'] . ' ' . $ftp_ports['to']);
			}

			$this->restartService('pure-ftpd-mysql');
		}

		if(RivoCP::shallInstall('web')) {
			$packages = $this->getPackagesToInstall('stats');
			$this->installPackages($packages);

			if(is_file('/etc/cron.d/awstats')) {
				RivoCPLog::info('Disabling awstats cron.', true);
				$entries = array(
					array(
						'first_line' => '/.*/',
						'last_line' => '/####nomatch###/',
						'search' => '/.*/'
					)
				);
				$this->commentLines('/etc/cron.d/awstats', $entries);
			}

			if($this->shallCompileJailkit()) {
				$cmd = 'cd /tmp ; ( wget -O jailkit-2.23.tar.gz "https://olivier.sessink.nl/jailkit/jailkit-2.23.tar.gz" > /dev/null 2>&1 && tar xzf jailkit-2.23.tar.gz 2>&1 ) && ( cd jailkit-2.23 ; echo 5 > debian/compat ; ./debian/rules binary 2>&1 ) && ( cd /tmp ; dpkg -i jailkit_2.23-1_*.deb 2>&1 ; rm -rf jailkit-2.23* )';
				$result = $this->exec($cmd, array(), 3);
				if($result === false) {
					throw new RivoCPOSException('Command ' . $cmd . ' failed.');

				}
			}
		}

		$packages = array();
		if(RivoCP::getIDSMode() === 'fail2ban') {
			$packages[] = 'fail2ban';
		}
		if(RivoCP::shallInstall('firewall')) {
			$packages[] = 'ufw';
		}

		if(!empty($packages)) {
			$this->installPackages($packages);
		}

		if(RivoCP::getIDSMode() === 'fail2ban') {
			$jk_jail = $this->getFail2BanJail();
			file_put_contents('/etc/fail2ban/jail.local', $jk_jail);
			unset($jk_jail);

			$this->restartService('fail2ban');

			// Fail2Ban is disabled by default on Ubuntu 22.04 and newer. Enabling it on any OS does not hurt.
			$cmd = 'systemctl enable fail2ban >/dev/null 2>&1';
			$this->exec($cmd); // ignore if this fails
		} elseif(RivoCP::getIDSMode() === 'crowdsec') {
			$this->installCrowdSec();
		}

		$this->fixDbconfigCommon();

		$this->configureSecureShell();

		$monit_password = '';
		if(RivoCP::wantsMonit()) {
			$monit_password = $this->installMonit();
		}

		if(RivoCP::wantsUnattendedUpgrades()) {
			$this->installUnattendedUpgrades();
		}

		if(RivoCP::getWebmailClient() === 'snappymail') {
			$this->installSnappyMail($host_name);
		} elseif(RivoCP::getWebmailClient() === 'roundcube') {
			$this->installRoundcube($mysql_root_pw);
		}

		if(RivoCP::shallInstall('web')) {
			if(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_APACHE) {
				$this->restartService('apache2');
			} elseif(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_CADDY) {
				$this->restartService('caddy');
			} elseif(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_HYBRID) {
				// Bind Apache2 strictly to 127.0.0.1:8088 so NGINX owns public :80/:443 without port conflict
				file_put_contents('/etc/apache2/ports.conf', "# Managed by RivoCP Hybrid Mode\nListen 127.0.0.1:8088\n");
				@file_put_contents('/etc/apache2/conf-available/rivocp-vhosts.conf', "IncludeOptional sites-enabled/*.vhost\n");
				$this->exec('a2enconf rivocp-vhosts >/dev/null 2>&1 || true');
				$this->exec('a2dissite 000-default >/dev/null 2>&1 || true');
				$this->restartService('apache2');
				$this->restartService('nginx');
			} else {
				$this->restartService('nginx');
			}
		}

		RivoCPLog::phase(5, 6, 'RivoCP Core, Panel v2, Go Agent & Monitoring');
		RivoCPLog::info('Installing RivoCP.', true);

		$rivocp_admin_pw = RivoCPFunctions::generatePassword(15);

		if(!RivoCP::wantsInteractive()) {
			$autoinstall = "[install]\n"
				. 'language=' . (isset($_GET['lang']) && $_GET['lang'] === 'de' ? 'de' : 'en') . "\n"
				. "install_mode=expert\n"
				. 'hostname=' . $host_name . "\n"
				. "mysql_hostname=localhost\n"
				. "mysql_port=3306\n"
				. "mysql_root_user=root\n"
				. 'mysql_root_password=' . $mysql_root_pw . "\n"
				. "mysql_database=dbrivocp\n"
				. "mysql_charset=utf8mb4\n"
				. 'http_server=' . match(RivoCP::$WEBSERVER) {
					RIVOCP_WEBSERVER_APACHE => 'apache',
					RIVOCP_WEBSERVER_CADDY => 'caddy',
					default => 'nginx',
				} . "\n"
				. "rivocp_port=8080\n"
				. "rivocp_use_ssl=y\n"
				. 'rivocp_admin_password=' . $rivocp_admin_pw . "\n"
				. "create_ssl_server_certs=y\n"
				. "ignore_hostname_dns=n\n"
				. "rivocp_postfix_ssl_symlink=y\n"
				. "rivocp_pureftpd_ssl_symlink=y\n\n"
				. "[ssl_cert]\n"
				. "ssl_cert_country=DE\n"
				. "ssl_cert_state=None\n"
				. "ssl_cert_locality=None\n"
				. "ssl_cert_organisation=None\n"
				. "ssl_cert_organisation_unit=IT\n"
				. 'ssl_cert_common_name=' . $host_name . "\n"
				. "ssl_cert_email=\n\n"
				. "[expert]\n"
				. "mysql_rivocp_user=rivocp\n"
				. 'mysql_rivocp_password=' . RivoCPFunctions::generatePassword(15) . "\n"
				. "join_multiserver_setup=n\n"
				. "mysql_master_hostname=\n"
				. "mysql_master_root_user=\n"
				. "mysql_master_root_password=\n"
				. "mysql_master_database=\n"
				. 'configure_mail=' . (RivoCP::shallInstall('mail') ? 'y' : 'n') . "\n"
				. 'configure_jailkit=' . (RivoCP::shallInstall('jailkit') ? 'y' : 'n') . "\n"
				. 'configure_ftp=' . (RivoCP::shallInstall('ftp') ? 'y' : 'n') . "\n"
				. 'configure_dns=' . (RivoCP::shallInstall('dns') ? 'y' : 'n') . "\n"
				. 'configure_apache=' . (RivoCP::shallInstall('web') && in_array(RivoCP::$WEBSERVER, array(RIVOCP_WEBSERVER_APACHE, RIVOCP_WEBSERVER_HYBRID), true) ? 'y' : 'n') . "\n"
				. 'configure_nginx=' . (RivoCP::shallInstall('web') && in_array(RivoCP::$WEBSERVER, array(RIVOCP_WEBSERVER_NGINX, RIVOCP_WEBSERVER_HYBRID), true) ? 'y' : 'n') . "\n"
				. 'configure_caddy=' . (RivoCP::shallInstall('web') && RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_CADDY ? 'y' : 'n') . "\n"
				. 'configure_firewall=' . (RivoCP::shallInstall('firewall') ? 'y' : 'n') . "\n"
				. 'configure_webserver=' . (RivoCP::shallInstall('web') ? 'y' : 'n') . "\n"
				. 'install_rivocp_web_interface=' . (RivoCP::shallInstall('web') ? 'y' : 'n') . "\n\n"
				. "[update]\n"
				. "do_backup=yes\n"
				. 'mysql_root_password=' . $mysql_root_pw . "\n"
				. "mysql_master_hostname=\n"
				. "mysql_master_root_user=\n"
				. "mysql_master_root_password=\n"
				. "mysql_master_database=\n"
				. "reconfigure_permissions_in_master_database=no\n"
				. "reconfigure_services=yes\n"
				. "rivocp_port=8080\n"
				. "create_new_rivocp_ssl_cert=no\n"
				. "reconfigure_crontab=yes\n"
				. "create_ssl_server_certs=y\n"
				. "ignore_hostname_dns=n\n"
				. "rivocp_postfix_ssl_symlink=y\n"
				. "rivocp_pureftpd_ssl_symlink=y\n"
				. "svc_detect_change_mail_server=yes\n"
				. "svc_detect_change_web_server=yes\n"
				. "svc_detect_change_dns_server=yes\n"
				. "svc_detect_change_firewall_server=yes\n"
				. "svc_detect_change_db_server=yes\n";
			if(!RivoCP::shallInstall('local-dns')) {
				$autoinstall = str_replace("configure_dns=y", "configure_dns=n", $autoinstall);
			}
			$autoinstall_file = '/tmp/rivocp_ai_' . bin2hex(random_bytes(12)) . '.ini';
			$fp = @fopen($autoinstall_file, 'xb');
			if($fp === false) {
				throw new RivoCPOSException('Could not create temporary autoinstall.ini file.');
			}
			chmod($autoinstall_file, 0600);
			fwrite($fp, $autoinstall);
			fclose($fp);
			$ai_argument = '--autoinstall=' . escapeshellarg($autoinstall_file);
		} else {
			$autoinstall_file = null;
			$ai_argument = '';
		}

		if(RivoCP::wantsInteractive()) {
			RivoCPLog::info('Your MySQL root password is: ' . $mysql_root_pw, true);
		}

		$channel = RivoCP::getRivoCPChannel();
		$local_repo_root = realpath(dirname(APP_DIR));
		$panel_staging_dir = '/usr/local/rivocp/panel';
		$fork_sql_staging_dir = '/usr/local/rivocp/install-fork-sql';
		if($channel === 'local' && $local_repo_root !== false && is_file($local_repo_root . '/install/install.php')) {
			RivoCPLog::info('Installing RivoCP from local monorepo checkout: ' . $local_repo_root, true);
			$cmd = 'cd ' . escapeshellarg($local_repo_root . '/install') . ' && php -q install.php ' . $ai_argument . ' 2>&1';
			if(is_dir($local_repo_root . '/panel')) {
				$cmd .= ' && mkdir -p ' . escapeshellarg($panel_staging_dir) . ' && cp -a ' . escapeshellarg($local_repo_root . '/panel') . '/. ' . escapeshellarg($panel_staging_dir) . '/';
			}
			if(is_dir($local_repo_root . '/install/sql/fork')) {
				$cmd .= ' && mkdir -p ' . escapeshellarg($fork_sql_staging_dir) . ' && cp -a ' . escapeshellarg($local_repo_root . '/install/sql/fork') . '/. ' . escapeshellarg($fork_sql_staging_dir) . '/';
			}
		} else {
			$repo = getenv('RIVOCP_CORE_REPO') ?: 'RivoCP/rivocp';
			$token = getenv('GITHUB_TOKEN') ?: '';
			$auth_header = ($token !== '') ? ' --header=' . escapeshellarg('Authorization: Bearer ' . $token) : '';
			$tmpdir = '/tmp/rivocp_install_' . bin2hex(random_bytes(8));
			$main_url = 'https://github.com/' . $repo . '/archive/refs/heads/main.tar.gz';
			$ver_url = 'https://github.com/' . $repo . '/releases/latest/download/rivocp_version.txt';

			$stage_extras = ' && if [ -d panel ]; then mkdir -p ' . escapeshellarg($panel_staging_dir) . ' && cp -a panel/. ' . escapeshellarg($panel_staging_dir) . '/; fi'
				. ' && if [ -d install/sql/fork ]; then mkdir -p ' . escapeshellarg($fork_sql_staging_dir) . ' && cp -a install/sql/fork/. ' . escapeshellarg($fork_sql_staging_dir) . '/; fi';

			if($channel === 'dev') {
				$cmd = 'mkdir -m 0700 -p ' . escapeshellarg($tmpdir)
					. ' && cd ' . escapeshellarg($tmpdir)
					. ' && wget -q' . $auth_header . ' -O rivocp.tar.gz ' . escapeshellarg($main_url) . ' >/dev/null 2>&1'
					. ' && tar --strip-components=1 -xzf rivocp.tar.gz'
					. ' && (cd install && php -q install.php ' . $ai_argument . ' 2>&1)'
					. $stage_extras
					. ' ; EXIT_CODE=$?; cd /tmp; rm -rf ' . escapeshellarg($tmpdir) . ' 2>&1; exit $EXIT_CODE';
			} else {
				// Try verified latest GitHub release first; gracefully fall back to main branch if no release tarball exists yet.
				$cmd = 'mkdir -m 0700 -p ' . escapeshellarg($tmpdir)
					. ' && cd ' . escapeshellarg($tmpdir)
					. ' && VER=$(wget -qO-' . $auth_header . ' ' . escapeshellarg($ver_url) . ' 2>/dev/null | tr -d "[:space:]" || true)'
					. ' && if [ -n "$VER" ]; then '
					. 'ARCHIVE="RivoCP-${VER}.tar.gz" '
					. '&& wget -q' . $auth_header . ' -O "$ARCHIVE" "https://github.com/' . $repo . '/releases/download/v${VER}/${ARCHIVE}" >/dev/null 2>&1 '
					. '&& wget -q' . $auth_header . ' -O "${ARCHIVE}.sha256" "https://github.com/' . $repo . '/releases/download/v${VER}/${ARCHIVE}.sha256" >/dev/null 2>&1 '
					. '&& sha256sum -c "${ARCHIVE}.sha256" '
					. '&& tar --strip-components=1 -xzf "$ARCHIVE"; '
					. 'else '
					. 'wget -q' . $auth_header . ' -O rivocp.tar.gz ' . escapeshellarg($main_url) . ' >/dev/null 2>&1 '
					. '&& tar --strip-components=1 -xzf rivocp.tar.gz; '
					. 'fi'
					. ' && (cd install && php -q install.php ' . $ai_argument . ' 2>&1)'
					. $stage_extras
					. ' ; EXIT_CODE=$?; cd /tmp; rm -rf ' . escapeshellarg($tmpdir) . ' 2>&1; exit $EXIT_CODE';
			}
		}
		if(RivoCP::wantsInteractive()) {
			$result = $this->passthru($cmd);
		} else {
			$result = $this->exec($cmd);
		}
		if($result === false) {
			if($autoinstall_file && is_file($autoinstall_file)) {
				unlink($autoinstall_file);
			}
			throw new RivoCPOSException('Command ' . $cmd . ' failed.');
		}

		if($autoinstall_file && is_file($autoinstall_file)) {
			unlink($autoinstall_file);
		}

		if(!is_file('/usr/local/rivocp/server/lib/config.inc.php')) {
			$tail = is_string($result) ? implode("\n", array_slice(explode("\n", trim($result)), -30)) : '(no output)';
			RivoCPLog::error('RivoCP install.php did not create /usr/local/rivocp/server/lib/config.inc.php.', true);
			fwrite(STDERR, "\n--- install.php output (last 30 lines) ---\n" . $tail . "\n------------------------------------------\n");
			throw new RivoCPOSException('RivoCP core install.php did not complete cleanly. See output above.');
		}

		if(RivoCP::shallInstall('web')) {
			RivoCPLog::info('Adding PHP version(s) to RivoCP.', true);

			$server_id = 0;
			$rivocp_config = RivoCPConnector::getLocalConfig();
			if(!$rivocp_config || !isset($rivocp_config['server_id']) || !$rivocp_config['server_id']) {
				throw new RivoCPOSException('Could not read RivoCP settings file.');
			}
			$server_id = $rivocp_config['server_id'];

			foreach($php_versions as $curver) {
				$qry = 'INSERT IGNORE INTO `' . $rivocp_config['db_database'] . '`.`server_php` (`sys_userid`, `sys_groupid`, `sys_perm_user`, `sys_perm_group`, `sys_perm_other`, `server_id`, `client_id`, `name`, `php_fastcgi_binary`, `php_fastcgi_ini_dir`, `php_fpm_init_script`, `php_fpm_ini_dir`, `php_fpm_pool_dir`, `php_fpm_socket_dir`, `php_cli_binary`, `php_jk_section`, `active`, `sortprio`) VALUES (1, 1, \'riud\', \'riud\', \'\', ' . intval($server_id) . ', 0, \'PHP ' . $curver . '\', \'/usr/bin/php-cgi' . $curver . '\', \'/etc/php/' . $curver . '/cgi\', \'/etc/init.d/php' . $curver . '-fpm\', \'/etc/php/' . $curver . '/fpm\', \'/etc/php/' . $curver . '/fpm/pool.d\', \'/run/php\', \'/usr/bin/php' . $curver . '\', \'php' . str_replace('.', '_', $curver) . '\', \'y\', 0)';
				if($server_id == '0' || $server_id == '1') {
					$cmd = 'mysql --defaults-file=/etc/mysql/debian.cnf -e ' . escapeshellarg($qry);
				} else {
					$cmd = 'mysql'
					. ' --host=' . escapeshellarg($rivocp_config['dbmaster_host'])
					. ' --user=' . escapeshellarg($rivocp_config['dbmaster_user'])
					. ' --password=' . escapeshellarg($rivocp_config['dbmaster_password'])
					. ' -e ' . escapeshellarg($qry);
				}

				$result = $this->exec($cmd);
				if($result === false) {
					throw new RivoCPOSException('Command ' . $cmd . ' failed.');
				}
			}
			// Copy the PHP versions from the master database to this database if this is a slave server.
			if($server_id != '0' && $server_id != '1') {
			    $cmd = 'mysqldump'
			        . ' --host=' . escapeshellarg($rivocp_config['dbmaster_host'])
			        . ' --user=' . escapeshellarg($rivocp_config['dbmaster_user'])
			        . ' --password=' . escapeshellarg($rivocp_config['dbmaster_password'])
			        . ' --single-transaction --skip-triggers --no-create-info'
			        . ' --skip-add-locks --skip-comments --compact --replace'
			        . ' ' . escapeshellarg($rivocp_config['db_database']) . ' server_php'
			        . ' --where=' . escapeshellarg('server_id=' . intval($server_id))
			        . ' | '
			        . 'mysql --defaults-file=/etc/mysql/debian.cnf ' . escapeshellarg($rivocp_config['db_database']);

			    $result = $this->exec($cmd);
			    if($result === false) {
			        throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			    }
			}
		}

		// Add PHP-FPM systemd override for RivoCP temp directory (after RivoCP is installed)
		$this->addPhpFpmSystemdOverride($php_versions);
		foreach($php_versions as $curver) {
			$this->restartService('php' . $curver . '-fpm');
		}

		// Configure Roundcube permissions after RivoCP installation
		if(in_array(RivoCP::$WEBSERVER, array(RIVOCP_WEBSERVER_NGINX, RIVOCP_WEBSERVER_HYBRID), true) && file_exists('/etc/roundcube/config.inc.php')) {
			$cmd = 'chown root:rivoapps /etc/roundcube/debian-db.php ; chmod 640 /etc/roundcube/debian-db.php ; chown root:rivoapps /etc/roundcube/config.inc.php ; chmod 640 /etc/roundcube/config.inc.php ; chown -R rivoapps:adm /var/log/roundcube ; chmod -R 750 /var/log/roundcube ; chown -R rivoapps:rivoapps /var/lib/roundcube/temp ; chmod -R 750 /var/lib/roundcube/temp';
			$result = $this->exec($cmd);
			if($result === false) {
				throw new RivoCPOSException('Command ' . $cmd . ' failed.');
			}
		}


		$this->restartService('clamav-daemon');
		if(RivoCP::shallInstall('mail')) {
			if(RivoCP::wantsAmavis()) {
				$this->restartService('amavis');
			} else {
				$this->startService('rspamd');
			}
		}


		// Deploy modern RivoCP Panel v2 (Laravel + Filament 5) and apply fork SQL migrations
		if(RivoCP::wantsPanelV2()) {
			$this->installRivoCPPanel($host_name);
		}

		// Install zero-dependency Go provisioning & monitoring daemon (rivocpd)
		if(RivoCP::wantsGoAgent()) {
			$this->installGoAgent($host_name);
		}

		// Install optional Beszel lightweight Go Monitoring Hub + Agent
		if(RivoCP::wantsBeszel()) {
			$this->installBeszel($host_name);
		}

		RivoCPLog::phase(6, 6, 'Service Health Check & Summary');
		RivoCPLog::info('Checking all services are running.', true);
		$check_services = array(
			'mysql',
			'clamav-daemon',
			'postfix',
		);

		if(RivoCP::shallInstall('local-dns')) {
			if(RivoCP::wantsUnbound()) {
				$check_services[] = 'unbound';
			} else {
				$check_services[] = 'bind9';
			}
		}
		if(RivoCP::shallInstall('web')) {
			if(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_APACHE) {
				$check_services[] = 'apache2';
			} elseif(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_NGINX) {
				$check_services[] = 'nginx';
			} elseif(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_CADDY) {
				$check_services[] = 'caddy';
			} elseif(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_HYBRID) {
				$check_services[] = 'nginx';
				$check_services[] = 'apache2';
			}
		}
		if(RivoCP::wantsGoAgent()) {
			$check_services[] = 'rivocpd';
		}
		if(RivoCP::wantsBeszel()) {
			$check_services[] = 'beszel-hub';
		}
		if(RivoCP::getIDSMode() === 'crowdsec') {
			$check_services[] = 'crowdsec';
		} elseif(RivoCP::getIDSMode() === 'fail2ban') {
			$check_services[] = 'fail2ban';
		}
		if(RivoCP::shallInstall('ftp')) {
			$check_services[] = 'pureftpd';
		}
		if(RivoCP::shallInstall('mail')) {
			if(!RivoCP::wantsAmavis()) {
				$check_services[] = 'rspamd';
				$check_services[] = 'redis-server';
			} else {
				$check_services[] = 'amavis';
			}
			$check_services[] = 'dovecot';
		}
		if(RivoCP::wantsMonit()) {
			// Start Monit service
			$this->startService('monit');
			$check_services[] = 'monit';
		}

		foreach($check_services as $service) {
			$status = $this->isServiceRunning($service);
			RivoCPLog::info($service . ': ' . ($status ? '<green>OK</green>' : '<lightred>FAILED</lightred>'), true);
			if(!$status) {
				RivoCPLog::warn($service . ' seems not to be running!', true);
			}
		}


		print PXBashColor::getString("\n<lightgreen><bold>╔══════════════════════════════════════════════════════════════╗</bold></lightgreen>\n");
		print PXBashColor::getString("<lightgreen><bold>║                 RivoCP Installation Complete                 ║</bold></lightgreen>\n");
		print PXBashColor::getString("<lightgreen><bold>╚══════════════════════════════════════════════════════════════╝</bold></lightgreen>\n");

		if(RivoCP::shallInstall('web') && !RivoCP::wantsInteractive()) {
			RivoCPLog::info('Panel URL          : https://' . $host_name . ':8080', true);
			RivoCPLog::info('Your RivoCP admin password is: ' . $rivocp_admin_pw, true);
		}
		RivoCPLog::info('Your MySQL root password is: ' . $mysql_root_pw, true);
		if(RivoCP::getWebmailClient() !== 'none') {
			RivoCPLog::info('Webmail URL        : https://' . $host_name . '/webmail (' . RivoCP::getWebmailClient() . ')', true);
		}
		if(RivoCP::wantsBeszel()) {
			RivoCPLog::info('Beszel Monitoring  : http://' . $host_name . ':8090', true);
		}
		if(RivoCP::wantsMonit() && $monit_password != '') {
			RivoCPLog::info('Your Monit password is: ' . $monit_password, true);
		}

		return true;
	}

	/**
	 * Install SnappyMail (https://github.com/the-djmaze/snappymail) as fast, modern webmail at /webmail
	 * with pre-configured local IMAP/SMTP/Sieve settings and hardened data/ directory protection.
	 */
	protected function installSnappyMail($host_name) {
		RivoCPLog::info('Installing SnappyMail modern webmail (/webmail).', true);

		$install_dir = '/var/lib/snappymail';
		$data_dir = $install_dir . '/data';
		if(!is_dir($install_dir)) {
			mkdir($install_dir, 0755, true);
		}

		$cmd = 'curl -fsSL https://snappymail.eu/repository/latest.tar.gz | tar -xz -C ' . escapeshellarg($install_dir) . ' 2>&1';
		if($this->exec($cmd) === false || !is_file($install_dir . '/index.php')) {
			RivoCPLog::warn('Failed to download SnappyMail archive. Skipping SnappyMail.', true);
			return;
		}

		// Pre-configure default local IMAP/SMTP/ManageSieve domain profile
		$domains_dir = $data_dir . '/_data_/_default_/domains';
		if(!is_dir($domains_dir)) {
			mkdir($domains_dir, 0750, true);
		}
		$default_domain_cfg = json_encode(array(
			'IMAP' => array('host' => '127.0.0.1', 'port' => 143, 'type' => 2, 'shortLogin' => false),
			'SMTP' => array('host' => '127.0.0.1', 'port' => 587, 'type' => 2, 'shortLogin' => false, 'useAuth' => true),
			'Sieve' => array('host' => '127.0.0.1', 'port' => 4190, 'type' => 2, 'enabled' => true),
		), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
		file_put_contents($domains_dir . '/default.json', $default_domain_cfg);

		$this->exec('chown -R www-data:www-data ' . escapeshellarg($install_dir) . ' && chmod 0750 ' . escapeshellarg($data_dir));

		// Deploy HMAC-SHA256 SSO bridge for 1-click RivoCP Panel -> SnappyMail login
		if(!is_dir('/etc/rivocpd')) {
			mkdir('/etc/rivocpd', 0751, true);
		}
		@chmod('/etc/rivocpd', 0751);
		$sso_key_file = '/etc/rivocpd/snappymail-sso.key';
		if(!is_file($sso_key_file)) {
			file_put_contents($sso_key_file, bin2hex(random_bytes(32)));
			chmod($sso_key_file, 0640);
			$this->exec('chown root:www-data ' . escapeshellarg($sso_key_file));
		}
		$bridge = "<?php\n"
			. "// Managed by RivoCP AutoInstaller — HMAC-SHA256 SnappyMail SSO Bridge\n"
			. "\$secret = trim((string) @file_get_contents('/etc/rivocpd/snappymail-sso.key'));\n"
			. "\$raw = (string) (\$_GET['rivocp_sso'] ?? '');\n"
			. "\$sig = (string) (\$_GET['sig'] ?? '');\n"
			. "if (\$secret === '' || \$raw === '' || !hash_equals(hash_hmac('sha256', \$raw, \$secret), \$sig)) { http_response_code(403); exit('Invalid SSO signature'); }\n"
			. "\$data = json_decode((string) base64_decode(strtr(\$raw, '-_', '+/'), true), true);\n"
			. "if (!is_array(\$data) || (int) (\$data['exp'] ?? 0) < time() || empty(\$data['email'])) { http_response_code(403); exit('Expired SSO token'); }\n"
			. "header('Location: ./?sso=' . rawurlencode((string) \$data['email']));\n";
		file_put_contents($install_dir . '/rivocp-sso.php', $bridge);
		chmod($install_dir . '/rivocp-sso.php', 0644);

		// Apache2 alias configuration
		if(is_dir('/etc/apache2/conf-available')) {
			$apache_conf = "# Managed by RivoCP AutoInstaller — SnappyMail\n"
				. "Alias /webmail /var/lib/snappymail\n\n"
				. "<Directory /var/lib/snappymail>\n"
				. "    Options -Indexes +FollowSymLinks\n"
				. "    AllowOverride All\n"
				. "    Require all granted\n"
				. "</Directory>\n\n"
				. "<Directory /var/lib/snappymail/data>\n"
				. "    Require all denied\n"
				. "</Directory>\n";
			file_put_contents('/etc/apache2/conf-available/snappymail.conf', $apache_conf);
			$this->exec('a2enconf snappymail >/dev/null 2>&1 || true');
		}

		// NGINX snippet configuration
		if(is_dir('/etc/nginx')) {
			if(!is_dir('/etc/nginx/snippets')) {
				mkdir('/etc/nginx/snippets', 0755, true);
			}
			$php_sock = '/run/php/php-fpm.sock';
			$socks = glob('/run/php/php*-fpm.sock');
			if(is_array($socks) && !empty($socks)) {
				rsort($socks);
				foreach($socks as $cand) {
					if(preg_match('/php([0-9.]+)-fpm\.sock$/', $cand, $m) && is_file('/etc/php/' . $m[1] . '/fpm/pool.d/www.conf')) {
						$php_sock = $cand;
						break;
					}
				}
				if($php_sock === '/run/php/php-fpm.sock') {
					$php_sock = $socks[0];
				}
			}
			$nginx_conf = "# Managed by RivoCP AutoInstaller — SnappyMail\n"
				. "location ^~ /webmail/data {\n"
				. "    deny all;\n"
				. "    return 403;\n"
				. "}\n\n"
				. "location /webmail {\n"
				. "    alias /var/lib/snappymail;\n"
				. "    index index.php;\n"
				. "    location ~ \\.php$ {\n"
				. "        include fastcgi_params;\n"
				. "        fastcgi_param SCRIPT_FILENAME \$request_filename;\n"
				. "        fastcgi_pass unix:" . $php_sock . ";\n"
				. "    }\n"
				. "}\n";
			file_put_contents('/etc/nginx/snippets/snappymail.conf', $nginx_conf);
			if(is_file('/etc/nginx/sites-available/default')) {
				$def_vhost = file_get_contents('/etc/nginx/sites-available/default');
				if($def_vhost !== false && strpos($def_vhost, 'snippets/snappymail.conf') === false) {
					if(preg_match('/^\s*server_name\s+[^;]+;/m', $def_vhost)) {
						$def_vhost = preg_replace('/^(\s*server_name\s+[^;]+;)/m', "$1\n\tinclude snippets/snappymail.conf;", $def_vhost, 1);
						file_put_contents('/etc/nginx/sites-available/default', $def_vhost);
					}
				}
			}
		}

		RivoCPLog::info('SnappyMail webmail configured at https://' . $host_name . '/webmail', true);
	}

	/**
	 * Install Beszel lightweight Go Monitoring Hub (port 8090) + Agent (port 45876) as modern Monit replacement.
	 */
	protected function installBeszel($host_name) {
		$arch = self::getOSArchitecture();
		RivoCPLog::info('Installing Beszel Monitoring Hub (port 8090) for linux/' . $arch . '.', true);

		$hub_dir = '/opt/beszel';
		if(!is_dir($hub_dir)) {
			mkdir($hub_dir, 0750, true);
		}

		$hub_url = 'https://github.com/henrygd/beszel/releases/latest/download/beszel_linux_' . $arch . '.tar.gz';
		$cmd = 'curl -fsSL ' . escapeshellarg($hub_url) . ' | tar -xz -C ' . escapeshellarg($hub_dir) . ' beszel'
			. ' && chmod 0755 ' . escapeshellarg($hub_dir . '/beszel');
		if($this->exec($cmd) === false || !is_file($hub_dir . '/beszel')) {
			RivoCPLog::warn('Failed to download Beszel Hub binary. Skipping Beszel installation.', true);
			return;
		}

		// Provision Beszel sync superuser and disable public user registration (RivoCP-only accounts)
		if(!is_dir('/etc/rivocpd')) {
			mkdir('/etc/rivocpd', 0751, true);
		}
		@chmod('/etc/rivocpd', 0751);
		$su_file = '/etc/rivocpd/beszel-superuser.json';
		$su_email = 'rivocp-sync@' . $host_name;
		$su_pass = '';
		if(is_file($su_file)) {
			$existing_su = json_decode((string) @file_get_contents($su_file), true);
			if(is_array($existing_su) && !empty($existing_su['password'])) {
				$su_pass = (string) $existing_su['password'];
			}
		}
		if($su_pass === '') {
			$su_pass = 'Rv!' . bin2hex(random_bytes(16));
			file_put_contents($su_file, json_encode(array('email' => $su_email, 'password' => $su_pass), JSON_PRETTY_PRINT) . "\n");
			chmod($su_file, 0640);
			$panel_grp = ($this->exec('getent group rivocp >/dev/null 2>&1') !== false) ? 'rivocp' : 'www-data';
			$this->exec('chown root:' . escapeshellarg($panel_grp) . ' ' . escapeshellarg($su_file) . ' 2>/dev/null || true');
		}

		$unit = "[Unit]\n"
			. "Description=Beszel Monitoring Hub\n"
			. "After=network-online.target\n"
			. "Wants=network-online.target\n\n"
			. "[Service]\n"
			. "Type=simple\n"
			. "WorkingDirectory=/opt/beszel\n"
			. "Environment=\"USER_CREATION=false\"\n"
			. "ExecStart=/opt/beszel/beszel serve --http 127.0.0.1:8091\n"
			. "Restart=always\n"
			. "RestartSec=5\n"
			. "MemoryMax=256M\n"
			. "PrivateTmp=true\n\n"
			. "[Install]\n"
			. "WantedBy=multi-user.target\n";
		file_put_contents('/etc/systemd/system/beszel-hub.service', $unit);
		chmod('/etc/systemd/system/beszel-hub.service', 0644);

		// Deploy zero-login PocketBase SSO bridge for embedded RivoCP iframe (:8090 -> 127.0.0.1:8091)
		if(!is_dir('/var/www/rivocp-beszel-sso')) {
			mkdir('/var/www/rivocp-beszel-sso', 0755, true);
		}
		file_put_contents('/var/www/rivocp-beszel-sso/rivocp-sso.html',
			"<!doctype html><html lang=\"en\"><head><meta charset=\"utf-8\"><title>RivoCP Beszel SSO</title></head><body><script>\n"
			. "try{const h=location.hash||'';if(h.startsWith('#pb=')){const b=h.slice(4).replace(/-/g,'+').replace(/_/g,'/');const p=b.length%4?'='.repeat(4-(b.length%4)):'';const j=atob(b+p);const o=JSON.parse(j);if(o&&o.token){localStorage.setItem('pocketbase_auth',j);}}}catch(e){}\n"
			. "location.replace('/');\n</script></body></html>\n"
		);
		chmod('/var/www/rivocp-beszel-sso/rivocp-sso.html', 0644);

		if(is_dir('/etc/nginx/sites-available') && is_file('/usr/local/rivocp/interface/ssl/rivoserver.crt')) {
			$beszelVhost = "server {\n"
				. "    listen 8090 ssl;\n"
				. "    listen [::]:8090 ssl ipv6only=on;\n"
				. "    http2 on;\n"
				. "    ssl_protocols TLSv1.2 TLSv1.3;\n"
				. "    ssl_certificate /usr/local/rivocp/interface/ssl/rivoserver.crt;\n"
				. "    ssl_certificate_key /usr/local/rivocp/interface/ssl/rivoserver.key;\n"
				. "    error_page 497 https://\$host:8090\$request_uri;\n"
				. "    server_name _;\n"
				. "    location = /rivocp-sso.html {\n"
				. "        alias /var/www/rivocp-beszel-sso/rivocp-sso.html;\n"
				. "        add_header Cache-Control \"no-store\";\n"
				. "        add_header Content-Security-Policy \"frame-ancestors https://{$host_name}:8080 'self';\" always;\n"
				. "    }\n"
				. "    location / {\n"
				. "        proxy_pass http://127.0.0.1:8091;\n"
				. "        proxy_http_version 1.1;\n"
				. "        proxy_set_header Upgrade \$http_upgrade;\n"
				. "        proxy_set_header Connection \"upgrade\";\n"
				. "        proxy_set_header Host \$host;\n"
				. "        proxy_set_header X-Real-IP \$remote_addr;\n"
				. "        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;\n"
				. "        proxy_set_header X-Forwarded-Proto \$scheme;\n"
				. "        proxy_read_timeout 3600s;\n"
				. "        proxy_hide_header X-Frame-Options;\n"
				. "        proxy_hide_header Content-Security-Policy;\n"
				. "        add_header Content-Security-Policy \"frame-ancestors https://{$host_name}:8080 'self';\" always;\n"
				. "    }\n"
				. "}\n";
			file_put_contents('/etc/nginx/sites-available/beszel.vhost', $beszelVhost);
			@symlink('/etc/nginx/sites-available/beszel.vhost', '/etc/nginx/sites-enabled/001-beszel.vhost');
			$this->exec('nginx -t >/dev/null 2>&1 && systemctl reload nginx >/dev/null 2>&1 || true');
		}

		// Install local beszel-agent binary for live host CPU/RAM/Disk/Service telemetry
		$agent_url = 'https://github.com/henrygd/beszel/releases/latest/download/beszel-agent_linux_' . $arch . '.tar.gz';
		$this->exec('curl -fsSL ' . escapeshellarg($agent_url) . ' | tar -xz -C /usr/local/bin beszel-agent && chmod 0755 /usr/local/bin/beszel-agent >/dev/null 2>&1 || true');

		$this->exec('systemctl daemon-reload && systemctl enable --now beszel-hub.service 2>&1');
		$this->exec('sleep 2 && /opt/beszel/beszel --dir /opt/beszel/beszel_data superuser upsert ' . escapeshellarg($su_email) . ' ' . escapeshellarg($su_pass) . ' >/dev/null 2>&1 || true');

		// Configure & start local beszel-agent.service on 127.0.0.1:45876 using Beszel Hub's Ed25519 public key
		if(is_file('/usr/local/bin/beszel-agent') && is_file('/opt/beszel/beszel_data/id_ed25519')) {
			$pub_key = trim((string) @shell_exec('ssh-keygen -y -f /opt/beszel/beszel_data/id_ed25519 2>/dev/null'));
			if($pub_key !== '') {
				$agent_unit = "[Unit]\n"
					. "Description=Beszel Monitoring Agent (local RivoCP node)\n"
					. "After=network-online.target beszel-hub.service\n"
					. "Wants=network-online.target\n\n"
					. "[Service]\n"
					. "Type=simple\n"
					. "ExecStart=/usr/local/bin/beszel-agent\n"
					. "Environment=\"LISTEN=127.0.0.1:45876\"\n"
					. "Environment=\"KEY=" . $pub_key . "\"\n"
					. "Restart=always\n"
					. "RestartSec=5\n\n"
					. "[Install]\n"
					. "WantedBy=multi-user.target\n";
				file_put_contents('/etc/systemd/system/beszel-agent.service', $agent_unit);
				chmod('/etc/systemd/system/beszel-agent.service', 0644);
				$this->exec('systemctl daemon-reload && systemctl enable --now beszel-agent.service >/dev/null 2>&1 || true');
			}
		}

		// Sync active RivoCP admins into Beszel, lock public registration, and register local host as a Beszel system
		if(is_file('/usr/local/rivocp/panel/artisan')) {
			$this->exec('cd /usr/local/rivocp/panel && sudo -u rivocp php -r ' . escapeshellarg('require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $s = App\Models\IntegratedService::forService("beszel"); if ($s) { app(App\Services\BeszelUserSyncService::class)->sync($s, true, true); } $creds = json_decode((string) @file_get_contents("/etc/rivocpd/beszel-superuser.json"), true); if (is_array($creds) && !empty($creds["email"])) { $tok = Illuminate\Support\Facades\Http::timeout(5)->acceptJson()->post("http://127.0.0.1:8091/api/collections/_superusers/auth-with-password", ["identity"=>$creds["email"],"password"=>$creds["password"]])->json("token"); if ($tok) { $u = Illuminate\Support\Facades\Http::timeout(5)->withToken($tok)->get("http://127.0.0.1:8091/api/collections/users/records")->json("items", []); $uids = array_values(array_filter(array_map(fn($x)=>$x["id"]??null, $u))); $sys = Illuminate\Support\Facades\Http::timeout(5)->withToken($tok)->get("http://127.0.0.1:8091/api/collections/systems/records")->json("items", []); if (count($sys) === 0) { Illuminate\Support\Facades\Http::timeout(5)->withToken($tok)->post("http://127.0.0.1:8091/api/collections/systems/records", ["name"=>gethostname() ?: "localhost", "host"=>"127.0.0.1", "port"=>"45876", "users"=>$uids]); } } }') . ' >/dev/null 2>&1 || true');
		}
		RivoCPLog::info('Beszel Monitoring Hub & local Agent ready at https://' . $host_name . ':8090 (TLS + Zero-Login SSO + RivoCP-only users)', true);
	}

	/**
	 * Install CrowdSec IDS + nftables firewall bouncer and register collections for active services.
	 */
	protected function installCrowdSec() {
		RivoCPLog::info('Installing CrowdSec IDS & nftables firewall bouncer.', true);
		$repoCmd = 'curl -fsSL https://install.crowdsec.net | bash >/dev/null 2>&1';
		$this->exec($repoCmd);

		if($this->installPackages(array('crowdsec', 'crowdsec-firewall-bouncer-nftables')) === false) {
			RivoCPLog::warn('CrowdSec package install failed (apt repo may not support this OS yet). Skipping CrowdSec.', true);
			return;
		}

		$collections = array('crowdsecurity/linux', 'crowdsecurity/sshd');
		if(RivoCP::shallInstall('web')) {
			if(in_array(RivoCP::$WEBSERVER, array(RIVOCP_WEBSERVER_NGINX, RIVOCP_WEBSERVER_HYBRID), true)) {
				$collections[] = 'crowdsecurity/nginx';
			}
			if(in_array(RivoCP::$WEBSERVER, array(RIVOCP_WEBSERVER_APACHE, RIVOCP_WEBSERVER_HYBRID), true)) {
				$collections[] = 'crowdsecurity/apache2';
			}
			if(RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_CADDY) {
				$collections[] = 'crowdsecurity/caddy';
			}
		}
		if(RivoCP::shallInstall('mail')) {
			$collections[] = 'crowdsecurity/postfix';
			$collections[] = 'crowdsecurity/dovecot';
		}

		// Move CrowdSec LAPI off port 8080 (reserved for RivoCP Panel) to 127.0.0.1:8085
		foreach(array(
			'/etc/crowdsec/config.yaml',
			'/etc/crowdsec/local_api_credentials.yaml',
			'/etc/crowdsec/bouncers/crowdsec-firewall-bouncer.yaml'
		) as $cs_file) {
			if(is_file($cs_file)) {
				$cs_cfg = file_get_contents($cs_file);
				if($cs_cfg !== false && strpos($cs_cfg, '127.0.0.1:8080') !== false) {
					file_put_contents($cs_file, str_replace('127.0.0.1:8080', '127.0.0.1:8085', $cs_cfg));
				}
			}
		}

		$this->exec('cscli collections install ' . implode(' ', array_map('escapeshellarg', $collections)) . ' >/dev/null 2>&1 || true');
		$this->exec('systemctl enable crowdsec >/dev/null 2>&1 && systemctl restart crowdsec >/dev/null 2>&1 || true');
		$this->exec('systemctl enable crowdsec-firewall-bouncer >/dev/null 2>&1 && systemctl restart crowdsec-firewall-bouncer >/dev/null 2>&1 || true');
		RivoCPLog::info('CrowdSec IDS & firewall bouncer configured (LAPI on 127.0.0.1:8085).', true);
	}

	/**
	 * Apply RivoCP fork SQL migrations and bootstrap the modern Laravel / Filament 5 Panel v2.
	 */
	protected function installRivoCPPanel($host_name) {
		$panel_dir = '/usr/local/rivocp/panel';
		$fork_sql_dir = '/usr/local/rivocp/install-fork-sql';
		$rivocp_config = RivoCPConnector::getLocalConfig();
		$db_name = ($rivocp_config && !empty($rivocp_config['db_database'])) ? $rivocp_config['db_database'] : 'dbrivocp';
		$db_user = ($rivocp_config && !empty($rivocp_config['db_user'])) ? $rivocp_config['db_user'] : 'rivocp';
		$db_pass = ($rivocp_config && !empty($rivocp_config['db_password'])) ? $rivocp_config['db_password'] : '';

		if(is_dir($fork_sql_dir)) {
			RivoCPLog::info('Applying RivoCP fork SQL migrations to ' . $db_name . '.', true);
			$files = glob($fork_sql_dir . '/*.sql');
			if(is_array($files)) {
				sort($files);
				foreach($files as $sql_file) {
					$this->exec('mysql --defaults-file=/etc/mysql/debian.cnf ' . escapeshellarg($db_name) . ' < ' . escapeshellarg($sql_file) . ' 2>&1');
				}
			}
		}

		if(!is_file($panel_dir . '/artisan')) {
			RivoCPLog::warn('RivoCP Panel v2 files not found in ' . $panel_dir . ' (skipping).', true);
			return;
		}

		RivoCPLog::info('Bootstrapping RivoCP Panel v2 (Laravel + Filament 5) in ' . $panel_dir . '.', true);

		// Ensure Composer is installed
		if($this->exec('command -v composer >/dev/null 2>&1') === false) {
			$this->exec('curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php && php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer && rm -f /tmp/composer-setup.php 2>&1');
		}

		$env_file = $panel_dir . '/.env';
		if(!is_file($env_file) && is_file($panel_dir . '/.env.example')) {
			$env_content = file_get_contents($panel_dir . '/.env.example');
			$env_content = preg_replace('/^#?\s*APP_NAME=.*$/m', 'APP_NAME="RivoCP"', $env_content);
			$env_content = preg_replace('/^#?\s*APP_ENV=.*$/m', 'APP_ENV=production', $env_content);
			$env_content = preg_replace('/^#?\s*APP_DEBUG=.*$/m', 'APP_DEBUG=false', $env_content);
			$env_content = preg_replace('/^#?\s*APP_URL=.*$/m', 'APP_URL=https://' . $host_name . ':8080', $env_content);
			$env_content = preg_replace('/^#?\s*DB_CONNECTION=.*$/m', 'DB_CONNECTION=mariadb', $env_content);
			$env_content = preg_replace('/^#?\s*DB_HOST=.*$/m', 'DB_HOST=127.0.0.1', $env_content);
			$env_content = preg_replace('/^#?\s*DB_PORT=.*$/m', 'DB_PORT=3306', $env_content);
			$env_content = preg_replace('/^#?\s*DB_DATABASE=.*$/m', 'DB_DATABASE=' . $db_name, $env_content);
			$env_content = preg_replace('/^#?\s*DB_USERNAME=.*$/m', 'DB_USERNAME=' . $db_user, $env_content);
			$env_content = preg_replace('/^#?\s*DB_PASSWORD=.*$/m', 'DB_PASSWORD="' . str_replace('"', '\\"', $db_pass) . '"', $env_content);
			$env_content = preg_replace('/^#?\s*SESSION_DRIVER=.*$/m', 'SESSION_DRIVER=file', $env_content);
			$env_content = preg_replace('/^#?\s*CACHE_STORE=.*$/m', 'CACHE_STORE=file', $env_content);
			$env_content = preg_replace('/^#?\s*QUEUE_CONNECTION=.*$/m', 'QUEUE_CONNECTION=sync', $env_content);
			file_put_contents($env_file, $env_content);
			chmod($env_file, 0640);
		}

		$panel_owner = ($this->exec('id rivocp >/dev/null 2>&1') !== false) ? 'rivocp:rivocp' : 'www-data:www-data';
		$cmd = 'cd ' . escapeshellarg($panel_dir)
			. ' && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction 2>&1'
			. ' && php artisan key:generate --force --no-interaction 2>&1'
			. ' && php artisan storage:link --no-interaction 2>&1 || true'
			. ' && php artisan filament:assets --no-interaction 2>&1 || true'
			. ' && php artisan rivocp:patches:apply --no-interaction 2>&1 || true'
			. ' && php artisan filament:optimize --no-interaction 2>&1 || true'
			. ' && chown -R ' . escapeshellarg($panel_owner) . ' ' . escapeshellarg($panel_dir . '/storage') . ' ' . escapeshellarg($panel_dir . '/bootstrap/cache')
			. ' && chown ' . escapeshellarg($panel_owner) . ' ' . escapeshellarg($env_file) . ' && chmod 0640 ' . escapeshellarg($env_file);
		$this->exec($cmd);

		// Grant rivocp read access to /var/vmail, /var/log/mail.log, journald, Postfix mailq, and read-only UFW status
		$this->exec('usermod -aG vmail,adm,systemd-journal rivocp 2>/dev/null || true');
		$this->exec('if [ -d /var/vmail ]; then chmod -R g+rX /var/vmail 2>/dev/null || true; fi');
		$this->exec('if command -v postconf >/dev/null 2>&1; then postconf -e "authorized_mailq_users = root, rivocp" && systemctl reload postfix 2>/dev/null || true; fi');
		if(is_dir('/etc/sudoers.d') && is_file('/usr/sbin/ufw')) {
			@file_put_contents('/etc/sudoers.d/rivocp-ufw-status', "rivocp ALL=(root) NOPASSWD: /usr/sbin/ufw status numbered\n");
			@chmod('/etc/sudoers.d/rivocp-ufw-status', 0440);
		}
		// Fix Ubuntu 26.04 duplicate cloud-init-base logrotate conflict if present
		$this->exec('if [ -f /etc/logrotate.d/cloud-init ] && [ -f /etc/logrotate.d/cloud-init-base ]; then rm -f /etc/logrotate.d/cloud-init-base; fi');
		// Initialize Spatie Laravel Health & register Laravel scheduler cron
		$this->exec('cd ' . escapeshellarg($panel_dir) . ' && sudo -u rivocp php artisan health:check >/dev/null 2>&1 || true');
		// Provision panel-readable CrowdSec LAPI watcher credentials so the native CrowdSec (IPS) dashboard works out of the box
		$this->exec('if command -v cscli >/dev/null 2>&1; then mkdir -p /etc/rivocpd && CS_PASS=$(openssl rand -hex 20) && cscli machines add rivocp-panel --password "$CS_PASS" --force -f /etc/rivocpd/crowdsec-panel.yaml >/dev/null 2>&1 && sed -i "s|http://127\\.0\\.0\\.1:8080|http://127.0.0.1:8085|g" /etc/rivocpd/crowdsec-panel.yaml && chown root:rivocp /etc/rivocpd/crowdsec-panel.yaml && chmod 0640 /etc/rivocpd/crowdsec-panel.yaml; fi || true');
		@file_put_contents('/etc/cron.d/rivocp-scheduler', "* * * * * rivocp /usr/bin/php /usr/local/rivocp/panel/artisan schedule:run >/dev/null 2>&1\n");
		@chmod('/etc/cron.d/rivocp-scheduler', 0644);

		// Point Panel :8080 vhost to Laravel + Filament 5 Panel v2 (/usr/local/rivocp/panel/public)
		if(is_file($panel_dir . '/vendor/autoload.php') && is_file('/etc/nginx/sites-available/rivocp.vhost')) {
			// Disable stock nginx.org default.conf so 999-acme.vhost handles port-80 HTTP-01 challenges
			if(is_file('/etc/nginx/conf.d/default.conf')) {
				@rename('/etc/nginx/conf.d/default.conf', '/etc/nginx/conf.d/default.conf.disabled');
			}
			$existing = (string) @file_get_contents('/etc/nginx/sites-available/rivocp.vhost');
			$fpm_sock = 'unix:/var/lib/php8.4-fpm/rivocp.sock';
			if(preg_match('/fastcgi_pass\s+(unix:[^;]+);/', $existing, $m)) {
				$fpm_sock = $m[1];
			} else {
				$socks = glob('/var/lib/php*-fpm/rivocp.sock');
				if(is_array($socks) && !empty($socks)) {
					rsort($socks);
					$fpm_sock = 'unix:' . $socks[0];
				}
			}
			$nginx_panel_vhost = "# Managed by RivoCP AutoInstaller — RivoCP Panel v2 (Laravel + Filament 5)\n"
				. "server {\n"
				. "    listen 8080 ssl;\n"
				. "    listen [::]:8080 ssl ipv6only=on;\n"
				. "    http2 on;\n\n"
				. "    ssl_protocols TLSv1.2 TLSv1.3;\n"
				. "    ssl_certificate /usr/local/rivocp/interface/ssl/rivoserver.crt;\n"
				. "    ssl_certificate_key /usr/local/rivocp/interface/ssl/rivoserver.key;\n"
				. "    ssl_prefer_server_ciphers on;\n\n"
				. "    error_page 497 https://\$host:8080\$request_uri;\n\n"
				. "    server_name _;\n"
				. "    root /usr/local/rivocp/panel/public;\n"
				. "    index index.php index.html;\n\n"
				. "    client_max_body_size 64M;\n\n"
				. "    add_header X-Content-Type-Options nosniff always;\n"
				. "    add_header X-Frame-Options SAMEORIGIN always;\n"
				. "    add_header Referrer-Policy strict-origin-when-cross-origin always;\n"
				. "    add_header Strict-Transport-Security \"max-age=15768000\" always;\n\n"
				. "    location /_terminal/ws {\n"
				. "        proxy_pass http://127.0.0.1:8095;\n"
				. "        proxy_http_version 1.1;\n"
				. "        proxy_set_header Upgrade \$http_upgrade;\n"
				. "        proxy_set_header Connection \"upgrade\";\n"
				. "        proxy_set_header Host \$host;\n"
				. "        proxy_set_header X-Real-IP \$remote_addr;\n"
				. "        proxy_read_timeout 3600s;\n"
				. "        proxy_send_timeout 3600s;\n"
				. "    }\n\n"
				. "    location / {\n"
				. "        try_files \$uri \$uri/ /index.php?\$query_string;\n"
				. "    }\n\n"
				. "    location ~ \\.php$ {\n"
				. "        try_files \$uri =404;\n"
				. "        include /etc/nginx/fastcgi_params;\n"
				. "        fastcgi_pass " . $fpm_sock . ";\n"
				. "        fastcgi_index index.php;\n"
				. "        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;\n"
				. "        fastcgi_param DOCUMENT_ROOT \$realpath_root;\n"
				. "        fastcgi_param HTTP_PROXY \"\";\n"
				. "        fastcgi_buffer_size 128k;\n"
				. "        fastcgi_buffers 256 4k;\n"
				. "        fastcgi_busy_buffers_size 256k;\n"
				. "        fastcgi_read_timeout 1200;\n"
				. "    }\n\n"
				. "    location ~ /\\.(?!well-known).* {\n"
				. "        deny all;\n"
				. "    }\n"
				. "}\n";
			file_put_contents('/etc/nginx/sites-available/rivocp.vhost', $nginx_panel_vhost);
			$this->exec('nginx -t >/dev/null 2>&1 && systemctl restart nginx >/dev/null 2>&1 || true');
		} elseif(is_file($panel_dir . '/vendor/autoload.php') && RivoCP::$WEBSERVER === RIVOCP_WEBSERVER_CADDY) {
			$caddy_fpm = preg_replace('/^unix:/', '', (string) $fpm_sock);
			$caddy_panel = "# Managed by RivoCP AutoInstaller — Panel v2 (:8080), /webmail & /phpmyadmin\n"
				. "https://" . $host_name . ":8080 {\n"
				. "\ttls /usr/local/rivocp/interface/ssl/rivoserver.crt /usr/local/rivocp/interface/ssl/rivoserver.key\n"
				. "\tencode zstd gzip\n\n"
				. "\theader {\n"
				. "\t\tX-Content-Type-Options \"nosniff\"\n"
				. "\t\tX-Frame-Options \"SAMEORIGIN\"\n"
				. "\t\tReferrer-Policy \"strict-origin-when-cross-origin\"\n"
				. "\t\t-Server\n"
				. "\t}\n\n"
				. "\thandle /_terminal/ws* {\n"
				. "\t\treverse_proxy 127.0.0.1:8095\n"
				. "\t}\n\n"
				. "\thandle_path /phpmyadmin* {\n"
				. "\t\troot * /usr/share/phpmyadmin\n"
				. "\t\tphp_fastcgi unix/" . $caddy_fpm . "\n"
				. "\t\tfile_server\n"
				. "\t}\n\n"
				. "\thandle_path /webmail* {\n"
				. "\t\troot * /var/lib/snappymail\n"
				. "\t\tphp_fastcgi unix/" . $caddy_fpm . "\n"
				. "\t\tfile_server\n"
				. "\t}\n\n"
				. "\thandle {\n"
				. "\t\troot * /usr/local/rivocp/panel/public\n"
				. "\t\tphp_fastcgi unix/" . $caddy_fpm . "\n"
				. "\t\tfile_server\n"
				. "\t}\n"
				. "}\n";
			@mkdir('/etc/caddy/sites-available', 0755, true);
			@mkdir('/etc/caddy/sites-enabled', 0755, true);
			file_put_contents('/etc/caddy/sites-available/000-rivocp-panel.caddy', $caddy_panel);
			@unlink('/etc/caddy/sites-enabled/000-rivocp-panel.caddy');
			@symlink('/etc/caddy/sites-available/000-rivocp-panel.caddy', '/etc/caddy/sites-enabled/000-rivocp-panel.caddy');
			$this->exec('caddy validate --config /etc/caddy/Caddyfile >/dev/null 2>&1 && systemctl reload caddy >/dev/null 2>&1 || true');
		} elseif(is_file($panel_dir . '/vendor/autoload.php') && is_file('/etc/apache2/sites-available/rivocp.vhost')) {
			$apache_vhost = (string) @file_get_contents('/etc/apache2/sites-available/rivocp.vhost');
			if($apache_vhost !== '' && strpos($apache_vhost, '/usr/local/rivocp/interface/web') !== false) {
				$apache_vhost = str_replace('/usr/local/rivocp/interface/web', '/usr/local/rivocp/panel/public', $apache_vhost);
				file_put_contents('/etc/apache2/sites-available/rivocp.vhost', $apache_vhost);
				$this->exec('a2enmod rewrite >/dev/null 2>&1 && systemctl reload apache2 >/dev/null 2>&1 || true');
			}
		}

		// Open UDP 443 for HTTP/3 QUIC on NGINX, Hybrid, and Caddy servers
		if(RivoCP::shallInstall('firewall') && in_array(RivoCP::$WEBSERVER, array(RIVOCP_WEBSERVER_NGINX, RIVOCP_WEBSERVER_HYBRID, RIVOCP_WEBSERVER_CADDY), true)) {
			$this->exec('ufw allow 443/udp comment "HTTP/3 QUIC" >/dev/null 2>&1 || true');
		}

		// Auto-register SnappyMail & Beszel inside RivoCP Panel with encrypted SSO secrets
		$register_script = '';
		if(RivoCP::getWebmailClient() === 'snappymail') {
			$sm_url = 'https://' . $host_name . '/webmail';
			$register_script .= '$s = App\Models\IntegratedService::firstOrNew(["server_id"=>1,"service_key"=>"snappymail"]); '
				. '$s->base_url = ' . var_export($sm_url, true) . '; $s->enabled = "y"; $s->embed_in_panel = "n"; '
				. '$k = trim((string) @file_get_contents("/etc/rivocpd/snappymail-sso.key")); '
				. 'if ($k !== "") { $s->setPlainSecret($k); } $s->save(); ';
		}
		if(RivoCP::wantsBeszel()) {
			$bz_url = 'https://' . $host_name . ':8090';
			$register_script .= '$b = App\Models\IntegratedService::firstOrNew(["server_id"=>1,"service_key"=>"beszel"]); '
				. '$b->base_url = ' . var_export($bz_url, true) . '; $b->enabled = "y"; $b->embed_in_panel = "y"; '
				. 'if (empty($b->sso_secret_encrypted)) { $b->setPlainSecret(bin2hex(random_bytes(32))); } $b->save(); ';
		}
		if($register_script !== '') {
			$this->exec('cd ' . escapeshellarg($panel_dir) . ' && php artisan tinker --execute=' . escapeshellarg($register_script) . ' >/dev/null 2>&1 || true');
		}
	}

	/**
	 * Install the zero-dependency Go provisioning & realtime monitoring daemon (rivocpd)
	 * from RivoCP/agent (prebuilt release binary or source build fallback) + hardened systemd unit.
	 */
	protected function installGoAgent($host_name) {
		$repo = getenv('RIVOCP_AGENT_REPO') ?: 'RivoCP/agent';
		$arch = self::getOSArchitecture();
		$bin_path = '/usr/local/bin/rivocpd';
		$cfg_dir = '/etc/rivocpd';
		$cfg_file = $cfg_dir . '/config.json';
		$unit_file = '/etc/systemd/system/rivocpd.service';

		RivoCPLog::info('Installing RivoCP Go Agent (rivocpd) for linux/' . $arch . '.', true);

		$release_url = 'https://github.com/' . $repo . '/releases/latest/download/rivocpd-linux-' . $arch;
		$downloaded = $this->exec('curl -fsSL -o ' . escapeshellarg($bin_path) . ' ' . escapeshellarg($release_url) . ' 2>&1');

		if($downloaded === false || !is_file($bin_path) || filesize($bin_path) < 100000) {
			@unlink($bin_path);
			RivoCPLog::info('No prebuilt rivocpd release binary found; building rivocpd from ' . $repo . ' (main).', true);
			if($this->exec('command -v go >/dev/null 2>&1') === false) {
				$this->installPackages(array('golang-go'));
			}
			$tmpdir = '/tmp/rivocpd_build_' . bin2hex(random_bytes(8));
			$src_url = 'https://github.com/' . $repo . '/archive/refs/heads/main.tar.gz';
			$build_cmd = 'mkdir -m 0700 -p ' . escapeshellarg($tmpdir)
				. ' && cd ' . escapeshellarg($tmpdir)
				. ' && curl -fsSL -o agent.tar.gz ' . escapeshellarg($src_url)
				. ' && tar --strip-components=1 -xzf agent.tar.gz'
				. ' && CGO_ENABLED=0 go build -trimpath -ldflags="-s -w" -o ' . escapeshellarg($bin_path) . ' ./cmd/rivocpd 2>&1'
				. ' ; RC=$?; cd /tmp; rm -rf ' . escapeshellarg($tmpdir) . '; exit $RC';
			if($this->exec($build_cmd) === false) {
				RivoCPLog::warn('Failed to build rivocpd Go agent (PHP daemon remains available as fallback).', true);
				return;
			}
		}

		chmod($bin_path, 0755);

		$rivocp_config = RivoCPConnector::getLocalConfig();
		$server_id = ($rivocp_config && isset($rivocp_config['server_id'])) ? intval($rivocp_config['server_id']) : 1;

		if(!is_dir($cfg_dir)) {
			mkdir($cfg_dir, 0751, true);
		}
		@chmod($cfg_dir, 0751);

		// Ensure acme.sh is in PATH for rivocpd's native Let's Encrypt renewal cron (skipped when Caddy Auto-HTTPS is used)
		if(RivoCP::$WEBSERVER !== RIVOCP_WEBSERVER_CADDY && is_file('/root/.acme.sh/acme.sh') && !file_exists('/usr/local/bin/acme.sh')) {
			@symlink('/root/.acme.sh/acme.sh', '/usr/local/bin/acme.sh');
		}
		if(is_dir('/usr/local/rivocp/interface')) {
			@chmod('/usr/local/rivocp/interface', 0755);
		}

		// Issue a dedicated Sanctum Bearer token for rivocpd so it immediately polls /api/v1/agent/jobs & pushes telemetry
		$panel_api_token = '';
		if(is_file('/usr/local/rivocp/panel/artisan')) {
			$tok_cmd = 'sudo -u rivocp HOME=/tmp php /usr/local/rivocp/panel/artisan tinker --execute='
				. escapeshellarg('$u = App\Models\RivoUser::where("typ","admin")->first(); if ($u) { $u->tokens()->where("name","rivocpd-node-' . $server_id . '")->delete(); echo $u->createToken("rivocpd-node-' . $server_id . '")->plainTextToken; }')
				. ' 2>/dev/null | tail -n 1';
			$raw_tok = trim((string) shell_exec($tok_cmd));
			if(preg_match('/^\d+\|[A-Za-z0-9]+$/', $raw_tok)) {
				$panel_api_token = $raw_tok;
			}
		}

		if(!is_file($cfg_file)) {
			$agent_cfg = json_encode(array(
				'server_id' => $server_id,
				'node_name' => $host_name,
				'panel_api_url' => 'https://' . $host_name . ':8080/api/v1',
				'panel_api_token' => $panel_api_token,
				'poll_interval' => '3s',
				'monitor_interval' => '30s',
				'dry_run' => false,
			), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
			file_put_contents($cfg_file, $agent_cfg);
			chmod($cfg_file, 0600);
		} elseif($panel_api_token !== '') {
			$existing = json_decode((string) @file_get_contents($cfg_file), true);
			if(is_array($existing) && empty($existing['panel_api_token'])) {
				$existing['panel_api_token'] = $panel_api_token;
				file_put_contents($cfg_file, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
				chmod($cfg_file, 0600);
			}
		}

		// Ensure persistent Trivy CVE cache directory on disk (never inside PrivateTmp tmpfs)
		if(!is_dir('/var/cache/trivy')) {
			mkdir('/var/cache/trivy', 0755, true);
		}

		// Install Security Audit CLI scanners (Lynis, testssl.sh, Trivy)
		$this->exec('DEBIAN_FRONTEND=noninteractive apt-get install -y -qq lynis testssl.sh >/dev/null 2>&1 || true');
		$this->exec('if [ ! -e /usr/local/bin/testssl.sh ] && [ -x /usr/bin/testssl ]; then ln -sf /usr/bin/testssl /usr/local/bin/testssl.sh; fi');
		$this->exec('if ! command -v trivy >/dev/null 2>&1; then TV=$(curl -fsSL https://api.github.com/repos/aquasecurity/trivy/releases/latest | grep -Po \'"tag_name": "v\\K[^"]*\'); [ -n "$TV" ] && curl -fsSL "https://github.com/aquasecurity/trivy/releases/download/v${TV}/trivy_${TV}_Linux-64bit.tar.gz" | tar -xz -C /usr/local/bin trivy && chmod 0755 /usr/local/bin/trivy; fi >/dev/null 2>&1 || true');

		$unit = "[Unit]\n"
			. "Description=RivoCP Provisioning & Realtime Monitoring Agent (Go)\n"
			. "After=network-online.target mariadb.service\n"
			. "Wants=network-online.target\n\n"
			. "[Service]\n"
			. "Type=simple\n"
			. "ExecStart=/usr/local/bin/rivocpd --config /etc/rivocpd/config.json\n"
			. "Environment=\"TRIVY_CACHE_DIR=/var/cache/trivy\"\n"
			. "Restart=always\n"
			. "RestartSec=3\n"
			. "PrivateTmp=true\n"
			. "ProtectKernelTunables=true\n"
			. "ProtectControlGroups=true\n"
			. "NoNewPrivileges=false\n\n"
			. "[Install]\n"
			. "WantedBy=multi-user.target\n";
		file_put_contents($unit_file, $unit);
		chmod($unit_file, 0644);

		$this->exec('systemctl daemon-reload && systemctl enable --now rivocpd.service 2>&1');

		// Install /usr/local/bin/rivocp-update CLI for 1-command updates
		if(is_file(APP_DIR . '/rivocp-update.sh')) {
			copy(APP_DIR . '/rivocp-update.sh', '/usr/local/bin/rivocp-update');
			chmod('/usr/local/bin/rivocp-update', 0755);
		}

		// Disable legacy PHP daemon crons so Go rivocpd is the sole provisioning daemon
		$this->exec('crontab -l 2>/dev/null | grep -v "/usr/local/rivocp/server/server.sh" | grep -v "/usr/local/rivocp/server/cron.sh" | crontab - 2>/dev/null || true');
		$this->exec('rm -f /etc/cron.d/rivocp /etc/systemd/system/rivocp-daemon.service 2>/dev/null || true');
		RivoCPLog::info('Go Agent (rivocpd) enabled and legacy PHP daemon crons disabled.', true);
	}

	protected function getSystemPHPVersion() {
		return '8.3';
	}
}
