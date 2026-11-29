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
 * \file    multientity/test/phpunit/MultientitySharingTest.php
 * \ingroup multientity
 * \brief   Unit tests of the sharing map (no database access)
 */

require_once __DIR__.'/bootstrap.php';

/**
 * Class MultientitySharingTest
 */
class MultientitySharingTest extends PHPUnit\Framework\TestCase
{
	/**
	 * Expected classification of the elements passed to getEntity() by the core (Dolibarr develop, 2026-11-28).
	 * Element => family / group / dictionary key, 'addzero', or '' (never shared).
	 *
	 * @var array<string,string>
	 */
	private static $coreElements = array(
		'societe' => 'thirdparty', 'contact' => 'thirdparty', 'socpeople' => 'thirdparty', 'thirdpartyaccount' => 'thirdparty',
		'product' => 'product', 'productlot' => 'product', 'productprice' => 'productprice',
		'productsupplierprice' => 'productsupplierprice', 'product_fournisseur_price' => 'productsupplierprice',
		'stock' => 'stock', 'category' => 'category', 'agenda' => 'agenda', 'actioncomm' => 'agenda', 'event' => 'agenda',
		'bank_account' => 'bankaccount', 'expensereport' => 'expensereport', 'holiday' => 'holiday',
		'project' => 'project', 'project_task' => 'project', 'adherent' => 'member', 'member' => 'member', 'subscription' => 'member',
		'member_type' => 'member_type', 'propal' => 'proposal', 'commande' => 'order', 'order' => 'order',
		'invoice' => 'invoice', 'facture' => 'invoice', 'discount' => 'invoice', 'supplier_proposal' => 'supplier_proposal',
		'supplier_order' => 'supplier_order', 'commande_fournisseur' => 'supplier_order',
		'supplier_invoice' => 'supplier_invoice', 'facture_fourn' => 'supplier_invoice',
		'fichinter' => 'intervention', 'intervention' => 'intervention', 'contract' => 'contract', 'contrat' => 'contract',
		'expedition' => 'shipping', 'shipping' => 'shipping', 'delivery' => 'shipping', 'reception' => 'shipping',
		'ticket' => 'ticket', 'knowledgerecord' => 'knowledgemanagement', 'mo' => 'mrp', 'mrp_mo' => 'mrp', 'bom' => 'mrp',
		'workstation' => 'mrp', 'donation' => 'donation', 'don' => 'donation', 'resource' => 'resource', 'website' => 'website',
		'mailing' => 'mailing', 'multicurrency' => 'multicurrency', 'salary' => 'salary', 'payment_salary' => 'salary',
		'payment_salaries' => 'salary', 'tax' => 'tax', 'vat' => 'tax', 'tva' => 'tax', 'localtax' => 'tax',
		'chargesociales' => 'tax', 'sc' => 'tax', 'social_contributions' => 'tax', 'loan' => 'loan',
		'payment_various' => 'payment_various', 'variouspayment' => 'payment_various',
		'invoicenumber' => 'invoicenumber', 'proposalnumber' => 'proposalnumber', 'ordernumber' => 'ordernumber',
		'projectnumber' => 'projectnumber', 'ticketnumber' => 'ticketnumber', 'membernumber' => 'membernumber',
		'c_paiement' => 'c_paiement', 'c_payment_term' => 'c_payment_term', 'payment_term' => 'c_payment_term',
		'user' => 'addzero', 'usergroup' => 'addzero', 'c_email_templates' => 'addzero', 'email_template' => 'addzero',
		'overwrite_trans' => 'addzero', 'extrafields' => 'addzero',
		// Never shared
		'accountancy' => '', 'accounting' => '', 'accounting_account' => '', 'accountingbookkeeping' => '', 'accounting_fiscalyear' => '',
		'bookkeeping' => '', 'c_accounting_category' => '', 'c_accounting_report' => '', 'ai' => '', 'ai_chat_conversation' => '',
		'airequestlog' => '', 'asset' => '', 'availabilities' => '', 'bookmark' => '', 'bookmarks' => '', 'calendar' => '',
		'conferenceorboothattendee' => '', 'const' => '', 'cron' => '', 'ecmfiles' => '', 'emailcollector' => '',
		'establishment' => '', 'hook' => '', 'myobject' => '', 'notify_def' => '', 'partnership' => '', 'prelevement' => '',
		'prelevement_bons' => '', 'prelevement_demande' => '', 'printer_receipt' => '', 'printer_receipt_template' => '',
		'recruitmentcandidature' => '', 'recruitmentjobposition' => '', 'survey' => '', 'takepos' => '', 'c_tva' => '',
		'c_ticket_type' => '', 'c_exp_tax_cat' => '', 'foo' => '',
	);

