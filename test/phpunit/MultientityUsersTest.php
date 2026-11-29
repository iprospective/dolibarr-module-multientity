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
 * \file    multientity/test/phpunit/MultientityUsersTest.php
 * \ingroup multientity
 * \brief   Tests of users, groups per entity and rights (lot L4). Run in a transaction rolled back at the end.
 */

require_once __DIR__.'/bootstrap.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/usergroup.class.php';

/**
 * Class MultientityUsersTest
 */
class MultientityUsersTest extends PHPUnit\Framework\TestCase
{
	/**
	 * @var stdClass Saved constants
	 */
	private $savglobal;

	/**
	 * Start a transaction
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		global $conf, $db;

		$this->savglobal = clone $conf->global;
		$db->begin();
	}

	/**
	 * Roll back
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf, $db, $mc;

		$db->rollback();
		$conf->global = $this->savglobal;
		$mc->clearCache();
	}

	/**
	 * Right required by each action on a shared object (CA-L4-8, 9)
	 *
	 * @return void
	 */
	public function testRequiredRight()
	{
		global $conf;

		$conf->global->MAIN_USE_ADVANCED_PERMS = '1';
		$this->assertNull(MultientityUsers::getRequiredRight('product', ''));
		$this->assertNull(MultientityUsers::getRequiredRight('product', 'builddoc'));
		$this->assertSame(array('product', 'write'), MultientityUsers::getRequiredRight('product', 'update'));
		$this->assertSame(array('product', 'write'), MultientityUsers::getRequiredRight('product', 'edit'));
		$this->assertSame(array('product', 'delete'), MultientityUsers::getRequiredRight('product', 'confirm_delete'));
		$this->assertSame(array('propal', 'write'), MultientityUsers::getRequiredRight('propal', 'updateline'));
		$this->assertSame(array('propal', 'write'), MultientityUsers::getRequiredRight('propal', 'confirm_deleteline'), 'Deleting a line is a modification');
		$this->assertSame(array('propal_advance', 'validate'), MultientityUsers::getRequiredRight('propal', 'confirm_validate'));
		$this->assertSame(array('propal_advance', 'send'), MultientityUsers::getRequiredRight('propal', 'send'));
		$this->assertSame(array('propal', 'close'), MultientityUsers::getRequiredRight('propal', 'confirm_closeas'));
		$conf->global->MAIN_USE_ADVANCED_PERMS = '0';
		$this->assertSame(array('propal', 'write'), MultientityUsers::getRequiredRight('propal', 'confirm_validate'));
	}

	/**
	 * The last superadmin can't be removed (CA-L4-2)
	 *
	 * @return void
	 */
	public function testLastSuperAdmin()
	{
		global $db, $user;

		$this->assertTrue(MultientityUsers::isSuperAdmin($user));
		// Make the current user the only active superadmin
		$db->query("UPDATE ".$db->prefix()."user SET statut = 0 WHERE admin = 1 AND entity = 0 AND rowid <> ".((int) $user->id));
		$this->assertSame(0, MultientityUsers::countSuperAdmins($db, (int) $user->id));
		$this->assertTrue(MultientityUsers::removesLastSuperAdmin($db, $user, 0, 0), 'Admin flag removed');
		$this->assertTrue(MultientityUsers::removesLastSuperAdmin($db, $user, 1, 2), 'Moved to an entity');
		$this->assertTrue(MultientityUsers::removesLastSuperAdmin($db, $user, 1, 0, 0), 'Disabled');
		$this->assertFalse(MultientityUsers::removesLastSuperAdmin($db, $user, 1, 0, 1), 'Unchanged');
		$other = (object) array('id' => 999999, 'admin' => 1, 'entity' => 2);
		$this->assertFalse(MultientityUsers::removesLastSuperAdmin($db, $other, 0, 2), 'Not a superadmin');
	}

