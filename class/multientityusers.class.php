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
 * \file    multientity/class/multientityusers.class.php
 * \ingroup multientity
 * \brief   Users and rights in a multi-entity installation: groups per entity, superadmins,
 *          rights required on the objects shared by another entity. No HTML here.
 */

/**
 * Class MultientityUsers
 */
class MultientityUsers
{
	/**
	 * Objects shared by another entity whose actions are controlled: hook context => module right object
	 *
	 * @var array<string,string>
	 */
	public static $sharedcontexts = array(
		'thirdpartycard' => 'thirdparty',
		'contactcard' => 'contact',
		'productcard' => 'product',
		'propalcard' => 'propal',
	);

	/**
	 * Actions that only display the object: no right of the module required
	 *
	 * @var string[]
	 */
	public static $readactions = array('', 'view', 'list', 'presend', 'preview', 'builddoc', 'remove_file_confirm');

	/**
	 * Is the user a superadmin (admin of all entities)
	 *
	 * @param	User|stdClass	$u	User
	 * @return	bool				True if superadmin
	 */
	public static function isSuperAdmin($u)
	{
		return (is_object($u) && !empty($u->admin) && empty($u->entity));
	}

	/**
	 * Is the transverse mode enabled
	 *
	 * @return	bool	True if enabled
	 */
	public static function isTransverse()
	{
		return (bool) getDolGlobalInt('MULTICOMPANY_TRANSVERSE_MODE');
	}

	/**
	 * Right of the module required by an action on an object of another entity
	 *
	 * @param	string	$object		Right object: thirdparty, contact, product, propal
	 * @param	string	$action		Action of the card
	 * @return	array{0:string,1:string}|null	Right (object, permission), or null if none is required
	 */
	public static function getRequiredRight($object, $action)
	{
		$action = (string) $action;
		if (in_array($action, self::$readactions, true)) {
			return null;
		}
		if ($action === 'delete' || $action === 'confirm_delete') {
			return array($object, 'delete');
		}
		if ($object === 'propal') {
			$advanced = getDolGlobalString('MAIN_USE_ADVANCED_PERMS');
			if (preg_match('/^(confirm_)?valid/', $action)) {
				return ($advanced ? array('propal_advance', 'validate') : array('propal', 'write'));
			}
			if ($action === 'send') {
				return ($advanced ? array('propal_advance', 'send') : array('propal', 'write'));
			}
			if (preg_match('/^(confirm_)?(close|setstatut|classify|reopen)/', $action)) {
				return array('propal', 'close');
			}
		}
		return array($object, 'write');
	}

	/**
	 * Can the user run an action on an object of another entity
	 *
	 * @param	User	$u			User
	 * @param	string	$object		Right object
	 * @param	string	$action		Action
	 * @return	bool				True if allowed
	 */
	public static function canActOnSharedObject($u, $object, $action)
	{
		$right = self::getRequiredRight($object, $action);
		if ($right === null || self::isSuperAdmin($u)) {
			return true;
		}
		return (bool) $u->hasRight('multientity', $right[0], $right[1]);
	}

	/**
	 * Number of active superadmins
	 *
	 * @param	DoliDB	$db			Database handler
	 * @param	int		$excludeid	User id not to count
	 * @return	int					Number
	 */
	public static function countSuperAdmins($db, $excludeid = 0)
	{
		$sql = "SELECT COUNT(rowid) as nb FROM ".$db->prefix()."user WHERE admin = 1 AND entity = 0 AND statut = 1";
		if ($excludeid > 0) {
			$sql .= " AND rowid <> ".((int) $excludeid);
		}
		$resql = $db->query($sql);
		$obj = ($resql ? $db->fetch_object($resql) : null);
		return ($obj ? (int) $obj->nb : 0);
	}

