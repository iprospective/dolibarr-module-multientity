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
 * \file        multientity/class/entity.class.php
 * \ingroup     multientity
 * \brief       Entity (company) managed by the module, and its sharings
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/multientity/class/multientitysharing.class.php');

/**
 * Class MultientityEntity
 */
class MultientityEntity extends CommonObject
{
	/**
	 * @var string Module of the object
	 */
	public $module = 'multientity';

	/**
	 * @var string Element type
	 */
	public $element = 'multientity_entity';

	/**
	 * @var string Table without prefix
	 */
	public $table_element = 'multientity_entity';

	/**
	 * @var string Picto
	 */
	public $picto = 'multicompany';

	/**
	 * @var int Extrafields are managed
	 */
	public $isextrafieldmanaged = 1;

	/**
	 * @var int The table has no entity column: it describes the entities themselves
	 */
	public $ismultientitymanaged = 0;

	/**
	 * Company constants written in the target entity
	 *
	 * @var string[]
	 */
	public static $companyconstants = array('MAIN_INFO_SOCIETE_NOM', 'MAIN_INFO_SOCIETE_ADDRESS', 'MAIN_INFO_SOCIETE_ZIP', 'MAIN_INFO_SOCIETE_TOWN', 'MAIN_INFO_SOCIETE_STATE', 'MAIN_INFO_SOCIETE_COUNTRY', 'MAIN_MONNAIE', 'MAIN_LANG_DEFAULT');

	/**
	 * Constants copied from the template entity to a new entity. Never secrets.
	 *
	 * @var string[]
	 */
	public static $templateconstants = array('MAIN_THEME', 'MAIN_MENU_STANDARD', 'MAIN_MENUFRONT_STANDARD', 'MAIN_MENU_SMARTPHONE', 'MAIN_MENUFRONT_SMARTPHONE', 'MAIN_SIZE_LISTE_LIMIT', 'MAIN_SIZE_SHORTLIST_LIMIT', 'MAIN_DELAY_ACTIONS_TODO', 'MAIN_DELAY_ORDERS_TO_PROCESS', 'MAIN_DELAY_SUPPLIER_ORDERS_TO_PROCESS', 'MAIN_DELAY_PROPALS_TO_CLOSE', 'MAIN_DELAY_PROPALS_TO_BILL', 'MAIN_DELAY_CUSTOMER_BILLS_UNPAYED', 'MAIN_DELAY_SUPPLIER_BILLS_TO_PAY', 'MAIN_MAIL_EMAIL_FROM');