	/**
	 * Groups per entity, and users visible in an entity in transverse mode (CA-L4-4, 7)
	 *
	 * @return void
	 */
	public function testGroupsPerEntity()
	{
		global $db, $user;

		$group = new UserGroup($db);
		$group->name = 'Test group '.mt_rand(1000, 9999);
		$group->entity = 1;
		$this->assertGreaterThan(0, $group->create());
		$member = new User($db);
		$member->login = 'metest'.mt_rand(1000, 9999);
		$member->lastname = 'Test';
		$this->assertGreaterThan(0, $member->create($user));

		$this->assertGreaterThan(0, $member->SetInGroup((int) $group->id, 2));
		$this->assertGreaterThan(0, $member->SetInGroup((int) $group->id, 3));
		$groups = MultientityUsers::getGroupsOfUser($db, (int) $member->id);
		$this->assertSame(array(2, 3), $groups[(int) $group->id]['entities']);
		$this->assertGreaterThan(0, $member->RemoveFromGroup((int) $group->id, 3));
		$members = MultientityUsers::getMembersOfGroup($db, (int) $group->id);
		$this->assertSame(array(2), $members[(int) $member->id]['entities']);

		// SQL filter of the users of an entity
		$ids = array();
		foreach (array(2, 3) as $entity) {
			$resql = $db->query("SELECT u.rowid FROM ".$db->prefix()."user as u WHERE ".MultientityUsers::sqlUsersOfEntity($db, $entity));
			$this->assertNotFalse($resql);
			$ids[$entity] = array();
			while ($obj = $db->fetch_object($resql)) {
				$ids[$entity][] = (int) $obj->rowid;
			}
		}
		$this->assertContains((int) $member->id, $ids[2]);
		$this->assertNotContains((int) $member->id, $ids[3]);
		$this->assertContains((int) $user->id, $ids[3], 'Superadmins are visible everywhere');
	}

	/**
	 * checkRight() reads each user once per request, and never the current user (L9 cache)
	 *
	 * @return	void
	 */
	public function testCheckRightCache()
	{
		global $db, $user, $mc;

		$mc->clearCache();
		$entities = array_keys($mc->loadEntities());
		$real = $mc->db;
		$counter = new MultientityCountingDb($real);
		$mc->db = $counter;
		foreach ($entities as $id) {
			$mc->checkRight((int) $user->id, $id);
		}
		$this->assertSame(0, $counter->n, 'Current user: no query');
		$other = new User($db);
		$other->login = 'metest'.mt_rand(10000, 99999);
		$other->lastname = 'Test';
		$mc->db = $real;
		$this->assertGreaterThan(0, $other->create($user));
		$mc->db = $counter;
		foreach ($entities as $id) {
			$mc->checkRight((int) $other->id, $id);
		}
		$mc->db = $real;
		$this->assertLessThanOrEqual(2, $counter->n, 'Other user: read once (and his groups once)');
	}

	/**
	 * Only active entities are accepted from a form
	 *
	 * @return void
	 */
	public function testFilterActiveEntities()
	{
		$entities = array(1 => array('active' => 1), 2 => array('active' => 0), 3 => array('active' => 1));
		$this->assertSame(array(1, 3), MultientityUsers::filterActiveEntities(array('1', 2, '3', '3', 'x', -1, 99), $entities));
	}
}

/**
 * Database wrapper counting the queries
 */
class MultientityCountingDb
{
	/**
	 * @var int Number of queries
	 */
	public $n = 0;

	/**
	 * @var DoliDB Real handler
	 */
	public $real;

	/**
	 * Constructor
	 *
	 * @param	DoliDB	$real	Real handler
	 */
	public function __construct($real)
	{
		$this->real = $real;
	}

	/**
	 * Count and run a query
	 *
	 * @param	string	$sql	Query
	 * @return	mixed			Result
	 */
	public function query($sql)
	{
		$this->n++;
		return $this->real->query($sql);
	}

	/**
	 * Other methods of the handler
	 *
	 * @param	string		$method		Method
	 * @param	mixed[]		$args		Arguments
	 * @return	mixed					Result
	 */
	public function __call($method, $args)
	{
		return call_user_func_array(array($this->real, $method), $args);
	}
}
