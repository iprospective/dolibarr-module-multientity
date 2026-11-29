<?php
/* Copyright (C) 2026 iProspective <contact@iprospective.fr>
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
 * \file    multientity/entity_card.php
 * \ingroup multientity
 * \brief   Card of an entity: identity, company information, status, sharings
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

require_once DOL_DOCUMENT_ROOT.'/core/class/html.formadmin.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
dol_include_once('/multientity/class/entity.class.php');
dol_include_once('/multientity/class/multientitysharing.class.php');
dol_include_once('/multientity/class/actions_multientity.class.php');
dol_include_once('/multientity/lib/multientity.lib.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array("admin", "companies", "multientity@multientity"));

$id = GETPOSTINT('id');
$action = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');
$cancel = GETPOST('cancel', 'alpha');
$tab = GETPOST('tab', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');

$object = new MultientityEntity($db);
$extrafields = new ExtraFields($db);
$extrafields->fetch_name_optionals_label($object->table_element);

$hookmanager->initHooks(array('multientityentitycard', 'globalcard'));

if ($id > 0 && $object->fetch($id) <= 0) {
	accessforbidden($langs->trans('ErrorRecordNotFound'));
}

// Access control: superadmin with the rights of the module
if (!multientityUserCanManage($user, 'read')) {
	accessforbidden();
}
$permissiontoadd = multientityUserCanManage($user, 'write');
$permissiontodelete = multientityUserCanManage($user, 'delete');

/**
 * Fill the entity and its company information from the posted form
 *
 * @param	MultientityEntity	$object			Entity
 * @param	ExtraFields			$extrafields	Extra fields
 * @return	array<string,string>				Company constants to write
 */
function multientityEntityFromPost($object, $extrafields)
{
	global $db;

	$object->label = GETPOST('label', 'alphanohtml');
	$object->description = GETPOST('description', 'restricthtml');
	$object->visible = (GETPOST('visible', 'alpha') ? 1 : 0);
	$object->position = GETPOSTINT('position');
	$referent = GETPOSTINT('fk_entity_referent');
	$object->fk_entity_referent = ($referent > 0 ? $referent : null);
	$extrafields->setOptionalsFromPost(null, $object);

	$company = array(
		'MAIN_INFO_SOCIETE_NOM' => GETPOST('MAIN_INFO_SOCIETE_NOM', 'alphanohtml'),
		'MAIN_INFO_SOCIETE_ADDRESS' => GETPOST('MAIN_INFO_SOCIETE_ADDRESS', 'alphanohtml'),
		'MAIN_INFO_SOCIETE_ZIP' => GETPOST('MAIN_INFO_SOCIETE_ZIP', 'alphanohtml'),
		'MAIN_INFO_SOCIETE_TOWN' => GETPOST('MAIN_INFO_SOCIETE_TOWN', 'alphanohtml'),
		'MAIN_MONNAIE' => GETPOST('MAIN_MONNAIE', 'aZ09'),
		'MAIN_LANG_DEFAULT' => GETPOST('MAIN_LANG_DEFAULT', 'aZ09'),
		'MAIN_INFO_SOCIETE_COUNTRY' => '',
	);
	$countryid = GETPOSTINT('country_id');
	if ($countryid > 0) {
		$tmp = getCountry($countryid, 'all');
		if (is_array($tmp)) {
			$company['MAIN_INFO_SOCIETE_COUNTRY'] = $countryid.':'.$tmp['code'].':'.$tmp['label'];
		}
	}
	return $company;
}


/*
 * Actions
 */

