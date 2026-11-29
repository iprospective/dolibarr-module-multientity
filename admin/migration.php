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
 * \file    multientity/admin/migration.php
 * \ingroup multientity
 * \brief   Migration from the multicompany module
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include str_replace("..", "", $_SERVER["CONTEXT_DOCUMENT_ROOT"])."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;  // @phan-suppress-current-line DolibarrForbiddenFunctionPlugin
$j = strlen($tmp2) - 1;  // @phan-suppress-current-line DolibarrForbiddenFunctionPlugin
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
// Try main.inc.php using relative path
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}
// Libraries
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once '../lib/multientity.lib.php';
dol_include_once('/multientity/class/multientitymigration.class.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array("admin", "multientity@multientity"));

// Access control: superadmin only
if (!$user->admin || !empty($user->entity)) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');

$migration = new MultientityMigration($db);


/*
 * Actions
 */

$logfile = '';
if ($action == 'confirm_run' && $confirm == 'yes') {
	// The token is checked by main.inc.php on actions; the backup must be confirmed explicitly
	if (!GETPOST('backupdone', 'alpha')) {
		setEventMessages($langs->trans('MultientityMigrationBackupRequired'), null, 'errors');
		$action = '';
	} else {
		$nberrors = $migration->run($user, !GETPOST('keeptable', 'alpha'));
		$logfile = $migration->writeLog('run');
		setEventMessages($langs->trans($nberrors ? 'MultientityMigrationFailed' : 'MultientityMigrationDone'), null, $nberrors ? 'errors' : 'mesgs');
		$action = 'done';
	}
}


/*
 * View
 */

$form = new Form($db);
$title = "MultientitySetup";

llxHeader('', $langs->trans($title), '', '', 0, 0, '', '', '', 'mod-multientity page-admin_migration');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.img_picto($langs->trans("BackToModuleList"), 'back', 'class="pictofixedwidth"').'<span class="hideonsmartphone">'.$langs->trans("BackToModuleList").'</span></a>';
print load_fiche_titre($langs->trans($title), $linkback, 'title_setup');

$head = multientityAdminPrepareHead();
print dol_get_fiche_head($head, 'migration', $langs->trans($title), -1, 'multientity@multientity');

if ($action == 'run') {
	$formquestion = array(
		array('type' => 'checkbox', 'name' => 'backupdone', 'label' => $langs->trans('MultientityMigrationBackupDone'), 'value' => 0),
		array('type' => 'checkbox', 'name' => 'keeptable', 'label' => $langs->trans('MultientityMigrationKeepTable'), 'value' => 0),
	);
	print $form->formconfirm($_SERVER["PHP_SELF"], $langs->trans('MultientityMigrationRun'), $langs->trans('MultientityMigrationConfirm'), 'confirm_run', $formquestion, 0, 1, 280, 600);
}

print '<span class="opacitymedium">'.$langs->trans('MultientityMigrationHelp').'</span><br><br>';

if ($action != 'done') {
	$nberrors = $migration->analyse();
}

print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><th>'.$langs->trans('Type').'</th><th>'.$langs->trans('Step').'</th><th>'.$langs->trans('Description').'</th></tr>';
foreach ($migration->report as $line) {
	$picto = ($line['level'] == 'error' ? img_error() : ($line['level'] == 'warning' ? img_warning() : img_picto('', 'info')));
	print '<tr class="oddeven"><td class="nowraponall">'.$picto.' '.dol_escape_htmltag($line['level']).'</td>';
	print '<td class="nowraponall">'.dol_escape_htmltag($line['step']).'</td>';
	print '<td>'.dol_escape_htmltag($line['message']).'</td></tr>';
}
print '</table></div>';

if ($logfile) {
	print '<br>'.$langs->trans('MultientityMigrationLog', dol_escape_htmltag($logfile));
}

if ($action != 'done' && empty($nberrors)) {
	print '<div class="tabsAction">';
	print '<a class="butActionDelete" href="'.$_SERVER["PHP_SELF"].'?action=run&token='.newToken().'">'.$langs->trans('MultientityMigrationRun').'</a>';
	print '</div>';
}

print dol_get_fiche_end();
llxFooter();
$db->close();
