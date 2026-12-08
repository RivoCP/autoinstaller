<?php

require_once __DIR__ . '/class.RivoCPDebian10OS.inc.php';

/**
 * Description of class
 *
 * @author croydon
 */
class RivoCPDebian11OS extends RivoCPDebian10OS {
	protected function addBusterBackportsRepo() {
		// not in bullseye
	}

	protected function getRoundcubePackages() {
		return array(
			'roundcube',
			'roundcube-core',
			'roundcube-mysql',
			'roundcube-plugins'
		);
	}

	protected function getPackagesToInstall($section) {
		$packages = parent::getPackagesToInstall($section);

		if($section === 'base') {
			$key = array_search('php-gettext', $packages, true);
			if($key !== false) {
				unset($packages[$key]);
			}
			if(RivoCP::shallInstall('jailkit')) {
				$packages[] = 'jailkit';
			}
		}

		return $packages;
	}

	protected function isStableSupported() {
		return true;
	}

	protected function shallCompileJailkit() {
		return false;
	}

	protected function getMySQLUserQueries($mysql_root_pw) {
		$escaped_pw = str_replace(array('\\', '\''), array('\\\\', '\\\''), $mysql_root_pw);
		$queries = array(
			'DELETE FROM mysql.user WHERE User=\'\';',
			'DELETE FROM mysql.user WHERE User=\'root\' AND Host NOT IN (\'localhost\', \'127.0.0.1\', \'::1\');',
			'DROP DATABASE IF EXISTS test;',
			'DELETE FROM mysql.db WHERE Db=\'test\' OR Db=\'test\\_%\';',
			'SET PASSWORD FOR \'root\'@\'localhost\' = PASSWORD(\'' . $escaped_pw . '\');',
			'FLUSH PRIVILEGES;'
		);

		return $queries;
	}

	protected function installMailman($host_name) {
		RivoCPLog::info('RivoCP does not yet support mailman3 and mailman2 is no longer available in Debian 11.', true);
		return;
	}

	protected function getSystemPHPVersion() {
		return '7.4';
	}
}
