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
 * \file    multientity/class/actions_multientity.class.php
 * \ingroup multientity
 * \brief   Multi-entity object ($mc) called by the core, and hook class of the module
 *
 * The core instantiates this class as global $mc when the module is enabled, then calls
 * setValues() at each configuration load and getEntity() for each SQL filter on entity.
 * getEntity() runs no SQL query: everything is computed by setValues() (2 queries at most).
 */

dol_include_once('/multientity/class/multientitysharing.class.php');
dol_include_once('/multientity/class/multientityusers.class.php');

/**
 * Class ActionsMultientity
 */
class ActionsMultientity
{
	/**
	 * @var DoliDB Database handler, shared with the core
	 */
	public $db;

	/**
	 * @var string Error code (or message)
	 */
	public $error = '';

	/**
	 * @var string[] Errors
	 */
	public $errors = array();

	/**
	 * @var mixed[] Hook results
	 */
	public $results = array();

	/**
	 * @var string String displayed by executeHook() immediately after return
	 */
	public $resprints;

	/**
	 * @var int Hook priority
	 */
	public $priority;

	/**
	 * @var int Id of the entity loaded by getInfo()
	 */
	public $id = 0;

	/**
	 * @var string Label of the entity loaded by getInfo()
	 */
	public $label = '';

	/**
	 * @var string Description of the entity loaded by getInfo()
	 */
	public $description = '';

	/**
	 * @var int Active flag of the entity loaded by getInfo()
	 */
	public $active = 0;

	/**
	 * @var int Visible flag of the entity loaded by getInfo()
	 */
	public $visible = 0;

	/**
	 * @var int Country id of the entity loaded by getInfo()
	 */
	public $country_id = 0;

	/**
	 * @var string Country code of the entity loaded by getInfo()
	 */
	public $country_code = '';

	/**
	 * @var string Currency code of the entity loaded by getInfo()
	 */
	public $currency_code = '';

	/**
	 * @var string Language code of the entity loaded by getInfo()
	 */
	public $language_code = '';

	/**
	 * For each enabled family, ids of the active entities visible from the current one (current excluded).
	 * Key 'referent' holds the id of the referent entity, if any (read by the core).
	 *
	 * @var array<string,int[]|int>
	 */
	public $sharings = array();

	/**
	 * For each enabled family or numbering group, the list returned by getEntity() (current entity included)
	 *
	 * @var array<string,string>
	 */
	public $entities = array();

	/**
	 * @var int|null Id of the referent entity of the current entity
	 */
	public $referent = null;

	/**
	 * @var int Entity for which setValues() was run
	 */
	public $loadedentity = 0;

	/**
	 * Cache of all entities, loaded once per request: id => row
	 *
	 * @var array<int,array{id:int,label:string,description:string,active:int,visible:int,position:int,referent:int}>|null
	 */
	private $entitycache = null;

	/**
	 * Cache of the users read by checkRight(): id => row (rowid, admin, entity, statut), null if not found
	 *
	 * @var array<int,stdClass|null>
	 */
	private $usercache = array();

	/**
	 * Cache of the entities where a user has a group (transverse mode): user id => entity ids
	 *
	 * @var array<int,int[]>
	 */
	private $usergroupentitiescache = array();


	/**
	 * Constructor. Runs no query.
	 *
	 * @param	DoliDB	$db		Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}


	/**
	 * Load (once per request) the list of all entities
	 *
	 * @param	bool	$force	Force reload
	 * @return	array<int,array{id:int,label:string,description:string,active:int,visible:int,position:int,referent:int}>	Entities by id
	 */
	public function loadEntities($force = false)
	{
		if ($this->entitycache !== null && !$force) {
			return $this->entitycache;
		}
		$this->entitycache = array();

		$sql = "SELECT rowid, label, description, active, visible, position, fk_entity_referent";
		$sql .= " FROM ".$this->db->prefix()."multientity_entity";
		$sql .= " ORDER BY position DESC, rowid ASC";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			dol_syslog(get_class($this)."::loadEntities ".$this->error, LOG_ERR);
			return $this->entitycache;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$this->entitycache[(int) $obj->rowid] = array(
				'id' => (int) $obj->rowid,
				'label' => (string) $obj->label,
				'description' => (string) $obj->description,
				'active' => (int) $obj->active,
				'visible' => (int) $obj->visible,
				'position' => (int) $obj->position,
				'referent' => (int) $obj->fk_entity_referent,
			);
		}
		$this->db->free($resql);