	/**
	 * Every element of the core is classified as expected (CA-L5-1)
	 *
	 * @return void
	 */
	public function testCoreElements()
	{
		foreach (self::$coreElements as $element => $expected) {
			$res = MultientitySharing::classifyElement($element);
			if ($expected === '') {
				$this->assertSame(MultientitySharing::TYPE_NONE, $res['type'], 'Element '.$element.' must never be shared');
			} elseif ($expected === 'addzero') {
				$this->assertSame(MultientitySharing::TYPE_ADDZERO, $res['type'], 'Element '.$element);
			} else {
				$this->assertSame($expected, $res['key'], 'Element '.$element);
				$this->assertNotSame(MultientitySharing::TYPE_NONE, $res['type'], 'Element '.$element);
			}
		}
	}

	/**
	 * The table prefix is removed
	 *
	 * @return void
	 */
	public function testPrefix()
	{
		$res = MultientitySharing::classifyElement(MAIN_DB_PREFIX.'societe');
		$this->assertSame('thirdparty', $res['key']);
	}

	/**
	 * An element belongs to one family at most, and dependencies point to existing families
	 *
	 * @return void
	 */
	public function testMapConsistency()
	{
		$seen = array();
		foreach (MultientitySharing::$families as $family => $def) {
			foreach ($def['elements'] as $element) {
				$this->assertArrayNotHasKey($element, $seen, 'Element '.$element.' in two families');
				$seen[$element] = $family;
			}
			foreach ($def['depends'] as $dependency) {
				$this->assertArrayHasKey($dependency, MultientitySharing::$families);
			}
			$this->assertMatchesRegularExpressionCompat('/^(MULTIENTITY|MULTICOMPANY)_[A-Z_]+_SHARING_ENABLED$/', $def['constant']);
		}
		$this->assertSame(array('productprice', 'productsupplierprice', 'stock', 'mrp'), MultientitySharing::getDependentFamilies('product'));
	}

	/**
	 * A family is enabled only with the global switch, its constant, its module and its dependencies
	 *
	 * @return void
	 */
	public function testIsFamilyEnabled()
	{
		global $conf;

		$sav = clone $conf->global;
		$conf->global->MULTIENTITY_SHARINGS_ENABLED = '1';
		$conf->global->MULTIENTITY_THIRDPARTY_SHARING_ENABLED = '1';
		$conf->global->MULTIENTITY_PROJECT_SHARING_ENABLED = '1';
		$this->assertSame(isModEnabled('societe'), MultientitySharing::isFamilyEnabled('thirdparty'));
		if (MultientitySharing::oneModuleEnabled(array('projet', 'project')) && isModEnabled('societe')) {
			$this->assertTrue(MultientitySharing::isFamilyEnabled('project'));
			$conf->global->MULTIENTITY_THIRDPARTY_SHARING_ENABLED = '0';
			$this->assertFalse(MultientitySharing::isFamilyEnabled('project'), 'project depends on thirdparty');
		}
		$conf->global->MULTIENTITY_SHARINGS_ENABLED = '0';
		$conf->global->MULTIENTITY_THIRDPARTY_SHARING_ENABLED = '1';
		$this->assertFalse(MultientitySharing::isFamilyEnabled('thirdparty'), 'global switch off');
		$this->assertFalse(MultientitySharing::isFamilyEnabled('unknown'));
		$conf->global = $sav;
	}

	/**
	 * Dictionary modes
	 *
	 * @return void
	 */
	public function testDictionaryMode()
	{
		global $conf;

		$sav = clone $conf->global;
		$conf->global->MULTIENTITY_DICT_C_PAIEMENT_MODE = 'master';
		$this->assertSame('master', MultientitySharing::getDictionaryMode('c_paiement'));
		$conf->global->MULTIENTITY_DICT_C_PAIEMENT_MODE = 'anything';
		$this->assertSame('own', MultientitySharing::getDictionaryMode('c_paiement'));
		$conf->global = $sav;
	}

	/**
	 * Entity id lists are sorted, unique and made of integers
	 *
	 * @return void
	 */
	public function testIdList()
	{
		$this->assertSame('1,2,3', MultientitySharing::idList(array('3', 1, 2, 2, '1')));
		$this->assertSame('0,4', MultientitySharing::idList(array(4, "0 OR 1=1", -1)));
	}

	/**
	 * Regular expression assertion compatible with PHPUnit 8 and 9+
	 *
	 * @param	string	$pattern	Pattern
	 * @param	string	$string		String
	 * @return	void
	 */
	private function assertMatchesRegularExpressionCompat($pattern, $string)
	{
		$this->assertSame(1, preg_match($pattern, $string), $string.' does not match '.$pattern);
	}
}
