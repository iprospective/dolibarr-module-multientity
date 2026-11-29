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
 * \file    multientity/entity_list.php
 * \ingroup multientity
 * \brief   List of the entities
 */

// Load Dolibarr environment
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
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

// Libraries

dol_include_once('/multientity/class/entity.class.php');
dol_include_once('/multientity/lib/multientity.lib.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array("admin", "multientity@multientity"));

$sortfield = GETPOST('sortfield', 'aZ09comma');
$sortorder = GETPOST('sortorder', 'aZ09comma');
$search_label = GETPOST('search_label', 'alphanohtml');
$search_active = GETPOST('search_active', 'intcomma');
if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
	$search_label = '';
	$search_active = '';
}
if (!in_array($sortfield, array('e.rowid', 'e.label', 'e.position', 'e.active', 'e.visible'), true)) {
	$sortfield = 'e.rowid';
}
$sortorder = (strtoupper($sortorder) === 'DESC' ? 'DESC' : 'ASC');

$object = new MultientityEntity($db);
$hookmanager->initHooks(array('multientityentitylist'));

// Access control: superadmin with the rights of the module
if (!multientityUserCanManage($user, 'read')) {
	accessforbidden();
}
$permissiontoadd = multientityUserCanManage($user, 'write');


/*
 * View
 */

$title = $langs->trans('MultientityEntities');
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-multientity page-list');

// One query for the list, one for the company names: no query in the loop
$sql = "SELECT e.rowid, e.label, e.visible, e.active, e.position, e.fk_entity_referent, r.label as referent_label";
$sql .= " FROM ".$db->prefix()."multientity_entity as e";
$sql .= " LEFT JOIN ".$db->prefix()."multientity_entity as r ON r.rowid = e.fk_entity_referent";
$sql .= " WHERE 1 = 1";
if ($search_label !== '') {
	$sql .= natural_search('e.label', $search_label);
}
if ($search_active !== '' && $search_active !== '-1') {
	$sql .= " AND e.active = ".((int) $search_active);
}
$sql .= $db->order($sortfield, $sortorder);

$rows = array();
$resql = $db->query($sql);
if (!$resql) {
	dol_print_error($db);
	exit;
}
while ($obj = $db->fetch_object($resql)) {
	$rows[(int) $obj->rowid] = $obj;
}

$names = array();
if (!empty($rows)) {
	$sql = "SELECT entity, value FROM ".$db->prefix()."const";
	$sql .= " WHERE name = 'MAIN_INFO_SOCIETE_NOM' AND entity IN (".$db->sanitize(implode(',', array_keys($rows))).")";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$names[(int) $obj->entity] = (string) $obj->value;
		}
	}
}

$param = '';
if ($search_label !== '') {
	$param .= '&search_label='.urlencode($search_label);
}
if ($search_active !== '') {
	$param .= '&search_active='.urlencode($search_active);
}

$newcardbutton = dolGetButtonTitle($langs->trans('MultientityNewEntity'), '', 'fa fa-plus-circle', dol_buildpath('/multientity/entity_card.php', 1).'?action=create', '', $permissiontoadd);

print '<form method="POST" id="searchFormList" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="sortfield" value="'.dol_escape_htmltag($sortfield).'">';
print '<input type="hidden" name="sortorder" value="'.dol_escape_htmltag($sortorder).'">';

print_barre_liste($title, 0, $_SERVER["PHP_SELF"], $param, $sortfield, $sortorder, '', count($rows), count($rows), 'multicompany', 0, $newcardbutton, '', 0, 0, 1);

print '<div class="div-table-responsive">';
print '<table class="tagtable nobottomiftotal liste">';

// Filters
print '<tr class="liste_titre_filter">';
print '<td class="liste_titre"></td>';
print '<td class="liste_titre"><input type="text" class="flat maxwidth200" name="search_label" value="'.dol_escape_htmltag($search_label).'"></td>';
print '<td class="liste_titre"></td>';
print '<td class="liste_titre"></td>';
print '<td class="liste_titre"></td>';
print '<td class="liste_titre"></td>';
print '<td class="liste_titre center">'.Form::selectarray('search_active', array('1' => $langs->trans('Enabled'), '0' => $langs->trans('Disabled')), $search_active, 1).'</td>';
print '<td class="liste_titre center">'.(new Form($db))->showFilterButtons().'</td>';
print '</tr>';

// Titles
print '<tr class="liste_titre">';
print_liste_field_titre('ID', $_SERVER["PHP_SELF"], 'e.rowid', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('Label', $_SERVER["PHP_SELF"], 'e.label', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('CompanyName', $_SERVER["PHP_SELF"], '', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('MultientityReferent', $_SERVER["PHP_SELF"], '', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('Position', $_SERVER["PHP_SELF"], 'e.position', '', $param, '', $sortfield, $sortorder, 'right ');
print_liste_field_titre('MultientityVisible', $_SERVER["PHP_SELF"], 'e.visible', '', $param, '', $sortfield, $sortorder, 'center ');
print_liste_field_titre('Status', $_SERVER["PHP_SELF"], 'e.active', '', $param, '', $sortfield, $sortorder, 'center ');
print_liste_field_titre('', $_SERVER["PHP_SELF"], '', '', $param, '', $sortfield, $sortorder);
print '</tr>';

foreach ($rows as $id => $obj) {
	$object->id = $id;
	$object->label = $obj->label;
	$object->active = (int) $obj->active;
	print '<tr class="oddeven">';
	print '<td>'.((int) $id).($id == $conf->entity ? ' '.img_picto($langs->trans('MultientityCurrentEntity'), 'star') : '').'</td>';
	print '<td class="tdoverflowmax200">'.$object->getNomUrl(1).'</td>';
	print '<td class="tdoverflowmax200">'.dol_escape_htmltag(isset($names[$id]) ? $names[$id] : '').'</td>';
	print '<td class="tdoverflowmax200">'.dol_escape_htmltag((string) $obj->referent_label).'</td>';
	print '<td class="right">'.((int) $obj->position).'</td>';
	print '<td class="center">'.yn($obj->visible).'</td>';
	print '<td class="center">'.$object->getLibStatut(5).'</td>';
	print '<td></td>';
	print '</tr>';
}
if (empty($rows)) {
	print '<tr class="oddeven"><td colspan="8"><span class="opacitymedium">'.$langs->trans('NoRecordFound').'</span></td></tr>';
}

print '</table>';
print '</div>';
print '</form>';

llxFooter();
$db->close();
