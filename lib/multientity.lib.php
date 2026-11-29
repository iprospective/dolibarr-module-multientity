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
 * \file    multientity/lib/multientity.lib.php
 * \ingroup multientity
 * \brief   Library of the multientity module (tabs, access checks)
 */

/**
 * Tabs of the setup pages of the module
 *
 * @return	array<int,array{0:string,1:string,2:string}>	Tabs
 */
function multientityAdminPrepareHead()
{
	global $langs, $conf;

	$langs->load("multientity@multientity");

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/multientity/admin/setup.php", 1);
	$head[$h][1] = $langs->trans("Settings");
	$head[$h][2] = 'settings';
	$h++;

	$head[$h][0] = dol_buildpath("/multientity/admin/entity_extrafields.php", 1);
	$head[$h][1] = $langs->trans("ExtraFields");
	$head[$h][2] = 'entity_extrafields';
	$h++;

	$head[$h][0] = dol_buildpath("/multientity/admin/migration.php", 1);
	$head[$h][1] = $langs->trans("MultientityMigration");
	$head[$h][2] = 'migration';
	$h++;

	$head[$h][0] = dol_buildpath("/multientity/admin/about.php", 1);
	$head[$h][1] = $langs->trans("About");
	$head[$h][2] = 'about';
	$h++;

	complete_head_from_modules($conf, $langs, null, $head, $h, 'multientity@multientity');
	complete_head_from_modules($conf, $langs, null, $head, $h, 'multientity@multientity', 'remove');

	return $head;
}

/**
 * Tabs of the entity card
 *
 * @param	MultientityEntity	$object		Entity
 * @return	array<int,array{0:string,1:string,2:string}>	Tabs
 */
function multientityEntityPrepareHead($object)
{
	global $langs, $conf;

	$langs->load("multientity@multientity");

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/multientity/entity_card.php", 1).'?id='.((int) $object->id);
	$head[$h][1] = $langs->trans("MultientityEntity");
	$head[$h][2] = 'card';
	$h++;

	$head[$h][0] = dol_buildpath("/multientity/entity_card.php", 1).'?id='.((int) $object->id).'&tab=sharing';
	$head[$h][1] = $langs->trans("MultientitySharings");
	$head[$h][2] = 'sharing';
	$h++;

	complete_head_from_modules($conf, $langs, $object, $head, $h, 'multientity_entity@multientity');
	complete_head_from_modules($conf, $langs, $object, $head, $h, 'multientity_entity@multientity', 'remove');

	return $head;
}

/**
 * Can the user manage the entities: superadmin and the right of the module
 *
 * @param	User	$user		User
 * @param	string	$action		'read', 'write' or 'delete'
 * @return	bool				True if allowed
 */
function multientityUserCanManage($user, $action = 'read')
{
	if (!is_object($user) || empty($user->admin) || !empty($user->entity)) {
		return false;
	}
	return (bool) $user->hasRight('multientity', 'entity', $action);
}
