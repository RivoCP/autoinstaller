<?php


if(function_exists('spl_autoload_register')) {
	spl_autoload_register('RivoCP::autoload');
}

define('RIVOCP_WEBSERVER_NONE', 0);
define('RIVOCP_WEBSERVER_APACHE', 1);
define('RIVOCP_WEBSERVER_NGINX', 2);
define('RIVOCP_WEBSERVER_HYBRID', 3);
define('RIVOCP_WEBSERVER_CADDY', 4);

/**
 * Main controller class
 *
 * @author croydon
 */
class RivoCP {
	private static $is_cli_run = false;
	private static $cli_script = false;

	private static $autoload_files = array(
		'PXBashColor' => LIB_DIR . '/libbashcolor.inc.php'
	);

	public static $WEBSERVER = RIVOCP_WEBSERVER_APACHE;

	private static function init() {
		if(!isset($_GET)) {
			$_GET = array();
		}
		if(php_sapi_name() == 'cli') {
			self::$is_cli_run = true;

			$argc = 0;
			$argv = array();
			if(isset($_SERVER['argc'])) {
				$argc = $_SERVER['argc'];
			}
			if(isset($_SERVER['argv'])) {
				$argv = $_SERVER['argv'];
			}

			if(isset($argv[0])) {
				self::$cli_script = basename($argv[0]);
			}

			for($a = 1; $a < $argc; $a++) {
				if(substr($argv[$a], 0, 2) == '--') {
					$sArg = substr($argv[$a], 2);
					if(strpos($sArg, '=') !== false) {
						list($sKey, $sValue) = explode('=', $sArg);
					} else {
						$sKey = $sArg;
						$sValue = true;
					}
					$_GET[$sKey] = $sValue;
				} else {
					self::printHelp();
					exit;
				}
			}
		}

		if(!self::shallInstall('web')) {
			self::$WEBSERVER = RIVOCP_WEBSERVER_NONE;
		} elseif(isset($_GET['use-caddy']) && $_GET['use-caddy']) {
			self::$WEBSERVER = RIVOCP_WEBSERVER_CADDY;
		} elseif(isset($_GET['use-hybrid']) && $_GET['use-hybrid']) {
			self::$WEBSERVER = RIVOCP_WEBSERVER_HYBRID;
		} elseif(isset($_GET['use-nginx']) && $_GET['use-nginx']) {
			self::$WEBSERVER = RIVOCP_WEBSERVER_NGINX;
		} else {
			self::$WEBSERVER = RIVOCP_WEBSERVER_APACHE;
		}
	}

	private static function input() {
		$input = fgets(STDIN);
		return rtrim($input);
	}

	public static function ask($prompt) {
		print $prompt . ': ';
		return self::input();
	}

	/**
	 * @param string $class_name
	 * @throws RivoCPClassException
	 */
	public static function autoload($class_name) {
		if(!isset(self::$autoload_files[$class_name]) && !str_starts_with($class_name, 'RivoCP')) {
			return;
		}
		if(preg_match('/^\w+$/', $class_name) !== 1) {
			return;
		}

		$class_dir = LIB_DIR;
		if(preg_match('/Exception$/', $class_name)) {
			$class_dir .= '/exceptions';
		} elseif(preg_match('/Module$/', $class_name)) {
			$class_dir .= '/modules';
		} elseif(preg_match('/API$/', $class_name)) {
			$class_dir .= '/api';
		} elseif(preg_match('/OS$/', $class_name)) {
			$class_dir .= '/os';
		}

		$use_file = null;
		if(isset(self::$autoload_files[$class_name])) {
			$use_file = self::$autoload_files[$class_name];
		} elseif(file_exists($class_dir . '/class.' . $class_name . '.inc.php')) {
			$use_file = $class_dir . '/class.' . $class_name . '.inc.php';
		} elseif(file_exists($class_dir . '/class.' . strtolower($class_name) . '.inc.php')) {
			$use_file = $class_dir . '/class.' . strtolower($class_name) . '.inc.php';
		} elseif(preg_match('/^RivoCP\w+Exception$/', $class_name)) {
			$use_file = LIB_DIR . '/exceptions/class.RivoCPException.inc.php';
		} else {
			throw new RivoCPClassException('No class file for ' . $class_name . ' found.');
		}

		if($class_name != 'RivoCPLog') {
			RivoCPLog::debug('Trying to autoload class file "' . $use_file . '" for class "' . $class_name . '"');
		}

		if(!file_exists($use_file)) {
			throw new RivoCPClassException('File ' . $use_file . ' not found for class ' . $class_name . '.');
		}

		include_once $use_file;
		if(!class_exists($class_name)) {
			throw new RivoCPClassException($class_name . ' not found in file ' . LIB_DIR . '/class.' . $class_name . '.inc.php.');
		}
	}

