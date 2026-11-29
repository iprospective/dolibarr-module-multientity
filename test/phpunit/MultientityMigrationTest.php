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
 * \file    multientity/test/phpunit/MultientityMigrationTest.php
 * \ingroup multientity
 * \brief   Unit tests of the migration from multicompany: reading of the options, constants, rights, refusals.
 *          The run on data is tested by the protocol of RM3969 (base rebuilt with the schema of multicompany 8.0.3).
 */

require_once __DIR__.'/bootstrap.php';
dol_include_once('/multientity/class/multientitymigration.class.php');

/**
 * Class MultientityMigrationTest
 */
class MultientityMigrationTest extends PHPUnit\Framework\TestCase
{
	/**
	 * Options of multicompany: sharings, old keys, referent, unknown keys (CA-L8-5)
	 *
	 * @return void
	 */
	public function testParseOptions()
	{
		$json = '{"referent":"1","sharings":{"societe":["1","3"],"bank_account":["1"],"product":["2","9","0"],"weirdfamily":["1"]},"foo":"bar"}';
		$r = MultientityMigration::parseOptions(2, $json, array(1, 2, 3));

		$this->assertSame(1, $r['referent']);
		// Old keys renamed, itself / 0 / unknown entity removed
		$this->assertSame(array('thirdparty' => array(1, 3), 'bankaccount' => array(1)), $r['sharings']);
		// Unknown option and unknown sharing kept in the options
		$this->assertSame('bar', $r['options']['foo']);
		$this->assertSame(array('weirdfamily' => array('1')), $r['options']['multicompany_sharings']);
		$this->assertArrayNotHasKey('sharings', $r['options']);
		$this->assertArrayNotHasKey('referent', $r['options']);
		$this->assertCount(1, $r['warnings']); // entity 9
	}

	/**
	 * Referent in the sharings (old multicompany), invalid referent, the new key wins over the old one
	 *
	 * @return void
	 */
	public function testParseOptionsReferent()
	{
		$r = MultientityMigration::parseOptions(3, '{"sharings":{"referent":"1"}}', array(1, 3));
		$this->assertSame(1, $r['referent']);
		$this->assertSame(array(), $r['options']);

		$r = MultientityMigration::parseOptions(3, '{"referent":"3"}', array(1, 3));
		$this->assertSame(0, $r['referent']);
		$this->assertCount(1, $r['warnings']);

		$r = MultientityMigration::parseOptions(1, '{"sharings":{"societe":["2"],"thirdparty":["3"]}}', array(1, 2, 3));
		$this->assertSame(array('thirdparty' => array(3)), $r['sharings']);
	}

	/**
	 * Empty or invalid JSON
	 *
	 * @return void
	 */
	public function testParseOptionsInvalid()
	{
		$r = MultientityMigration::parseOptions(1, null, array(1));
		$this->assertSame(array(), $r['sharings']);
		$this->assertSame(array(), $r['warnings']);

		$r = MultientityMigration::parseOptions(1, 'not json', array(1));
		$this->assertSame(array(), $r['options']);
		$this->assertCount(1, $r['warnings']);
	}

	/**
	 * Constants: kept (read by the core), renamed (old names included), deleted, unknown
	 *
	 * @return void
	 */
	public function testClassifyConstant()
	{
		$this->assertSame(array('keep', 'MULTICOMPANY_TRANSVERSE_MODE'), MultientityMigration::classifyConstant('MULTICOMPANY_TRANSVERSE_MODE'));
		$this->assertSame(array('keep', 'MULTICOMPANY_PRODUCT_SHARING_ENABLED'), MultientityMigration::classifyConstant('MULTICOMPANY_PRODUCT_SHARING_ENABLED'));
		$this->assertSame(array('rename', 'MULTIENTITY_THIRDPARTY_SHARING_ENABLED'), MultientityMigration::classifyConstant('MULTICOMPANY_SOCIETE_SHARING_ENABLED'));
		$this->assertSame(array('rename', 'MULTIENTITY_THIRDPARTY_SHARING_ENABLED'), MultientityMigration::classifyConstant('MULTICOMPANY_THIRDPARTY_SHARING_ENABLED'));
		$this->assertSame(array('rename', 'MULTIENTITY_BANKACCOUNT_SHARING_ENABLED'), MultientityMigration::classifyConstant('MULTICOMPANY_BANK_ACCOUNT_SHARING_ENABLED'));
		$this->assertSame(array('rename', 'MULTIENTITY_SHARINGS_ENABLED'), MultientityMigration::classifyConstant('MULTICOMPANY_SHARINGS_ENABLED'));
		$this->assertSame(array('rename', 'MULTIENTITY_HIDE_LOGIN_COMBOBOX'), MultientityMigration::classifyConstant('MULTICOMPANY_HIDE_LOGIN_COMBOBOX'));
		$this->assertSame(array('rename', 'MULTIENTITY_INVOICENUMBER_SHARING_ENABLED'), MultientityMigration::classifyConstant('MULTICOMPANY_INVOICENUMBER_SHARING_ENABLED'));
		$this->assertSame(array('delete', ''), MultientityMigration::classifyConstant('MULTICOMPANY_SHMOP_ENABLED'));
		$this->assertSame(array('delete', ''), MultientityMigration::classifyConstant('MULTICOMPANY_MEMCACHED_SERVER'));
		$this->assertSame(array('delete', ''), MultientityMigration::classifyConstant('MULTICOMPANY_MAIN_VERSION'));
		$this->assertSame(array('unknown', ''), MultientityMigration::classifyConstant('MULTICOMPANY_FOO_BAR'));
	}

	/**
	 * Rights: 5000 + n => numero * 100 + n, for every right of the module (CA-L8-3)
	 *
	 * @return void
	 */
	public function testRightsMap()
	{
		global $db;

		$migration = new MultientityMigration($db);
		$map = $migration->rightsMap();
		$this->assertSame(43782901, $map[5001]);
		$this->assertSame(43782912, $map[5012]);
		$this->assertSame(43782946, $map[5046]);
		foreach ($map as $old => $new) {
			$this->assertSame($old - 5000, $new - 43782900);
		}
	}

	/**
	 * On an instance without multicompany data, analyse() and run() refuse and write nothing
	 *
	 * @return void
	 */
	public function testRefusedWithoutSource()
	{
		global $db, $user;

		$migration = new MultientityMigration($db);
		if ($migration->hasSource()) {
			$this->markTestSkipped('This instance has a table llx_entity of multicompany.');
		}
		$this->assertGreaterThan(0, $migration->analyse());
		$this->assertSame('error', $migration->report[0]['level']);

		$nonsuperadmin = new User($db);
		$nonsuperadmin->admin = 1;
		$nonsuperadmin->entity = 1;
		$this->assertGreaterThan(0, $migration->run($nonsuperadmin));
		$this->assertNotFalse(strpos($migration->error, 'superadmin'));

		$this->assertGreaterThan(0, $migration->run($user));
	}
}