	/**
	 * @var array<string,array<string,mixed>> Fields (modulebuilder format)
	 */
	public $fields = array(
		'rowid' => array('type' => 'integer', 'label' => 'TechnicalID', 'enabled' => 1, 'visible' => 2, 'noteditable' => 1, 'notnull' => 1, 'index' => 1, 'position' => 1),
		'label' => array('type' => 'varchar(255)', 'label' => 'Label', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'showoncombobox' => 1, 'searchall' => 1, 'position' => 10, 'css' => 'minwidth300'),
		'description' => array('type' => 'text', 'label' => 'Description', 'enabled' => 1, 'visible' => 3, 'position' => 20),
		'visible' => array('type' => 'boolean', 'label' => 'MultientityVisible', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'default' => '1', 'position' => 30),
		'active' => array('type' => 'integer', 'label' => 'Status', 'enabled' => 1, 'visible' => 2, 'notnull' => 1, 'default' => '1', 'position' => 1000, 'arrayofkeyval' => array(0 => 'Disabled', 1 => 'Enabled')),
		'position' => array('type' => 'integer', 'label' => 'Position', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'default' => '0', 'position' => 40),
		'fk_entity_referent' => array('type' => 'integer', 'label' => 'MultientityReferent', 'enabled' => 1, 'visible' => 3, 'position' => 50),
		'options' => array('type' => 'text', 'label' => 'Options', 'enabled' => 1, 'visible' => 0, 'position' => 60),
		'datec' => array('type' => 'datetime', 'label' => 'DateCreation', 'enabled' => 1, 'visible' => -2, 'position' => 500),
		'tms' => array('type' => 'timestamp', 'label' => 'DateModification', 'enabled' => 1, 'visible' => -2, 'position' => 501),
		'fk_user_creat' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => 1, 'visible' => -2, 'position' => 510),
		'fk_user_modif' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserModif', 'enabled' => 1, 'visible' => -2, 'position' => 511),
		'import_key' => array('type' => 'varchar(14)', 'label' => 'ImportId', 'enabled' => 1, 'visible' => -2, 'position' => 1000),
	);

	/**
	 * @var int Id
	 */
	public $rowid;

	/**
	 * @var string Label
	 */
	public $label;

	/**
	 * @var string Description
	 */
	public $description;

	/**
	 * @var int Visible in the combos for non superadmin users
	 */
	public $visible;

	/**
	 * @var int Active
	 */
	public $active;

	/**
	 * @var int Position in the login combo
	 */
	public $position;

	/**
	 * @var int|null Referent entity
	 */
	public $fk_entity_referent;

	/**
	 * @var string|null Options (JSON)
	 */
	public $options;

	/**
	 * @var int|string Creation date
	 */
	public $datec;

	/**
	 * @var int User who created
	 */
	public $fk_user_creat;

	/**
	 * @var int User who modified
	 */
	public $fk_user_modif;

	/**
	 * @var string Import key
	 */
	public $import_key;


	/**
	 * Constructor
	 *
	 * @param	DoliDB	$db		Database handler
	 */
	public function __construct($db)
	{
		global $langs;

		$this->db = $db;
		foreach ($this->fields as $key => $val) {
			if (isset($val['enabled']) && empty($val['enabled'])) {
				unset($this->fields[$key]);
			}
		}
		if (is_object($langs)) {
			foreach ($this->fields as $key => $val) {
				if (!empty($val['arrayofkeyval']) && is_array($val['arrayofkeyval'])) {
					foreach ($val['arrayofkeyval'] as $key2 => $val2) {
						$this->fields[$key]['arrayofkeyval'][$key2] = $langs->trans($val2);
					}
				}
			}
		}
	}

	/**
	 * Check the label is not empty and not used by another entity (case insensitive)
	 *
	 * @return	int		1 if OK, <0 if KO
	 */
	public function checkLabel()
	{
		global $langs;

		$this->label = trim((string) $this->label);
		if ($this->label === '') {
			$this->error = $langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('Label'));
			return -1;
		}
		$sql = "SELECT rowid FROM ".$this->db->prefix().$this->table_element;
		$sql .= " WHERE LOWER(label) = '".$this->db->escape(dol_strtolower($this->label))."'";
		if (!empty($this->id)) {
			$sql .= " AND rowid <> ".((int) $this->id);
		}
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -2;
		}
		if ($this->db->num_rows($resql) > 0) {
			$langs->load('multientity@multientity');
			$this->error = $langs->trans('ErrorEntityLabelAlreadyExist');
			return -3;
		}
		return 1;
	}

	/**
	 * Create the entity in database, then initialise it (constants, accounting journals)
	 *
	 * @param	User	$user		User that creates
	 * @param	int		$notrigger	0 = launch triggers
	 * @return	int					Id of the entity if OK, <0 if KO
	 */
	public function create($user, $notrigger = 0)
	{
		if ($this->checkLabel() < 0) {
			return -1;
		}
		if ($this->visible === null || $this->visible === '') {
			$this->visible = getDolGlobalInt('MULTIENTITY_VISIBLE_BY_DEFAULT', 1);
		}
		if ($this->active === null || $this->active === '') {
			$this->active = getDolGlobalInt('MULTIENTITY_ACTIVE_BY_DEFAULT', 1);
		}
		if (empty($this->active)) {
			$this->visible = 0;
		}
		$this->position = (int) $this->position;
		$this->fk_entity_referent = (empty($this->fk_entity_referent) ? null : (int) $this->fk_entity_referent);
		$this->datec = dol_now();
		$this->fk_user_creat = (int) $user->id;

		$this->db->begin();
		$id = $this->createCommon($user, $notrigger);
		if ($id <= 0) {
			$this->db->rollback();
			return -2;
		}
		if ($this->initNewEntity($id) < 0) {
			$this->db->rollback();
			return -3;
		}
		// Permissions of this module in the new entity
		dol_include_once('/multientity/core/modules/modMultientity.class.php');
		$module = new modMultientity($this->db);
		if ($module->insert_permissions(0, $id) < 0) {
			$this->error = $module->error;
			$this->db->rollback();
			return -4;
		}
		$this->db->commit();

		return $id;
	}

	/**
	 * Initialise a new entity: copy a white list of constants from the template entity, create accounting journals
	 *
	 * @param	int		$id		New entity id
	 * @return	int				1 if OK, <0 if KO
	 */
	public function initNewEntity($id)
	{
		$template = getDolGlobalInt('MULTIENTITY_TEMPLATE_ENTITY', 1);

		$quoted = array();
		foreach (self::$templateconstants as $name) {
			$quoted[] = "'".$this->db->escape($name)."'";
		}
		$sql = "SELECT name, value, type, visible, note FROM ".$this->db->prefix()."const";
		$sql .= " WHERE entity = ".((int) $template)." AND name IN (".implode(',', $quoted).")";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$rows = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$rows[] = $obj;
		}
		$this->db->free($resql);
		foreach ($rows as $obj) {
			if (dolibarr_set_const($this->db, $obj->name, $obj->value, $obj->type, (int) $obj->visible, (string) $obj->note, (int) $id) < 0) {
				$this->error = 'Failed to copy constant '.$obj->name;
				return -2;
			}
		}

		// Accounting journals, as created for entity 1 by the core installation
		$journals = array(
			array('VT', 'ACCOUNTING_SELL_JOURNAL', 2),
			array('AC', 'ACCOUNTING_PURCHASE_JOURNAL', 3),
			array('BQ', 'FinanceJournal', 4),
			array('OD', 'ACCOUNTING_MISCELLANEOUS_JOURNAL', 1),
			array('AN', 'AccountingJournalType9', 9),
			array('ER', 'ExpenseReportsJournal', 5),
			array('INV', 'InventoryJournal', 8),
		);
		foreach ($journals as $journal) {
			$sql = "SELECT rowid FROM ".$this->db->prefix()."accounting_journal WHERE code = '".$this->db->escape($journal[0])."' AND entity = ".((int) $id);
			$resql = $this->db->query($sql);
			if (!$resql) {
				// Accounting tables may not exist on some installations
				continue;
			}
			if ($this->db->num_rows($resql) > 0) {
				continue;
			}
			$sql = "INSERT INTO ".$this->db->prefix()."accounting_journal (code, label, nature, active, entity)";
			$sql .= " VALUES ('".$this->db->escape($journal[0])."', '".$this->db->escape($journal[1])."', ".((int) $journal[2]).", 1, ".((int) $id).")";
			if (!$this->db->query($sql)) {
				$this->error = $this->db->lasterror();
				return -3;
			}
		}

		return 1;
	}

	/**
	 * Load an entity
	 *
	 * @param	int		$id		Id
	 * @param	string	$ref	Not used (an entity has no ref)
	 * @return	int				>0 if OK, 0 if not found, <0 if KO
	 */
	public function fetch($id, $ref = null)
	{
		$result = $this->fetchCommon($id);
		if ($result > 0) {
			$this->ref = (string) $this->id;
		}
		return $result;
	}

	/**
	 * Update the entity
	 *
	 * @param	User	$user		User that modifies
	 * @param	int		$notrigger	0 = launch triggers
	 * @return	int					>0 if OK, <0 if KO
	 */
	public function update($user, $notrigger = 0)
	{
		global $langs;

		if ($this->checkLabel() < 0) {
			return -1;
		}
		if ((int) $this->id === 1 && (empty($this->active) || empty($this->visible))) {
			$langs->load('multientity@multientity');
			$this->error = $langs->trans('ErrorMasterEntityCantBeDisabled');
			return -2;
		}
		if (empty($this->active)) {
			$this->visible = 0;
		}
		if (!empty($this->fk_entity_referent) && (int) $this->fk_entity_referent === (int) $this->id) {
			$this->fk_entity_referent = null;
		}
		$this->fk_entity_referent = (empty($this->fk_entity_referent) ? null : (int) $this->fk_entity_referent);
		$this->fk_user_modif = (int) $user->id;

		return $this->updateCommon($user, $notrigger);
	}

	/**
	 * Delete the entity row, its sharings and its constants. The data of the entity are not purged here.
	 * Refused for entity 1, for the current entity and for an active entity.
	 *
	 * @param	User	$user		User that deletes
	 * @param	int		$notrigger	0 = launch triggers
	 * @return	int					>0 if OK, <0 if KO
	 */
	public function delete($user, $notrigger = 0)
	{
		global $conf, $langs;

		$langs->load('multientity@multientity');
		if ((int) $this->id === 1 || (int) $this->id === (int) $conf->entity) {
			$this->error = $langs->trans('ErrorEntityCantBeDeleted');
			return -1;
		}
		if (!empty($this->active)) {
			$this->error = $langs->trans('ErrorEntityMustBeDisabledBeforeDeletion');
			return -2;
		}

		$this->db->begin();
		$sqls = array(
			"DELETE FROM ".$this->db->prefix()."multientity_sharing WHERE fk_entity = ".((int) $this->id)." OR fk_entity_shared = ".((int) $this->id),
			"UPDATE ".$this->db->prefix()."multientity_entity SET fk_entity_referent = NULL WHERE fk_entity_referent = ".((int) $this->id),
			"DELETE FROM ".$this->db->prefix()."const WHERE entity = ".((int) $this->id),
		);
		foreach ($sqls as $sql) {
			if (!$this->db->query($sql)) {
				$this->error = $this->db->lasterror();
				$this->db->rollback();
				return -3;
			}
		}
		if ($this->deleteCommon($user, $notrigger) < 0) {
			$this->db->rollback();
			return -4;
		}
		$this->db->commit();

		return 1;
	}

	/**
	 * Read the company constants of the entity
	 *
	 * @return	array<string,string>	Constant name => value
	 */
	public function getCompanyInfo()
	{
		$result = array_fill_keys(self::$companyconstants, '');
		if (empty($this->id)) {
			return $result;
		}
		$quoted = array();
		foreach (self::$companyconstants as $name) {
			$quoted[] = "'".$this->db->escape($name)."'";
		}
		$sql = "SELECT name, value FROM ".$this->db->prefix()."const";
		$sql .= " WHERE entity = ".((int) $this->id)." AND name IN (".implode(',', $quoted).")";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$result[(string) $obj->name] = (string) $obj->value;
			}
		}
		return $result;
	}

	/**
	 * Write the company constants of the entity (only the known ones)
	 *
	 * @param	array<string,string>	$values		Constant name => value
	 * @return	int									1 if OK, <0 if KO
	 */
	public function setCompanyInfo($values)
	{
		foreach (self::$companyconstants as $name) {
			if (!array_key_exists($name, $values)) {
				continue;
			}
			$value = trim((string) $values[$name]);
			if ($value === '') {
				$res = dolibarr_del_const($this->db, $name, (int) $this->id);
			} else {
				$res = dolibarr_set_const($this->db, $name, $value, 'chaine', 0, '', (int) $this->id);
			}
			if ($res < 0) {
				$this->error = 'Failed to save '.$name;
				return -1;
			}
		}
		return 1;
	}

	/**
	 * Read the sharings configured on this entity
	 *
	 * @return	array<string,int[]>		Family or numbering group => ids of the entities visible from this one
	 */
	public function getSharings()
	{
		$result = array();
		$sql = "SELECT family, fk_entity_shared FROM ".$this->db->prefix()."multientity_sharing";
		$sql .= " WHERE fk_entity = ".((int) $this->id)." ORDER BY family, fk_entity_shared";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$result[(string) $obj->family][] = (int) $obj->fk_entity_shared;
			}
		}
		return $result;
	}

	/**
	 * Replace the entities visible from this one for a family or a numbering group.
	 * For a numbering group the relation is written both ways.
	 *
	 * @param	User	$user		User
	 * @param	string	$family		Family or numbering group key
	 * @param	int[]	$ids		Entity ids
	 * @return	int					1 if OK, <0 if KO
	 */
	public function setSharing($user, $family, $ids)
	{
		if (!isset(MultientitySharing::$families[$family]) && !isset(MultientitySharing::$numberings[$family])) {
			$this->error = 'Unknown family '.$family;
			return -1;
		}
		$symmetric = isset(MultientitySharing::$numberings[$family]);
		$me = (int) $this->id;
		$clean = array();
		foreach ($ids as $id) {
			$id = (int) $id;
			if ($id > 0 && $id !== $me) {
				$clean[$id] = $id;
			}
		}

		$sql = "DELETE FROM ".$this->db->prefix()."multientity_sharing WHERE family = '".$this->db->escape($family)."'";
		$sql .= " AND (fk_entity = ".$me.($symmetric ? " OR fk_entity_shared = ".$me : "").")";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -2;
		}

		$pairs = array();
		foreach ($clean as $id) {
			$pairs[] = array($me, $id);
			if ($symmetric) {
				$pairs[] = array($id, $me);
			}
		}
		$now = $this->db->idate(dol_now());
		foreach ($pairs as $pair) {
			$sql = "INSERT INTO ".$this->db->prefix()."multientity_sharing (fk_entity, family, fk_entity_shared, datec, fk_user_creat)";
			$sql .= " VALUES (".((int) $pair[0]).", '".$this->db->escape($family)."', ".((int) $pair[1]).", '".$this->db->escape($now)."', ".((int) $user->id).")";
			if (!$this->db->query($sql)) {
				$this->error = $this->db->lasterror();
				return -3;
			}
		}

		return 1;
	}

	/**
	 * Fill the PMP per entity (llx_product_perentity) from the global PMP, for each product visible from each entity.
	 * Existing values are never overwritten.
	 *
	 * @return	int		Number of rows created, <0 if KO
	 */
	public function initPmpPerEntity()
	{
		$visible = array();
		$resql = $this->db->query("SELECT rowid FROM ".$this->db->prefix()."multientity_entity WHERE active = 1");
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$visible[(int) $obj->rowid] = array((int) $obj->rowid);
		}
		$resql = $this->db->query("SELECT fk_entity, fk_entity_shared FROM ".$this->db->prefix()."multientity_sharing WHERE family = 'product'");
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -2;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			if (isset($visible[(int) $obj->fk_entity])) {
				$visible[(int) $obj->fk_entity][] = (int) $obj->fk_entity_shared;
			}
		}

		$nb = 0;
		foreach ($visible as $entity => $productentities) {
			$sql = "INSERT INTO ".$this->db->prefix()."product_perentity (fk_product, entity, pmp)";
			$sql .= " SELECT p.rowid, ".((int) $entity).", p.pmp FROM ".$this->db->prefix()."product as p";
			$sql .= " WHERE p.entity IN (".$this->db->sanitize(implode(',', array_map('intval', $productentities))).")";
			$sql .= " AND NOT EXISTS (SELECT 1 FROM ".$this->db->prefix()."product_perentity as pe WHERE pe.fk_product = p.rowid AND pe.entity = ".((int) $entity).")";
			$resql = $this->db->query($sql);
			if (!$resql) {
				$this->error = $this->db->lasterror();
				return -3;
			}
			$nb += (int) $this->db->affected_rows($resql);
		}
		return $nb;
	}

	/**
	 * Return a link to the entity card
	 *
	 * @param	int		$withpicto		Add picto
	 * @param	string	$option			Not used
	 * @param	int		$notooltip		Not used
	 * @param	string	$morecss		More CSS
	 * @return	string					HTML link
	 */
	public function getNomUrl($withpicto = 0, $option = '', $notooltip = 0, $morecss = '')
	{
		$url = dol_buildpath('/multientity/entity_card.php', 1).'?id='.((int) $this->id);
		$label = dol_escape_htmltag((string) $this->label);
		$result = '<a href="'.$url.'"'.($morecss ? ' class="'.dol_escape_htmltag($morecss).'"' : '').'>';
		if ($withpicto) {
			$result .= img_picto('', 'multicompany', 'class="paddingright"');
		}
		if ($withpicto != 2) {
			$result .= $label;
		}
		$result .= '</a>';
		return $result;
	}

	/**
	 * Return the label of the status
	 *
	 * @param	int		$mode	0 = long label, 5 = label + picto
	 * @return	string			Label
	 */
	public function getLibStatut($mode = 0)
	{
		return $this->LibStatut((int) $this->active, $mode);
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 * Return the label of a status
	 *
	 * @param	int		$status		Status (active flag)
	 * @param	int		$mode		0 = long label, 5 = label + picto
	 * @return	string				Label
	 */
	public function LibStatut($status, $mode = 0)
	{
		// phpcs:enable
		global $langs;

		$label = $langs->transnoentitiesnoconv($status ? 'Enabled' : 'Disabled');
		return dolGetStatus($label, $label, '', ($status ? 'status4' : 'status5'), $mode);
	}
}
