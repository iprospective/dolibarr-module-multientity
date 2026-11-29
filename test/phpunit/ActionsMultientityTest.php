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
 * \file    multientity/test/phpunit/ActionsMultientityTest.php
 * \ingroup multientity
 * \brief   Tests of the multi-entity object ($mc) and of the entities. Run in a transaction rolled back at the end.
 */

require_once __DIR__.'/bootstrap.php';

/**
 * Class ActionsMultientityTest
 */
class ActionsMultientityTest extends PHPUnit\Framework\TestCase
{
	/**
	 * @var stdClass Saved constants
	 */
	private $savglobal;

	/**
	 * @var int Saved current entity
	 */
	private $saventity;

	/**
	 * Start a transaction and save the configuration
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		global $conf, $db;

		$this->savglobal = clone $conf->global;
		$this->saventity = $conf->entity;
		$db->begin();
	}

	/**
	 * Roll back and restore the configuration
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf, $db;

		$db->rollback();
		$conf->global = $this->savglobal;
		$conf->entity = $this->saventity;
	}

	/**
	 * Create an entity for the test
	 *
	 * @param	string	$label	Label
	 * @return	MultientityEntity	Entity
	 */
	private function createEntity($label)
	{
		global $db, $user;

		$entity = new MultientityEntity($db);
		$entity->label = $label.' '.dol_print_date(dol_now(), 'dayhourlog').mt_rand(100, 999);
		$entity->active = 1;
		$entity->visible = 1;
		$id = $entity->create($user);
		$this->assertGreaterThan(0, $id, (string) $entity->error.' '.implode(', ', (array) $entity->errors).' '.$id);
		$entity->fetch($id);
		return $entity;
	}

	/**
	 * The core loaded $mc from this module
	 *
	 * @return void
	 */
	public function testMcIsLoaded()
	{
		global $mc;

		$this->assertTrue(isMultiEntity());
		$this->assertInstanceOf('ActionsMultientity', $mc);
	}

	/**
	 * Entities: unique label, company constants, accounting journals, master entity protected (CA-L2-1, 2, 4, 7)
	 *
	 * @return void
	 */
	public function testEntityCrud()
	{
		global $db, $user;

		$b = $this->createEntity('Test B');
		$this->assertSame(1, $b->setCompanyInfo(array('MAIN_INFO_SOCIETE_NOM' => 'B SAS')));
		$info = $b->getCompanyInfo();
		$this->assertSame('B SAS', $info['MAIN_INFO_SOCIETE_NOM']);

		$dup = new MultientityEntity($db);
		$dup->label = strtoupper($b->label);
		$this->assertLessThan(0, $dup->create($user), 'Duplicate label (case insensitive)');

		$resql = $db->query("SELECT COUNT(rowid) as nb FROM ".$db->prefix()."accounting_journal WHERE entity = ".((int) $b->id));
		if ($resql) {
			$this->assertSame(7, (int) $db->fetch_object($resql)->nb);
		}

		$master = new MultientityEntity($db);
		$master->fetch(1);
		$master->active = 0;
		$this->assertLessThan(0, $master->update($user), 'Master entity cannot be disabled');
		$this->assertLessThan(0, $master->delete($user), 'Master entity cannot be deleted');

		$this->assertLessThan(0, $b->delete($user), 'An active entity cannot be deleted');
		$b->active = 0;
		$this->assertGreaterThan(0, $b->update($user));
		$this->assertSame(0, (int) $b->visible, 'A disabled entity is hidden');
		$this->assertGreaterThan(0, $b->delete($user));
	}

	/**
	 * getEntity() with sharings (CA-L5-2, 3, 4, 5)
	 *
	 * @return void
	 */
	public function testGetEntity()
	{
		global $conf, $db, $user, $mc;

		if (!isModEnabled('societe')) {
			$this->markTestSkipped('Module societe disabled');
		}
		$b = $this->createEntity('Test B');
		$c = $this->createEntity('Test C');
		$conf->global->MULTIENTITY_SHARINGS_ENABLED = '1';
		$conf->global->MULTIENTITY_THIRDPARTY_SHARING_ENABLED = '1';
		$conf->global->MULTICOMPANY_PRODUCT_SHARING_ENABLED = '0';
		$conf->global->MULTICOMPANY_TRANSVERSE_MODE = '0';
		$conf->entity = (int) $b->id;

		$this->assertSame(1, $b->setSharing($user, 'thirdparty', array(1, (int) $c->id, (int) $b->id)));
		$mc->clearCache();
		$mc->setValues($conf);

		$expected = MultientitySharing::idList(array(1, $b->id, $c->id));
		$this->assertSame($expected, getEntity('societe'));
		$this->assertSame($expected, getEntity('contact'));
		$this->assertSame((string) $b->id, getEntity('societe', 0));
		$this->assertSame((string) $b->id, getEntity('product'), 'Family disabled');
		$this->assertSame((string) $b->id, getEntity('foo'), 'Unknown element');
		$this->assertSame('0,'.$b->id, getEntity('user'));
		$conf->global->MULTICOMPANY_TRANSVERSE_MODE = '1';
		$this->assertSame('0,1', getEntity('user'), 'Transverse mode: users of the master entity');
		$conf->global->MULTICOMPANY_TRANSVERSE_MODE = '0';

		// A disabled entity disappears without changing the sharing rows
		$c->active = 0;
		$c->update($user);
		$mc->clearCache();
		$mc->setValues($conf);
		$this->assertSame(MultientitySharing::idList(array(1, $b->id)), getEntity('societe'));

		// No SQL query in getEntity()
		$before = $db->num_queries ?? null;
		for ($i = 0; $i < 10000; $i++) {
			$mc->getEntity('societe');
		}
		if ($before !== null) {
			$this->assertSame($before, $db->num_queries);
		}
	}