		return $this->entitycache;
	}

	/**
	 * Forget the cached entities and sharings (to call after any change of entities or sharings)
	 *
	 * @return	void
	 */
	public function clearCache()
	{
		$this->entitycache = null;
		$this->loadedentity = 0;
		$this->usercache = array();
		$this->usergroupentitiescache = array();
	}

	/**
	 * Load the multi-entity state of the current entity. Called by the core at the end of Conf::setValues().
	 * Reloads everything: no state of a previous entity is kept.
	 *
	 * @param	Conf	$conf	Configuration object of the core
	 * @return	void
	 */
	public function setValues($conf)
	{
		$current = (int) $conf->entity;

		$this->sharings = array();
		$this->entities = array();
		$this->referent = null;
		$this->loadedentity = $current;

		$entities = $this->loadEntities();
		if (!empty($entities[$current]['referent']) && $entities[$current]['referent'] != $current) {
			$this->referent = (int) $entities[$current]['referent'];
			$this->sharings['referent'] = $this->referent;
		}

		// Transverse mode, as read by some pages of the core
		if (!isset($conf->multicompany) || !is_object($conf->multicompany)) {
			$conf->multicompany = new stdClass();
		}
		$conf->multicompany->transverse_mode = getDolGlobalInt('MULTICOMPANY_TRANSVERSE_MODE');

		if (!getDolGlobalString(MultientitySharing::GLOBAL_CONSTANT)) {
			return;
		}

		$shared = array();
		$sql = "SELECT s.family, s.fk_entity_shared";
		$sql .= " FROM ".$this->db->prefix()."multientity_sharing as s";
		$sql .= " INNER JOIN ".$this->db->prefix()."multientity_entity as e ON e.rowid = s.fk_entity_shared AND e.active = 1";
		$sql .= " WHERE s.fk_entity = ".((int) $current);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			dol_syslog(get_class($this)."::setValues ".$this->error, LOG_ERR);
			return;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$shared[(string) $obj->family][] = (int) $obj->fk_entity_shared;
		}
		$this->db->free($resql);

		$this->computeSharings($current, $shared);
		$this->applyReferentConstants($conf);
		$this->setMultiDirs($conf);
	}

	/**
	 * Setup of the referent entity for the enabled families, written in $conf->global without saving (one query)
	 *
	 * @param	Conf	$conf	Configuration
	 * @return	void
	 */
	public function applyReferentConstants($conf)
	{
		if (empty($this->referent)) {
			return;
		}
		$names = array();
		foreach (MultientitySharing::$referentconstants as $family => $constants) {
			if (MultientitySharing::isFamilyEnabled($family)) {
				$names = array_merge($names, $constants);
			}
		}
		if (empty($names)) {
			return;
		}
		foreach ($this->getEntityConstants((int) $this->referent, $names) as $name => $value) {
			$conf->global->$name = $value;
		}
	}

	/**
	 * Document directories of the shared entities, for the modules of the shared families.
	 * The path of each module is read from the entry of the current entity; the entry of the current entity is never changed.
	 *
	 * @param	Conf	$conf	Configuration
	 * @return	void
	 */
	public function setMultiDirs($conf)
	{
		$current = (int) $conf->entity;
		$root = MultientitySharing::dataRootOf($current);
		foreach ($this->sharings as $family => $ids) {
			if ($family === 'referent' || !is_array($ids) || empty(MultientitySharing::$documentdirs[$family])) {
				continue;
			}
			foreach (MultientitySharing::$documentdirs[$family] as $name) {
				if (empty($conf->$name) || !is_object($conf->$name)) {
					continue;
				}
				foreach (array('multidir_output', 'multidir_temp') as $property) {
					if (empty($conf->$name->$property) || !is_array($conf->$name->$property) || empty($conf->$name->{$property}[$current])) {
						continue;
					}
					$dir = (string) $conf->$name->{$property}[$current];
					if (strpos($dir, $root) !== 0) {
						continue;
					}
					$relative = substr($dir, strlen($root));
					$dirs = $conf->$name->$property;
					foreach ($ids as $id) {
						if (!isset($dirs[(int) $id])) {
							$dirs[(int) $id] = MultientitySharing::dataRootOf((int) $id).$relative;
						}
					}
					$conf->$name->$property = $dirs;
				}
			}
		}
	}

	/**
	 * Compute sharings and entities from the raw sharing rows of the current entity
	 *
	 * @param	int		$current	Current entity
	 * @param	array<string,int[]>	$shared		Family => ids of active shared entities
	 * @return	void
	 */
	public function computeSharings($current, $shared)
	{
		foreach (MultientitySharing::$families as $family => $def) {
			if (empty($shared[$family]) || !MultientitySharing::isFamilyEnabled($family)) {
				continue;
			}
			$ids = array_values(array_diff(array_unique(array_map('intval', $shared[$family])), array($current)));
			sort($ids);
			if (empty($ids)) {
				continue;
			}
			$this->sharings[$family] = $ids;
			$this->entities[$family] = MultientitySharing::idList(array_merge($ids, array($current)));
		}
		foreach (MultientitySharing::$numberings as $group => $def) {
			if (empty($shared[$group]) || !MultientitySharing::isNumberingEnabled($group)) {
				continue;
			}
			$this->entities[$group] = MultientitySharing::idList(array_merge($shared[$group], array($current)));
		}
	}

	/**
	 * Return the list of entities to use in a SQL filter "entity IN (...)". Runs no SQL query.
	 *
	 * @param	string				$element		Element (table or object element name)
	 * @param	int					$shared			0 = current entity only, 1 = with the shared entities
	 * @param	CommonObject|null	$currentobject	Object for which the list is computed (numbering)
	 * @return	string								Comma separated list of entity ids, never empty
	 */
	public function getEntity($element, $shared = 1, $currentobject = null)
	{
		global $conf;

		$current = (int) $conf->entity;
		if ($this->loadedentity != $current) {
			$this->setValues($conf);
		}

		$class = MultientitySharing::classifyElement($element);

		if ($class['type'] === MultientitySharing::TYPE_ADDZERO) {
			if (getDolGlobalInt('MULTICOMPANY_TRANSVERSE_MODE') && in_array($class['key'], array('user', 'usergroup'), true)) {
				return '0,1';
			}
			return '0,'.$current;
		}

		if ($class['type'] === MultientitySharing::TYPE_DICTIONARY) {
			$mode = MultientitySharing::getDictionaryMode($class['key']);
			if ($mode === MultientitySharing::DICT_MODE_MASTER) {
				return '1';
			}
			if ($mode === MultientitySharing::DICT_MODE_OWN_MASTER) {
				return MultientitySharing::idList(array(1, $current));
			}
			return (string) $current;
		}

		if (empty($shared)) {
			return (string) $current;
		}

		// Numbering groups and families: only what setValues() loaded for the current entity.
		// $currentobject can never widen the list to an entity that is not shared with the current one.
		if (isset($this->entities[$class['key']]) && in_array($class['type'], array(MultientitySharing::TYPE_NUMBERING, MultientitySharing::TYPE_FAMILY), true)) {
			return $this->entities[$class['key']];
		}

		return (string) $current;
	}

	/**
	 * Return the entity to write when an object is created
	 *
	 * @param	CommonObject	$currentobject	Object being created
	 * @return	int								Entity id
	 */
	public function setEntity($currentobject)
	{
		global $conf, $user;

		$current = (int) $conf->entity;
		if (!is_object($currentobject)) {
			return $current;
		}
		if (!empty($currentobject->id) && !empty($currentobject->entity)) {
			return (int) $currentobject->entity;
		}

		$wanted = (empty($currentobject->entity) ? 0 : (int) $currentobject->entity);
		if ($wanted <= 0 || $wanted == $current) {
			return $current;
		}

		// An explicit other entity is accepted only if active, allowed for the user and shared with the current entity
		$family = MultientitySharing::getFamilyOfElement(empty($currentobject->element) ? '' : $currentobject->element);
		if ($family === '' || empty($this->sharings[$family]) || !in_array($wanted, $this->sharings[$family], true)) {
			return $current;
		}
		if (!is_object($user) || empty($user->id) || $this->checkRight((int) $user->id, $wanted) <= 0) {
			return $current;
		}

		return $wanted;
	}

	/**
	 * Load into this object the properties of an entity
	 *
	 * @param	int		$id		Entity id
	 * @return	int				1 if found, 0 if not found, -1 on SQL error
	 */
	public function getInfo($id)
	{
		$this->id = 0;
		$this->label = '';
		$this->description = '';
		$this->active = 0;
		$this->visible = 0;
		$this->country_id = 0;
		$this->country_code = '';
		$this->currency_code = '';
		$this->language_code = '';

		$entities = $this->loadEntities();
		if ($this->error && empty($entities)) {
			return -1;
		}
		$id = (int) $id;
		if (empty($entities[$id])) {
			return 0;
		}

		$this->id = $id;
		$this->label = $entities[$id]['label'];
		$this->description = $entities[$id]['description'];
		$this->active = $entities[$id]['active'];
		$this->visible = $entities[$id]['visible'];

		$constants = $this->getEntityConstants($id, array('MAIN_INFO_SOCIETE_COUNTRY', 'MAIN_MONNAIE', 'MAIN_LANG_DEFAULT'));
		if (!empty($constants['MAIN_INFO_SOCIETE_COUNTRY'])) {
			$tmp = explode(':', $constants['MAIN_INFO_SOCIETE_COUNTRY']);
			$this->country_id = (int) $tmp[0];
			$this->country_code = (isset($tmp[1]) ? $tmp[1] : '');
		}
		$this->currency_code = (isset($constants['MAIN_MONNAIE']) ? $constants['MAIN_MONNAIE'] : '');
		$this->language_code = (isset($constants['MAIN_LANG_DEFAULT']) ? $constants['MAIN_LANG_DEFAULT'] : '');

		return 1;
	}

	/**
	 * Read some constants of an entity (not encrypted ones)
	 *
	 * @param	int			$entity		Entity id
	 * @param	string[]	$names		Constant names
	 * @return	array<string,string>	Name => value
	 */
	public function getEntityConstants($entity, $names)
	{
		$result = array();
		if (empty($names)) {
			return $result;
		}
		$quoted = array();
		foreach ($names as $name) {
			$quoted[] = "'".$this->db->escape($name)."'";
		}
		$sql = "SELECT name, value FROM ".$this->db->prefix()."const";
		$sql .= " WHERE entity = ".((int) $entity)." AND name IN (".implode(',', $quoted).")";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$result[(string) $obj->name] = (string) $obj->value;
			}
			$this->db->free($resql);
		}
		return $result;
	}

	/**
	 * Is a user a superadmin (admin of all entities)
	 *
	 * @param	User|stdClass	$u	User
	 * @return	bool				True if superadmin
	 */
	public static function isSuperAdmin($u)
	{
		return (is_object($u) && !empty($u->admin) && empty($u->entity));
	}

	/**
	 * Return the list of entities: id => label
	 *
	 * @param	string|bool	$login		If not empty, only the entities the current user (or this login) can log into
	 * @param	bool		$exclude	If true, exclude the current entity
	 * @param	bool		$onlyactive	If true, only active entities; else disabled and hidden ones get a suffix
	 * @return	array<int,string>		Entities
	 */
	public function getEntitiesList($login = false, $exclude = false, $onlyactive = false)
	{
		global $conf, $langs, $user;

		$userid = 0;
		if (!empty($login)) {
			if (is_string($login) && is_object($user) && !empty($user->login) && $user->login !== $login) {
				$userid = $this->getUserIdByLogin($login);
			} elseif (is_object($user) && !empty($user->id)) {
				$userid = (int) $user->id;
			}
		}

		$result = array();
		foreach ($this->loadEntities() as $id => $entity) {
			if ($onlyactive && empty($entity['active'])) {
				continue;
			}
			if ($exclude && $id == $conf->entity) {
				continue;
			}
			if (!empty($login) && ($userid <= 0 || $this->checkRight($userid, $id) <= 0)) {
				continue;
			}
			// Without login filter, a user who is not superadmin only gets the entities he can access
			// (the core uses this list in SQL filters, e.g. export of accounting documents)
			if (empty($login) && is_object($user) && !empty($user->id) && !self::isSuperAdmin($user) && $this->checkRight((int) $user->id, $id) <= 0) {
				continue;
			}
			$label = $entity['label'];
			if (!$onlyactive) {
				if (empty($entity['active'])) {
					$label .= ' ('.$langs->trans('Disabled').')';
				} elseif (empty($entity['visible'])) {
					$label .= ' ('.$langs->trans('Hidden').')';
				}
			}
			$result[$id] = $label;
		}

		return $result;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 * Return a HTML combo of the entities
	 *
	 * @param	string|int		$selected		Selected entity id
	 * @param	string			$htmlname		Name of the HTML field
	 * @param	string			$option			Extra attributes of the select
	 * @param	bool			$login			True if used on the login page
	 * @param	int[]|bool		$exclude		Entity ids to exclude
	 * @param	bool			$emptyvalue		Add an empty choice
	 * @param	int[]|bool		$only			Entity ids to keep
	 * @param	string			$all			If not empty, add the choice 0 "All entities"
	 * @param	string			$cssclass		CSS class
	 * @return	string							HTML code
	 */
	public function select_entities($selected = '', $htmlname = 'entity', $option = '', $login = false, $exclude = false, $emptyvalue = false, $only = false, $all = '', $cssclass = 'minwidth200imp')
	{
		// phpcs:enable
		global $langs, $user, $conf;

		$superadmin = self::isSuperAdmin($user);
		$transverse = getDolGlobalInt('MULTICOMPANY_TRANSVERSE_MODE');

		$options = array();
		if ($all !== '' && $all !== false) {
			$options[0] = $langs->trans('AllEntities');
		}
		foreach ($this->loadEntities() as $id => $entity) {
			if (empty($entity['active'])) {
				continue;
			}
			if (empty($entity['visible']) && !$superadmin) {
				continue;
			}
			if (is_array($exclude) && in_array($id, array_map('intval', $exclude), true)) {
				continue;
			}
			if (is_array($only) && !in_array($id, array_map('intval', $only), true)) {
				continue;
			}
			if ($transverse && !$login && !$superadmin && is_object($user) && !empty($user->id) && $this->checkRight((int) $user->id, $id) <= 0) {
				continue;
			}
			$options[$id] = $entity['label'].(empty($entity['visible']) ? ' ('.$langs->trans('Hidden').')' : '');
		}

		$out = '<select class="flat '.dol_escape_htmltag($cssclass).'" id="'.dol_escape_htmltag($htmlname).'" name="'.dol_escape_htmltag($htmlname).'"'.($option ? ' '.$option : '').'>';
		if ($emptyvalue) {
			$out .= '<option value="-1">&nbsp;</option>';
		}
		foreach ($options as $id => $label) {
			$out .= '<option value="'.((int) $id).'"'.((string) $selected === (string) $id ? ' selected' : '').'>'.dol_escape_htmltag($label).'</option>';
		}
		$out .= '</select>';
		if (!$login && !empty($conf->use_javascript_ajax)) {
			include_once DOL_DOCUMENT_ROOT.'/core/lib/ajax.lib.php';
			$out .= ajax_combobox($htmlname);
		}

		return $out;
	}

	/**
	 * Find a user id from its login
	 *
	 * @param	string	$login	Login
	 * @return	int				User id, 0 if not found
	 */
	public function getUserIdByLogin($login)
	{
		$sql = "SELECT rowid FROM ".$this->db->prefix()."user WHERE login = '".$this->db->escape($login)."'";
		$resql = $this->db->query($sql);
		if ($resql && ($obj = $this->db->fetch_object($resql))) {
			return (int) $obj->rowid;
		}
		return 0;
	}

	/**
	 * Can a user open a session on an entity
	 *
	 * @param	int			$userid		User id
	 * @param	int|string	$entity		Entity id
	 * @return	int						1 if allowed, -1 if the entity does not exist or is disabled, -2 if refused
	 */
	public function checkRight($userid, $entity)
	{
		$entity = (int) $entity;
		$entities = $this->loadEntities();
		if (empty($entities[$entity]) || empty($entities[$entity]['active'])) {
			return -1;
		}

		global $user;

		$userid = (int) $userid;
		// The current user is already loaded by the core: no query
		if (!array_key_exists($userid, $this->usercache) && is_object($user) && (int) $user->id === $userid && isset($user->entity)) {
			$this->usercache[$userid] = (object) array('rowid' => $userid, 'admin' => (int) $user->admin, 'entity' => (int) $user->entity, 'statut' => (int) (isset($user->status) ? $user->status : $user->statut));
		}
		if (!array_key_exists($userid, $this->usercache)) {
			$sql = "SELECT rowid, admin, entity, statut FROM ".$this->db->prefix()."user WHERE rowid = ".$userid;
			$resql = $this->db->query($sql);
			$this->usercache[$userid] = ($resql ? ($this->db->fetch_object($resql) ?: null) : null);
		}
		$obj = $this->usercache[$userid];
		if (!$obj || empty($obj->statut)) {
			return -2;
		}

		return $this->checkRightOfUser($obj, $entity);
	}

	/**
	 * Rules 3 to 6 of checkRight(), for an already loaded user
	 *
	 * @param	stdClass	$obj		User row (rowid, admin, entity)
	 * @param	int			$entity		Entity id (active)
	 * @return	int						1 if allowed, -2 if refused
	 */
	public function checkRightOfUser($obj, $entity)
	{
		if (empty($obj->entity)) {
			if (!empty($obj->admin)) {
				return 1;
			}
			dol_syslog(get_class($this)."::checkRight user ".((int) $obj->rowid)." has entity 0 without being admin", LOG_WARNING);
			return -2;
		}

		if (!getDolGlobalInt('MULTICOMPANY_TRANSVERSE_MODE')) {
			return ((int) $obj->entity === (int) $entity ? 1 : -2);
		}

		// One query per user: the entities where he has a group
		$userid = (int) $obj->rowid;
		if (!isset($this->usergroupentitiescache[$userid])) {
			$this->usergroupentitiescache[$userid] = array();
			$sql = "SELECT DISTINCT entity FROM ".$this->db->prefix()."usergroup_user WHERE fk_user = ".$userid;
			$resql = $this->db->query($sql);
			if ($resql) {
				while ($row = $this->db->fetch_object($resql)) {
					$this->usergroupentitiescache[$userid][] = (int) $row->entity;
				}
			}
		}

		return (in_array((int) $entity, $this->usergroupentitiescache[$userid], true) ? 1 : -2);
	}

	/**
	 * Switch the session and the configuration to another entity
	 *
	 * @param	int			$id			Entity id
	 * @param	int|null	$userid		User id (default: current user)
	 * @return	int						1 if switched, -1 if the entity is invalid, -2 if refused
	 */
	public function switchEntity($id, $userid = null)
	{
		global $conf, $user, $mysoc;

		$id = (int) $id;
		if ($userid === null && is_object($user) && !empty($user->id)) {
			$userid = (int) $user->id;
		}

		if (empty($userid)) {
			// Public context without session only (e.g. payment notification): no user to check
			if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['dol_login'])) {
				return -2;
			}
			$entities = $this->loadEntities();
			if (empty($entities[$id]) || empty($entities[$id]['active'])) {
				return -1;
			}
		} else {
			$ret = $this->checkRight((int) $userid, $id);
			if ($ret <= 0) {
				dol_syslog(get_class($this)."::switchEntity refused user=".((int) $userid)." from=".((int) $conf->entity)." to=".$id." ret=".$ret, LOG_NOTICE);
				return $ret;
			}
		}

		$from = (int) $conf->entity;
		if (session_status() === PHP_SESSION_ACTIVE) {
			$_SESSION['dol_entity'] = $id;
		}
		$conf->setEntityValues($this->db, $id);

		if (is_object($user) && !empty($user->id)) {
			$user->clearrights();
			if (method_exists($user, 'loadRights')) {
				$user->loadRights();
			} else {
				$user->getrights();
			}
		}
		if (is_object($mysoc) && method_exists($mysoc, 'setMysoc')) {
			$mysoc->setMysoc($conf);
		}

		dol_syslog(get_class($this)."::switchEntity user=".((int) $userid)." from=".$from." to=".$id, LOG_INFO);

		return 1;
	}


	/*
	 * Hooks of the login and of the session (lot L3)
	 */

	/**
	 * Name of the cookie remembering the last entity
	 */
	const LAST_ENTITY_COOKIE = 'DOLMULTIENTITY_LAST';

	/**
	 * Entity chosen by the login function check_user_password_multientity(), applied after login
	 *
	 * @var int
	 */
	public static $loginentity = 0;

	/**
	 * Entity preselected in the login combo: forced entity, then URL, then last entity, then 1
	 *
	 * @param	int[]	$allowed	Ids that can be selected
	 * @return	int					Entity id
	 */
	public function getPreselectedLoginEntity($allowed)
	{
		$candidates = array(
			getDolGlobalInt('MULTIENTITY_FORCE_ENTITY'),
			GETPOSTINT('entity'),
			(getDolGlobalInt('MULTIENTITY_REMEMBER_LAST_ENTITY') && isset($_COOKIE[self::LAST_ENTITY_COOKIE]) ? (int) $_COOKIE[self::LAST_ENTITY_COOKIE] : 0),
			1,
		);
		foreach ($candidates as $candidate) {
			if ($candidate > 0 && in_array($candidate, $allowed, true)) {
				return $candidate;
			}
		}
		return (empty($allowed) ? 1 : reset($allowed));
	}

	/**
	 * HTML of the entity combo of the login pages: active and visible entities only
	 *
	 * @return	string		HTML (empty if the combo is hidden or useless)
	 */
	public function getLoginEntityCombo()
	{
		global $langs;

		if (getDolGlobalInt('MULTIENTITY_HIDE_LOGIN_COMBOBOX')) {
			return '';
		}
		$options = array();
		foreach ($this->loadEntities() as $id => $entity) {
			if (!empty($entity['active']) && !empty($entity['visible'])) {
				$options[$id] = $entity['label'];
			}
		}
		if (count($options) < 2) {
			return '';
		}
		$selected = $this->getPreselectedLoginEntity(array_keys($options));

		$out = '<div class="trinputlogin">'."\n";
		$out .= '<div class="tagtd nowraponall center valignmiddle tdinputlogin">'."\n";
		$out .= '<span class="fa fa-globe"></span>'."\n";
		$out .= '<select id="entity" name="entity" class="flat input-icon-entity minwidth150 input-nobottom" tabindex="3" title="'.dol_escape_htmltag($langs->trans('MultientityEntity')).'">';
		foreach ($options as $id => $label) {
			$out .= '<option value="'.((int) $id).'"'.($id === $selected ? ' selected' : '').'>'.dol_escape_htmltag($label).'</option>';
		}
		$out .= '</select>'."\n";
		$out .= '</div>'."\n".'</div>'."\n";

		return $out;
	}

	/**
	 * Hook getLoginPageOptions: entity combo on the login page
	 *
	 * @param	array<string,mixed>	$parameters		Parameters
	 * @param	CommonObject|null	$object			Not used
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function getLoginPageOptions($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		$langs->load('multientity@multientity');
		$this->resprints = $this->getLoginEntityCombo();
		return 0;
	}

	/**
	 * Hook getPasswordForgottenPageOptions: entity combo on the password forgotten page
	 *
	 * @param	array<string,mixed>	$parameters		Parameters
	 * @param	CommonObject|null	$object			Not used
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function getPasswordForgottenPageOptions($parameters, &$object, &$action, $hookmanager)
	{
		return $this->getLoginPageOptions($parameters, $object, $action, $hookmanager);
	}

	/**
	 * Entity of a user when there is no login combo
	 *
	 * @param	stdClass	$obj	User row (rowid, admin, entity)
	 * @return	int				Entity id, 0 if the user has no accessible entity
	 */
	public function getLoginEntityOfUser($obj)
	{
		$entities = $this->loadEntities();
		$forced = getDolGlobalInt('MULTIENTITY_FORCE_ENTITY');
		$last = (getDolGlobalInt('MULTIENTITY_REMEMBER_LAST_ENTITY') && isset($_COOKIE[self::LAST_ENTITY_COOKIE]) ? (int) $_COOKIE[self::LAST_ENTITY_COOKIE] : 0);

		if (!empty($obj->entity)) {
			if (!getDolGlobalInt('MULTICOMPANY_TRANSVERSE_MODE')) {
				return ((!empty($entities[(int) $obj->entity]['active'])) ? (int) $obj->entity : 0);
			}
		} elseif (empty($obj->admin)) {
			return 0;
		}

		// Superadmin, or transverse mode: forced entity, then last entity, then the smallest accessible one
		foreach (array($forced, $last) as $candidate) {
			if ($candidate > 0 && !empty($entities[$candidate]['active']) && $this->checkRightOfUser($obj, $candidate) > 0) {
				return $candidate;
			}
		}
		$ids = array_keys($entities);
		sort($ids);
		foreach ($ids as $id) {
			if (!empty($entities[$id]['active']) && $this->checkRightOfUser($obj, $id) > 0) {
				return (int) $id;
			}
		}
		return 0;
	}

	/**
	 * Hook afterLogin: go to the entity chosen by the login function, remember the last entity
	 *
	 * @param	array<string,mixed>	$parameters		Parameters
	 * @param	User				$object			Logged user
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function afterLogin($parameters, &$object, &$action, $hookmanager)
	{
		global $conf;

		if (self::$loginentity > 0 && self::$loginentity != $conf->entity && is_object($object) && !empty($object->id)) {
			$this->switchEntity(self::$loginentity, (int) $object->id);
		}
		if (getDolGlobalInt('MULTIENTITY_REMEMBER_LAST_ENTITY') && !headers_sent()) {
			$this->setLastEntityCookie((int) $conf->entity);
		}
		return 0;
	}

	/**
	 * Remember the last entity in a cookie (integer only, HttpOnly, SameSite=Lax)
	 *
	 * @param	int		$entity		Entity id
	 * @return	void
	 */
	public function setLastEntityCookie($entity)
	{
		$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
		header('Set-Cookie: '.self::LAST_ENTITY_COOKIE.'='.((int) $entity).'; Max-Age=31536000; Path=/; HttpOnly; SameSite=Lax'.($secure ? '; Secure' : ''), false);
	}

	/**
	 * Hook updateSession: switch entity with ?action=switchentity&entity=N&token=..., then reload the page without these parameters
	 *
	 * @param	array<string,mixed>	$parameters		Parameters
	 * @param	User				$object			Logged user
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0, or -1 on refused switch
	 */
	public function updateSession($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		if (GETPOST('action', 'aZ09') !== 'switchentity' || GETPOSTINT('entity') <= 0 || basename($_SERVER['PHP_SELF']) === 'multicompany_page.php') {
			return 0;
		}
		$token = GETPOST('token', 'alpha');
		if ($token === '' || empty($_SESSION['token']) || !hash_equals((string) $_SESSION['token'], $token)) {
			$langs->load('errors');
			$this->errors[] = $langs->trans('ErrorBadValueForParamNotAString');
			return -1;
		}
		$ret = $this->switchEntity(GETPOSTINT('entity'));
		if ($ret <= 0) {
			$langs->load('multientity@multientity');
			$this->errors[] = $langs->trans('MultientitySwitchRefused');
			return -1;
		}
		if (getDolGlobalInt('MULTIENTITY_REMEMBER_LAST_ENTITY') && !headers_sent()) {
			$this->setLastEntityCookie(GETPOSTINT('entity'));
		}

		// Reload the page without the switch parameters
		$query = $_GET;
		unset($query['action'], $query['entity'], $query['token']);
		header('Location: '.$_SERVER['PHP_SELF'].(empty($query) ? '' : '?'.http_build_query($query)));
		exit;
	}

	/**
	 * Hook printTopRightMenu: current entity and link to switch entity, if the user can access several entities
	 *
	 * @param	array<string,mixed>	$parameters		Parameters
	 * @param	CommonObject|null	$object			Not used
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function printTopRightMenu($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $langs, $user;

		$this->resprints = '';
		if (!is_object($user) || empty($user->id)) {
			return 0;
		}
		$accessible = $this->getEntitiesList(true, false, true);
		if (count($accessible) < 2) {
			return 0;
		}
		$langs->load('multientity@multientity');
		$current = (isset($accessible[(int) $conf->entity]) ? $accessible[(int) $conf->entity] : '');
		$backtourl = (empty($_SERVER['REQUEST_URI']) ? DOL_URL_ROOT.'/' : $_SERVER['REQUEST_URI']);
		$url = DOL_URL_ROOT.'/core/multicompany_page.php?backtourl='.urlencode($backtourl);
		$title = $langs->trans('MultientityCurrentEntity').' : '.$current.' - '.$langs->trans('MultientitySwitchEntity');

		$this->resprints = '<div class="inline-block nowrap"><div class="inline-block login_block_elem login_block_elem_name multientity-switch" style="padding: 0px;">';
		$this->resprints .= '<a class="login_block_elem" href="'.dol_escape_htmltag($url).'" title="'.dol_escape_htmltag($title).'">';
		$this->resprints .= '<span class="fa fa-globe atoplogin valignmiddle"></span>';
		$this->resprints .= '<span class="hideonsmartphone paddingleft valignmiddle">'.dol_escape_htmltag($current).'</span>';
		$this->resprints .= '</a></div></div>';

		return 0;
	}

	/**
	 * Hook setHtmlTitle: "+ multicompany" on the login and home pages (detection by the native applications),
	 * and the label of the current entity elsewhere
	 *
	 * @param	array<string,mixed>	$parameters		Parameters (title, showmodulesintitle)
	 * @param	CommonObject|null	$object			Not used
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0 (the text is added to the title)
	 */
	public function setHtmlTitle($parameters, &$object, &$action, $hookmanager)
	{
		global $conf;

		$this->resprints = '';
		if (!empty($parameters['showmodulesintitle'])) {
			$this->resprints = ' + multicompany';
		} elseif (!getDolGlobalInt('MULTIENTITY_NO_TITLE_SUFFIX')) {
			$entities = $this->loadEntities();
			if (count($entities) > 1 && !empty($entities[(int) $conf->entity])) {
				$this->resprints = ' + '.dol_escape_htmltag($entities[(int) $conf->entity]['label']);
			}
		}
		return 0;
	}


	/*
	 * Hooks of the users, groups and rights (lot L4)
	 */

	/**
	 * Contexts of a hook call
	 *
	 * @param	array<string,mixed>	$parameters		Parameters of the hook
	 * @return	string[]							Contexts
	 */
	private static function contextsOf($parameters)
	{
		return explode(':', (string) (isset($parameters['context']) ? $parameters['context'] : ''));
	}

	/**
	 * Hook doActions: users and groups, rights, objects shared by another entity
	 *
	 * @param	array<string,mixed>	$parameters		Parameters
	 * @param	CommonObject		$object			Object of the card
	 * @param	string				$action			Action
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0 = continue, 1 = action done, -1 = action refused
	 */
	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $langs, $user;

		$contexts = self::contextsOf($parameters);
		$langs->load('multientity@multientity');

		if (in_array('usercard', $contexts, true)) {
			$res = $this->doActionsUserCard($object, $action);
			if ($res !== 0) {
				return $res;
			}
		}
		if (in_array('groupcard', $contexts, true)) {
			$res = $this->doActionsGroupCard($object, $action);
			if ($res !== 0) {
				return $res;
			}
		}
		if (in_array('userperms', $contexts, true) && MultientityUsers::isTransverse() && (int) $conf->entity !== 1
			&& in_array($action, array('addrights', 'delrights'), true) && !MultientityUsers::isSuperAdmin($user)) {
			$this->errors[] = $langs->trans('MultientityPermsReadOnlyOutsideMaster');
			$action = '';
			return -1;
		}

		// Change of the entity of a third party or a contact
		if ($action === 'multientity_confirm_setentity' && GETPOST('confirm', 'alpha') === 'yes'
			&& (in_array('thirdpartycard', $contexts, true) || in_array('contactcard', $contexts, true))) {
			$result = $this->changeObjectEntity($object, GETPOSTINT('multientity_target'));
			$action = '';
			if ($result < 0) {
				return -1;
			}
			setEventMessages($langs->trans('MultientityEntityChanged'), null, 'mesgs');
			return 1;
		}

		// Objects of another entity, visible through a sharing: the rights of the module apply
		foreach (MultientityUsers::$sharedcontexts as $context => $rightobject) {
			if (!in_array($context, $contexts, true)) {
				continue;
			}
			if (is_object($object) && !empty($object->id) && !empty($object->entity) && (int) $object->entity !== (int) $conf->entity
				&& !MultientityUsers::canActOnSharedObject($user, $rightobject, $action)) {
				dol_syslog(get_class($this)."::doActions refused action=".$action." on ".$rightobject." ".((int) $object->id)." of entity ".((int) $object->entity), LOG_NOTICE);
				$this->errors[] = $langs->trans('MultientityNoRightOnSharedObject');
				$action = '';
				return -1;
			}
		}

		return 0;
	}

	/**
	 * Actions of the user card: groups per entity (transverse mode), protection of the last superadmin
	 *
	 * @param	User	$object		User of the card
	 * @param	string	$action		Action
	 * @return	int					0 = continue, 1 = done, -1 = refused
	 */
	private function doActionsUserCard($object, &$action)
	{
		global $conf, $langs, $user;

		// Never remove the last superadmin
		if (is_object($object) && !empty($object->id) && MultientityUsers::isSuperAdmin($object)) {
			$refused = false;
			if ($action === 'update' && GETPOSTISSET('admin')) {
				$newentity = (GETPOSTISSET('entity') ? GETPOSTINT('entity') : (int) $object->entity);
				$refused = MultientityUsers::removesLastSuperAdmin($this->db, $object, GETPOSTINT('admin'), $newentity);
			} elseif (in_array($action, array('confirm_delete', 'confirm_disable'), true) && GETPOST('confirm', 'alpha') === 'yes') {
				$refused = MultientityUsers::removesLastSuperAdmin($this->db, $object, 1, 0, 0);
			}
			if ($refused) {
				$this->errors[] = $langs->trans('MultientityLastSuperAdmin');
				$action = '';
				return -1;
			}
		}

		if (!MultientityUsers::isTransverse() || !in_array($action, array('addgroup', 'removegroup'), true)) {
			return 0;
		}
		$caneditgroup = (!empty($user->admin) || $user->hasRight('user', 'user', 'write') || $user->hasRight('user', 'group_advance', 'write'));
		if (!$caneditgroup || (!MultientityUsers::isSuperAdmin($user) && (int) $conf->entity !== 1)) {
			$this->errors[] = $langs->trans('NotEnoughPermissions');
			$action = '';
			return -1;
		}

		$groupid = GETPOSTINT('group');
		if ($groupid <= 0 || empty($object->id)) {
			return 0;
		}
		$entities = $this->loadEntities();
		if ($action === 'addgroup') {
			$targets = MultientityUsers::filterActiveEntities(GETPOST('entities', 'array:int'), $entities);
			if (empty($targets)) {
				$targets = array((int) $conf->entity);
			}
		} else {
			$targets = MultientityUsers::filterActiveEntities(array(GETPOSTINT('entity')), $entities);
		}

		$this->db->begin();
		$error = 0;
		foreach ($targets as $entity) {
			$res = ($action === 'addgroup' ? $object->SetInGroup($groupid, $entity) : $object->RemoveFromGroup($groupid, $entity));
			if ($res < 0) {
				$error++;
				$this->errors[] = $object->error;
			}
		}
		if ($error) {
			$this->db->rollback();
			$action = '';
			return -1;
		}
		$this->db->commit();
		$this->clearCache();
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id));
		exit;
	}

	/**
	 * Actions of the group card: members per entity (transverse mode)
	 *
	 * @param	UserGroup	$object		Group of the card
	 * @param	string		$action		Action
	 * @return	int						0 = continue, 1 = done, -1 = refused
	 */
	private function doActionsGroupCard($object, &$action)
	{
		global $conf, $langs, $user;

		if (!MultientityUsers::isTransverse() || !in_array($action, array('adduser', 'removeuser'), true)) {
			return 0;
		}
		$canedit = (!empty($user->admin) || $user->hasRight('user', 'user', 'write') || $user->hasRight('user', 'group_advance', 'write'));
		if (!$canedit || (!MultientityUsers::isSuperAdmin($user) && (int) $conf->entity !== 1)) {
			$this->errors[] = $langs->trans('NotEnoughPermissions');
			$action = '';
			return -1;
		}
		$userid = GETPOSTINT('user');
		if ($userid <= 0 || empty($object->id)) {
			return 0;
		}
		$entities = $this->loadEntities();
		if ($action === 'adduser') {
			$targets = MultientityUsers::filterActiveEntities(GETPOST('entities', 'array:int'), $entities);
			if (empty($targets)) {
				$targets = array((int) $conf->entity);
			}
		} else {
			$targets = MultientityUsers::filterActiveEntities(array(GETPOSTINT('entity')), $entities);
		}

		$edituser = new User($this->db);
		if ($edituser->fetch($userid) <= 0) {
			return 0;
		}
		$this->db->begin();
		$error = 0;
		foreach ($targets as $entity) {
			$res = ($action === 'adduser' ? $edituser->SetInGroup((int) $object->id, $entity) : $edituser->RemoveFromGroup((int) $object->id, $entity));
			if ($res < 0) {
				$error++;
				$this->errors[] = $edituser->error;
			}
		}
		if ($error) {
			$this->db->rollback();
			$action = '';
			return -1;
		}
		$this->db->commit();
		$this->clearCache();
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id));
		exit;
	}

	/**
	 * Label of an entity, with its state
	 *
	 * @param	int		$id		Entity id
	 * @return	string			HTML
	 */
	private function entityBadge($id)
	{
		global $langs;

		$entities = $this->loadEntities();
		if (empty($entities[$id])) {
			return '<span class="badge badge-secondary">'.((int) $id).'</span>';
		}
		$label = $entities[$id]['label'];
		if (empty($entities[$id]['active'])) {
			$label .= ' ('.$langs->trans('Disabled').')';
		} elseif (empty($entities[$id]['visible'])) {
			$label .= ' ('.$langs->trans('Hidden').')';
		}
		return '<span class="badge badge-secondary marginrightonlyshort">'.dol_escape_htmltag($label).'</span>';
	}

	/**
	 * Hook formAddUserToGroup: in transverse mode, groups of a user (user card) or members of a group (group card), per entity
	 *
	 * @param	array<string,mixed>	$parameters		Parameters (caneditgroup / caneditperms, exclude)
	 * @param	User|UserGroup		$object			User or group of the card
	 * @param	string				$action			Action
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0 = core block, 1 = replaced
	 */
	public function formAddUserToGroup($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $langs, $user;

		if (!MultientityUsers::isTransverse() || !is_object($object) || empty($object->id)) {
			return 0;
		}
		$langs->load('multientity@multientity');
		$contexts = self::contextsOf($parameters);
		$isgroupcard = in_array('groupcard', $contexts, true);
		$canedit = !empty($parameters[$isgroupcard ? 'caneditperms' : 'caneditgroup']) && (MultientityUsers::isSuperAdmin($user) || (int) $conf->entity === 1);

		$entitylist = $this->getEntitiesList(false, false, true);
		$form = new Form($this->db);
		$out = '';
		if ($canedit) {
			$out .= '<form action="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'" method="POST">'."\n";
			$out .= '<input type="hidden" name="token" value="'.newToken().'">';
			$out .= '<input type="hidden" name="action" value="'.($isgroupcard ? 'adduser' : 'addgroup').'">';
		}
		$out .= '<table class="noborder centpercent">'."\n";
		$out .= '<tr class="liste_titre"><th class="liste_titre">'.$langs->trans($isgroupcard ? 'User' : 'Group').'</th><th class="liste_titre">'.$langs->trans('MultientityEntities').'</th>';
		$out .= '<th class="liste_titre right">';
		if ($canedit) {
			if ($isgroupcard) {
				$out .= $form->select_dolusers('', 'user', 1, null, 0, '', '', '0', 0, 0, '', 0, '', 'maxwidth200');
			} else {
				$out .= $form->select_dolgroups(0, 'group', 1, '', 0, '', array(), '0', false, 'maxwidth150');
			}
			$out .= ' '.$form->multiselectarray('entities', $entitylist, array((int) $conf->entity), 0, 0, 'minwidth150');
			$out .= ' <input type="submit" class="button buttongen button-add" value="'.dol_escape_htmltag($langs->trans('Add')).'">';
		}
		$out .= '</th></tr>'."\n";

		$rows = ($isgroupcard ? MultientityUsers::getMembersOfGroup($this->db, (int) $object->id) : MultientityUsers::getGroupsOfUser($this->db, (int) $object->id));
		foreach ($rows as $row) {
			$out .= '<tr class="oddeven"><td class="tdoverflowmax200">';
			if ($isgroupcard) {
				$out .= img_picto('', 'user', 'class="pictofixedwidth"').dol_escape_htmltag(dolGetFirstLastname($row['firstname'], $row['lastname']).' ('.$row['login'].')');
			} else {
				$out .= img_picto('', 'group', 'class="pictofixedwidth"').dol_escape_htmltag($row['name']);
			}
			$out .= '</td><td>';
			foreach ($row['entities'] as $entity) {
				$out .= $this->entityBadge($entity);
				if ($canedit) {
					$params = $isgroupcard ? 'action=removeuser&user='.((int) $row['id']) : 'action=removegroup&group='.((int) $row['id']);
					$out .= '<a href="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&'.$params.'&entity='.((int) $entity).'&token='.newToken().'">'.img_picto($langs->trans($isgroupcard ? 'RemoveFromGroup' : 'RemoveFromGroup'), 'unlink').'</a> ';
				}
			}
			$out .= '</td><td></td></tr>'."\n";
		}
		if (empty($rows)) {
			$out .= '<tr class="oddeven"><td colspan="3"><span class="opacitymedium">'.$langs->trans('None').'</span></td></tr>';
		}
		if (!$isgroupcard && empty($rows)) {
			$out .= '<tr><td colspan="3">'.info_admin($langs->trans('MultientityUserWithoutGroup'), 0, 0, 'warning').'</td></tr>';
		}
		$out .= '</table>';
		if ($canedit) {
			$out .= '</form>';
		}

		$this->resprints = $out;
		return 1;
	}

	/**
	 * Hook printUserListWhere: in transverse mode, users of the current entity (and the superadmins)
	 *
	 * @param	array<string,mixed>	$parameters		Parameters
	 * @param	CommonObject|null	$object			Not used
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0 = core filter, 1 = replaced
	 */
	public function printUserListWhere($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $user;

		if (!in_array('userdao', self::contextsOf($parameters), true) && !in_array('userhome', self::contextsOf($parameters), true)) {
			return 0;
		}
		if (!MultientityUsers::isTransverse() || (MultientityUsers::isSuperAdmin($user) && (int) $conf->entity === 1)) {
			return 0;
		}
		$this->resprints = " WHERE (".MultientityUsers::sqlUsersOfEntity($this->db, (int) $conf->entity).")";
		return 1;
	}

	/**
	 * Hook printFieldListWhere: same filter on the list of users
	 *
	 * @param	array<string,mixed>	$parameters		Parameters
	 * @param	CommonObject|null	$object			Not used
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function printFieldListWhere($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $user;

		$this->resprints = '';
		if (in_array('userlist', self::contextsOf($parameters), true) && MultientityUsers::isTransverse()
			&& !(MultientityUsers::isSuperAdmin($user) && (int) $conf->entity === 1)) {
			$this->resprints = " AND (".MultientityUsers::sqlUsersOfEntity($this->db, (int) $conf->entity).")";
		}
		$list = $this->getSharedList($parameters);
		if ($list !== null) {
			$filter = $this->getListEntityFilter($list[0]);
			if ($filter > 0) {
				$this->resprints .= " AND ".$list[1].".entity = ".((int) $filter);
			}
		}
		return 0;
	}


	/*
	 * Display (lot L6)
	 */

	/**
	 * Lists that get the column "Entity": hook context => array(family, alias of the main table)
	 *
	 * @var array<string,array{0:string,1:string}>
	 */
	public static $sharedlists = array(
		'thirdpartylist' => array('thirdparty', 's'),
		'customerlist' => array('thirdparty', 's'),
		'prospectlist' => array('thirdparty', 's'),
		'supplierlist' => array('thirdparty', 's'),
		'contactlist' => array('thirdparty', 'p'),
		'contactprospectlist' => array('thirdparty', 'p'),
		'contactcustomerlist' => array('thirdparty', 'p'),
		'contactsupplierlist' => array('thirdparty', 'p'),
		'contactotherlist' => array('thirdparty', 'p'),
		'productservicelist' => array('product', 'p'),
		'propallist' => array('proposal', 'p'),
	);

	/**
	 * Shared list of the hook call, if its family is shared with at least one other entity
	 *
	 * @param	array<string,mixed>	$parameters		Parameters of the hook
	 * @return	array{0:string,1:string}|null		Family and table alias, or null
	 */
	public function getSharedList($parameters)
	{
		global $conf;

		if ($this->loadedentity != $conf->entity) {
			$this->setValues($conf);
		}
		foreach (self::contextsOf($parameters) as $context) {
			if (isset(self::$sharedlists[$context]) && !empty($this->sharings[self::$sharedlists[$context][0]])) {
				return self::$sharedlists[$context];
			}
		}
		return null;
	}

	/**
	 * Entity filtered in a shared list (only an entity visible for the family)
	 *
	 * @param	string	$family		Family
	 * @return	int					Entity id, 0 if no filter
	 */
	public function getListEntityFilter($family)
	{
		global $conf;

		if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
			return 0;
		}
		$filter = GETPOSTINT('search_multientity');
		$allowed = (isset($this->entities[$family]) ? array_map('intval', explode(',', $this->entities[$family])) : array((int) $conf->entity));
		return (in_array($filter, $allowed, true) ? $filter : 0);
	}

	/**
	 * Hook printFieldListSelect: entity of each row
	 *
	 * @param	array<string,mixed>	$parameters		Parameters
	 * @param	CommonObject|null	$object			Not used
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function printFieldListSelect($parameters, &$object, &$action, $hookmanager)
	{
		$this->resprints = '';
		$list = $this->getSharedList($parameters);
		if ($list !== null) {
			$this->resprints = ", ".$list[1].".entity as multientity_entity";
		}
		return 0;
	}

	/**
	 * Hook printFieldListSearchParam: keep the entity filter in the links of the list
	 *
	 * @param	array<string,mixed>	$parameters		Parameters
	 * @param	CommonObject|null	$object			Not used
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function printFieldListSearchParam($parameters, &$object, &$action, $hookmanager)
	{
		$this->resprints = '';
		$list = $this->getSharedList($parameters);
		if ($list !== null && ($filter = $this->getListEntityFilter($list[0])) > 0) {
			$this->resprints = '&search_multientity='.((int) $filter);
		}
		return 0;
	}

	/**
	 * Hook printFieldListOption: filter on the entity
	 *
	 * @param	array<string,mixed>	$parameters		Parameters
	 * @param	CommonObject|null	$object			Not used
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function printFieldListOption($parameters, &$object, &$action, $hookmanager)
	{
		$this->resprints = '';
		$list = $this->getSharedList($parameters);
		if ($list === null) {
			return 0;
		}
		$entities = $this->loadEntities();
		$options = '<option value="">&nbsp;</option>';
		$filter = $this->getListEntityFilter($list[0]);
		foreach (explode(',', $this->entities[$list[0]]) as $id) {
			$id = (int) $id;
			$label = (isset($entities[$id]) ? $entities[$id]['label'] : (string) $id);
			$options .= '<option value="'.$id.'"'.($id === $filter ? ' selected' : '').'>'.dol_escape_htmltag($label).'</option>';
		}
		$this->resprints = '<td class="liste_titre center"><select class="flat maxwidth100" name="search_multientity">'.$options.'</select></td>';
		return 0;
	}

	/**
	 * Hook printFieldListTitle: sortable title of the column
	 *
	 * @param	array<string,mixed>	$parameters		Parameters (param, sortfield, sortorder, totalarray)
	 * @param	CommonObject|null	$object			Not used
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function printFieldListTitle($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		$this->resprints = '';
		$list = $this->getSharedList($parameters);
		if ($list === null) {
			return 0;
		}
		$langs->load('multientity@multientity');
		$param = (isset($parameters['param']) ? (string) $parameters['param'] : '');
		$sortfield = (isset($parameters['sortfield']) ? (string) $parameters['sortfield'] : '');
		$sortorder = (isset($parameters['sortorder']) ? (string) $parameters['sortorder'] : '');
		$this->resprints = getTitleFieldOfList('MultientityEntity', 0, $_SERVER['PHP_SELF'], $list[1].'.entity', '', $param, '', $sortfield, $sortorder, 'center ');
		return 0;
	}

	/**
	 * Hook printFieldListValue: label of the entity of the row (from the cache: no query per row)
	 *
	 * @param	array<string,mixed>	$parameters		Parameters (obj, i, totalarray)
	 * @param	CommonObject|null	$object			Not used
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function printFieldListValue($parameters, &$object, &$action, $hookmanager)
	{
		$this->resprints = '';
		$list = $this->getSharedList($parameters);
		if ($list === null || empty($parameters['obj']) || !isset($parameters['obj']->multientity_entity)) {
			return 0;
		}
		$entities = $this->loadEntities();
		$id = (int) $parameters['obj']->multientity_entity;
		$label = (isset($entities[$id]) ? $entities[$id]['label'] : (string) $id);
		$this->resprints = '<td class="center tdoverflowmax150" title="'.dol_escape_htmltag($label).'">'.dol_escape_htmltag($label).'</td>';
		if (empty($parameters['i']) && isset($parameters['totalarray']) && is_array($parameters['totalarray'])) {
			$parameters['totalarray']['nbfield'] = (isset($parameters['totalarray']['nbfield']) ? $parameters['totalarray']['nbfield'] : 0) + 1;
		}
		return 0;
	}

	/**
	 * Hook moreHtmlRef: entity of the object in the banner, when its family is shared,
	 * and entity of a user or a group for the superadmin (not transverse mode)
	 *
	 * @param	array<string,mixed>	$parameters		Parameters
	 * @param	CommonObject		$object			Object of the card
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0 (added to the banner)
	 */
	public function moreHtmlRef($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $langs, $user;

		$this->resprints = '';
		if (!is_object($object) || empty($object->id) || !isset($object->entity) || empty($object->element)) {
			return 0;
		}
		if ($this->loadedentity != $conf->entity) {
			$this->setValues($conf);
		}
		$show = false;
		if (in_array($object->element, array('user', 'usergroup'), true)) {
			$show = (MultientityUsers::isSuperAdmin($user) && !MultientityUsers::isTransverse() && !empty($object->entity));
		} else {
			$family = MultientitySharing::getFamilyOfElement($object->element);
			$show = ($family !== '' && (!empty($this->sharings[$family]) || (int) $object->entity !== (int) $conf->entity));
			$show = ($show || !empty($this->getEntityChangeTargets($object)));
		}
		if (!$show) {
			return 0;
		}
		$langs->load('multientity@multientity');
		$entities = $this->loadEntities();
		$id = (int) $object->entity;
		$label = (isset($entities[$id]) ? $entities[$id]['label'] : (string) $id);
		$this->resprints = '<div class="refidno multientity-badge">'.img_picto($langs->trans('MultientityEntity'), 'fa-globe', 'class="pictofixedwidth"');
		$this->resprints .= '<span class="badge badge-secondary" title="'.dol_escape_htmltag($langs->trans('MultientityEntity')).'">'.dol_escape_htmltag($label).'</span>';
		$targets = $this->getEntityChangeTargets($object);
		if (!empty($targets)) {
			$idparam = ($object->element === 'societe' ? 'socid' : 'id');
			$url = $_SERVER['PHP_SELF'].'?'.$idparam.'='.((int) $object->id);
			$this->resprints .= ' <a class="editfielda" href="'.$url.'&action=multientity_editentity&token='.newToken().'">'.img_edit($langs->trans('MultientityChangeEntity')).'</a>';
			if (GETPOST('action', 'aZ09') === 'multientity_editentity') {
				$form = new Form($this->db);
				$formquestion = array(array('type' => 'select', 'name' => 'multientity_target', 'label' => $langs->trans('MultientityEntity'), 'values' => $targets, 'default' => ''));
				$this->resprints .= $form->formconfirm($url, $langs->trans('MultientityChangeEntity'), $langs->trans('MultientityChangeEntityConfirm'), 'multientity_confirm_setentity', $formquestion, 0, 1);
			}
		}
		$this->resprints .= '</div>';
		return 0;
	}

	/**
	 * Hook showLinkedObjectBlock: hide the linked objects of an entity not visible from the current one
	 *
	 * @param	array<string,mixed>	$parameters		Parameters
	 * @param	CommonObject		$object			Object whose linked objects are shown
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0 (the core shows the filtered list)
	 */
	public function showLinkedObjectBlock($parameters, &$object, &$action, $hookmanager)
	{
		if (!is_object($object) || empty($object->linkedObjects) || !is_array($object->linkedObjects)) {
			return 0;
		}
		$object->linkedObjects = $this->filterLinkedObjects($object->linkedObjects);
		return 0;
	}

	/**
	 * Remove the objects of an entity not visible from the current one, for their family
	 *
	 * @param	array<string,array<int,CommonObject>>	$linkedobjects	Linked objects by type
	 * @return	array<string,array<int,CommonObject>>					Filtered objects
	 */
	public function filterLinkedObjects($linkedobjects)
	{
		foreach ($linkedobjects as $type => $objects) {
			if (!is_array($objects)) {
				continue;
			}
			$allowed = array_map('intval', explode(',', $this->getEntity($type)));
			foreach ($objects as $key => $linked) {
				if (is_object($linked) && isset($linked->entity) && !in_array((int) $linked->entity, $allowed, true)) {
					unset($linkedobjects[$type][$key]);
				}
			}
			if (empty($linkedobjects[$type])) {
				unset($linkedobjects[$type]);
			}
		}
		return $linkedobjects;
	}


	/*
	 * Change of the entity of a third party or a contact (lot L5)
	 */

	/**
	 * Entities a third party or a contact can be moved to by the current user
	 *
	 * @param	CommonObject	$object		Third party or contact
	 * @return	array<int,string>			Entity id => label (empty if not allowed)
	 */
	public function getEntityChangeTargets($object)
	{
		global $user;

		if (!is_object($object) || empty($object->id) || !in_array($object->element, array('societe', 'contact'), true)
			|| !MultientitySharing::isFamilyEnabled('thirdparty')) {
			return array();
		}
		$right = ($object->element === 'societe' ? 'thirdparty' : 'contact');
		if (!MultientityUsers::isSuperAdmin($user) && !$user->hasRight('multientity', $right, 'write')) {
			return array();
		}
		if ($object->element === 'contact' && !empty($object->socid)) {
			return array();
		}
		if ($object->element === 'societe' && $object->isObjectUsed((int) $object->id) > 0) {
			return array();
		}
		$targets = $this->getEntitiesList(true, false, true);
		unset($targets[(int) $object->entity]);
		return $targets;
	}

	/**
	 * Move a third party or a contact to another entity, with its documents
	 *
	 * @param	Societe|Contact	$object		Object
	 * @param	int				$target		Target entity
	 * @return	int							1 if OK, <0 if KO (errors in $this->errors)
	 */
	public function changeObjectEntity($object, $target)
	{
		global $langs, $user;

		$langs->load('multientity@multientity');
		$targets = $this->getEntityChangeTargets($object);
		if (empty($targets[(int) $target])) {
			$this->errors[] = $langs->trans('MultientityChangeEntityNotAllowed');
			return -1;
		}
		$issociete = ($object->element === 'societe');
		$table = ($issociete ? 'societe' : 'socpeople');

		// Customer and supplier codes must stay unique in the target entity
		if ($issociete) {
			foreach (array('code_client', 'code_fournisseur') as $field) {
				if (empty($object->$field)) {
					continue;
				}
				$sql = "SELECT rowid FROM ".$this->db->prefix()."societe WHERE ".$field." = '".$this->db->escape($object->$field)."'";
				$sql .= " AND entity = ".((int) $target)." AND rowid <> ".((int) $object->id);
				$resql = $this->db->query($sql);
				if ($resql && $this->db->num_rows($resql) > 0) {
					$langs->load('errors');
					$this->errors[] = $langs->trans($field === 'code_client' ? 'ErrorCustomerCodeAlreadyUsed' : 'ErrorSupplierCodeAlreadyUsed');
					return -2;
				}
			}
		}

		$old = (int) $object->entity;
		$this->db->begin();
		if (!$this->db->query("UPDATE ".$this->db->prefix().$table." SET entity = ".((int) $target)." WHERE rowid = ".((int) $object->id))) {
			$this->errors[] = $this->db->lasterror();
			$this->db->rollback();
			return -3;
		}
		$object->entity = (int) $target;
		if ($object->call_trigger($issociete ? 'COMPANY_MODIFY' : 'CONTACT_MODIFY', $user) < 0) {
			$this->errors = array_merge($this->errors, (array) $object->errors);
			$this->db->rollback();
			$object->entity = $old;
			return -4;
		}
		$this->db->commit();

		// Documents of a third party: DOL_DATA_ROOT[/entity]/societe/<id>
		if ($issociete) {
			require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
			$src = MultientitySharing::dataRootOf($old).'/societe/'.((int) $object->id);
			$dst = MultientitySharing::dataRootOf((int) $target).'/societe/'.((int) $object->id);
			if (dol_is_dir($src) && !dol_is_dir($dst)) {
				dol_mkdir(dirname($dst));
				if (!dol_move_dir($src, $dst, 0)) {
					dol_syslog(get_class($this)."::changeObjectEntity documents not moved from ".$src." to ".$dst, LOG_WARNING);
				}
			}
		}
		dol_syslog(get_class($this)."::changeObjectEntity ".$table." ".((int) $object->id)." from entity ".$old." to ".((int) $target), LOG_INFO);

		return 1;
	}


	/**
	 * Hook insertExtraHeader: on the permission pages, in transverse mode, one tab per entity.
	 * A tab switches to its entity (action switchentity with token) and shows the permissions there.
	 * The core does not print the result of this hook: the hook prints it.
	 *
	 * @param	array<string,mixed>	$parameters		Parameters
	 * @param	User|UserGroup		$object			User or group of the page
	 * @param	string				$action			Not used
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function insertExtraHeader($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $langs, $user;

		$this->resprints = '';
		$contexts = self::contextsOf($parameters);
		$isuser = in_array('userperms', $contexts, true);
		if (!MultientityUsers::isTransverse() || (!$isuser && !in_array('groupperms', $contexts, true)) || !is_object($object) || empty($object->id)) {
			return 0;
		}
		$langs->load('multientity@multientity');
		$accessible = $this->getEntitiesList(true, false, true);
		if ($isuser) {
			// Entities where the user of the page has a group
			$groups = MultientityUsers::getGroupsOfUser($this->db, (int) $object->id);
			$withgroup = array();
			foreach ($groups as $group) {
				foreach ($group['entities'] as $entity) {
					$withgroup[$entity] = $entity;
				}
			}
			$accessible = array_intersect_key($accessible, $withgroup);
			if (empty($accessible)) {
				print info_admin($langs->trans('MultientityUserWithoutGroup'), 0, 0, 'warning');
				return 0;
			}
		}
		if (count($accessible) < 2 && isset($accessible[(int) $conf->entity])) {
			return 0;
		}

		$out = '<div class="multientity-entitytabs">'.$langs->trans('MultientityEntity').' : ';
		foreach ($accessible as $id => $label) {
			if ((int) $id === (int) $conf->entity) {
				$out .= '<span class="butActionRefused classfortooltip" title="'.dol_escape_htmltag($langs->trans('MultientityCurrentEntity')).'">'.dol_escape_htmltag($label).'</span>';
			} else {
				$url = $_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&action=switchentity&entity='.((int) $id).'&token='.newToken();
				$out .= '<a class="butAction" href="'.dol_escape_htmltag($url).'">'.dol_escape_htmltag($label).'</a>';
			}
		}
		$out .= '</div>';
		print $out;
		return 0;
	}
}
