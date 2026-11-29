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
 * \file    multientity/class/multientitysharing.class.php
 * \ingroup multientity
 * \brief   Declarative map of the sharing families and of the elements passed to getEntity()
 *
 * No database access: everything here is static, so it can be unit tested.
 * Security rule: an element that is not listed here is never shared.
 */

/**
 * Class MultientitySharing
 */
class MultientitySharing
{
	/**
	 * Result types of classifyElement()
	 */
	const TYPE_FAMILY = 'family';
	const TYPE_ADDZERO = 'addzero';
	const TYPE_NUMBERING = 'numbering';
	const TYPE_DICTIONARY = 'dictionary';
	const TYPE_NONE = 'none';

	/**
	 * Global switch of the sharings
	 */
	const GLOBAL_CONSTANT = 'MULTIENTITY_SHARINGS_ENABLED';

	/**
	 * Sharing families.
	 * 'constant' : constant enabling the family (MULTICOMPANY_* kept for the 3 constants read by the core)
	 * 'elements' : element names passed to getEntity() by the core
	 * 'modules'  : the family is available if one of these modules is enabled
	 * 'depends'  : families that must be enabled too
	 *
	 * @var array<string,array{constant:string,elements:string[],modules:string[],depends:string[]}>
	 */
	public static $families = array(
		'thirdparty' => array('constant' => 'MULTIENTITY_THIRDPARTY_SHARING_ENABLED', 'elements' => array('societe', 'thirdparty', 'contact', 'socpeople', 'thirdpartyaccount'), 'modules' => array('societe'), 'depends' => array()),
		'product' => array('constant' => 'MULTICOMPANY_PRODUCT_SHARING_ENABLED', 'elements' => array('product', 'service', 'productlot'), 'modules' => array('product', 'service'), 'depends' => array()),
		'productprice' => array('constant' => 'MULTIENTITY_PRODUCTPRICE_SHARING_ENABLED', 'elements' => array('productprice'), 'modules' => array('product', 'service'), 'depends' => array('product')),
		'productsupplierprice' => array('constant' => 'MULTIENTITY_PRODUCTSUPPLIERPRICE_SHARING_ENABLED', 'elements' => array('productsupplierprice', 'product_fournisseur_price'), 'modules' => array('fournisseur', 'supplier_order', 'supplier_invoice'), 'depends' => array('product')),
		'stock' => array('constant' => 'MULTIENTITY_STOCK_SHARING_ENABLED', 'elements' => array('stock'), 'modules' => array('stock'), 'depends' => array('product')),
		'category' => array('constant' => 'MULTIENTITY_CATEGORY_SHARING_ENABLED', 'elements' => array('category', 'categorie'), 'modules' => array('categorie'), 'depends' => array()),
		'agenda' => array('constant' => 'MULTIENTITY_AGENDA_SHARING_ENABLED', 'elements' => array('agenda', 'actioncomm', 'event'), 'modules' => array('agenda'), 'depends' => array('thirdparty')),
		'bankaccount' => array('constant' => 'MULTIENTITY_BANKACCOUNT_SHARING_ENABLED', 'elements' => array('bank_account'), 'modules' => array('banque'), 'depends' => array()),
		'expensereport' => array('constant' => 'MULTIENTITY_EXPENSEREPORT_SHARING_ENABLED', 'elements' => array('expensereport'), 'modules' => array('expensereport'), 'depends' => array()),
		'holiday' => array('constant' => 'MULTIENTITY_HOLIDAY_SHARING_ENABLED', 'elements' => array('holiday'), 'modules' => array('holiday'), 'depends' => array()),
		'project' => array('constant' => 'MULTIENTITY_PROJECT_SHARING_ENABLED', 'elements' => array('project', 'projet', 'project_task'), 'modules' => array('projet'), 'depends' => array('thirdparty')),
		'member' => array('constant' => 'MULTIENTITY_MEMBER_SHARING_ENABLED', 'elements' => array('adherent', 'member', 'subscription'), 'modules' => array('adherent'), 'depends' => array()),
		'member_type' => array('constant' => 'MULTIENTITY_MEMBER_TYPE_SHARING_ENABLED', 'elements' => array('member_type', 'adherent_type'), 'modules' => array('adherent'), 'depends' => array('member')),
		'proposal' => array('constant' => 'MULTIENTITY_PROPOSAL_SHARING_ENABLED', 'elements' => array('propal', 'proposal'), 'modules' => array('propal'), 'depends' => array('thirdparty')),
		'order' => array('constant' => 'MULTIENTITY_ORDER_SHARING_ENABLED', 'elements' => array('commande', 'order'), 'modules' => array('commande'), 'depends' => array('thirdparty')),
		'invoice' => array('constant' => 'MULTICOMPANY_INVOICE_SHARING_ENABLED', 'elements' => array('invoice', 'facture', 'facturerec', 'discount'), 'modules' => array('facture'), 'depends' => array('thirdparty')),
		'supplier_proposal' => array('constant' => 'MULTIENTITY_SUPPLIER_PROPOSAL_SHARING_ENABLED', 'elements' => array('supplier_proposal'), 'modules' => array('supplier_proposal'), 'depends' => array('thirdparty')),
		'supplier_order' => array('constant' => 'MULTIENTITY_SUPPLIER_ORDER_SHARING_ENABLED', 'elements' => array('supplier_order', 'commande_fournisseur', 'order_supplier'), 'modules' => array('fournisseur', 'supplier_order'), 'depends' => array('thirdparty')),
		'supplier_invoice' => array('constant' => 'MULTIENTITY_SUPPLIER_INVOICE_SHARING_ENABLED', 'elements' => array('supplier_invoice', 'facture_fourn', 'invoice_supplier'), 'modules' => array('fournisseur', 'supplier_invoice'), 'depends' => array('thirdparty')),
		'intervention' => array('constant' => 'MULTIENTITY_INTERVENTION_SHARING_ENABLED', 'elements' => array('fichinter', 'intervention'), 'modules' => array('ficheinter'), 'depends' => array('thirdparty')),
		'contract' => array('constant' => 'MULTIENTITY_CONTRACT_SHARING_ENABLED', 'elements' => array('contract', 'contrat'), 'modules' => array('contrat'), 'depends' => array('thirdparty')),
		'shipping' => array('constant' => 'MULTIENTITY_SHIPPING_SHARING_ENABLED', 'elements' => array('expedition', 'shipping', 'delivery', 'reception'), 'modules' => array('expedition', 'reception'), 'depends' => array('thirdparty')),
		'ticket' => array('constant' => 'MULTIENTITY_TICKET_SHARING_ENABLED', 'elements' => array('ticket'), 'modules' => array('ticket'), 'depends' => array('thirdparty')),
		'knowledgemanagement' => array('constant' => 'MULTIENTITY_KNOWLEDGERECORD_SHARING_ENABLED', 'elements' => array('knowledgerecord', 'knowledgemanagement'), 'modules' => array('knowledgemanagement'), 'depends' => array()),
		'mrp' => array('constant' => 'MULTIENTITY_MRP_SHARING_ENABLED', 'elements' => array('mo', 'mrp_mo', 'bom', 'workstation'), 'modules' => array('mrp', 'bom', 'workstation'), 'depends' => array('product')),
		'donation' => array('constant' => 'MULTIENTITY_DONATION_SHARING_ENABLED', 'elements' => array('donation', 'don'), 'modules' => array('don'), 'depends' => array()),
		'resource' => array('constant' => 'MULTIENTITY_RESOURCE_SHARING_ENABLED', 'elements' => array('resource'), 'modules' => array('resource'), 'depends' => array()),
		'website' => array('constant' => 'MULTIENTITY_WEBSITE_SHARING_ENABLED', 'elements' => array('website'), 'modules' => array('website'), 'depends' => array()),
		'mailing' => array('constant' => 'MULTIENTITY_MAILING_SHARING_ENABLED', 'elements' => array('mailing'), 'modules' => array('mailing'), 'depends' => array()),
		'multicurrency' => array('constant' => 'MULTIENTITY_MULTICURRENCY_SHARING_ENABLED', 'elements' => array('multicurrency'), 'modules' => array('multicurrency'), 'depends' => array()),
		'salary' => array('constant' => 'MULTIENTITY_SALARY_SHARING_ENABLED', 'elements' => array('salary', 'payment_salary', 'payment_salaries', 'salaries'), 'modules' => array('salaries'), 'depends' => array()),
		'tax' => array('constant' => 'MULTIENTITY_TAX_SHARING_ENABLED', 'elements' => array('tax', 'vat', 'tva', 'localtax', 'chargesociales', 'sc', 'social_contributions'), 'modules' => array('tax'), 'depends' => array()),
		'loan' => array('constant' => 'MULTIENTITY_LOAN_SHARING_ENABLED', 'elements' => array('loan'), 'modules' => array('loan'), 'depends' => array()),
		'payment_various' => array('constant' => 'MULTIENTITY_PAYMENT_VARIOUS_SHARING_ENABLED', 'elements' => array('payment_various', 'variouspayment'), 'modules' => array('banque'), 'depends' => array()),
	);