	/**
	 * @return boolean
	 */
	public static function isCLI() {
		return self::$is_cli_run;
	}

	/**
	 * @return string
	 */
	public static function getScriptName() {
		return self::$cli_script;
	}

	public static function shallInstall($what) {
		if(isset($_GET['no-'.$what]) && $_GET['no-'.$what]) {
			return false;
		} elseif(($what == 'jailkit' || $what == 'ftp') && isset($_GET['no-web']) && $_GET['no-web']) {
			return false;
		} else {
			return true;
		}
	}

	public static function wantsInteractive() {
		if(isset($_GET['interactive']) && $_GET['interactive']) {
			return true;
		} else {
			return false;
		}
	}

	public static function wantsUnbound() {
		if(isset($_GET['use-unbound']) && $_GET['use-unbound']) {
			return true;
		} else {
			return false;
		}
	}

	public static function wantsAmavis() {
		if(isset($_GET['use-amavis']) && $_GET['use-amavis']) {
			return true;
		} else {
			return false;
		}
	}

	public static function wantsCertbot() {
		if(isset($_GET['use-certbot']) && $_GET['use-certbot']) {
			return true;
		} else {
			return false;
		}
	}

	public static function wantsPHP() {
		$available_php_versions = array(
			'7.4',
			'8.0',
			'8.1',
			'8.2',
			'8.3',
			'8.4',
			'8.5',
			'8.6'
		);
		$default_php_versions = array('8.3', '8.4');
		if(isset($_GET['use-php']) && $_GET['use-php']) {
			if ($_GET['use-php'] === 'system') {
				return $_GET['use-php'];
			} else {
				$use_php = array_map('trim', explode(',', $_GET['use-php']));
				$php_versions = array_values(array_intersect($use_php, $available_php_versions));
				if(!empty($php_versions)) {
					return $php_versions;
				} else {
					return false;
				}
			}
		} else {
			return $default_php_versions;
		}
	}

	public static function wantsGoAgent() {
		return true;
	}

	public static function wantsPanelV2() {
		return self::shallInstall('web') && self::shallInstall('panel');
	}

	public static function getIDSMode() {
		if(isset($_GET['ids']) && in_array($_GET['ids'], array('crowdsec', 'fail2ban', 'none'), true)) {
			return $_GET['ids'];
		}
		return 'crowdsec';
	}

	public static function getNginxRepo() {
		if(isset($_GET['nginx-repo']) && in_array($_GET['nginx-repo'], array('mainline', 'stable', 'distro'), true)) {
			return $_GET['nginx-repo'];
		}
		return 'mainline';
	}

	public static function wantsRoundcube() {
		if(isset($_GET['roundcube']) && $_GET['roundcube']) {
			return true;
		} else {
			return false;
		}
	}

	public static function wantsMonit() {
		if(isset($_GET['monit']) && $_GET['monit']) {
			return true;
		} else {
			return false;
		}
	}

	public static function wantsBeszel() {
		return isset($_GET['beszel']) && $_GET['beszel'];
	}

	public static function getWebmailClient() {
		if(isset($_GET['webmail']) && in_array($_GET['webmail'], array('snappymail', 'roundcube', 'none'), true)) {
			return $_GET['webmail'];
		}
		if(self::wantsRoundcube()) {
			return 'roundcube';
		}
		if(!self::shallInstall('mail') || !self::shallInstall('roundcube')) {
			return 'none';
		}
		return 'snappymail';
	}

	public static function getMonitAlertEmail() {
		if(isset($_GET['monit-alert-email']) && $_GET['monit-alert-email']) {
			return $_GET['monit-alert-email'];
		} else {
			return '';
		}
	}

	public static function getSecureShellPort() {
		if(isset($_GET['ssh-port']) && $_GET['ssh-port']) {
			return $_GET['ssh-port'];
		} else {
			return '';
		}
	}

	public static function getSecureShellPermitRoot() {
		if(isset($_GET['ssh-permit-root']) && $_GET['ssh-permit-root']) {
			return $_GET['ssh-permit-root'];
		} else {
			return '';
		}
	}

