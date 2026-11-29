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
 * \file    multientity/class/api_multientity.class.php
 * \ingroup multientity
 * \brief   REST API of the entities, read only: /multientity/entities and /multientity/entities/{id}
 */

use Luracast\Restler\RestException;

dol_include_once('/multientity/class/entity.class.php');
dol_include_once('/multientity/class/actions_multientity.class.php');

/**
 * API class for the entities
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class Multientity extends DolibarrApi
{
	/**
	 * @var MultientityEntity Entity object
	 */
	public $entity;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;

		$this->db = $db;
		$this->entity = new MultientityEntity($this->db);
	}

	/**
	 * Ids of the entities the API user can access (all for a superadmin)
	 *
	 * @return	int[]	Entity ids
	 */
	private function accessibleEntities()
	{
		$apiuser = DolibarrApiAccess::$user;
		$mc = new ActionsMultientity($this->db);
		$ids = array();
		foreach ($mc->loadEntities() as $id => $entity) {
			if (ActionsMultientity::isSuperAdmin($apiuser) || $mc->checkRight((int) $apiuser->id, $id) > 0) {
				$ids[] = (int) $id;
			}
		}
		return $ids;
	}

	/**
	 * Data returned for entities, read with 3 queries whatever their number: never the raw options
	 *
	 * @param	int[]	$ids	Entity ids, in the order to return
	 * @return	array<int,array<string,mixed>>	Data
	 */
	private function entitiesData($ids)
	{
		if (empty($ids)) {
			return array();
		}
		$list = $this->db->sanitize(implode(',', array_map('intval', $ids)));
		$rows = array();
		$resql = $this->db->query("SELECT rowid, label, description, visible, active, position, fk_entity_referent FROM ".$this->db->prefix()."multientity_entity WHERE rowid IN (".$list.")");
		if (!$resql) {
			throw new RestException(503, 'Error when retrieving the entities: '.$this->db->lasterror());
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$rows[(int) $obj->rowid] = $obj;
		}

		$company = array();
		$quoted = array();
		foreach (MultientityEntity::$companyconstants as $name) {
			$quoted[] = "'".$this->db->escape($name)."'";
		}
		$resql = $this->db->query("SELECT entity, name, value FROM ".$this->db->prefix()."const WHERE entity IN (".$list.") AND name IN (".implode(',', $quoted).")");
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$company[(int) $obj->entity][(string) $obj->name] = (string) $obj->value;
			}
		}

		$extras = array();
		$resql = $this->db->query("SELECT * FROM ".$this->db->prefix()."multientity_entity_extrafields WHERE fk_object IN (".$list.")");
		if ($resql) {
			while ($obj = $this->db->fetch_array($resql)) {
				$id = (int) $obj['fk_object'];
				foreach ($obj as $key => $value) {
					if (!is_int($key) && !in_array($key, array('rowid', 'tms', 'fk_object', 'import_key'), true)) {
						$extras[$id]['options_'.$key] = $value;
					}
				}
			}
		}

		$result = array();
		foreach ($ids as $id) {
			$id = (int) $id;
			if (empty($rows[$id])) {
				continue;
			}
			$obj = $rows[$id];
			$c = (isset($company[$id]) ? $company[$id] : array());
			$country = explode(':', (isset($c['MAIN_INFO_SOCIETE_COUNTRY']) ? $c['MAIN_INFO_SOCIETE_COUNTRY'] : ''));
			$result[] = array(
				'id' => $id,
				'label' => (string) $obj->label,
				'description' => (string) $obj->description,
				'visible' => (int) $obj->visible,
				'active' => (int) $obj->active,
				'position' => (int) $obj->position,
				'fk_entity_referent' => (empty($obj->fk_entity_referent) ? null : (int) $obj->fk_entity_referent),
				'name' => (isset($c['MAIN_INFO_SOCIETE_NOM']) ? $c['MAIN_INFO_SOCIETE_NOM'] : ''),
				'address' => (isset($c['MAIN_INFO_SOCIETE_ADDRESS']) ? $c['MAIN_INFO_SOCIETE_ADDRESS'] : ''),
				'zip' => (isset($c['MAIN_INFO_SOCIETE_ZIP']) ? $c['MAIN_INFO_SOCIETE_ZIP'] : ''),
				'town' => (isset($c['MAIN_INFO_SOCIETE_TOWN']) ? $c['MAIN_INFO_SOCIETE_TOWN'] : ''),
				'country_id' => ($country[0] !== '' ? (int) $country[0] : null),
				'country_code' => (isset($country[1]) ? $country[1] : ''),
				'currency_code' => (isset($c['MAIN_MONNAIE']) ? $c['MAIN_MONNAIE'] : ''),
				'default_lang' => (isset($c['MAIN_LANG_DEFAULT']) ? $c['MAIN_LANG_DEFAULT'] : ''),
				'array_options' => (isset($extras[$id]) ? $extras[$id] : array()),
			);
		}
		return $result;
	}

	/**
	 * Get an entity
	 *
	 * @param	int		$id		Entity id
	 * @return	array<string,mixed>	Entity
	 *
	 * @url	GET entities/{id}
	 *
	 * @throws	RestException	403 Not allowed, 404 Not found
	 */
	public function get($id)
	{
		if (!DolibarrApiAccess::$user->hasRight('multientity', 'entity', 'read')) {
			throw new RestException(403);
		}
		$data = (in_array((int) $id, $this->accessibleEntities(), true) ? $this->entitiesData(array((int) $id)) : array());
		if (empty($data)) {
			throw new RestException(404, 'Entity not found');
		}
		return $data[0];
	}

	/**
	 * List the entities the user can access
	 *
	 * @param	string	$sortfield	Sort field (t.rowid, t.label, t.position)
	 * @param	string	$sortorder	Sort order (ASC, DESC)
	 * @param	int		$limit		Limit
	 * @param	int		$page		Page number
	 * @param	string	$sqlfilters	Universal search criteria, ex: "(t.active:=:1) and (t.label:like:'%B%')"
	 * @return	array<int,array<string,mixed>>	Entities
	 *
	 * @url	GET entities
	 *
	 * @throws	RestException	400 Bad filter, 403 Not allowed, 503 Error
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $sqlfilters = '')
	{
		if (!DolibarrApiAccess::$user->hasRight('multientity', 'entity', 'read')) {
			throw new RestException(403);
		}
		if (!in_array($sortfield, array('t.rowid', 't.label', 't.position', 't.active'), true)) {
			$sortfield = 't.rowid';
		}
		$ids = $this->accessibleEntities();
		if (empty($ids)) {
			return array();
		}

		$sql = "SELECT t.rowid FROM ".$this->db->prefix()."multientity_entity as t";
		$sql .= " WHERE t.rowid IN (".$this->db->sanitize(implode(',', $ids)).")";
		if ($sqlfilters) {
			// Only the columns of the table of the entities can be filtered
			$allowedfields = array('rowid', 'label', 'description', 'visible', 'active', 'position', 'fk_entity_referent', 'datec', 'tms');
			if (preg_match_all('/\(\s*([a-z0-9_.]+)\s*:/i', $sqlfilters, $matches)) {
				foreach ($matches[1] as $field) {
					if (!in_array(preg_replace('/^t\./', '', $field), $allowedfields, true)) {
						throw new RestException(400, 'Error when validating parameter sqlfilters -> field not allowed: '.$field);
					}
				}
			}
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error when validating parameter sqlfilters -> '.$errormessage);
			}
		}
		$sql .= $this->db->order($sortfield, (strtoupper($sortorder) === 'DESC' ? 'DESC' : 'ASC'));
		if ($limit) {
			$sql .= $this->db->plimit((int) $limit, (int) $limit * max(0, (int) $page));
		}

		$resql = $this->db->query($sql);
		if (!$resql) {
			throw new RestException(503, 'Error when retrieving the entities: '.$this->db->lasterror());
		}
		$rowids = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$rowids[] = (int) $obj->rowid;
		}
		return $this->entitiesData($rowids);
	}
}
