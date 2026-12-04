<?php

/**
 * Basic exception
 *
 * @author croydon
 */
class RivoCPException extends Exception {
	public function __construct($message = "", $code = 0, $previous = null) {
		parent::__construct($message, $code, $previous);
	}
}

class RivoCPClassException extends RivoCPException {}
class ISPConfigLogException extends RivoCPException {}
class RivoCPModuleException extends RivoCPException {}
class RivoCPDatabaseException extends RivoCPException {}
class RivoCPOSException extends RivoCPException {}