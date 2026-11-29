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
 * \file    multientity/class/multientitymigration.class.php
 * \ingroup multientity
 * \brief   Migration of the data of the multicompany module into the multientity module
 */

require_once __DIR__.'/multientitysharing.class.php';

/**
 * Migration from multicompany. Two modes: analyse() reads and reports, run() writes.
 * The migration keeps the ids of the entities, never deletes the data of multicompany
 * (llx_entity is renamed, not dropped) and can be replayed: a second run creates nothing.
 */
class MultientityMigration
{
	/** @var DoliDB */
	public $db;

	/** @var string */
	public $error = '';

	/** @var array<int,array{level:string,step:string,message:string}> Report of the last analyse() or run() */
	public $report = array();

	/** @var int Number of errors in the report */
	public $nberrors = 0;

	/** @var string Name of the backup of the table llx_entity of multicompany, without prefix */
	const BACKUP_TABLE = 'entity_multicompany';

	/** @var int First id of the rights of multicompany */
	const OLD_RIGHTS_BASE = 5000;

	/**
	 * Constants of multicompany read by the core: kept with their name
	 *
	 * @var string[]
	 */
	public static $coreconstants = array(
		'MULTICOMPANY_TRANSVERSE_MODE', 'MULTICOMPANY_PRODUCT_SHARING_ENABLED', 'MULTICOMPANY_PMP_PER_ENTITY_ENABLED',
		'MULTICOMPANY_INVOICE_SHARING_ENABLED', 'MULTICOMPANY_ENTITY_IN_EXPORT_IF_SHARED', 'MULTICOMPANY_ALLOW_EXPORT_ACCOUNTING_DOC_FOR_ALL_ENTITIES',
		'MULTICOMPANY_BACKWARD_COMPATIBILITY', 'MULTICOMPANY_TRANSVERSE_MODE_FIX_WHEN_GU_CONTAINS_0',
	);

	/**
	 * Constants of multicompany without equivalent: deleted (regex)
	 *
	 * @var string
	 */
	public static $obsoleteconstants = '/^MULTICOMPANY_(SHMOP_|MEMCACHED_|SESSION_ENABLED$|COLORDER$|COLHIDDEN$|MAIN_VERSION$)/';

	/**
	 * Old names of constants (before multicompany 6.0) => current suffix
	 *
	 * @var array<string,string>
	 */
	public static $oldsuffixes = array(
		'SOCIETE_SHARING_ENABLED' => 'THIRDPARTY_SHARING_ENABLED',
		'BANK_ACCOUNT_SHARING_ENABLED' => 'BANKACCOUNT_SHARING_ENABLED',
	);

	/**
	 * Old keys of the sharings in the JSON options => key of multientity
	 *
	 * @var array<string,string>
	 */
	public static $oldsharingkeys = array(
		'societe' => 'thirdparty',
		'bank_account' => 'bankaccount',
	);

	/**
	 * Constructor
	 *
	 * @param	DoliDB	$db		Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Is there a table llx_entity of multicompany (a real table with the column options, not the view of multientity)
	 *
	 * @return	bool
	 */
	public function hasSource()
	{
		$resql = $this->db->query("SELECT rowid, options FROM ".$this->db->prefix()."entity WHERE 1 = 0");
		if (!$resql) {
			return false;
		}
		$this->db->free($resql);
		return true;
	}

	/**
	 * Does a table exist
	 *
	 * @param	string	$table	Table name without prefix
	 * @return	bool
	 */
	public function tableExists($table)
	{
		$resql = $this->db->query("SELECT 1 FROM ".$this->db->prefix().$table." WHERE 1 = 0");
		if (!$resql) {
			return false;
		}
		$this->db->free($resql);
		return true;
	}

	/**
	 * Read the source and report what run() would do. Writes nothing.
	 *
	 * @return	int		Number of errors (0 = the migration can run)
	 */
	public function analyse()
	{
		$this->resetReport();
		$this->checkPrerequisites();
		if ($this->nberrors) {
			return $this->nberrors;
		}
		$plan = $this->buildPlan();
		if ($plan === null) {
			return $this->nberrors;
		}
		$this->reportPlan($plan);
		return $this->nberrors;
	}

