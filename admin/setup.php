<?php
/* Copyright (C) 2004-2017 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2026 iProspective <contact@iprospective.fr>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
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
 * \file    multientity/admin/setup.php
 * \ingroup multientity
 * \brief   Setup page of module Multientity: sharings, numbering groups, dictionaries, transverse mode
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
dol_include_once('/multientity/class/multientitysharing.class.php');
dol_include_once('/multientity/class/actions_multientity.class.php');
dol_include_once('/multientity/class/entity.class.php');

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

// Simple switches, stored at entity 0 (all entities)
$switches = array(
	MultientitySharing::GLOBAL_CONSTANT => 'MultientitySharingsEnabled',
	'MULTICOMPANY_TRANSVERSE_MODE' => 'MultientityTransverseMode',
	'MULTIENTITY_ACTIVE_BY_DEFAULT' => 'MultientityActiveByDefault',
	'MULTIENTITY_VISIBLE_BY_DEFAULT' => 'MultientityVisibleByDefault',
	'MULTIENTITY_HIDE_LOGIN_COMBOBOX' => 'MultientityHideLoginCombobox',
	'MULTIENTITY_REMEMBER_LAST_ENTITY' => 'MultientityRememberLastEntity',
	'MULTIENTITY_NO_TITLE_SUFFIX' => 'MultientityNoTitleSuffix',
	'MULTICOMPANY_ENTITY_IN_EXPORT_IF_SHARED' => 'MultientityEntityInExport',
	'MULTICOMPANY_ALLOW_EXPORT_ACCOUNTING_DOC_FOR_ALL_ENTITIES' => 'MultientityExportAccountingDocAllEntities',
);
$dictmodes = array(MultientitySharing::DICT_MODE_OWN, MultientitySharing::DICT_MODE_MASTER, MultientitySharing::DICT_MODE_OWN_MASTER);


/*
 * Actions
 */

if ($action == 'initpmp') {
	$entityobject = new MultientityEntity($db);
	$db->begin();
	$nb = $entityobject->initPmpPerEntity();
	if ($nb < 0) {
		$db->rollback();
		setEventMessages($entityobject->error, null, 'errors');
	} else {
		$db->commit();
		setEventMessages($langs->trans('MultientityPmpInitialized', $nb), null, 'mesgs');
	}
	header("Location: ".$_SERVER["PHP_SELF"]);
	exit;
}

if ($action == 'update') {
	$error = 0;
	$db->begin();

	foreach ($switches as $constname => $label) {
		$value = (GETPOST($constname, 'alpha') ? '1' : '0');
		if (dolibarr_set_const($db, $constname, $value, 'chaine', 0, '', 0) < 0) {
			$error++;
		}
	}

	// Families: a family is enabled only if its dependencies are
	$enabled = array();
	foreach (MultientitySharing::$families as $family => $def) {
		$enabled[$family] = (bool) GETPOST('family_'.$family, 'alpha');
	}
	$changed = true;
	while ($changed) {
		$changed = false;
		foreach (MultientitySharing::$families as $family => $def) {
			foreach ($def['depends'] as $dependency) {
				if ($enabled[$family] && empty($enabled[$dependency])) {
					$enabled[$family] = false;
					$changed = true;
				}
			}
		}
	}
	foreach (MultientitySharing::$families as $family => $def) {
		if (dolibarr_set_const($db, $def['constant'], ($enabled[$family] ? '1' : '0'), 'chaine', 0, '', 0) < 0) {
			$error++;
		}
	}
	foreach (MultientitySharing::$numberings as $group => $def) {
		if (dolibarr_set_const($db, $def['constant'], (GETPOST('numbering_'.$group, 'alpha') ? '1' : '0'), 'chaine', 0, '', 0) < 0) {
			$error++;
		}
	}
	foreach (MultientitySharing::$dictionaries as $code => $aliases) {
		$mode = GETPOST('dict_'.$code, 'alpha');
		if (!in_array($mode, $dictmodes, true)) {
			$mode = MultientitySharing::DICT_MODE_OWN;
		}
		if (dolibarr_set_const($db, 'MULTIENTITY_DICT_'.strtoupper($code).'_MODE', $mode, 'chaine', 0, '', 0) < 0) {
			$error++;
		}
	}
	// PMP per entity: only with the sharing of products
	$pmp = (GETPOST('MULTICOMPANY_PMP_PER_ENTITY_ENABLED', 'alpha') && $enabled['product'] ? '1' : '0');
	if (dolibarr_set_const($db, 'MULTICOMPANY_PMP_PER_ENTITY_ENABLED', $pmp, 'chaine', 0, '', 0) < 0) {
		$error++;
	}
	$forced = GETPOSTINT('MULTIENTITY_FORCE_ENTITY');
	if ($forced > 0) {
		$res = dolibarr_set_const($db, 'MULTIENTITY_FORCE_ENTITY', (string) $forced, 'chaine', 0, '', 0);
	} else {
		$res = dolibarr_del_const($db, 'MULTIENTITY_FORCE_ENTITY', 0);
	}
	if ($res < 0) {
		$error++;
	}
	$template = GETPOSTINT('MULTIENTITY_TEMPLATE_ENTITY');
	if ($template > 0 && dolibarr_set_const($db, 'MULTIENTITY_TEMPLATE_ENTITY', (string) $template, 'chaine', 0, '', 0) < 0) {
		$error++;
	}

	if ($error) {
		$db->rollback();
		setEventMessages($langs->trans("Error"), null, 'errors');
	} else {
		$db->commit();
		setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
	}
	header("Location: ".$_SERVER["PHP_SELF"]);
	exit;
}


