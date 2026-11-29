#!/usr/bin/env php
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
 * \file    multientity/scripts/migrate_from_multicompany.php
 * \ingroup multientity
 * \brief   Migrate the data of the multicompany module into the multientity module (command line)
 */

$sapi_type = php_sapi_name();
if (substr($sapi_type, 0, 3) == 'cgi' || substr($sapi_type, 0, 3) != 'cli') {
	echo "Error: this script must be run from the command line.\n";
	exit(1);
}

if (!defined('NOSESSION')) {
	define('NOSESSION', '1');
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}

$script_file = basename(__FILE__);
$usage = "Usage: php ".$script_file." <superadmin login> [--run --backup-done] [--keep-entity-table] [--htdocs=<path of htdocs>]\n";
$usage .= "  Without --run: checks the data and prints what would be done (writes nothing).\n";
$usage .= "  --run --backup-done: runs the migration. Make a backup of the database before.\n";
$usage .= "  --keep-entity-table: keep llx_entity of multicompany in place (by default it is renamed llx_entity_multicompany and replaced by a view).\n";

$login = '';
$run = false;
$backupdone = false;
$keeptable = false;
$htdocs = (string) getenv('DOLIBARR_HTDOCS');
foreach (array_slice($argv, 1) as $arg) {
	if ($arg == '--run') {
		$run = true;
	} elseif ($arg == '--backup-done') {
		$backupdone = true;
	} elseif ($arg == '--keep-entity-table') {
		$keeptable = true;
	} elseif (strpos($arg, '--htdocs=') === 0) {
		$htdocs = substr($arg, strlen('--htdocs='));
	} elseif ($arg != '' && $arg[0] != '-' && $login == '') {
		$login = $arg;
	} else {
		echo "Unknown argument ".$arg."\n".$usage;
		exit(1);
	}
}
if ($login == '') {
	echo $usage;
	exit(1);
}
if ($run && !$backupdone) {
	echo "Error: make a backup of the database, then add --backup-done.\n";
	exit(1);
}

// Dolibarr: htdocs given, or the script is in htdocs/custom/multientity/scripts (path as called, the module may be a symbolic link)
$candidates = array();
if ($htdocs != '') {
	$candidates[] = rtrim($htdocs, '/');
}
// String operations, not "..": ".." after a symbolic link goes up from its target
$called = dirname(dirname(dirname(dirname($_SERVER['SCRIPT_FILENAME']))));
$candidates[] = $called;
$candidates[] = $called.'/htdocs';
$candidates[] = dirname(dirname(dirname(__DIR__)));
$res = 0;
foreach ($candidates as $dir) {
	if (file_exists($dir.'/master.inc.php')) {
		$res = include_once $dir.'/master.inc.php';
		break;
	}
}
if (!$res) {
	echo "Error: master.inc.php not found. Give the path of htdocs with --htdocs=<path>.\n";
	exit(1);
}

require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
dol_include_once('/multientity/class/multientitymigration.class.php');

$user = new User($db);
if ($user->fetch(0, $login) <= 0) {
	echo "Error: user ".$login." not found.\n";
	exit(1);
}
if (empty($user->admin) || !empty($user->entity)) {
	echo "Error: ".$login." is not a superadmin (admin with entity 0).\n";
	exit(1);
}
if (method_exists($user, 'loadRights')) {
	$user->loadRights();
} else {
	$user->getrights();
}

$migration = new MultientityMigration($db);
if ($run) {
	$nberrors = $migration->run($user, !$keeptable);
} else {
	$nberrors = $migration->analyse();
}
foreach ($migration->report as $line) {
	echo str_pad(strtoupper($line['level']), 8).str_pad($line['step'], 15).$line['message']."\n";
}
$file = $migration->writeLog($run ? 'run' : 'analyse');
if ($file) {
	echo "Report: ".$file."\n";
}
if (!$run && !$nberrors) {
	echo "Nothing written. Run again with --run --backup-done to migrate.\n";
}
$db->close();
exit($nberrors ? 2 : 0);
