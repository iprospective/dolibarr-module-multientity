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
 * \file    multientity/test/phpunit/MultientityDisplayTest.php
 * \ingroup multientity
 * \brief   Tests of the display hooks (lot L6). Run in a transaction rolled back at the end.
 */

require_once __DIR__.'/bootstrap.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';

/**
 * Class MultientityDisplayTest
 */
class MultientityDisplayTest extends PHPUnit\Framework\TestCase
{
	/**
	 * @var stdClass Saved constants
	 */
	private $savglobal;

	/**
	 * @var int Saved entity
	 */
	private $saventity;

	/**
	 * Start a transaction, share the third parties of entity 1 and B with the current entity C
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
	 * Roll back
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf, $db, $mc;

		$db->rollback();
		$conf->global = $this->savglobal;
		$conf->entity = $this->saventity;
		$mc->clearCache();
		unset($_GET['search_multientity']);
	}

	/**
	 * Entity sharing its third parties with entities 1 and $other
	 *
	 * @return array{0:MultientityEntity,1:MultientityEntity}	Current entity and other entity
	 */
	private function prepareSharing()
	{
		global $conf, $db, $user, $mc;

		$entities = array();
		foreach (array('Cur', 'Other') as $label) {
			$e = new MultientityEntity($db);
			$e->label = $label.' '.mt_rand(10000, 99999);
			$e->active = 1;
			$e->visible = 1;
			$this->assertGreaterThan(0, $e->create($user));
			$entities[] = $e;
		}
		$conf->global->MULTIENTITY_SHARINGS_ENABLED = '1';
		$conf->global->MULTIENTITY_THIRDPARTY_SHARING_ENABLED = '1';
		$conf->global->MULTICOMPANY_PRODUCT_SHARING_ENABLED = '0';
		$entities[0]->setSharing($user, 'thirdparty', array(1, (int) $entities[1]->id));
		$conf->entity = (int) $entities[0]->id;
		$mc->clearCache();
		$mc->setValues($conf);
		return $entities;
	}

	/**
	 * Column and filter of the shared lists (CA-L6-1, 2)
	 *
	 * @return void
	 */
	public function testListHooks()
	{
		global $mc;

		if (!isModEnabled('societe')) {
			$this->markTestSkipped('Module societe disabled');
		}
		list($cur, $other) = $this->prepareSharing();
		$object = null;
		$action = '';
		$hm = null;
		$params = array('context' => 'thirdpartylist:main');

		$this->assertSame(array('thirdparty', 's'), $mc->getSharedList($params));
		$this->assertNull($mc->getSharedList(array('context' => 'productservicelist')), 'Products not shared');
		$this->assertNull($mc->getSharedList(array('context' => 'unknownlist')));

		$mc->printFieldListSelect($params, $object, $action, $hm);
		$this->assertSame(', s.entity as multientity_entity', $mc->resprints);

		$mc->printFieldListWhere($params, $object, $action, $hm);
		$this->assertSame('', $mc->resprints, 'No filter');
		$_GET['search_multientity'] = (string) $other->id;
		$mc->printFieldListWhere($params, $object, $action, $hm);
		$this->assertSame(' AND s.entity = '.((int) $other->id), $mc->resprints);
		$_GET['search_multientity'] = '999999';
		$mc->printFieldListWhere($params, $object, $action, $hm);
		$this->assertSame('', $mc->resprints, 'Entity not shared: no filter');

		$totalarray = array('nbfield' => 3);
		$row = array('context' => 'thirdpartylist', 'obj' => (object) array('multientity_entity' => (int) $other->id), 'i' => 0, 'totalarray' => &$totalarray);
		$mc->printFieldListValue($row, $object, $action, $hm);
		$this->assertNotFalse(strpos($mc->resprints, dol_escape_htmltag($other->label)));
		$this->assertSame(4, $totalarray['nbfield']);

		$mc->printFieldListOption($params, $object, $action, $hm);
		$this->assertNotFalse(strpos($mc->resprints, 'value="'.((int) $other->id).'"'));
		$this->assertFalse(strpos($mc->resprints, 'value="999999"'));
	}

	/**
	 * Banner of the cards (CA-L6-3)
	 *
	 * @return void
	 */
	public function testBanner()
	{
		global $db, $mc;

		if (!isModEnabled('societe')) {
			$this->markTestSkipped('Module societe disabled');
		}
		list($cur, $other) = $this->prepareSharing();
		$action = '';
		$hm = null;
		$soc = new Societe($db);
		$soc->id = 1;
		$soc->entity = (int) $other->id;
		$mc->moreHtmlRef(array(), $soc, $action, $hm);
		$this->assertNotFalse(strpos($mc->resprints, 'multientity-badge'));

		$prod = new Product($db);
		$prod->id = 1;
		$prod->entity = (int) $cur->id;
		$mc->moreHtmlRef(array(), $prod, $action, $hm);
		$this->assertSame('', $mc->resprints, 'Product of the current entity, products not shared');
	}

	/**
	 * Linked objects of an entity not visible are hidden (CA-L6-4)
	 *
	 * @return void
	 */
	public function testLinkedObjects()
	{
		global $mc;

		list($cur, $other) = $this->prepareSharing();
		$linked = array(
			'societe' => array(1 => (object) array('entity' => (int) $other->id), 2 => (object) array('entity' => 999999)),
			'propal' => array(3 => (object) array('entity' => (int) $other->id), 4 => (object) array('entity' => (int) $cur->id)),
		);
		$result = $mc->filterLinkedObjects($linked);
		$this->assertSame(array(1), array_keys($result['societe']), 'Shared third party kept, other one removed');
		$this->assertSame(array(4), array_keys($result['propal']), 'Proposal of a not shared entity removed');
	}

	/**
	 * Without login filter, a user who is not superadmin only gets his entities (CA-L6-6)
	 *
	 * @return void
	 */
	public function testEntitiesListOfSimpleUser()
	{
		global $conf, $user, $mc;

		list($cur, $other) = $this->prepareSharing();
		$conf->global->MULTICOMPANY_TRANSVERSE_MODE = '0';
		$simple = new User($GLOBALS['db']);
		$simple->login = 'metest'.mt_rand(10000, 99999);
		$simple->lastname = 'Test';
		$this->assertGreaterThan(0, $simple->create($user));
		$GLOBALS['db']->query("UPDATE ".$GLOBALS['db']->prefix()."user SET entity = ".((int) $cur->id).", admin = 0, statut = 1 WHERE rowid = ".((int) $simple->id));
		$simple->fetch((int) $simple->id);
		$saveduser = $user;
		$user = $simple;
		$mc->clearCache();
		$list = $mc->getEntitiesList();
		$user = $saveduser;
		$this->assertSame(array((int) $cur->id), array_keys($list), 'Simple user: only his entity');
		$mc->clearCache();
		$this->assertArrayHasKey((int) $other->id, $mc->getEntitiesList(), 'Superadmin: all entities');
	}
}
