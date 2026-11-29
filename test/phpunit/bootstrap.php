<?php
/* Copyright (C) 2026 iProspective <contact@iprospective.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    multientity/test/phpunit/bootstrap.php
 * \ingroup multientity
 * \brief   Load Dolibarr for the unit tests of the module.
 *
 * Dolibarr htdocs = DOLIBARR_HTDOCS if set, else 4 levels above this file
 * (module installed in htdocs/custom/multientity). The module must be enabled on the instance.
 */

global $conf, $user, $langs, $db, $mc;

$htdocs = getenv('DOLIBARR_HTDOCS');
if (empty($htdocs)) {
	$htdocs = dirname(__DIR__, 4);
}
if (!is_file($htdocs.'/master.inc.php')) {
	print "Dolibarr not found in ".$htdocs.": set DOLIBARR_HTDOCS\n";
	exit(1);
}
if (!defined('NOSESSION')) {
	define('NOSESSION', 1);
}
require_once $htdocs.'/master.inc.php';
dol_include_once('/multientity/class/multientitysharing.class.php');
dol_include_once('/multientity/class/actions_multientity.class.php');
dol_include_once('/multientity/class/entity.class.php');

if (empty($user->id)) {
	$user->fetch(1);
	// loadRights() exists from Dolibarr 19, getrights() before
	if (method_exists($user, 'loadRights')) {
		$user->loadRights();
	} else {
		$user->getrights();
	}
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;
