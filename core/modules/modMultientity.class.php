<?php
/* Copyright (C) 2004-2018	Laurent Destailleur			<eldy@users.sourceforge.net>
 * Copyright (C) 2018-2019	Nicolas ZABOURI				<info@inovea-conseil.com>
 * Copyright (C) 2019-2024	Frédéric France				<frederic.france@free.fr>
 * Copyright (C) 2026 iProspective <contact@iprospective.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * 	\defgroup   multientity     Module Multientity
 *  \brief      Multientity module descriptor.
 *
 *  \file       htdocs/multientity/core/modules/modMultientity.class.php
 *  \ingroup    multientity
 *  \brief      Description and activation file for module Multientity
 */
include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';


/**
 *  Description and activation class for module Multientity
 */
class modMultientity extends DolibarrModules
{
	/**
	 * Constructor. Define names, constants, directories, boxes, permissions
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $conf;

		$this->db = $db;

		// Id of the module. Provisional, in the iProspective range (to reserve on the Dolibarr wiki before a public release).
		$this->numero = 437829;
		$this->rights_class = 'multientity';
		$this->family = "base";
		$this->module_position = '01';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = "MultientityDescription";
		$this->descriptionlong = "MultientityDescriptionLong";
		$this->editor_name = 'iProspective';
		$this->editor_url = 'https://www.iprospective.fr';
		$this->version = '0.1.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'multicompany';
		// Enabled once for all entities (constant MAIN_MODULE_MULTIENTITY written in entity 0): the core needs $mc in every entity
		$this->core_enabled = 1;

		// All parts at entity 0: active in every entity
		$this->module_parts = array(
			'triggers' => 0,
			'login' => array('data' => 1, 'entity' => '0'),
			'substitutions' => 0,
			'menus' => 0,
			'tpl' => 0,
			'barcode' => 0,
			'models' => 0,
			'printing' => 0,
			'theme' => 0,
			'css' => array(
				'data' => array('/multientity/css/multientity.css.php'),
				'entity' => '0',
			),
			'js' => array(),
			'hooks' => array(
				'data' => array(
					// Login and session
					'mainloginpage', 'passwordforgottenpage', 'main', 'login', 'toprightmenu',
					// Users, groups, rights
					'usercard', 'groupcard', 'userperms', 'groupperms', 'userdao', 'userhome', 'userlist',
					// Cards of shared objects (rights, banner)
					'thirdpartycard', 'contactcard', 'productcard', 'propalcard', 'ordercard', 'invoicecard', 'projectcard', 'contractcard',
					'ticketcard', 'fichintercard', 'interventioncard', 'expeditioncard', 'ordersuppliercard', 'invoicesuppliercard', 'supplier_proposalcard',
					// Lists with the column Entity
					'thirdpartylist', 'customerlist', 'prospectlist', 'supplierlist', 'contactlist', 'contactprospectlist', 'contactcustomerlist',
					'contactsupplierlist', 'contactotherlist', 'productservicelist', 'propallist',
					// Linked objects
					'commonobject',
				),
				'entity' => '0',
			),
			'moduleforexternal' => 0,
			'websitetemplates' => 0,
			'captcha' => 0
		);

		$this->dirs = array();
		$this->config_page_url = array("setup.php@multientity");
		$this->hidden = false;
		$this->depends = array();
		$this->requiredby = array();
		// The core can load only one multi-entity object ($mc)
		$this->conflictwith = array('modMultiCompany');
		$this->langfiles = array("multientity@multientity");

		// Line v18+ of the module: Dolibarr 18 and PHP 7.0 at least
		$this->phpmin = array(7, 0);
		$this->need_dolibarr_version = array(18, 0, -1);
		$this->need_javascript_ajax = 0;

		$this->warnings_activation = array();
		$this->warnings_activation_ext = array();

		$this->const = array(
			1 => array('MULTIENTITY_MAIN_VERSION', 'chaine', $this->version, 'Version of the multientity module', 0, 'allentities', 1),
		);

		if (!isset($conf->multientity) || !isset($conf->multientity->enabled)) {
			$conf->multientity = new stdClass();
			$conf->multientity->enabled = 0;
		}

		$this->tabs = array();
		$this->dictionaries = array();
		$this->boxes = array();
		$this->cronjobs = array();

		// Permissions: id = numero * 100 + n
		$this->rights = array();
		$rights = array(
			// key => array(n, label, object, action)
			array(1, 'ReadEntities', 'entity', 'read'),
			array(2, 'CreateModifyEntities', 'entity', 'write'),
			array(3, 'DeleteEntities', 'entity', 'delete'),
			array(11, 'ReadSharedThirdparties', 'thirdparty', 'read'),
			array(12, 'CreateModifySharedThirdparties', 'thirdparty', 'write'),
			array(13, 'DeleteSharedThirdparties', 'thirdparty', 'delete'),
			array(21, 'ReadSharedContacts', 'contact', 'read'),
			array(22, 'CreateModifySharedContacts', 'contact', 'write'),
			array(23, 'DeleteSharedContacts', 'contact', 'delete'),
			array(31, 'ReadSharedProducts', 'product', 'read'),
			array(32, 'CreateModifySharedProducts', 'product', 'write'),
			array(33, 'DeleteSharedProducts', 'product', 'delete'),
			array(41, 'ReadSharedProposals', 'propal', 'read'),
			array(42, 'CreateModifySharedProposals', 'propal', 'write'),
			array(43, 'ValidateSharedProposals', 'propal_advance', 'validate'),
			array(44, 'SendSharedProposals', 'propal_advance', 'send'),
			array(45, 'CloseSharedProposals', 'propal', 'close'),
			array(46, 'DeleteSharedProposals', 'propal', 'delete'),
		);
		$r = 0;
		foreach ($rights as $right) {
			$this->rights[$r][0] = $this->numero * 100 + $right[0];
			$this->rights[$r][1] = $right[1];
			$this->rights[$r][4] = $right[2];
			$this->rights[$r][5] = $right[3];
			$r++;
		}

		// Menu: entities, under Home > Setup, for the superadmin only
		$this->menu = array();
		$r = 0;
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=home,fk_leftmenu=setup',
			'type' => 'left',
			'titre' => 'MultientityEntities',
			'prefix' => img_picto('', 'multicompany', 'class="pictofixedwidth"'),
			'mainmenu' => 'home',
			'leftmenu' => 'multientity',
			'url' => '/multientity/entity_list.php',
			'langs' => 'multientity@multientity',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("multientity")',
			'perms' => '$user->hasRight("multientity", "entity", "read")',
			'target' => '',
			'user' => 0,
		);
	}

	/**
	 *  Function called when module is enabled.
	 *  Creates the tables of the module and of the core reserved to multi-entity, the master entity and the superadmin.
	 *
	 *  @param      string  $options    Options when enabling module ('', 'noboxes')
	 *  @return     int             	1 if OK, <=0 if KO
	 */
	public function init($options = '')
	{
		global $langs, $user;

		$langs->load('multientity@multientity');

		// The core must call the module through isMultiEntity() (core patch)
		if (!function_exists('isMultiEntity')) {
			$this->error = $langs->trans('ErrorMultientityCoreNotPatched');
			return -1;
		}

		$result = $this->_load_tables('/multientity/sql/');
		if ($result < 0) {
			return -1;
		}
		// Core tables used only with a multi-entity module (PMP and accounting codes per entity)
		$result = $this->_load_tables('/install/mysql/', 'multicompany');
		if ($result < 0) {
			return -1;
		}

		if ($this->setFirstEntity() < 0 || $this->setSuperAdmin($user) < 0 || $this->setEntityView() < 0) {
			return -1;
		}

		$this->remove($options);

		$result = $this->_init(array(), $options);
		if ($result > 0 && $this->insertPermissionsInAllEntities() < 0) {
			return -1;
		}
		return $result;
	}