	/**
	 * Numbering groups: entities of a group share the same counter (symmetric relation).
	 *
	 * @var array<string,array{constant:string,modules:string[]}>
	 */
	public static $numberings = array(
		'invoicenumber' => array('constant' => 'MULTIENTITY_INVOICENUMBER_SHARING_ENABLED', 'modules' => array('facture')),
		'proposalnumber' => array('constant' => 'MULTIENTITY_PROPOSALNUMBER_SHARING_ENABLED', 'modules' => array('propal')),
		'ordernumber' => array('constant' => 'MULTIENTITY_ORDERNUMBER_SHARING_ENABLED', 'modules' => array('commande')),
		'projectnumber' => array('constant' => 'MULTIENTITY_PROJECTNUMBER_SHARING_ENABLED', 'modules' => array('projet')),
		'ticketnumber' => array('constant' => 'MULTIENTITY_TICKETNUMBER_SHARING_ENABLED', 'modules' => array('ticket')),
		'membernumber' => array('constant' => 'MULTIENTITY_MEMBERNUMBER_SHARING_ENABLED', 'modules' => array('adherent')),
	);

	/**
	 * Shareable dictionaries, with their aliases. Mode constant: MULTIENTITY_DICT_<CODE>_MODE = own|master|own+master
	 *
	 * @var array<string,string[]>
	 */
	public static $dictionaries = array(
		'c_paiement' => array('c_paiement'),
		'c_payment_term' => array('c_payment_term', 'payment_term'),
	);

