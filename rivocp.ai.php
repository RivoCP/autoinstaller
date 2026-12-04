<?php

define('APP_DIR', realpath(dirname(__FILE__)));
define('LIB_DIR', APP_DIR . '/lib');
define('LOG_DIR', '/root/rivocp-install-log');
define('TMP_DIR', APP_DIR . '/var/tmp');
define('CACHE_DIR', APP_DIR . '/var/cache');

require_once LIB_DIR . '/class.RivoCP.inc.php';

try {
	RivoCPLog::setLogPriority(RivoCPLog::PRIO_INFO);
	RivoCP::run();
} catch(Exception $e) {
	RivoCPLog::error('Exception occurred: ' . get_class($e) . ' -> ' . $e->getMessage(), true);
	//var_dump($e);
	exit;
}