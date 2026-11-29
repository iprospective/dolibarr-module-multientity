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
 * \file    multientity/test/phpunit/MultientitySharingExtrasTest.php
 * \ingroup multientity
 * \brief   Tests of the referent entity, the document directories, the PMP per entity and the change of entity (lot L5).
 *          Run in a transaction rolled back at the end.
 */

require_once __DIR__.'/bootstrap.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

/**
 * Class MultientitySharingExtrasTest
 */
class MultientitySharingExtrasTest extends PHPUnit\Framework\TestCase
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
	 * Start a transaction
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
		$mc->setValues($conf);
	}

	/**
	 * Create an active entity
	 *
	 * @param	string	$label	Label
	 * @return	MultientityEntity	Entity
	 */
	private function createEntity($label)
	{
		global $db, $user;

		$e = new MultientityEntity($db);
		$e->label = $label.' '.mt_rand(10000, 99999);
		$e->active = 1;
		$e->visible = 1;
		$this->assertGreaterThan(0, $e->create($user), (string) $e->error);
		return $e;
	}

	/**
	 * The referent entity gives its codification setup (CA-L5-12)
	 *
	 * @return void
	 */
	public function testReferentConstants()
	{
		global $conf, $db, $user, $mc;

		$child = $this->createEntity('Child');
		$child->fk_entity_referent = 1;
		$this->assertGreaterThan(0, $child->update($user));
		dolibarr_set_const($db, 'COMPANY_ELEPHANT_MASK_CUSTOMER', 'MASTER{00000}', 'chaine', 0, '', 1);
		dolibarr_set_const($db, 'COMPANY_ELEPHANT_MASK_CUSTOMER', 'CHILD{00000}', 'chaine', 0, '', (int) $child->id);
		$conf->global->MULTIENTITY_SHARINGS_ENABLED = '1';
		$conf->global->MULTIENTITY_THIRDPARTY_SHARING_ENABLED = '1';

		$conf->entity = (int) $child->id;
		$conf->global->COMPANY_ELEPHANT_MASK_CUSTOMER = 'CHILD{00000}';
		$mc->clearCache();
		$mc->setValues($conf);
		$this->assertSame(1, $mc->sharings['referent']);
		if (isModEnabled('societe')) {
			$this->assertSame('MASTER{00000}', getDolGlobalString('COMPANY_ELEPHANT_MASK_CUSTOMER'), 'Inherited from the referent');
		}
		// Not saved in the database of the child
		$resql = $db->query("SELECT value FROM ".$db->prefix()."const WHERE name = 'COMPANY_ELEPHANT_MASK_CUSTOMER' AND entity = ".((int) $child->id));
		$this->assertSame('CHILD{00000}', $db->fetch_object($resql)->value);
	}

	/**
	 * Document directories of the shared entities (CA-L5-13)
	 *
	 * @return void
	 */
	public function testMultiDirs()
	{
		global $conf, $user, $mc;

		if (!isModEnabled('societe') || empty($conf->societe->multidir_output)) {
			$this->markTestSkipped('Module societe disabled');
		}
		$b = $this->createEntity('B');
		$conf->global->MULTIENTITY_SHARINGS_ENABLED = '1';
		$conf->global->MULTIENTITY_THIRDPARTY_SHARING_ENABLED = '1';
		$master = new MultientityEntity($GLOBALS['db']);
		$master->fetch(1);
		$master->setSharing($user, 'thirdparty', array((int) $b->id));
		$conf->entity = 1;
		$current = $conf->societe->multidir_output[1];
		$mc->clearCache();
		$mc->setValues($conf);
		$this->assertSame($current, $conf->societe->multidir_output[1], 'Current entity unchanged');
		$this->assertSame(DOL_DATA_ROOT.'/'.((int) $b->id).substr($current, strlen(DOL_DATA_ROOT)), $conf->societe->multidir_output[(int) $b->id]);
	}

	/**
	 * PMP per entity initialised without overwriting (CA-L5-14, initialisation part)
	 *
	 * @return void
	 */
	public function testInitPmp()
	{
		global $db, $user;

		$b = $this->createEntity('B');
		$b->setSharing($user, 'product', array(1));
		$p = new Product($db);
		$p->ref = 'METESTPMP'.mt_rand(10000, 99999);
		$p->label = 'Test PMP';
		$p->entity = 1;
		$pid = $p->create($user);
		$this->assertGreaterThan(0, $pid);
		$db->query("UPDATE ".$db->prefix()."product SET pmp = 12.5 WHERE rowid = ".((int) $pid));

		$this->assertGreaterThan(0, $b->initPmpPerEntity());
		$resql = $db->query("SELECT pmp FROM ".$db->prefix()."product_perentity WHERE fk_product = ".((int) $pid)." AND entity = ".((int) $b->id));
		$this->assertEquals(12.5, (float) $db->fetch_object($resql)->pmp);

		$db->query("UPDATE ".$db->prefix()."product_perentity SET pmp = 20 WHERE fk_product = ".((int) $pid)." AND entity = ".((int) $b->id));
		$b->initPmpPerEntity();
		$resql = $db->query("SELECT pmp FROM ".$db->prefix()."product_perentity WHERE fk_product = ".((int) $pid)." AND entity = ".((int) $b->id));
		$this->assertEquals(20, (float) $db->fetch_object($resql)->pmp, 'Existing value kept');
	}

	/**
	 * Change of the entity of a third party (CA-L5-15)
	 *
	 * @return void
	 */
	public function testChangeEntity()
	{
		global $conf, $db, $user, $mc;

		if (!isModEnabled('societe')) {
			$this->markTestSkipped('Module societe disabled');
		}
		$b = $this->createEntity('B');
		$conf->global->MULTIENTITY_SHARINGS_ENABLED = '1';
		$conf->global->MULTIENTITY_THIRDPARTY_SHARING_ENABLED = '1';
		$conf->entity = 1;
		$mc->clearCache();
		$mc->setValues($conf);

		$soc = new Societe($db);
		$soc->name = 'METESTMOVE'.mt_rand(10000, 99999);
		$soc->entity = 1;
		$id = $soc->create($user);
		$this->assertGreaterThan(0, $id);
		$soc->fetch($id);
		$this->assertArrayHasKey((int) $b->id, $mc->getEntityChangeTargets($soc));
		$this->assertArrayNotHasKey(1, $mc->getEntityChangeTargets($soc), 'Not to its own entity');
		$this->assertLessThan(0, $mc->changeObjectEntity($soc, 999999), 'Unknown target refused');
		$this->assertSame(1, $mc->changeObjectEntity($soc, (int) $b->id));
		$resql = $db->query("SELECT entity FROM ".$db->prefix()."societe WHERE rowid = ".((int) $id));
		$this->assertSame((int) $b->id, (int) $db->fetch_object($resql)->entity);

		// Sharing of third parties disabled: no change possible
		$conf->global->MULTIENTITY_THIRDPARTY_SHARING_ENABLED = '0';
		$this->assertSame(array(), $mc->getEntityChangeTargets($soc));
	}
}