	/**
	 * Run the migration
	 *
	 * @param	User	$user				Superadmin who runs the migration
	 * @param	bool	$replacetable		Rename llx_entity of multicompany and replace it by the view of multientity
	 * @return	int							Number of errors (0 = OK)
	 */
	public function run($user, $replacetable = true)
	{
		$this->resetReport();
		if (!is_object($user) || empty($user->admin) || !empty($user->entity)) {
			$this->add('error', 'prerequisites', 'The migration must be run by a superadmin (admin with entity 0).');
			return $this->nberrors;
		}
		$this->checkPrerequisites();
		if ($this->nberrors) {
			return $this->nberrors;
		}
		$plan = $this->buildPlan();
		if ($plan === null) {
			return $this->nberrors;
		}

		// 1. Modules: disable multicompany, enable multientity (DDL: before the transaction)
		if ($this->switchModules($user) < 0) {
			return $this->nberrors;
		}

		// 2. Extrafields of the entities (DDL: before the transaction)
		$this->migrateExtrafieldDefinitions($plan);
		if ($this->nberrors) {
			return $this->nberrors;
		}

		// 3. Data, in one transaction
		$this->db->begin();
		$this->migrateEntities($plan);
		if (!$this->nberrors) {
			$this->migrateSharings($plan);
		}
		if (!$this->nberrors) {
			$this->migrateExtrafieldValues($plan);
		}
		if (!$this->nberrors) {
			$this->migrateThirdparties();
		}
		if (!$this->nberrors) {
			$this->migrateConstants($plan);
		}
		if ($this->nberrors) {
			$this->db->rollback();
			$this->add('error', 'data', 'Rolled back: no data of multientity was written.');
			return $this->nberrors;
		}
		$this->db->commit();

		// 4. Permissions of multientity in the migrated entities, then the grants
		$this->insertPermissions();
		if (!$this->nberrors) {
			$this->db->begin();
			$this->migrateGrants($plan);
			if ($this->nberrors) {
				$this->db->rollback();
				return $this->nberrors;
			}
			$this->db->commit();
		}

		// 5. Table llx_entity (DDL)
		if (!$this->nberrors && $replacetable) {
			$this->replaceEntityTable();
		}

		$this->checkAuthentication();
		if (!$this->nberrors) {
			$this->add('info', 'end', 'Migration done.');
		}
		return $this->nberrors;
	}

	/**
	 * Write the report into DOL_DATA_ROOT/multientity/migration_<date>.log
	 *
	 * @param	string	$mode	'analyse' or 'run'
	 * @return	string			Path of the file, '' if KO
	 */
	public function writeLog($mode)
	{
		$dir = DOL_DATA_ROOT.'/multientity';
		if (dol_mkdir($dir) < 0) {
			return '';
		}
		$file = $dir.'/migration_'.dol_print_date(dol_now(), 'dayhourlog').'_'.$mode.'.log';
		$content = '';
		foreach ($this->report as $line) {
			$content .= strtoupper($line['level'])."\t".$line['step']."\t".$line['message']."\n";
		}
		if (file_put_contents($file, $content) === false) {
			return '';
		}
		dolChmod($file);
		return $file;
	}

	/**
	 * Reset the report
	 *
	 * @return	void
	 */
	private function resetReport()
	{
		$this->report = array();
		$this->nberrors = 0;
		$this->error = '';
	}

	/**
	 * Add a line to the report
	 *
	 * @param	string	$level		'info', 'warning' or 'error'
	 * @param	string	$step		Step
	 * @param	string	$message	Message
	 * @return	void
	 */
	private function add($level, $step, $message)
	{
		$this->report[] = array('level' => $level, 'step' => $step, 'message' => $message);
		if ($level == 'error') {
			$this->nberrors++;
			$this->error = $message;
		}
		dol_syslog(get_class($this)." ".$step." ".$message, $level == 'error' ? LOG_ERR : ($level == 'warning' ? LOG_WARNING : LOG_INFO));
	}