	public static function getSecureShellPasswordAuthentication() {
		if(isset($_GET['ssh-password-authentication']) && $_GET['ssh-password-authentication']) {
			return $_GET['ssh-password-authentication'];
		} else {
			return '';
		}
	}

	public static function wantsSecureShellHardened() {
		if(isset($_GET['ssh-harden']) && $_GET['ssh-harden']) {
			return true;
		} else {
			return false;
		}
	}

	public static function wantsUnattendedUpgrades() {
		if(isset($_GET['unattended-upgrades']) && $_GET['unattended-upgrades']) {
			return true;
		} else {
			return false;
		}
	}

	public static function getUnattendedUpgradesOptions() {
		if(isset($_GET['unattended-upgrades']) && $_GET['unattended-upgrades']) {
			if ($_GET['unattended-upgrades'] === '') {
				return $_GET['unattended-upgrades'];
			} else {
				$unattendedupgrades_options = explode(',',$_GET['unattended-upgrades']);
				if(!empty($unattendedupgrades_options)) {
					return $unattendedupgrades_options;
				} else {
					return false;
				}
			}
		}
	}

	public static function getRivoCPChannel() {
		if(isset($_GET['channel']) && $_GET['channel']) {
			return $_GET['channel'];
		} elseif(is_file(dirname(APP_DIR) . '/install/install.php')) {
			return 'local';
		} else {
			return 'stable';
		}
	}

	// TODO: Remove this method once the stable channel auto-switch in runPerfectSetup() is reverted
	public static function setRivoCPChannel($channel) {
		$_GET['channel'] = $channel;
	}

	public static function getFTPPassivePorts() {
		if(isset($_GET['use-ftp-ports'])) {
			list($from, $to) = explode('-', $_GET['use-ftp-ports']);
			return array(
				'from' => intval($from),
				'to' => intval($to)
			);
		}
		return false;
	}