	/**
	 *  Declare the permissions of the module in every entity: the module is enabled for all entities,
	 *  but the core stores the permissions per entity (llx_rights_def).
	 *
	 *  @return		int		1 if OK, <0 if KO
	 */
	public function insertPermissionsInAllEntities()
	{
		global $conf;

		$resql = $this->db->query("SELECT rowid FROM ".$this->db->prefix()."multientity_entity");
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$ids = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$ids[] = (int) $obj->rowid;
		}
		foreach ($ids as $id) {
			if ($id !== (int) $conf->entity && $this->insert_permissions(0, $id) < 0) {
				return -1;
			}
		}
		return 1;
	}

	/**
	 *  Create the master entity (id 1) if there is no entity yet
	 *
	 *  @return		int		1 if OK, <0 if KO
	 */
	public function setFirstEntity()
	{
		global $langs;

		$sql = "SELECT COUNT(rowid) as nb FROM ".$this->db->prefix()."multientity_entity";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		if ($obj && (int) $obj->nb > 0) {
			return 1;
		}

		$label = getDolGlobalString('MAIN_INFO_SOCIETE_NOM', $langs->transnoentitiesnoconv('MultientityMasterEntity'));
		$sql = "INSERT INTO ".$this->db->prefix()."multientity_entity (rowid, label, visible, active, position, datec)";
		$sql .= " VALUES (1, '".$this->db->escape($label)."', 1, 1, 0, '".$this->db->idate(dol_now())."')";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	/**
	 *  Some core queries join the table llx_entity of the multicompany module (user and group selectors, API tokens).
	 *  If it does not exist, create a view llx_entity on the entities of this module. A real table is never replaced.
	 *
	 *  @return		int		1 if OK, <0 if KO
	 */
	public function setEntityView()
	{
		global $conf;

		$tables = $this->db->DDLListTables($conf->db->name, $this->db->prefix().'entity');
		if (is_array($tables) && in_array($this->db->prefix().'entity', $tables, true)) {
			return 1;
		}
		$sql = "CREATE VIEW ".$this->db->prefix()."entity AS SELECT rowid, label, description, visible, active, position as rang, datec, tms";
		$sql .= " FROM ".$this->db->prefix()."multientity_entity";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	/**
	 *  If there is no superadmin (admin with entity 0), the admin who enables the module becomes superadmin.
	 *
	 *  @param		User	$user	User who enables the module
	 *  @return		int				1 if OK, <0 if KO
	 */
	public function setSuperAdmin($user)
	{
		$sql = "SELECT COUNT(rowid) as nb FROM ".$this->db->prefix()."user WHERE admin = 1 AND entity = 0";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		if ($obj && (int) $obj->nb > 0) {
			return 1;
		}
		if (!is_object($user) || empty($user->id) || empty($user->admin)) {
			return 1;
		}
		$sql = "UPDATE ".$this->db->prefix()."user SET entity = 0 WHERE rowid = ".((int) $user->id)." AND admin = 1";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$user->entity = 0;
		return 1;
	}

	/**
	 *	Function called when module is disabled. Entities and their data are never deleted.
	 *
	 *	@param	string		$options	Options when enabling module ('', 'noboxes')
	 *	@return	int						1 if OK, <=0 if KO
	 */
	public function remove($options = '')
	{
		return $this->_remove(array(), $options);
	}
}