$parameters = array();
$reshook = $hookmanager->executeHooks('doActions', $parameters, $object, $action);
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($reshook)) {
	if ($cancel) {
		$action = '';
	}

	if ($action == 'add' && $permissiontoadd) {
		$object->active = 1;
		$company = multientityEntityFromPost($object, $extrafields);
		if (trim($company['MAIN_INFO_SOCIETE_NOM']) === '') {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('CompanyName')), null, 'errors');
			$action = 'create';
		} else {
			$db->begin();
			$result = $object->create($user);
			if ($result > 0) {
				$object->id = $result;
				$result = $object->setCompanyInfo($company);
			}
			if ($result > 0) {
				$db->commit();
				setEventMessages($langs->trans('MultientityEntityCreatedActivateModules'), null, 'mesgs');
				header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id));
				exit;
			}
			$db->rollback();
			setEventMessages($object->error, $object->errors, 'errors');
			$action = 'create';
		}
	}

	if ($action == 'update' && $permissiontoadd && $object->id > 0) {
		$company = multientityEntityFromPost($object, $extrafields);
		$db->begin();
		$result = $object->update($user);
		if ($result > 0) {
			$result = $object->setCompanyInfo($company);
		}
		if ($result > 0) {
			$db->commit();
			header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id));
			exit;
		}
		$db->rollback();
		setEventMessages($object->error, $object->errors, 'errors');
		$action = 'edit';
	}

	if (in_array($action, array('enable', 'disable'), true) && $permissiontoadd && $object->id > 0) {
		$object->active = ($action == 'enable' ? 1 : 0);
		if ($action == 'enable') {
			$object->visible = 1;
		}
		if ($object->update($user) > 0) {
			header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id));
			exit;
		}
		setEventMessages($object->error, $object->errors, 'errors');
		$action = '';
	}

	if ($action == 'confirm_delete' && $confirm == 'yes' && $permissiontodelete && $object->id > 0) {
		if (GETPOST('confirmlabel', 'alphanohtml') !== $object->label) {
			setEventMessages($langs->trans('MultientityTypeLabelToConfirm'), null, 'errors');
		} elseif ($object->delete($user) > 0) {
			setEventMessages($langs->trans('RecordDeleted'), null, 'mesgs');
			header('Location: '.dol_buildpath('/multientity/entity_list.php', 1));
			exit;
		} else {
			setEventMessages($object->error, $object->errors, 'errors');
		}
		$action = '';
	}

	if ($action == 'savesharing' && $permissiontoadd && $object->id > 0) {
		$db->begin();
		$error = 0;
		$keys = array_merge(array_keys(MultientitySharing::$families), array_keys(MultientitySharing::$numberings));
		foreach ($keys as $key) {
			$enabledkey = (isset(MultientitySharing::$families[$key]) ? MultientitySharing::isFamilyEnabled($key) : MultientitySharing::isNumberingEnabled($key));
			if (!$enabledkey) {
				continue;
			}
			$ids = GETPOST('sharing_'.$key, 'array:int');
			if ($object->setSharing($user, $key, is_array($ids) ? $ids : array()) < 0) {
				$error++;
			}
		}
		if ($error) {
			$db->rollback();
			setEventMessages($object->error, $object->errors, 'errors');
		} else {
			$db->commit();
			setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
		}
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&tab=sharing');
		exit;
	}
}


/*
 * View
 */

$form = new Form($db);
$formadmin = new FormAdmin($db);
$mcobject = new ActionsMultientity($db);

$title = $langs->trans('MultientityEntity');
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-multientity page-card');

$company = $object->getCompanyInfo();
if ($action == 'create' || $action == 'edit') {
	foreach (array_keys($company) as $name) {
		if (GETPOSTISSET($name)) {
			$company[$name] = GETPOST($name, 'alphanohtml');
		}
	}
}
$countryid = 0;
if (!empty($company['MAIN_INFO_SOCIETE_COUNTRY'])) {
	$tmp = explode(':', $company['MAIN_INFO_SOCIETE_COUNTRY']);
	$countryid = (int) $tmp[0];
}
if (GETPOSTISSET('country_id')) {
	$countryid = GETPOSTINT('country_id');
}