	private static function printHelp() {
		$message = '

{FW}*
RivoCP Autoinstaller
{FW}*


Usage: rivocp-ai.sh [<argument>] [...]

This script automatically installs and configures a modern RivoCP server stack (Panel v2, Go rivocpd Agent, Hybrid NGINX/Apache2, multi-PHP-FPM, CrowdSec, SnappyMail, and optional Beszel Monitoring).

Possible arguments are:
	--help			->Show this help page.
	--debug			->Enable verbose logging (logs each command with the exit code).
	--channel		->Choose the channel to use for RivoCP: --channel=<local|stable|dev>
					->"local" installs directly from this monorepo checkout (default when running from autoinstaller/)
					->"stable" is the latest GitHub Release (with SHA-256 verification) from RIVOCP_REPO (default: RivoCP/rivocp)
					->"dev" is the latest main branch from GitHub (RIVOCP_REPO)
	--lang			->Use language for RivoCP installation. Specify with --lang=en|de (only en (English) and de (German) supported currently).
	--interactive	->Don\'t install RivoCP in non-interactive mode.
					->This is needed if you want to use expert mode, e.g. to install a slave server that shall be integrated into an existing multiserver setup.
	--use-nginx		->Use NGINX webserver instead of Apache2.
	--use-caddy		->Use Caddy webserver (automatic HTTPS & native HTTP/3 QUIC) instead of Apache2.
	--use-hybrid	->Use Hybrid mode (NGINX HTTP/2+3 QUIC frontend reverse proxy -> Apache2 backend).
	--nginx-repo	->Select NGINX package source: --nginx-repo=<mainline|stable|distro> (default: mainline from official nginx.org repo).
	--ids			->Select intrusion prevention system: --ids=<crowdsec|fail2ban|none> (default: crowdsec).
	--webmail		->Select webmail client: --webmail=<snappymail|roundcube|none> (default: snappymail).
	--beszel		->Install Beszel lightweight Go monitoring Hub (port 8090) & Agent (modern Monit alternative).
	--no-panel		->Skip installing the modern Laravel/Filament 5 RivoCP Panel v2 (/usr/local/rivocp/panel).
	--use-amavis	->Use Amavis instead of Rspamd for mail filtering.
	--use-unbound	->Use unbound instead of bind9 for local resolving. Only allowed if --no-dns is set.
	--use-php		->Use specific PHP versions, comma separated (default: 8.3,8.4; available: 7.4, 8.0, 8.1, 8.2, 8.3, 8.4, 8.5, or system).
	--use-ftp-ports ->This option sets the passive port range for pure-ftpd. You have to specify the port range separated by hyphen, e.g. --use-ftp-ports=40110-40210.
					->If not provided the passive port range will not be configured.
	--use-certbot	->Use Certbot instead of acme.sh for issuing Let\'s Encrypt certificates. Not advised unless you are migrating from an old server that uses Certbot.
	--no-web		->Do not use RivoCP on this server to manage webserver setting and don\'t install nginx/apache or pureftpd.
					->This will also prevent installing an RivoCP UI and implies --no-roundcube as well as --no-pma.
	--no-mail		->Do not use RivoCP on this server to manage mailserver settings.
					->This will install Postfix for sending system mails, but not dovecot and not configure any settings for RivoCP mail. It implies --no-mailman.
	--no-dns		->Do not use RivoCP on this server to manage DNS entries. Bind will be installed for local DNS caching / resolving only.
	--no-local-dns	->Do not install local DNS caching / resolving via bind.
	--no-firewall	->Do not install ufw and tell RivoCP to not manage firewall settings on this server.
	--no-roundcube	->Do not install roundcube webmail.
	--roundcube		->Install Roundcube even when --no-mail is used. Manual configuration of Roundcube config is needed.
	--no-pma		->Do not install phpMyAdmin on this server.
	--no-mailman	->Do not install Mailman mailing list manager.
	--no-quota		->Disable file system quota.
	--no-ntp		->Disable NTP setup.
	--no-jailkit	->Do not install jailkit.
	--no-ftp		->Do not install Pure-FTPd server.
	--monit			->Install Monit and set it up to monitor installed services. Supported services: Apache2, NGINX, MariaDB, pure-ftpd-mysql, php-fpm, ssh, named, Postfix, Dovecot, rspamd.
	--monit-alert-email
					->Set up alerts for Monit to be sent to given e-mail address. e.g. --monit-alert-email=me@example.com.
	--ssh-port		->Configure the SSH server to listen on a non-default port. Port number must be between 1 and 65535 and can not be in use by other services. e.g. --ssh-port=64.
	--ssh-permit-root
					->Configure the SSH server whether or not to allow root login: --ssh-permit-root=<yes|without-password|no>, e.g. --ssh-permit-root=without-password.
	--ssh-password-authentication
					->Configure the SSH server whether or not to allow password authentication: --ssh-password-authentication=<yes|no>, e.g. -ssh-password-authentication=no.
	--ssh-harden	->Configure the SSH server to have a stronger security config.
	--unattended-upgrades
					->Install UnattendedUpgrades. You can add extra arguments for automatic cleanup and automatic reboots when necessary: --unattended-upgrades=autoclean,reboot (or only one of them).
	--i-know-what-i-am-doing
					->Prevent the autoinstaller to ask for confirmation before continuing to reconfigure the server.
';

		RivoCPLog::print($message);
		exit;
	}

