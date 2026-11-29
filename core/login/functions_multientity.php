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
 * \file    multientity/core/login/functions_multientity.php
 * \ingroup multientity
 * \brief   Login without entity combo: the entity of the user is found after the login.
 *
 * Enabled with $dolibarr_main_authentication = 'multientity,dolibarr' in conf.php and the option
 * "Hide the entity combo on the login page". The password is checked by the core function
 * check_user_password_dolibarr() (hash, brute force protection, logs): nothing is reimplemented here.
 */

include_once DOL_DOCUMENT_ROOT.'/core/login/functions_dolibarr.php';
dol_include_once('/multientity/class/actions_multientity.class.php');

/**
 * Check a login and a password, in the entity of the user
 *
 * @param	string	$usertotest		Login
 * @param	string	$passwordtotest	Password
 * @param	int		$entitytotest	Entity asked (ignored: there is no combo)
 * @return	string|false			Login if OK, false otherwise
 */
function check_user_password_multientity($usertotest, $passwordtotest, $entitytotest = 1)
{
	global $db, $langs, $mc;

	if (!isModEnabled('multientity') || !is_object($mc) || empty($usertotest)) {
		return false;
	}
	if (!getDolGlobalInt('MULTIENTITY_HIDE_LOGIN_COMBOBOX')) {
		$langs->load('multientity@multientity');
		$_SESSION['dol_loginmesg'] = $langs->transnoentitiesnoconv('ErrorDropDownListOfEntitiesMustBeHidden');
		return false;
	}

	// Find the user in any entity, then its login entity
	$sql = "SELECT rowid, admin, entity, statut FROM ".$db->prefix()."user";
	$sql .= " WHERE login = '".$db->escape($usertotest)."'";
	if (preg_match('/@/', $usertotest)) {
		$sql .= " OR email = '".$db->escape($usertotest)."'";
	}
	$sql .= " ORDER BY entity ASC";
	$resql = $db->query($sql);
	$obj = ($resql ? $db->fetch_object($resql) : null);
	if (!$obj || empty($obj->statut)) {
		// Let the core check fail the standard way (message, brute force delay)
		return check_user_password_dolibarr($usertotest, $passwordtotest, 1);
	}
	$entity = $mc->getLoginEntityOfUser($obj);
	if ($entity <= 0) {
		dol_syslog("functions_multientity::check_user_password_multientity no accessible entity for user ".((int) $obj->rowid), LOG_NOTICE);
		// Run the core check anyway for its logs and brute force delay, but always refuse
		check_user_password_dolibarr($usertotest, $passwordtotest, 1);
		return false;
	}

	$login = check_user_password_dolibarr($usertotest, $passwordtotest, $entity);
	if ($login) {
		// Read by the core after the login (Dolibarr 25+), and applied by the hook afterLogin otherwise
		$GLOBALS['entitytotest'] = $entity;
		ActionsMultientity::$loginentity = $entity;
	}
	return $login;
}