	/**
	 * Run a query, report an error if it fails
	 *
	 * @param	string	$sql	Query
	 * @param	string	$step	Step for the report
	 * @return	bool|resource|mysqli_result		Result, false if KO
	 */
	private function query($sql, $step)
	{
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->add('error', $step, $this->db->lasterror());
		}
		return $resql;
	}

	/**
	 * Check the prerequisites
	 *
	 * @return	void
	 */
	private function checkPrerequisites()
	{
		if (!function_exists('isMultiEntity')) {
			$this->add('error', 'prerequisites', 'The core is not patched: function isMultiEntity() is missing.');
		}
		if (!$this->hasSource()) {
			if ($this->tableExists(self::BACKUP_TABLE)) {
				$this->add('error', 'prerequisites', 'Already migrated: llx_entity was renamed to llx_'.self::BACKUP_TABLE.'.');
			} else {
				$this->add('error', 'prerequisites', 'No table llx_entity of the multicompany module.');
			}
		}
	}

	/**
	 * Read the source data
	 *
	 * @return	array<string,mixed>|null	Plan, null if KO
	 */
	private function buildPlan()
	{
		$plan = array('entities' => array(), 'unknownsharings' => array(), 'extrafields' => array(), 'constants' => array(), 'grants' => array());

		$resql = $this->query("SELECT rowid, label, description, options, visible, active, rang, datec, fk_user_creat FROM ".$this->db->prefix()."entity ORDER BY rowid", 'read');
		if (!$resql) {
			return null;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$plan['entities'][(int) $obj->rowid] = $obj;
		}
		$this->db->free($resql);
		if (empty($plan['entities'])) {
			$this->add('error', 'read', 'The table llx_entity is empty.');
			return null;
		}

		$ids = array_keys($plan['entities']);
		foreach ($plan['entities'] as $id => $obj) {
			$parsed = self::parseOptions($id, $obj->options, $ids);
			foreach ($parsed['warnings'] as $warning) {
				$this->add('warning', $warning[0], $warning[1]);
			}
			foreach (array_keys($parsed['unknown']) as $family) {
				$plan['unknownsharings'][$family] = $family;
			}
			$obj->newreferent = $parsed['referent'];
			$obj->newsharings = $parsed['sharings'];
			$obj->newoptions = $parsed['options'];
		}

		// Extrafields
		if ($this->tableExists('entity_extrafields')) {
			$resql = $this->query("SELECT * FROM ".$this->db->prefix()."extrafields WHERE elementtype = 'entity' ORDER BY pos, rowid", 'read');
			if (!$resql) {
				return null;
			}
			while ($obj = $this->db->fetch_object($resql)) {
				$plan['extrafields'][] = $obj;
			}
			$this->db->free($resql);
		}

		// Constants
		$resql = $this->query("SELECT rowid, name, entity, value FROM ".$this->db->prefix()."const WHERE name LIKE 'MULTICOMPANY_%' ORDER BY name, entity", 'read');
		if (!$resql) {
			return null;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			list($action, $target) = self::classifyConstant((string) $obj->name);
			$plan['constants'][] = array('rowid' => (int) $obj->rowid, 'name' => (string) $obj->name, 'entity' => (int) $obj->entity, 'value' => $obj->value, 'action' => $action, 'target' => $target);
		}
		$this->db->free($resql);

		// Rights granted to users and groups
		$map = $this->rightsMap();
		$oldids = implode(',', array_keys($map));
		foreach (array('user' => 'fk_user', 'usergroup' => 'fk_usergroup') as $type => $field) {
			$resql = $this->query("SELECT entity, ".$field." as fk, fk_id FROM ".$this->db->prefix().$type."_rights WHERE fk_id IN (".$oldids.")", 'read');
			if (!$resql) {
				return null;
			}
			while ($obj = $this->db->fetch_object($resql)) {
				$plan['grants'][] = array('type' => $type, 'entity' => (int) $obj->entity, 'fk' => (int) $obj->fk, 'old' => (int) $obj->fk_id, 'new' => $map[(int) $obj->fk_id]);
			}
			$this->db->free($resql);
		}

		return $plan;
	}

	/**
	 * Report the plan of an analyse
	 *
	 * @param	array<string,mixed>	$plan	Plan
	 * @return	void
	 */
	private function reportPlan($plan)
	{
		$nbsharings = 0;
		foreach ($plan['entities'] as $id => $obj) {
			$msg = 'Entity '.$id.' "'.$obj->label.'"'.($obj->active ? '' : ' (disabled)');
			if ($obj->newreferent) {
				$msg .= ', referent '.$obj->newreferent;
			}
			foreach ($obj->newsharings as $family => $list) {
				$msg .= ', '.$family.': '.implode(' ', $list);
				$nbsharings += count($list);
			}
			if ($obj->newoptions) {
				$msg .= ', options kept: '.implode(' ', array_keys($obj->newoptions));
			}
			$this->add('info', 'entities', $msg);
		}
		$this->add('info', 'sharings', $nbsharings.' sharing(s) to migrate.');
		foreach ($plan['unknownsharings'] as $family) {
			$this->add('warning', 'sharings', 'Unknown sharing "'.$family.'": kept in the options of the entity (multicompany_sharings), not applied.');
		}
		foreach ($plan['extrafields'] as $obj) {
			$this->add('info', 'extrafields', 'Extrafield '.$obj->name.' ('.$obj->type.')'.(empty($obj->fieldcomputed) ? '' : ', computed'));
		}
		$counts = array('keep' => 0, 'rename' => 0, 'delete' => 0);
		foreach ($plan['constants'] as $c) {
			if ($c['action'] == 'unknown') {
				$this->add('warning', 'constants', 'Unknown constant '.$c['name'].' (entity '.$c['entity'].'): left unchanged.');
			} else {
				$counts[$c['action']]++;
			}
		}
		$this->add('info', 'constants', $counts['rename'].' constant(s) to rename, '.$counts['keep'].' kept (read by the core), '.$counts['delete'].' obsolete to delete.');
		$users = $groups = 0;
		foreach ($plan['grants'] as $g) {
			if ($g['type'] == 'user') {
				$users++;
			} else {
				$groups++;
			}
		}
		$this->add('info', 'rights', $users.' right(s) of users and '.$groups.' right(s) of groups to report on multientity.');
		if ($this->tableExists('entity_thirdparty')) {
			$resql = $this->query("SELECT COUNT(rowid) as nb FROM ".$this->db->prefix()."entity_thirdparty", 'read');
			if ($resql && ($obj = $this->db->fetch_object($resql))) {
				$this->add('info', 'thirdparty', ((int) $obj->nb).' link(s) user-thirdparty-entity to copy.');
			}
		}
		$this->checkAuthentication();
	}

	/**
	 * Read the JSON options of an entity of multicompany
	 *
	 * @param	int			$id			Entity id
	 * @param	string|null	$json		Column options of llx_entity
	 * @param	int[]		$ids		Ids of all the entities
	 * @return	array{referent:int,sharings:array<string,int[]>,options:array<string,mixed>,unknown:array<string,mixed>,warnings:array<int,array{0:string,1:string}>}
	 */
	public static function parseOptions($id, $json, $ids)
	{
		$result = array('referent' => 0, 'sharings' => array(), 'options' => array(), 'unknown' => array(), 'warnings' => array());
		$options = array();
		if (!empty($json)) {
			$options = json_decode($json, true);
			if (!is_array($options)) {
				$result['warnings'][] = array('entities', 'Entity '.$id.': options are not valid JSON, ignored.');
				$options = array();
			}
		}
		$sharings = (isset($options['sharings']) && is_array($options['sharings'])) ? $options['sharings'] : array();
		unset($options['sharings']);
		// Backward compatibility of multicompany (dao_multicompany::fetch): referent in the options or in the sharings
		$referent = empty($options['referent']) ? 0 : (int) $options['referent'];
		if (!$referent && !empty($sharings['referent'])) {
			$referent = (int) $sharings['referent'];
		}
		unset($options['referent'], $sharings['referent']);
		foreach (self::$oldsharingkeys as $old => $new) {
			if (array_key_exists($old, $sharings)) {
				if (empty($sharings[$new])) {
					$sharings[$new] = $sharings[$old];
				}
				unset($sharings[$old]);
			}
		}
		if ($referent && ($referent == $id || !in_array($referent, $ids))) {
			$result['warnings'][] = array('entities', 'Entity '.$id.': referent entity '.$referent.' ignored (unknown or itself).');
			$referent = 0;
		}

		foreach ($sharings as $family => $shared) {
			if (!isset(MultientitySharing::$families[$family]) && !isset(MultientitySharing::$numberings[$family])) {
				$result['unknown'][$family] = $shared;
				continue;
			}
			$list = array();
			foreach ((array) $shared as $sid) {
				$sid = (int) $sid;
				if ($sid == $id || $sid <= 0) {
					continue;
				}
				if (!in_array($sid, $ids)) {
					$result['warnings'][] = array('sharings', 'Entity '.$id.', '.$family.': entity '.$sid.' does not exist, ignored.');
					continue;
				}
				$list[$sid] = $sid;
			}
			if ($list) {
				$result['sharings'][$family] = array_values($list);
			}
		}
		if ($result['unknown']) {
			// Kept in the options, to be migrated by hand
			$options['multicompany_sharings'] = $result['unknown'];
		}
		$result['referent'] = $referent;
		$result['options'] = $options;
		return $result;
	}

	/**
	 * What to do with a constant of multicompany
	 *
	 * @param	string	$name	Constant name (MULTICOMPANY_...)
	 * @return	array{0:string,1:string}	Action ('keep', 'rename', 'delete' or 'unknown') and target name
	 */
	public static function classifyConstant($name)
	{
		$suffix = substr($name, strlen('MULTICOMPANY_'));
		if (isset(self::$oldsuffixes[$suffix])) {
			$suffix = self::$oldsuffixes[$suffix];
		}
		if (in_array($name, self::$coreconstants)) {
			return array('keep', $name);
		}
		if (preg_match(self::$obsoleteconstants, $name)) {
			return array('delete', '');
		}
		if (in_array('MULTIENTITY_'.$suffix, self::knownConstants())) {
			return array('rename', 'MULTIENTITY_'.$suffix);
		}
		if (in_array('MULTICOMPANY_'.$suffix, self::$coreconstants)) {
			return array('rename', 'MULTICOMPANY_'.$suffix);
		}
		return array('unknown', '');
	}

	/**
	 * Constants of the module multientity with an equivalent in multicompany
	 *
	 * @return	string[]
	 */
	private static function knownConstants()
	{
		$known = array('MULTIENTITY_SHARINGS_ENABLED', 'MULTIENTITY_ACTIVE_BY_DEFAULT', 'MULTIENTITY_VISIBLE_BY_DEFAULT',
			'MULTIENTITY_HIDE_LOGIN_COMBOBOX', 'MULTIENTITY_FORCE_ENTITY', 'MULTIENTITY_TEMPLATE_ENTITY', 'MULTIENTITY_REMEMBER_LAST_ENTITY');
		foreach (array_merge(MultientitySharing::$families, MultientitySharing::$numberings) as $def) {
			$known[] = $def['constant'];
		}
		return $known;
	}

	/**
	 * Map of the rights: id in multicompany => id in multientity (same n: 5000 + n => numero * 100 + n)
	 *
	 * @return	array<int,int>
	 */
	public function rightsMap()
	{
		dol_include_once('/multientity/core/modules/modMultientity.class.php');
		$mod = new modMultientity($this->db);
		$map = array();
		foreach ($mod->rights as $right) {
			$n = (int) $right[0] - $mod->numero * 100;
			$map[self::OLD_RIGHTS_BASE + $n] = (int) $right[0];
		}
		return $map;
	}

	/**
	 * Disable multicompany and enable multientity (entity 0, both are core_enabled)
	 *
	 * @param	User	$user	User
	 * @return	int				1 if OK, <0 if KO
	 */
	private function switchModules($user)
	{
		$prefix = $this->db->prefix();
		// Without loading the code of multicompany: its version may be unknown
		foreach (array(
			"DELETE FROM ".$prefix."const WHERE name = 'MAIN_MODULE_MULTICOMPANY' OR name LIKE 'MAIN_MODULE_MULTICOMPANY_%'",
			"DELETE FROM ".$prefix."rights_def WHERE module = 'multicompany'",
			"DELETE FROM ".$prefix."menu WHERE module = 'multicompany'",
		) as $sql) {
			if (!$this->query($sql, 'modules')) {
				return -1;
			}
		}
		$this->add('info', 'modules', 'Module multicompany disabled (its tables and data are kept).');

		if (getDolGlobalString('MAIN_MODULE_MULTIENTITY')) {
			$this->add('info', 'modules', 'Module multientity already enabled.');
			return 1;
		}
		require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
		// activateModule() also calls the remove() of multicompany (conflictwith) when its files are still there
		$result = activateModule('modMultientity');
		if (!empty($result['errors'])) {
			$this->add('error', 'modules', 'Enabling multientity failed: '.implode(', ', $result['errors']));
			return -1;
		}
		$this->add('info', 'modules', 'Module multientity enabled.');
		return 1;
	}

	/**
	 * Entities: same ids, upsert
	 *
	 * @param	array<string,mixed>	$plan	Plan
	 * @return	void
	 */
	private function migrateEntities($plan)
	{
		$table = $this->db->prefix().'multientity_entity';
		$existing = array();
		$resql = $this->query("SELECT rowid FROM ".$table, 'entities');
		if (!$resql) {
			return;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$existing[(int) $obj->rowid] = true;
		}
		$this->db->free($resql);

		$max = 0;
		foreach ($plan['entities'] as $id => $obj) {
			$max = max($max, $id);
			$options = $obj->newoptions ? "'".$this->db->escape(json_encode($obj->newoptions))."'" : "NULL";
			$values = array(
				'label' => "'".$this->db->escape($obj->label)."'",
				'description' => ($obj->description === null ? "NULL" : "'".$this->db->escape($obj->description)."'"),
				'visible' => (int) $obj->visible,
				'active' => (int) $obj->active,
				'position' => (int) $obj->rang,
				'fk_entity_referent' => ($obj->newreferent ? (int) $obj->newreferent : "NULL"),
				'options' => $options,
				'datec' => (empty($obj->datec) ? "NULL" : "'".$this->db->escape($obj->datec)."'"),
				'fk_user_creat' => (empty($obj->fk_user_creat) ? "NULL" : (int) $obj->fk_user_creat),
			);
			if (isset($existing[$id])) {
				$set = array();
				foreach ($values as $field => $value) {
					$set[] = $field." = ".$value;
				}
				$sql = "UPDATE ".$table." SET ".implode(', ', $set)." WHERE rowid = ".((int) $id);
			} else {
				$sql = "INSERT INTO ".$table." (rowid, ".implode(', ', array_keys($values)).") VALUES (".((int) $id).", ".implode(', ', $values).")";
			}
			if (!$this->query($sql, 'entities')) {
				return;
			}
		}
		// Next ids after the migrated ones (MySQL does it by itself on an explicit rowid)
		if ($this->db->type == 'pgsql') {
			$this->query("SELECT setval('".$table."_rowid_seq', ".((int) $max).")", 'entities');
		}
		$this->add('info', 'entities', count($plan['entities']).' entities migrated with the same ids.');
	}

	/**
	 * Sharings: one row per shared entity, numberings symmetric
	 *
	 * @param	array<string,mixed>	$plan	Plan
	 * @return	void
	 */
	private function migrateSharings($plan)
	{
		$table = $this->db->prefix().'multientity_sharing';
		$existing = array();
		$resql = $this->query("SELECT fk_entity, family, fk_entity_shared FROM ".$table, 'sharings');
		if (!$resql) {
			return;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$existing[$obj->fk_entity.'|'.$obj->family.'|'.$obj->fk_entity_shared] = true;
		}
		$this->db->free($resql);

		$rows = array();
		foreach ($plan['entities'] as $id => $obj) {
			foreach ($obj->newsharings as $family => $list) {
				foreach ($list as $sid) {
					$rows[$id.'|'.$family.'|'.$sid] = array($id, $family, $sid);
					if (isset(MultientitySharing::$numberings[$family])) {
						$rows[$sid.'|'.$family.'|'.$id] = array($sid, $family, $id);
					}
				}
			}
		}
		$now = $this->db->idate(dol_now());
		$nb = 0;
		foreach ($rows as $key => $row) {
			if (isset($existing[$key])) {
				continue;
			}
			$sql = "INSERT INTO ".$table." (fk_entity, family, fk_entity_shared, datec) VALUES (".((int) $row[0]).", '".$this->db->escape($row[1])."', ".((int) $row[2]).", '".$this->db->escape($now)."')";
			if (!$this->query($sql, 'sharings')) {
				return;
			}
			$nb++;
		}
		$this->add('info', 'sharings', $nb.' sharing(s) created, '.(count($rows) - $nb).' already there.');
	}

	/**
	 * Extrafields of the entities: definitions and columns
	 *
	 * @param	array<string,mixed>	$plan	Plan
	 * @return	void
	 */
	private function migrateExtrafieldDefinitions($plan)
	{
		if (empty($plan['extrafields'])) {
			return;
		}
		require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
		$extrafields = new ExtraFields($this->db);
		$extrafields->fetch_name_optionals_label('multientity_entity');
		foreach ($plan['extrafields'] as $obj) {
			if (!empty($extrafields->attributes['multientity_entity']['type'][$obj->name])) {
				$this->add('info', 'extrafields', 'Extrafield '.$obj->name.' already there.');
				continue;
			}
			$moreparams = array();
			foreach (array('css', 'cssview', 'csslist') as $key) {
				if (isset($obj->$key)) {
					$moreparams[$key] = $obj->$key;
				}
			}
			$result = $extrafields->addExtraField(
				$obj->name,
				$obj->label,
				$obj->type,
				(int) $obj->pos,
				$obj->size,
				'multientity_entity',
				(int) $obj->fieldunique,
				(int) $obj->fieldrequired,
				(string) $obj->fielddefault,
				(string) $obj->param,
				(int) $obj->alwayseditable,
				(string) $obj->perms,
				(string) $obj->list,
				isset($obj->help) ? (string) $obj->help : '',
				(string) $obj->fieldcomputed,
				(int) $obj->entity,
				isset($obj->langs) ? (string) $obj->langs : '',
				isset($obj->enabled) ? (string) $obj->enabled : '1',
				isset($obj->totalizable) ? (int) $obj->totalizable : 0,
				isset($obj->printable) ? (int) $obj->printable : 0,
				$moreparams
			);
			if ($result <= 0) {
				$this->add('error', 'extrafields', 'Extrafield '.$obj->name.': '.$extrafields->error);
				return;
			}
			$this->add('info', 'extrafields', 'Extrafield '.$obj->name.' created.');
		}
	}

	/**
	 * Extrafields of the entities: values
	 *
	 * @param	array<string,mixed>	$plan	Plan
	 * @return	void
	 */
	private function migrateExtrafieldValues($plan)
	{
		if (empty($plan['extrafields'])) {
			return;
		}
		$columns = array();
		foreach ($plan['extrafields'] as $obj) {
			if (empty($obj->fieldcomputed) && $obj->type != 'separate') {
				$columns[] = preg_replace('/[^a-z0-9_]/i', '', $obj->name);
			}
		}
		if (!$columns) {
			return;
		}
		$prefix = $this->db->prefix();
		$sql = "INSERT INTO ".$prefix."multientity_entity_extrafields (fk_object, import_key, ".implode(', ', $columns).")";
		$sql .= " SELECT s.fk_object, s.import_key, s.".implode(', s.', $columns)." FROM ".$prefix."entity_extrafields as s";
		$sql .= " WHERE s.fk_object NOT IN (SELECT t.fk_object FROM ".$prefix."multientity_entity_extrafields as t)";
		$resql = $this->query($sql, 'extrafields');
		if ($resql) {
			$this->add('info', 'extrafields', $this->db->affected_rows($resql).' row(s) of extrafields copied.');
		}
	}

	/**
	 * Links user-thirdparty-entity
	 *
	 * @return	void
	 */
	private function migrateThirdparties()
	{
		if (!$this->tableExists('entity_thirdparty')) {
			return;
		}
		$prefix = $this->db->prefix();
		$sql = "INSERT INTO ".$prefix."multientity_thirdparty (entity, fk_entity, fk_soc)";
		$sql .= " SELECT s.entity, s.fk_entity, s.fk_soc FROM ".$prefix."entity_thirdparty as s";
		$sql .= " WHERE NOT EXISTS (SELECT 1 FROM ".$prefix."multientity_thirdparty as t WHERE t.entity = s.entity AND t.fk_entity = s.fk_entity AND t.fk_soc = s.fk_soc)";
		$resql = $this->query($sql, 'thirdparty');
		if ($resql) {
			$this->add('info', 'thirdparty', $this->db->affected_rows($resql).' link(s) user-thirdparty-entity copied.');
		}
	}

	/**
	 * Constants: rename the options of the module, delete the obsolete ones, keep the ones read by the core
	 *
	 * @param	array<string,mixed>	$plan	Plan
	 * @return	void
	 */
	private function migrateConstants($plan)
	{
		$table = $this->db->prefix().'const';
		$nb = array('rename' => 0, 'delete' => 0);
		foreach ($plan['constants'] as $c) {
			if ($c['action'] == 'delete') {
				$sql = "DELETE FROM ".$table." WHERE rowid = ".((int) $c['rowid']);
			} elseif ($c['action'] == 'rename' && $c['target'] != $c['name']) {
				$resql = $this->query("SELECT rowid FROM ".$table." WHERE name = '".$this->db->escape($c['target'])."' AND entity = ".((int) $c['entity']), 'constants');
				if (!$resql) {
					return;
				}
				$target = $this->db->fetch_object($resql);
				$this->db->free($resql);
				if ($target) {
					// The value of multicompany wins over the default set when enabling multientity
					if (!$this->query("UPDATE ".$table." SET value = '".$this->db->escape($c['value'])."' WHERE rowid = ".((int) $target->rowid), 'constants')) {
						return;
					}
					$sql = "DELETE FROM ".$table." WHERE rowid = ".((int) $c['rowid']);
				} else {
					$sql = "UPDATE ".$table." SET name = '".$this->db->escape($c['target'])."' WHERE rowid = ".((int) $c['rowid']);
				}
			} else {
				continue;
			}
			if (!$this->query($sql, 'constants')) {
				return;
			}
			$nb[$c['action']]++;
		}
		$this->add('info', 'constants', $nb['rename'].' constant(s) renamed, '.$nb['delete'].' deleted.');
	}

	/**
	 * Declare the permissions of multientity in every entity
	 *
	 * @return	void
	 */
	private function insertPermissions()
	{
		dol_include_once('/multientity/core/modules/modMultientity.class.php');
		$mod = new modMultientity($this->db);
		if ($mod->insert_permissions(0) < 0 || $mod->insertPermissionsInAllEntities() < 0) {
			$this->add('error', 'rights', 'Declaring the permissions failed: '.$mod->error);
		}
	}

	/**
	 * Grants: each right of multicompany given to a user or a group gives the same right of multientity, in the same entity.
	 * The old grants are kept: they come back if multicompany is enabled again.
	 *
	 * @param	array<string,mixed>	$plan	Plan
	 * @return	void
	 */
	private function migrateGrants($plan)
	{
		if (empty($plan['grants'])) {
			return;
		}
		$prefix = $this->db->prefix();
		$newids = implode(',', array_unique(array_values($this->rightsMap())));
		$existing = array();
		foreach (array('user' => 'fk_user', 'usergroup' => 'fk_usergroup') as $type => $field) {
			$resql = $this->query("SELECT entity, ".$field." as fk, fk_id FROM ".$prefix.$type."_rights WHERE fk_id IN (".$newids.")", 'rights');
			if (!$resql) {
				return;
			}
			while ($obj = $this->db->fetch_object($resql)) {
				$existing[$type.'|'.$obj->entity.'|'.$obj->fk.'|'.$obj->fk_id] = true;
			}
			$this->db->free($resql);
		}
		$nb = 0;
		foreach ($plan['grants'] as $g) {
			$key = $g['type'].'|'.$g['entity'].'|'.$g['fk'].'|'.$g['new'];
			if (isset($existing[$key])) {
				continue;
			}
			$field = ($g['type'] == 'user' ? 'fk_user' : 'fk_usergroup');
			$sql = "INSERT INTO ".$prefix.$g['type']."_rights (entity, ".$field.", fk_id) VALUES (".((int) $g['entity']).", ".((int) $g['fk']).", ".((int) $g['new']).")";
			if (!$this->query($sql, 'rights')) {
				return;
			}
			$existing[$key] = true;
			$nb++;
		}
		$this->add('info', 'rights', $nb.' right(s) of users and groups reported on multientity.');
	}

	/**
	 * Rename llx_entity of multicompany and replace it by the view of multientity, so that the core joins see the new entities
	 *
	 * @return	void
	 */
	private function replaceEntityTable()
	{
		$prefix = $this->db->prefix();
		if ($this->tableExists(self::BACKUP_TABLE)) {
			$this->add('error', 'table', 'llx_'.self::BACKUP_TABLE.' already exists: llx_entity left in place.');
			return;
		}
		if (!$this->query("ALTER TABLE ".$prefix."entity RENAME TO ".$prefix.self::BACKUP_TABLE, 'table')) {
			return;
		}
		dol_include_once('/multientity/core/modules/modMultientity.class.php');
		$mod = new modMultientity($this->db);
		if ($mod->setEntityView() < 0) {
			$this->add('error', 'table', 'Creating the view llx_entity failed: '.$mod->error);
			return;
		}
		$this->add('info', 'table', 'llx_entity renamed to llx_'.self::BACKUP_TABLE.' and replaced by a view on the entities of multientity.');
	}

	/**
	 * Warn if conf.php still uses the authentication mode of multicompany
	 *
	 * @return	void
	 */
	private function checkAuthentication()
	{
		global $dolibarr_main_authentication;

		$modes = array_map('trim', explode(',', (string) $dolibarr_main_authentication));
		if (in_array('mc', $modes)) {
			$this->add('warning', 'authentication', 'conf.php: replace "mc" by "multientity" in $dolibarr_main_authentication (the module cannot write conf.php).');
		}
	}
}