	/**
	 * @throws RivoCPModuleException
	 */
	public static function run() {
		self::init();

		$pmatch = null;

		$valid_args = array(
			'help', 'debug', 'interactive',
			'use-nginx', 'use-caddy', 'use-hybrid', 'nginx-repo', 'ids', 'webmail', 'use-amavis', 'use-php', 'use-unbound', 'use-ftp-ports', 'use-certbot',
			'unattended-upgrades', 'roundcube', 'monit', 'monit-alert-email', 'beszel',
			'ssh-port', 'ssh-permit-root', 'ssh-password-authentication', 'ssh-harden',
			'channel', 'lang',
			'no-web', 'no-panel', 'no-mail', 'no-dns', 'no-firewall', 'no-roundcube', 'no-pma', 'no-mailman', 'no-quota', 'no-ntp', 'no-local-dns', 'no-jailkit', 'no-ftp',
			'i-know-what-i-am-doing'
		);

		reset($_GET);
		foreach(array_keys($_GET) as $key) {
			if(!in_array($key, $valid_args, true)) {
				self::printHelp();
				exit;
			}
		}

		if(isset($_GET['help']) && $_GET['help']) {
			self::printHelp();
			exit;
		} elseif(isset($_GET['channel']) && !in_array($_GET['channel'], array('local', 'stable', 'dev'), true)) {
			self::printHelp();
			exit;
		} elseif(isset($_GET['ids']) && !in_array($_GET['ids'], array('crowdsec', 'fail2ban', 'none'), true)) {
			self::printHelp();
			exit;
		} elseif(isset($_GET['webmail']) && !in_array($_GET['webmail'], array('snappymail', 'roundcube', 'none'), true)) {
			self::printHelp();
			exit;
		} elseif(isset($_GET['nginx-repo']) && !in_array($_GET['nginx-repo'], array('mainline', 'stable', 'distro'), true)) {
			self::printHelp();
			exit;
		} elseif(isset($_GET['lang']) && !in_array($_GET['lang'], array('de', 'en'), true)) {
			self::printHelp();
			exit;
		} elseif(isset($_GET['use-php']) && !self::wantsPHP()) {
			self::printHelp();
			exit;
		} elseif(isset($_GET['use-ftp-ports']) && (!preg_match('/^([1-9][0-9]+)-([1-9][0-9]+)$/', $_GET['use-ftp-ports'], $pmatch) || intval($pmatch[1]) >= intval($pmatch[2]))) {
			self::printHelp();
			exit;
		}

		$osInfo = null;
		$osArch = php_uname('m');
		try {
			$osInfo = RivoCPBaseOS::getOSVersion();
			$osArch = RivoCPBaseOS::getOSArchitecture();
		} catch(Exception $e) {
			// Will be reported cleanly right below during setup
		}
		$hostDisplay = gethostname() ?: 'localhost';
		$webLabel = match(self::$WEBSERVER) {
			RIVOCP_WEBSERVER_CADDY => '<lightgreen>Caddy (Auto-HTTPS & HTTP/3 QUIC)</lightgreen>',
			RIVOCP_WEBSERVER_HYBRID => '<lightgreen>Hybrid (NGINX HTTP/3 -> Apache2)</lightgreen>',
			RIVOCP_WEBSERVER_NGINX => '<lightgreen>NGINX</lightgreen>',
			RIVOCP_WEBSERVER_APACHE => '<lightgreen>Apache2</lightgreen>',
			default => '<darkgrey>Disabled</darkgrey>',
		};
		$phpList = is_array(self::wantsPHP()) ? implode(', ', self::wantsPHP()) : (string) self::wantsPHP();
		$sslClient = self::$WEBSERVER === RIVOCP_WEBSERVER_CADDY
			? 'Caddy Auto-HTTPS (native — acme.sh/Certbot disabled)'
			: (self::wantsCertbot() ? 'Certbot' : 'acme.sh (EC-256)');
		$mailStack = self::shallInstall('mail')
			? '<lightgreen>Postfix + Dovecot + ' . (self::wantsAmavis() ? 'Amavis' : 'Rspamd') . '</lightgreen>'
			: '<darkgrey>Disabled</darkgrey>';
		$dnsStack = self::shallInstall('dns')
			? '<lightgreen>BIND9</lightgreen>'
			: (self::shallInstall('local-dns') ? '<lightyellow>Local Resolver (' . (self::wantsUnbound() ? 'Unbound' : 'BIND9') . ')</lightyellow>' : '<darkgrey>Disabled</darkgrey>');

		print PXBashColor::getString("<lightcyan><bold>┌─ System & Installation Overview</bold></lightcyan>\n");
		print PXBashColor::getString("  <lightcyan>→</lightcyan> <white>OS / Arch </white> : <lightgreen>" . ($osInfo ? $osInfo['NAME'] : 'Unknown') . " (" . $osArch . ")</lightgreen>\n");
		print PXBashColor::getString("  <lightcyan>→</lightcyan> <white>Hostname  </white> : <white><bold>" . $hostDisplay . "</bold></white>  <darkgrey>(Channel: " . self::getRivoCPChannel() . ")</darkgrey>\n");
		$nginxRepoSuffix = (self::$WEBSERVER === RIVOCP_WEBSERVER_NGINX || self::$WEBSERVER === RIVOCP_WEBSERVER_HYBRID)
			? ' <darkgrey>(repo: ' . self::getNginxRepo() . ')</darkgrey>'
			: '';
		print PXBashColor::getString("  <lightcyan>→</lightcyan> <white>Webserver </white> : " . $webLabel . $nginxRepoSuffix . "\n");
		print PXBashColor::getString("  <lightcyan>→</lightcyan> <white>Panel v2  </white> : " . (self::wantsPanelV2() ? '<lightgreen>Laravel + Filament 5 (/usr/local/rivocp/panel)</lightgreen>' : '<darkgrey>Disabled</darkgrey>') . "\n");
		print PXBashColor::getString("  <lightcyan>→</lightcyan> <white>Daemon    </white> : <lightmagenta><bold>Go Agent (rivocpd — Zero-Dependency, Realtime)</bold></lightmagenta>\n");
		print PXBashColor::getString("  <lightcyan>→</lightcyan> <white>PHP-FPM   </white> : <lightyellow>" . $phpList . "</lightyellow>\n");
		print PXBashColor::getString("  <lightcyan>→</lightcyan> <white>Mail Stack</white> : " . $mailStack . "\n");
		print PXBashColor::getString("  <lightcyan>→</lightcyan> <white>DNS Stack </white> : " . $dnsStack . "\n");
		$idsLabel = match(self::getIDSMode()) {
			'crowdsec' => '<lightgreen>CrowdSec + nftables Firewall Bouncer</lightgreen>',
			'fail2ban' => '<lightyellow>Fail2Ban (Legacy)</lightyellow>',
			default => '<darkgrey>Disabled</darkgrey>',
		};
		print PXBashColor::getString("  <lightcyan>→</lightcyan> <white>IDS / IPS </white> : " . $idsLabel . "\n");
		print PXBashColor::getString("  <lightcyan>→</lightcyan> <white>Monitoring</white> : <lightgreen>rivocpd Auto-Heal</lightgreen>" . (self::wantsBeszel() ? ' + <lightgreen>Beszel Hub & Agent (:8090)</lightgreen>' : '') . "\n");
		print PXBashColor::getString("  <lightcyan>→</lightcyan> <white>SSL / ACME</white> : <lightgreen>" . $sslClient . "</lightgreen>\n");
		$webmailLabel = match(self::getWebmailClient()) {
			'snappymail' => '<lightgreen>SnappyMail (/webmail)</lightgreen>',
			'roundcube' => '<lightyellow>Roundcube (/webmail)</lightyellow>',
			default => '<darkgrey>Disabled</darkgrey>',
		};
		print PXBashColor::getString("  <lightcyan>→</lightcyan> <white>Webmail   </white> : " . $webmailLabel . "\n");
		print PXBashColor::getString("  <lightcyan>→</lightcyan> <white>Extras    </white> : "
			. "FTP=" . (self::shallInstall('ftp') ? '<lightgreen>yes</lightgreen>' : '<darkgrey>no</darkgrey>') . " | "
			. "UFW=" . (self::shallInstall('firewall') ? '<lightgreen>yes</lightgreen>' : '<darkgrey>no</darkgrey>') . " | "
			. "phpMyAdmin=" . (self::shallInstall('pma') ? '<lightgreen>yes</lightgreen>' : '<darkgrey>no</darkgrey>') . "\n");
		print PXBashColor::getString("<darkgrey>└─ Ready to configure server</darkgrey>\n\n");

		if(!isset($_GET['i-know-what-i-am-doing']) || !$_GET['i-know-what-i-am-doing']) {
			print PXBashColor::getString("  <lightyellow><bold>⚠ WARNING:</bold></lightyellow> <white>This will reconfigure this server (intended for fresh OS installs).</white>\n");
			$ok = RivoCP::ask(PXBashColor::getString("  <lightcyan>Type 'yes' to continue</lightcyan>"));
			if($ok !== 'yes') {
				print PXBashColor::getString("  <lightred><bold>✗ ABORTED</bold></lightred>\n");
				exit;
			}
			print "\n";
		}

		if(isset($_GET['debug']) && $_GET['debug']) {
			RivoCPLog::setLogPriority(RivoCPLog::PRIO_DEBUG);
		}

		// get operating system
		try {
			$os = RivoCPBaseOS::getOSVersion();

			print PXBashColor::getString("<lightcyan><bold>┌─ Running Perfect Server Setup (" . $os['NAME'] . ")</bold></lightcyan>\n");
			RivoCPLog::info('Starting perfect server setup for ' . $os['NAME'], true);
			$installer = RivoCPBaseOS::getOSInstance();
			$installer->runPerfectSetup();
			print PXBashColor::getString("<lightgreen><bold>└─ Setup finished</bold></lightgreen>\n\n");
			RivoCPLog::warn('Please delete the log files in ' . LOG_DIR . '/setup-* once you don\'t need them anymore because they contain your passwords!', true);
		} catch(Exception $ex) {
			throw $ex;
		}

		exit;
	}

}