if (($action == 'create' && $permissiontoadd) || ($action == 'edit' && $permissiontoadd && $object->id > 0)) {
	$iscreate = ($action == 'create');
	print load_fiche_titre($langs->trans($iscreate ? 'MultientityNewEntity' : 'MultientityEntity'), '', 'multicompany');

	print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="'.($iscreate ? 'add' : 'update').'">';
	if (!$iscreate) {
		print '<input type="hidden" name="id" value="'.((int) $object->id).'">';
		print dol_get_fiche_head(multientityEntityPrepareHead($object), 'card', $title, 0, 'multicompany');
	} else {
		print dol_get_fiche_head(array(), '');
	}

	$label = GETPOSTISSET('label') ? GETPOST('label', 'alphanohtml') : $object->label;
	$visible = GETPOSTISSET('visible') ? (int) GETPOST('visible', 'alpha') : ($iscreate ? getDolGlobalInt('MULTIENTITY_VISIBLE_BY_DEFAULT', 1) : (int) $object->visible);
	$exclude = ($object->id > 0 ? array((int) $object->id) : false);

	print '<table class="border centpercent tableforfieldcreate">';
	print '<tr><td class="titlefieldcreate fieldrequired">'.$langs->trans('Label').'</td><td><input type="text" class="minwidth300" name="label" value="'.dol_escape_htmltag($label).'" autofocus></td></tr>';
	print '<tr><td class="fieldrequired">'.$langs->trans('CompanyName').'</td><td><input type="text" class="minwidth300" name="MAIN_INFO_SOCIETE_NOM" value="'.dol_escape_htmltag($company['MAIN_INFO_SOCIETE_NOM']).'"></td></tr>';
	print '<tr><td>'.$langs->trans('Address').'</td><td><textarea name="MAIN_INFO_SOCIETE_ADDRESS" class="quatrevingtpercent" rows="3">'.dol_escape_htmltag($company['MAIN_INFO_SOCIETE_ADDRESS']).'</textarea></td></tr>';
	print '<tr><td>'.$langs->trans('Zip').' / '.$langs->trans('Town').'</td><td><input type="text" class="maxwidth100" name="MAIN_INFO_SOCIETE_ZIP" value="'.dol_escape_htmltag($company['MAIN_INFO_SOCIETE_ZIP']).'"> <input type="text" class="minwidth200" name="MAIN_INFO_SOCIETE_TOWN" value="'.dol_escape_htmltag($company['MAIN_INFO_SOCIETE_TOWN']).'"></td></tr>';
	print '<tr><td>'.$langs->trans('Country').'</td><td>'.$form->select_country($countryid, 'country_id').'</td></tr>';
	print '<tr><td>'.$langs->trans('Currency').'</td><td>'.$form->selectCurrency($company['MAIN_MONNAIE'] ? $company['MAIN_MONNAIE'] : getDolGlobalString('MAIN_MONNAIE'), 'MAIN_MONNAIE').'</td></tr>';
	print '<tr><td>'.$langs->trans('DefaultLanguage').'</td><td>'.$formadmin->select_language($company['MAIN_LANG_DEFAULT'] ? $company['MAIN_LANG_DEFAULT'] : getDolGlobalString('MAIN_LANG_DEFAULT'), 'MAIN_LANG_DEFAULT', 1).'</td></tr>';
	print '<tr><td>'.$langs->trans('Description').'</td><td><textarea name="description" class="quatrevingtpercent" rows="3">'.dol_escape_htmltag(GETPOSTISSET('description') ? GETPOST('description', 'restricthtml') : (string) $object->description).'</textarea></td></tr>';
	if ((int) $object->id !== 1) {
		print '<tr><td>'.$langs->trans('MultientityVisible').'</td><td><input type="checkbox" name="visible" value="1"'.($visible ? ' checked' : '').'></td></tr>';
	} else {
		print '<input type="hidden" name="visible" value="1">';
	}
	print '<tr><td>'.$langs->trans('Position').'</td><td><input type="text" class="maxwidth50" name="position" value="'.((int) (GETPOSTISSET('position') ? GETPOSTINT('position') : $object->position)).'"></td></tr>';
	print '<tr><td>'.$form->textwithpicto($langs->trans('MultientityReferent'), $langs->trans('MultientityReferentHelp')).'</td><td>'.$mcobject->select_entities((int) (GETPOSTISSET('fk_entity_referent') ? GETPOSTINT('fk_entity_referent') : $object->fk_entity_referent), 'fk_entity_referent', '', false, $exclude, true).'</td></tr>';

	$parameters = array();
	$reshook = $hookmanager->executeHooks('formObjectOptions', $parameters, $object, $action);
	print $hookmanager->resPrint;
	if (empty($reshook)) {
		print $object->showOptionals($extrafields, $iscreate ? 'create' : 'edit');
	}
	print '</table>';

	print dol_get_fiche_end();
	print $form->buttonsSaveCancel($iscreate ? 'Create' : 'Save');
	print '</form>';
} elseif ($object->id > 0) {
	$head = multientityEntityPrepareHead($object);
	print dol_get_fiche_head($head, ($tab == 'sharing' ? 'sharing' : 'card'), $title, -1, 'multicompany');

	if ($action == 'delete' && $permissiontodelete) {
		$formquestion = array(array('type' => 'text', 'name' => 'confirmlabel', 'label' => $langs->trans('MultientityTypeLabelToConfirm'), 'value' => ''));
		print $form->formconfirm($_SERVER['PHP_SELF'].'?id='.((int) $object->id), $langs->trans('Delete'), $langs->trans('MultientityConfirmDelete', $object->label), 'confirm_delete', $formquestion, 0, 1);
	}

	$linkback = '<a href="'.dol_buildpath('/multientity/entity_list.php', 1).'?restore_lastsearch_values=1">'.$langs->trans("BackToList").'</a>';
	$object->ref = (string) $object->id;
	dol_banner_tab($object, 'id', $linkback, 1, 'rowid', 'label', '<div class="refidno">'.dol_escape_htmltag((string) $object->label).'</div>');

	print '<div class="fichecenter"><div class="underbanner clearboth"></div>';

	if ($tab == 'sharing') {
		$entities = $mcobject->getEntitiesList(false, false, false);
		unset($entities[(int) $object->id]);
		$sharings = $object->getSharings();

		if (!getDolGlobalString(MultientitySharing::GLOBAL_CONSTANT)) {
			print info_admin($langs->trans('MultientitySharingsDisabled'), 0, 0, 'warning');
		}
		print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="savesharing">';
		print '<input type="hidden" name="id" value="'.((int) $object->id).'">';
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre"><td class="titlefield">'.$langs->trans('MultientitySharingFamily').'</td><td>'.$langs->trans('MultientityEntitiesVisibleHere').'</td></tr>';
		$nb = 0;
		foreach (MultientitySharing::$families as $family => $def) {
			if (!MultientitySharing::isFamilyEnabled($family)) {
				continue;
			}
			$nb++;
			$selected = (isset($sharings[$family]) ? $sharings[$family] : array());
			print '<tr class="oddeven"><td>'.$langs->trans('MultientityFamily_'.$family).'</td><td>';
			print $permissiontoadd ? $form->multiselectarray('sharing_'.$family, $entities, $selected, 0, 0, 'minwidth300') : dol_escape_htmltag(implode(', ', array_intersect_key($entities, array_flip($selected))));
			print '</td></tr>';
		}
		foreach (MultientitySharing::$numberings as $group => $def) {
			if (!MultientitySharing::isNumberingEnabled($group)) {
				continue;
			}
			$nb++;
			$selected = (isset($sharings[$group]) ? $sharings[$group] : array());
			print '<tr class="oddeven"><td>'.$langs->trans('MultientityNumbering_'.$group).'</td><td>';
			print $permissiontoadd ? $form->multiselectarray('sharing_'.$group, $entities, $selected, 0, 0, 'minwidth300') : dol_escape_htmltag(implode(', ', array_intersect_key($entities, array_flip($selected))));
			print '</td></tr>';
		}
		if (!$nb) {
			print '<tr class="oddeven"><td colspan="2"><span class="opacitymedium">'.$langs->trans('MultientityNoFamilyEnabled').'</span></td></tr>';
		}
		print '</table>';
		if ($nb && $permissiontoadd) {
			print $form->buttonsSaveCancel('Save', '');
		}
		print '</form>';
	} else {
		$referentlabel = '';
		if (!empty($object->fk_entity_referent) && $mcobject->getInfo((int) $object->fk_entity_referent) > 0) {
			$referentlabel = $mcobject->label;
		}
		$countrylabel = '';
		if (!empty($company['MAIN_INFO_SOCIETE_COUNTRY'])) {
			$tmp = explode(':', $company['MAIN_INFO_SOCIETE_COUNTRY']);
			$countrylabel = (isset($tmp[2]) ? $tmp[2] : '');
		}
		print '<table class="border centpercent tableforfield">';
		print '<tr><td class="titlefield">'.$langs->trans('CompanyName').'</td><td>'.dol_escape_htmltag($company['MAIN_INFO_SOCIETE_NOM']).'</td></tr>';
		print '<tr><td>'.$langs->trans('Address').'</td><td>'.dol_nl2br(dol_escape_htmltag($company['MAIN_INFO_SOCIETE_ADDRESS'])).'</td></tr>';
		print '<tr><td>'.$langs->trans('Zip').' / '.$langs->trans('Town').'</td><td>'.dol_escape_htmltag(trim($company['MAIN_INFO_SOCIETE_ZIP'].' '.$company['MAIN_INFO_SOCIETE_TOWN'])).'</td></tr>';
		print '<tr><td>'.$langs->trans('Country').'</td><td>'.dol_escape_htmltag($countrylabel).'</td></tr>';
		print '<tr><td>'.$langs->trans('Currency').'</td><td>'.dol_escape_htmltag($company['MAIN_MONNAIE']).'</td></tr>';
		print '<tr><td>'.$langs->trans('DefaultLanguage').'</td><td>'.dol_escape_htmltag($company['MAIN_LANG_DEFAULT']).'</td></tr>';
		print '<tr><td>'.$langs->trans('Description').'</td><td>'.dol_nl2br(dol_escape_htmltag((string) $object->description)).'</td></tr>';
		print '<tr><td>'.$langs->trans('MultientityVisible').'</td><td>'.yn($object->visible).'</td></tr>';
		print '<tr><td>'.$langs->trans('Position').'</td><td>'.((int) $object->position).'</td></tr>';
		print '<tr><td>'.$langs->trans('MultientityReferent').'</td><td>'.dol_escape_htmltag($referentlabel).'</td></tr>';
		include DOL_DOCUMENT_ROOT.'/core/tpl/extrafields_view.tpl.php';
		print '</table>';
	}
	print '</div>';
	print dol_get_fiche_end();

	// Buttons
	if ($tab != 'sharing') {
		print '<div class="tabsAction">';
		$parameters = array();
		$reshook = $hookmanager->executeHooks('addMoreActionsButtons', $parameters, $object, $action);
		if (empty($reshook)) {
			print dolGetButtonAction('', $langs->trans('Modify'), 'default', $_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&action=edit&token='.newToken(), '', $permissiontoadd);
			if ((int) $object->id !== 1) {
				if ($object->active) {
					print dolGetButtonAction('', $langs->trans('Disable'), 'default', $_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&action=disable&token='.newToken(), '', $permissiontoadd && (int) $object->id !== (int) $conf->entity);
				} else {
					print dolGetButtonAction('', $langs->trans('Enable'), 'default', $_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&action=enable&token='.newToken(), '', $permissiontoadd);
					print dolGetButtonAction('', $langs->trans('Delete'), 'delete', $_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&action=delete&token='.newToken(), '', $permissiontodelete && (int) $object->id !== (int) $conf->entity);
				}
			}
		}
		print '</div>';
	}
} else {
	accessforbidden($langs->trans('ErrorRecordNotFound'));
}

llxFooter();
$db->close();