	/**
	 * Setup inherited from the referent entity, per family (codification modules and masks)
	 *
	 * @var array<string,string[]>
	 */
	public static $referentconstants = array(
		'thirdparty' => array('SOCIETE_CODECLIENT_ADDON', 'COMPANY_ELEPHANT_MASK_CUSTOMER', 'COMPANY_ELEPHANT_MASK_SUPPLIER',
			'SOCIETE_IDPROF1_UNIQUE', 'SOCIETE_IDPROF2_UNIQUE', 'SOCIETE_IDPROF3_UNIQUE', 'SOCIETE_IDPROF4_UNIQUE', 'SOCIETE_IDPROF5_UNIQUE', 'SOCIETE_IDPROF6_UNIQUE',
			'BARCODE_STANDARD_THIRDPARTY_MASK', 'GENBARCODE_BARCODETYPE_THIRDPARTY'),
		'product' => array('PRODUCT_CODEPRODUCT_ADDON', 'PRODUCT_ELEPHANT_MASK_PRODUCT', 'PRODUCT_ELEPHANT_MASK_SERVICE',
			'BARCODE_STANDARD_PRODUCT_MASK', 'PRODUIT_DEFAULT_BARCODE_TYPE'),
		'member' => array('MEMBER_CODEMEMBER_ADDON'),
	);

	/**
	 * Configuration objects of the core ($conf-><name>) holding the document directories of a family
	 *
	 * @var array<string,string[]>
	 */
	public static $documentdirs = array(
		'thirdparty' => array('societe'),
		'product' => array('product', 'service'),
		'stock' => array('stock'),
		'category' => array('categorie'),
		'agenda' => array('agenda'),
		'bankaccount' => array('bank'),
		'expensereport' => array('expensereport'),
		'holiday' => array('holiday'),
		'project' => array('project'),
		'member' => array('adherent'),
		'proposal' => array('propal'),
		'order' => array('commande'),
		'invoice' => array('facture'),
		'supplier_proposal' => array('supplier_proposal'),
		'intervention' => array('ficheinter'),
		'contract' => array('contrat'),
		'shipping' => array('expedition', 'reception'),
		'ticket' => array('ticket'),
		'knowledgemanagement' => array('knowledgemanagement'),
		'mrp' => array('mrp', 'bom'),
		'donation' => array('don'),
		'resource' => array('resource'),
	);

	/**
	 * Data directory of an entity
	 *
	 * @param	int		$entity		Entity id
	 * @return	string				Directory
	 */
	public static function dataRootOf($entity)
	{
		return DOL_DATA_ROOT.((int) $entity > 1 ? '/'.((int) $entity) : '');
	}

	/**
	 * Elements always visible from all entities (entity 0) plus the current one, as the core does without module
	 *
	 * @var string[]
	 */
	public static $addzero = array('user', 'usergroup', 'cronjob', 'c_email_templates', 'email_template', 'default_values', 'overwrite_trans', 'extrafields');

	/**
	 * Dictionary modes
	 */
	const DICT_MODE_OWN = 'own';
	const DICT_MODE_MASTER = 'master';
	const DICT_MODE_OWN_MASTER = 'own+master';

