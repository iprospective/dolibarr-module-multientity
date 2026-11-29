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
 * \file    multientity/test/phpunit/ActionsMultientityLoginTest.php
 * \ingroup multientity
 * \brief   Tests of the login and session hooks (lot L3). Run in a transaction rolled back at the end.
 */

require_once __DIR__.'/bootstrap.php';

/**
 * Class ActionsMultientityLoginTest
 */
class ActionsMultientityLoginTest extends PHPUnit\Framework\TestCase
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
		unset($_GET['entity'], $_POST['entity'], $_COOKIE[ActionsMultientity::LAST_ENTITY_COOKIE]);
	}

	/**
	 * Create an entity for the test
	 *
	 * @param	string	$label		Label
	 * @param	int		$visible	Visible
	 * @param	int		$active		Active
	 * @return	MultientityEntity	Entity
	 */
	private function createEntity($label, $visible = 1, $active = 1)
	{
		global $db, $user;

		$entity = new MultientityEntity($db);
		$entity->label = $label.' '.dol_print_date(dol_now(), 'dayhourlog').mt_rand(100, 999);
		$entity->active = $active;
		$entity->visible = $visible;
		$id = $entity->create($user);
		$this->assertGreaterThan(0, $id, (string) $entity->error);
		$entity->fetch($id);
		return $entity;
	}

	/**
	 * Login combo: active and visible entities only, hidden by option (CA-L3-1, 3)
	 *
	 * @return void
	 */
	public function testLoginCombo()
	{
		global $conf, $mc;

		$visible = $this->createEntity('Visible');
		$hidden = $this->createEntity('Hidden', 0, 1);
		$disabled = $this->createEntity('Disabled', 1, 0);
		$conf->global->MULTIENTITY_HIDE_LOGIN_COMBOBOX = '0';
		$mc->clearCache();
		$html = $mc->getLoginEntityCombo();
		$this->assertNotFalse(strpos($html, 'value="'.$visible->id.'"'));
		$this->assertFalse(strpos($html, 'value="'.$hidden->id.'"'), 'Hidden entity not in the combo');
		$this->assertFalse(strpos($html, 'value="'.$disabled->id.'"'), 'Disabled entity not in the combo');

		$conf->global->MULTIENTITY_HIDE_LOGIN_COMBOBOX = '1';
		$this->assertSame('', $mc->getLoginEntityCombo());
	}

	/**
	 * Preselected entity: forced, then URL, then last entity cookie, then 1 (CA-L3-2)
	 *
	 * @return void
	 */
	public function testPreselectedEntity()
	{
		global $conf, $mc;

		$allowed = array(1, 2, 3);
		$conf->global->MULTIENTITY_FORCE_ENTITY = '3';
		$_GET['entity'] = '2';
		$this->assertSame(3, $mc->getPreselectedLoginEntity($allowed));
		$conf->global->MULTIENTITY_FORCE_ENTITY = '';
		$this->assertSame(2, $mc->getPreselectedLoginEntity($allowed));
		unset($_GET['entity']);
		$conf->global->MULTIENTITY_REMEMBER_LAST_ENTITY = '1';
		$_COOKIE[ActionsMultientity::LAST_ENTITY_COOKIE] = '3';
		$this->assertSame(3, $mc->getPreselectedLoginEntity($allowed));
		$_COOKIE[ActionsMultientity::LAST_ENTITY_COOKIE] = '99';
		$this->assertSame(1, $mc->getPreselectedLoginEntity($allowed), 'Unknown cookie value ignored');
	}

	/**
	 * Entity of a user without combo (CA-L3-13)
	 *
	 * @return void
	 */
	public function testLoginEntityOfUser()
	{
		global $conf, $mc;

		$b = $this->createEntity('B');
		$conf->global->MULTICOMPANY_TRANSVERSE_MODE = '0';
		$conf->global->MULTIENTITY_FORCE_ENTITY = '';
		$mc->clearCache();
		$this->assertSame((int) $b->id, $mc->getLoginEntityOfUser((object) array('rowid' => 999, 'admin' => 0, 'entity' => (int) $b->id)));
		$this->assertSame(1, $mc->getLoginEntityOfUser((object) array('rowid' => 999, 'admin' => 1, 'entity' => 0)), 'Superadmin: smallest entity');
		$conf->global->MULTIENTITY_FORCE_ENTITY = (string) $b->id;
		$this->assertSame((int) $b->id, $mc->getLoginEntityOfUser((object) array('rowid' => 999, 'admin' => 1, 'entity' => 0)), 'Superadmin: forced entity');
		$this->assertSame(0, $mc->getLoginEntityOfUser((object) array('rowid' => 999, 'admin' => 0, 'entity' => 0)), 'Entity 0 without admin');
	}

	/**
	 * Title and top right menu (CA-L3-15)
	 *
	 * @return void
	 */
	public function testTitleAndTopRightMenu()
	{
		global $conf, $mc, $user;

		$this->createEntity('B');
		$mc->clearCache();
		$object = null;
		$action = '';
		$hookmanager = null;
		$mc->setHtmlTitle(array('showmodulesintitle' => 1), $object, $action, $hookmanager);
		$this->assertSame(' + multicompany', $mc->resprints, 'Detection by the native applications');
		$conf->global->MULTIENTITY_NO_TITLE_SUFFIX = '0';
		$mc->setHtmlTitle(array('showmodulesintitle' => 0), $object, $action, $hookmanager);
		$this->assertNotSame('', $mc->resprints);
		$conf->global->MULTIENTITY_NO_TITLE_SUFFIX = '1';
		$mc->setHtmlTitle(array('showmodulesintitle' => 0), $object, $action, $hookmanager);
		$this->assertSame('', $mc->resprints);

		// The superadmin can access several entities: the switch link is shown
		$mc->printTopRightMenu(array(), $object, $action, $hookmanager);
		$this->assertNotFalse(strpos($mc->resprints, 'multicompany_page.php'));
	}
}
