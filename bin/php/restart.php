#!/usr/bin/env php
<?php
/**
 * ./console ext:expqueue:restart — Ask the running workers to leave after their current job
 * The code is in classes/expqueuecommand.php; run with --help for the options.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package expqueue
 * @description Ask the running workers to leave after their current job (after a deploy)
 */

$root = dirname( __DIR__, 4 );
chdir( $root );
require_once $root . '/autoload.php';
expQueueCommand::main( 'restart' );
