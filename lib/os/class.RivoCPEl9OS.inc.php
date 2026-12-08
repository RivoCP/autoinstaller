<?php

require_once __DIR__ . '/class.RivoCPElOS.inc.php';

/**
 * Enterprise Linux 9 (AlmaLinux 9 / Rocky Linux 9 / RHEL 9) installer class.
 */
class RivoCPEl9OS extends RivoCPElOS
{
	protected function getElMajorVersion(): int
	{
		return 9;
	}
}