	/**
	 * Would a change remove the last superadmin
	 *
	 * @param	DoliDB	$db			Database handler
	 * @param	User	$target		User being changed (before the change)
	 * @param	int		$newadmin	Admin flag after the change
	 * @param	int		$newentity	Entity after the change
	 * @param	int		$newstatus	Status after the change
	 * @return	bool				True if the change is refused
	 */
	public static function removesLastSuperAdmin($db, $target, $newadmin, $newentity, $newstatus = 1)
	{
		if (!self::isSuperAdmin($target)) {
			return false;
		}
		if (!empty($newadmin) && empty($newentity) && !empty($newstatus)) {
			return false;
		}
		return (self::countSuperAdmins($db, (int) $target->id) === 0);
	}

	/**
	 * Groups of a user, with the entities where the user is member
	 *
	 * @param	DoliDB	$db		Database handler
	 * @param	int		$userid	User id
	 * @return	array<int,array{id:int,name:string,entities:int[]}>	Groups by id
	 */
	public static function getGroupsOfUser($db, $userid)
	{
		$result = array();
		$sql = "SELECT g.rowid, g.nom as name, ug.entity FROM ".$db->prefix()."usergroup_user as ug";
		$sql .= " INNER JOIN ".$db->prefix()."usergroup as g ON g.rowid = ug.fk_usergroup";
		$sql .= " WHERE ug.fk_user = ".((int) $userid)." ORDER BY g.nom, ug.entity";
		$resql = $db->query($sql);
		if ($resql) {
			while ($obj = $db->fetch_object($resql)) {
				$id = (int) $obj->rowid;
				if (!isset($result[$id])) {
					$result[$id] = array('id' => $id, 'name' => (string) $obj->name, 'entities' => array());
				}
				$result[$id]['entities'][] = (int) $obj->entity;
			}
		}
		return $result;
	}

	/**
	 * Members of a group, with the entities where they are members
	 *
	 * @param	DoliDB	$db			Database handler
	 * @param	int		$groupid	Group id
	 * @return	array<int,array{id:int,login:string,firstname:string,lastname:string,entities:int[]}>	Users by id
	 */
	public static function getMembersOfGroup($db, $groupid)
	{
		$result = array();
		$sql = "SELECT u.rowid, u.login, u.firstname, u.lastname, ug.entity FROM ".$db->prefix()."usergroup_user as ug";
		$sql .= " INNER JOIN ".$db->prefix()."user as u ON u.rowid = ug.fk_user";
		$sql .= " WHERE ug.fk_usergroup = ".((int) $groupid)." ORDER BY u.lastname, u.firstname, ug.entity";
		$resql = $db->query($sql);
		if ($resql) {
			while ($obj = $db->fetch_object($resql)) {
				$id = (int) $obj->rowid;
				if (!isset($result[$id])) {
					$result[$id] = array('id' => $id, 'login' => (string) $obj->login, 'firstname' => (string) $obj->firstname, 'lastname' => (string) $obj->lastname, 'entities' => array());
				}
				$result[$id]['entities'][] = (int) $obj->entity;
			}
		}
		return $result;
	}

	/**
	 * Keep only the ids of active entities
	 *
	 * @param	array<int|string>	$ids		Posted ids
	 * @param	array<int,array{active:int}>	$entities	Entities by id
	 * @return	int[]								Valid ids
	 */
	public static function filterActiveEntities($ids, $entities)
	{
		$result = array();
		foreach ((array) $ids as $id) {
			$id = (int) $id;
			if ($id > 0 && !empty($entities[$id]['active'])) {
				$result[$id] = $id;
			}
		}
		return array_values($result);
	}

	/**
	 * SQL condition of the users visible in the current entity, in transverse mode:
	 * superadmins and users who have a group in the entity
	 *
	 * @param	DoliDB	$db			Database handler
	 * @param	int		$entity		Current entity
	 * @param	string	$alias		Alias of the user table
	 * @return	string				SQL condition (without WHERE nor AND)
	 */
	public static function sqlUsersOfEntity($db, $entity, $alias = 'u')
	{
		$alias = preg_replace('/[^a-z0-9_]/i', '', $alias);
		return "(".$alias.".admin = 1 AND ".$alias.".entity = 0) OR ".$alias.".rowid IN (SELECT ugme.fk_user FROM ".$db->prefix()."usergroup_user as ugme WHERE ugme.entity = ".((int) $entity).")";
	}
}