	/**
	 * Numbering groups are symmetric
	 *
	 * @return void
	 */
	public function testNumbering()
	{
		global $conf, $user, $mc;

		if (!MultientitySharing::oneModuleEnabled(array('facture', 'invoice'))) {
			$this->markTestSkipped('Module facture disabled');
		}
		$b = $this->createEntity('Test B');
		$c = $this->createEntity('Test C');
		$conf->global->MULTIENTITY_SHARINGS_ENABLED = '1';
		$conf->global->MULTIENTITY_INVOICENUMBER_SHARING_ENABLED = '1';
		$b->setSharing($user, 'invoicenumber', array((int) $c->id));

		$conf->entity = (int) $c->id;
		$mc->clearCache();
		$mc->setValues($conf);
		$this->assertSame(MultientitySharing::idList(array($b->id, $c->id)), getEntity('invoicenumber'));
	}

	/**
	 * checkRight() rules (CA-L3-4, 6, 7)
	 *
	 * @return void
	 */
	public function testCheckRight()
	{
		global $conf, $user, $mc;

		$b = $this->createEntity('Test B');
		$mc->clearCache();
		$this->assertSame(1, $mc->checkRight((int) $user->id, (int) $b->id), 'Superadmin');
		$this->assertSame(-1, $mc->checkRight((int) $user->id, 999999), 'Unknown entity');

		$conf->global->MULTICOMPANY_TRANSVERSE_MODE = '0';
		$u = (object) array('rowid' => 999, 'admin' => 0, 'entity' => 1);
		$this->assertSame(1, $mc->checkRightOfUser($u, 1));
		$this->assertSame(-2, $mc->checkRightOfUser($u, (int) $b->id));
		$u0 = (object) array('rowid' => 999, 'admin' => 0, 'entity' => 0);
		$this->assertSame(-2, $mc->checkRightOfUser($u0, 1), 'Entity 0 without admin');

		$b->active = 0;
		$b->update($user);
		$mc->clearCache();
		$this->assertSame(-1, $mc->checkRight((int) $user->id, (int) $b->id), 'Disabled entity refused, even for superadmin');
	}

	/**
	 * setEntity() never widens to an entity that is not shared (CA-L5-6, 7)
	 *
	 * @return void
	 */
	public function testSetEntity()
	{
		global $conf, $db, $user, $mc;

		if (!isModEnabled('societe')) {
			$this->markTestSkipped('Module societe disabled');
		}
		$b = $this->createEntity('Test B');
		$c = $this->createEntity('Test C');
		$conf->global->MULTIENTITY_SHARINGS_ENABLED = '1';
		$conf->global->MULTIENTITY_THIRDPARTY_SHARING_ENABLED = '1';
		$conf->entity = 1;
		$master = new MultientityEntity($db);
		$master->fetch(1);
		$master->setSharing($user, 'thirdparty', array((int) $b->id));
		$mc->clearCache();
		$mc->setValues($conf);

		$soc = new Societe($db);
		$soc->entity = (int) $b->id;
		$this->assertSame((int) $b->id, $mc->setEntity($soc), 'Shared entity accepted');
		$soc->entity = (int) $c->id;
		$this->assertSame(1, $mc->setEntity($soc), 'Not shared: current entity');
	}

	/**
	 * Lists and combos
	 *
	 * @return void
	 */
	public function testListsAndInfo()
	{
		global $mc;

		$b = $this->createEntity('Test B');
		$mc->clearCache();
		$list = $mc->getEntitiesList(false, false, true);
		$this->assertArrayHasKey((int) $b->id, $list);
		$this->assertSame(1, $mc->getInfo((int) $b->id));
		$this->assertSame($b->label, $mc->label);
		$this->assertSame(0, $mc->getInfo(999999));
		$this->assertSame('', $mc->label);
		$html = $mc->select_entities((int) $b->id, 'entity', '', true);
		$this->assertStringContainsStringCompat('value="'.((int) $b->id).'" selected', $html);
	}

	/**
	 * String assertion compatible with PHPUnit 8 and 9+
	 *
	 * @param	string	$needle		Needle
	 * @param	string	$haystack	Haystack
	 * @return	void
	 */
	private function assertStringContainsStringCompat($needle, $haystack)
	{
		$this->assertNotFalse(strpos($haystack, $needle), $needle.' not found');
	}
}