/*
 * View
 */

$form = new Form($db);

$title = "MultientitySetup";
llxHeader('', $langs->trans($title), '', '', 0, 0, '', '', '', 'mod-multientity page-admin');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.img_picto($langs->trans("BackToModuleList"), 'back', 'class="pictofixedwidth"').'<span class="hideonsmartphone">'.$langs->trans("BackToModuleList").'</span></a>';
print load_fiche_titre($langs->trans($title), $linkback, 'title_setup');

$head = multientityAdminPrepareHead();
print dol_get_fiche_head($head, 'settings', $langs->trans($title), -1, 'multicompany');

// Coherence of the transverse mode with conf.php, read by the core upgrade
global $multicompany_transverse_mode;
if (isset($multicompany_transverse_mode) && (int) $multicompany_transverse_mode !== getDolGlobalInt('MULTICOMPANY_TRANSVERSE_MODE')) {
	print info_admin($langs->trans('MultientityTransverseModeMismatch'), 0, 0, 'warning');
}

print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="update">';

// General options
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans("Parameters").'</td><td class="center">'.$langs->trans("Value").'</td></tr>';
foreach ($switches as $constname => $label) {
	print '<tr class="oddeven"><td>'.$langs->trans($label).'</td>';
	// The defaults of a new entity are "yes" while the constant was never saved
	$defaultvalue = (in_array($constname, array('MULTIENTITY_ACTIVE_BY_DEFAULT', 'MULTIENTITY_VISIBLE_BY_DEFAULT'), true) ? 1 : 0);
	print '<td class="center"><input type="checkbox" name="'.$constname.'" value="1"'.(getDolGlobalInt($constname, $defaultvalue) ? ' checked' : '').'></td></tr>';
}
$mcobject = new ActionsMultientity($db);
print '<tr class="oddeven"><td>'.$langs->trans("MultientityTemplateEntity").'</td>';
print '<td class="center">'.$mcobject->select_entities(getDolGlobalInt('MULTIENTITY_TEMPLATE_ENTITY', 1), 'MULTIENTITY_TEMPLATE_ENTITY').'</td></tr>';
print '<tr class="oddeven"><td>'.$form->textwithpicto($langs->trans("MultientityForceEntity"), $langs->trans("MultientityForceEntityHelp")).'</td>';
print '<td class="center">'.$mcobject->select_entities(getDolGlobalInt('MULTIENTITY_FORCE_ENTITY'), 'MULTIENTITY_FORCE_ENTITY', '', false, false, true).'</td></tr>';
print '</table>';
print '</div>';
if (getDolGlobalInt('MULTIENTITY_HIDE_LOGIN_COMBOBOX')) {
	print info_admin($langs->trans('MultientityLoginModeHelp'), 0, 0, '1');
}
print '<br>';