	/**
	 * Return the family, numbering group or dictionary of an element passed to getEntity()
	 *
	 * @param	string	$element	Element name (may be prefixed by the table prefix)
	 * @return	array{type:string,key:string}	Type (TYPE_*) and key (family, group, dictionary or element)
	 */
	public static function classifyElement($element)
	{
		$element = (string) $element;
		if (defined('MAIN_DB_PREFIX') && MAIN_DB_PREFIX !== '' && strpos($element, MAIN_DB_PREFIX) === 0) {
			$element = substr($element, strlen(MAIN_DB_PREFIX));
		}

		$addzero = self::$addzero;
		if (function_exists('getDolGlobalString') && getDolGlobalString('HOLIDAY_ALLOW_ZERO_IN_DIC')) {
			$addzero[] = 'c_holiday_types';
		}
		if (in_array($element, $addzero, true)) {
			return array('type' => self::TYPE_ADDZERO, 'key' => $element);
		}
		foreach (self::$dictionaries as $code => $aliases) {
			if (in_array($element, $aliases, true)) {
				return array('type' => self::TYPE_DICTIONARY, 'key' => $code);
			}
		}
		if (isset(self::$numberings[$element])) {
			return array('type' => self::TYPE_NUMBERING, 'key' => $element);
		}
		foreach (self::$families as $family => $def) {
			if (in_array($element, $def['elements'], true)) {
				return array('type' => self::TYPE_FAMILY, 'key' => $family);
			}
		}

		return array('type' => self::TYPE_NONE, 'key' => $element);
	}

	/**
	 * Return the family key of an element, or '' if the element belongs to no family
	 *
	 * @param	string	$element	Element name
	 * @return	string				Family key or ''
	 */
	public static function getFamilyOfElement($element)
	{
		$res = self::classifyElement($element);
		return ($res['type'] === self::TYPE_FAMILY ? $res['key'] : '');
	}

	/**
	 * Is one module of a list enabled
	 *
	 * @param	string[]	$modules	Module names
	 * @return	bool					True if at least one is enabled
	 */
	public static function oneModuleEnabled($modules)
	{
		foreach ($modules as $module) {
			if (isModEnabled($module)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is a sharing family enabled: global switch, its constant, its module and its dependencies
	 *
	 * @param	string	$family		Family key
	 * @param	array<string,bool>	$seen	Families already checked (protection against loops)
	 * @return	bool				True if the family is enabled
	 */
	public static function isFamilyEnabled($family, $seen = array())
	{
		if (!getDolGlobalString(self::GLOBAL_CONSTANT) || !isset(self::$families[$family]) || isset($seen[$family])) {
			return false;
		}
		$def = self::$families[$family];
		if (!getDolGlobalString($def['constant']) || !self::oneModuleEnabled($def['modules'])) {
			return false;
		}
		$seen[$family] = true;
		foreach ($def['depends'] as $dependency) {
			if (!self::isFamilyEnabled($dependency, $seen)) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Is a numbering group enabled
	 *
	 * @param	string	$group	Numbering group key
	 * @return	bool			True if enabled
	 */
	public static function isNumberingEnabled($group)
	{
		if (!getDolGlobalString(self::GLOBAL_CONSTANT) || !isset(self::$numberings[$group])) {
			return false;
		}
		$def = self::$numberings[$group];
		return (getDolGlobalString($def['constant']) && self::oneModuleEnabled($def['modules']));
	}

	/**
	 * Mode of a shareable dictionary
	 *
	 * @param	string	$code	Dictionary code (c_paiement...)
	 * @return	string			One of the DICT_MODE_* constants
	 */
	public static function getDictionaryMode($code)
	{
		$mode = getDolGlobalString('MULTIENTITY_DICT_'.strtoupper($code).'_MODE', self::DICT_MODE_OWN);
		if (!in_array($mode, array(self::DICT_MODE_OWN, self::DICT_MODE_MASTER, self::DICT_MODE_OWN_MASTER), true)) {
			$mode = self::DICT_MODE_OWN;
		}
		return $mode;
	}

	/**
	 * Families that depend directly or indirectly on a family
	 *
	 * @param	string		$family		Family key
	 * @return	string[]				Dependent family keys
	 */
	public static function getDependentFamilies($family)
	{
		$result = array();
		foreach (self::$families as $key => $def) {
			if (in_array($family, $def['depends'], true)) {
				$result[] = $key;
				foreach (self::getDependentFamilies($key) as $sub) {
					$result[] = $sub;
				}
			}
		}
		return array_values(array_unique($result));
	}

	/**
	 * Build a sorted, unique, comma separated list of entity ids
	 *
	 * @param	array<int|string>	$ids	Entity ids
	 * @return	string				List like "1,2,3"
	 */
	public static function idList($ids)
	{
		$clean = array();
		foreach ($ids as $id) {
			$id = (int) $id;
			if ($id >= 0) {
				$clean[$id] = $id;
			}
		}
		ksort($clean);
		return implode(',', $clean);
	}
}
