<?php

require_once __DIR__ . '/class.RivoCPElOS.inc.php';

/**
 * Enterprise Linux 10 (AlmaLinux 10 / Rocky Linux 10 / RHEL 10) installer class.
 */
class RivoCPEl10OS extends RivoCPElOS
{
	protected function getElMajorVersion(): int
	{
		return 10;
	}
}