// Sharing families
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans("MultientitySharingFamily").'</td><td>'.$langs->trans("MultientityDependsOn").'</td><td class="center">'.$langs->trans("Enabled").'</td></tr>';
foreach (MultientitySharing::$families as $family => $def) {
	$available = MultientitySharing::oneModuleEnabled($def['modules']);
	$deps = array();
	foreach ($def['depends'] as $dependency) {
		$deps[] = $langs->trans('MultientityFamily_'.$dependency);
	}
	print '<tr class="oddeven'.($available ? '' : ' opacitymedium').'">';
	print '<td>'.$langs->trans('MultientityFamily_'.$family).($available ? '' : ' <span class="opacitymedium">('.$langs->trans('MultientityModuleNotEnabled').')</span>').'</td>';
	print '<td>'.dol_escape_htmltag(implode(', ', $deps)).'</td>';
	print '<td class="center"><input type="checkbox" name="family_'.$family.'" value="1"'.(getDolGlobalString($def['constant']) ? ' checked' : '').($available ? '' : ' disabled').'></td>';
	print '</tr>';
}
print '</table>';
print '</div><br>';

// PMP per entity (with the sharing of products)
if (MultientitySharing::isFamilyEnabled('product')) {
	print '<div class="div-table-responsive-no-min">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre"><td>'.$langs->trans("MultientityPmpPerEntity").'</td><td class="center">'.$langs->trans("Enabled").'</td><td class="right"></td></tr>';
	print '<tr class="oddeven"><td>'.$form->textwithpicto($langs->trans("MultientityPmpPerEntityLabel"), $langs->trans("MultientityPmpPerEntityHelp")).'</td>';
	print '<td class="center"><input type="checkbox" name="MULTICOMPANY_PMP_PER_ENTITY_ENABLED" value="1"'.(getDolGlobalString('MULTICOMPANY_PMP_PER_ENTITY_ENABLED') ? ' checked' : '').'></td>';
	print '<td class="right"><a class="button smallpaddingimp" href="'.$_SERVER["PHP_SELF"].'?action=initpmp&token='.newToken().'">'.$langs->trans("MultientityPmpInit").'</a></td></tr>';
	print '</table>';
	print '</div><br>';
} else {
	print '<input type="hidden" name="MULTICOMPANY_PMP_PER_ENTITY_ENABLED" value="'.(getDolGlobalString('MULTICOMPANY_PMP_PER_ENTITY_ENABLED') ? '1' : '').'">';
}

// Numbering groups
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans("MultientityNumberingGroup").'</td><td class="center">'.$langs->trans("Enabled").'</td></tr>';
foreach (MultientitySharing::$numberings as $group => $def) {
	$available = MultientitySharing::oneModuleEnabled($def['modules']);
	print '<tr class="oddeven'.($available ? '' : ' opacitymedium').'"><td>'.$langs->trans('MultientityNumbering_'.$group).'</td>';
	print '<td class="center"><input type="checkbox" name="numbering_'.$group.'" value="1"'.(getDolGlobalString($def['constant']) ? ' checked' : '').($available ? '' : ' disabled').'></td></tr>';
}
print '</table>';
print '</div><br>';

// Dictionaries
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans("Dictionary").'</td><td class="center">'.$langs->trans("MultientityDictionaryMode").'</td></tr>';
$modelabels = array();
foreach ($dictmodes as $mode) {
	$modelabels[$mode] = $langs->trans('MultientityDictMode_'.str_replace('+', '_', $mode));
}
foreach (MultientitySharing::$dictionaries as $code => $aliases) {
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($code).'</td>';
	print '<td class="center">'.$form->selectarray('dict_'.$code, $modelabels, MultientitySharing::getDictionaryMode($code)).'</td></tr>';
}
print '</table>';
print '</div>';

print $form->buttonsSaveCancel("Save", '');
print '</form>';

print dol_get_fiche_end();

llxFooter();
$db->close();
