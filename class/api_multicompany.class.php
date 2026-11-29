<?php
/* Copyright (C) 2017-2025	Regis Houssin			<regis.houssin@inodbox.com>
 * Copyright (C) 2025		Multicompany Community	<https://github.com/aspangaro/multicompany>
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

use Luracast\Restler\RestException;

dol_include_once('/multicompany/class/dao_multicompany.class.php');
dol_include_once('/multicompany/lib/multicompany.lib.php');

/**
 * API class for multicompany
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class Multicompany extends DolibarrApi
{
	/**
	 * @var array	$fields	Mandatory fields, checked when create and update object
	 */
	public static $FIELDS = array(
		'label'
	);

	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;
		$this->db = $db;
	}

	/**
	 * Get properties of an entity
	 *
	 * @param	int		$id		ID of entity. Ex: 1
	 * @return	array|mixed		Entity data without useless information
	 *
	 * @throws	RestException
	 */
	public function get($id)
	{
		$this->_checkSuperAdmin();
		if (!DolibarrApiAccess::$user->hasRight('multicompany', 'read')) {
			throw new RestException(401);
		}

		// The DaoMulticompany::fetch() method uses the global variable $user.
		global $user;
		$user = DolibarrApiAccess::$user;

		$multicompany = new DaoMulticompany($this->db);
		$result = $multicompany->fetch($id);
		if (empty($result)) {
			throw new RestException(404, 'entity not found');
		}

		return $this->_cleanObjectDatas($multicompany);
	}

	/**
	 * List entities
	 *
	 * @param	string	$sortfield		Sort field
	 * @param	string	$sortorder		Sort order
	 * @param	int		$limit			Limit for list
	 * @param	int		$page			Page number
	 * @param	string	$sqlfilters	Other criteria to filter answers separated by a comma. Syntax example "(t.label:like:'SO-%') and (t.visible:=:'1')"
	 * @param	string	$properties		Restrict the data returned to theses properties. Ignored if empty.
	 * @return	array					Array of entities objects
	 *
	 * @throws	RestException
	 */
	public function index($sortfield = "t.rowid", $sortorder = 'ASC', $limit = 100, $page = 0, $sqlfilters = '', $properties = '')
	{
		global $db, $conf;

		$obj_ret = array();

		$this->_checkSuperAdmin();
		if (!DolibarrApiAccess::$user->hasRight('multicompany', 'read')) {
			throw new RestException(401);
		}

		$sql = "SELECT t.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."entity as t";
		$sql .= ' WHERE t.active = 1';

		// Add sql filters
		if (!empty($sqlfilters)) {
			if (!DolibarrApi::_checkFilters($sqlfilters)) {
				throw new RestException(503, 'Error when validating parameter sqlfilters '.$sqlfilters);
			}
			$regexstring = '\(([^:\'\(\)]+:[^:\'\(\)]+:[^\(\)]+)\)';
			$sql .= " AND (".preg_replace_callback('/'.$regexstring.'/', 'DolibarrApi::_forge_criteria_callback', $sqlfilters).")";
		}

		$sql .= $db->order($sortfield, $sortorder);
		if ($limit > 0) {
			if ($page < 0) {
				$page = 0;
			}
			$offset = $limit * $page;

			$sql .= $db->plimit($limit + 1, $offset);
		}

		$result = $db->query($sql);
		if ($result) {
			// The DaoMulticompany::fetch() method uses the global variable $user.
			global $user;
			$user = DolibarrApiAccess::$user;

			$i = 0;
			$num = $db->num_rows($result);
			$min = min($num, ($limit <= 0 ? $num : $limit));
			while ($i < $min) {
				$obj = $db->fetch_object($result);
				$multicompany = new DaoMulticompany($this->db);
				if ($multicompany->fetch($obj->rowid) > 0) {
					$obj_ret[] = $this->_filterObjectProperties($this->_cleanObjectDatas($multicompany), $properties);
				}
				$i++;
			}
		} else {
			throw new RestException(503, 'Error when retrieve entities list : '.$db->lasterror());
		}
		if (!count($obj_ret)) {
			throw new RestException(404, 'No entities found');
		}

		return $obj_ret;
	}

	/**
	 * Create entity object
	 *
	 * @param	array	$request_data	Request data. 'label', 'active' and 'visible' are mandatory. Ex: {"label": "My Company", "active": 1, "visible": 1, "description": "Secondary entity", "url": "https://mycompany.example.com", "options": {"sharings": {"thirdparty": [1, 3]}}}
	 * @return	int						ID of entity
	 */
	public function post($request_data = null)
	{
		$this->_checkSuperAdmin();
		if (!DolibarrApiAccess::$user->hasRight('multicompany', 'write')) {
			throw new RestException(401);
		}
		// Check mandatory fields
		$result = $this->_validate($request_data);

		$multicompany = new DaoMulticompany($this->db);
		foreach ($request_data as $field => $value) {
			$multicompany->$field = $value;
		}
		if ($multicompany->create(DolibarrApiAccess::$user) < 0) {
			throw new RestException(500, 'Error creating multicompany', array_merge(array($multicompany->error), $multicompany->errors));
		}
		return $multicompany->id;
	}

	/**
	 * Update entity
	 *
	 * @param	int		$id				ID of entity to update
	 * @param	array	$request_data	Request data. All fields optional. 'label'/'description' update the entity itself; 'options' is merged (1 level deep) into the existing options; 'name'/'address'/'town'/'zip'/'currency_code'/'lang'/'country_id' update the entity's own MAIN_INFO_SOCIETE_xxx, MAIN_MONNAIE and MAIN_LANG_DEFAULT constants. Ex: {"label": "New label", "options": {"sharings": {"thirdparty": [1, 2, 3]}}, "name": "My Company SARL", "currency_code": "EUR"}
	 * @return	int
	 */
	public function put($id, $request_data = null)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
		require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
		$this->_checkSuperAdmin();
		if (!DolibarrApiAccess::$user->hasRight('multicompany', 'write')) {
			throw new RestException(401);
		}

		$multicompany = new DaoMulticompany($this->db);
		// Only label/description/options/existence are used below - the response itself comes
		// from a fresh get() call at the end, which loads constants on its own.
		$result = $multicompany->fetch($id, null, false);
		if (empty($result)) {
			throw new RestException(404, 'entity not found');
		}

		$UPDATE_FIELDS = array('label', 'description');
		$this->db->begin();

		$CONST_FIELDS = array(
			'name' => 'MAIN_INFO_SOCIETE_NOM',
			'address' => 'MAIN_INFO_SOCIETE_ADDRESS',
			'town' => 'MAIN_INFO_SOCIETE_TOWN',
			'zip' => 'MAIN_INFO_SOCIETE_ZIP',
			'currency_code' => 'MAIN_MONNAIE',
			'lang' => 'MAIN_LANG_DEFAULT',
		);

		foreach ($request_data as $field => $value) {
			if ($field === 'options') {
				// Merge (one level deep) instead of replacing: DaoMulticompany::update()
				// re-encodes the whole 'options' JSON column as-is, so blindly assigning the
				// caller's payload would silently wipe every top-level options key it did not
				// include (sharings, referents, ...). A caller that wants to change one
				// sharings sub-key still needs to send the full 'sharings' array back, since
				// this merge is not recursive.
				if (is_array($value)) {
					$multicompany->options = array_merge((array) $multicompany->options, $value);
				}
			} elseif (in_array($field, $UPDATE_FIELDS)) {
				$multicompany->$field = $value;
			} elseif (array_key_exists($field, $CONST_FIELDS)) {
				dolibarr_set_const($this->db, $CONST_FIELDS[$field], $value, 'chaine', 0, '', $id);
			}
		}

		// Special case for country id
		if (isset($request_data['country_id'])) {
			$country_id = (int) $request_data['country_id'];
			$country = getCountry($country_id, 'all');
			$country_code = $country['code'];
			$country_label = $country['label'];
			dolibarr_set_const($this->db, "MAIN_INFO_SOCIETE_COUNTRY", $country_id.':'.$country_code.':'.$country_label, 'chaine', 0, '', $id);
		}

		// If there is no error, update() returns the number of affected rows
		// so if the update is a no op, the return value is zero.
		if ($multicompany->update(0, DolibarrApiAccess::$user) >= 0) {
			$this->db->commit();
			return $this->get($id);
		}
		$this->db->rollback();

		return false;
	}

	/**
	 * Delete entity
	 *
	 * Defaults to a dry run: everything is computed and rolled back, nothing is actually
	 * deleted, so a caller can review the report (row counts per table, whether a documents
	 * directory exists) before repeating the call with $dryrun=0 to perform the real
	 * deletion. Entity 1 (the master entity) can never be deleted. A real (non-dryrun) call
	 * also requires $confirm_label to match the entity's current label exactly.
	 *
	 * @param	int		$id				ID of entity to delete. Ex: 3
	 * @param	int		$dryrun			1 = simulate only, roll back, just return the report (default, safer). 0 = actually delete. Ex: 0
	 * @param	int		$deletedocuments	1 = also delete the entity's DOL_DATA_ROOT/<id> documents directory, 0 = keep it (default, safer)
	 * @param	string	$confirm_label	Required and must match the entity's current label exactly when $dryrun=0
	 * @return	array
	 *
	 * @throws	RestException
	 */
	public function delete($id, $dryrun = 1, $deletedocuments = 0, $confirm_label = '')
	{
		$this->_checkSuperAdmin();
		if (!DolibarrApiAccess::$user->hasRight('multicompany', 'delete')) {
			throw new RestException(401);
		}

		if ((int) $id === 1) {
			throw new RestException(403, 'The master entity (id 1) cannot be deleted');
		}

		// The DaoMulticompany::fetch()/delete() methods use the global variable $user.
		global $user;
		$user = DolibarrApiAccess::$user;

		$multicompany = new DaoMulticompany($this->db);
		// Only label (for the confirm_label check below) and existence are used - not the
		// constants-derived fields.
		$result = $multicompany->fetch($id, null, false);
		if (empty($result)) {
			throw new RestException(404, 'entity not found');
		}

		if (empty($dryrun) && $confirm_label !== $multicompany->label) {
			throw new RestException(400, "'confirm_label' must match the entity's current label exactly to perform a real (non-dryrun) deletion");
		}

		$result = $multicompany->delete($id, true, $deletedocuments, !empty($dryrun));
		if (empty($result['result']) || $result['result'] < 0) {
			throw new RestException(500, 'Error deleting entity: '.$result['error']);
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => !empty($dryrun) ? 'Dry run only, nothing was deleted' : 'Entity deleted',
				'dryrun' => !empty($dryrun),
				'report' => $result['report'],
			)
		);
	}

	/**
	 * Set entities display order
	 *
	 * Redistributes the 'rang' values currently used by exactly the given entities among
	 * them, in the given order - entities not included in the array keep their own rang
	 * unchanged.
	 *
	 * @param	array	$request_data	Request data. Must contain 'entities': ordered array of entity ids. Ex: {"entities": [3, 1, 2]}
	 * @return	array
	 *
	 * @url	PUT	rang
	 *
	 * @throws	RestException
	 */
	public function setEntitiesRang($request_data = null)
	{
		$this->_checkSuperAdmin();
		if (!DolibarrApiAccess::$user->hasRight('multicompany', 'write')) {
			throw new RestException(401);
		}

		if (empty($request_data['entities']) || !is_array($request_data['entities'])) {
			throw new RestException(400, "'entities' field missing, not an array, or empty");
		}

		$multicompany = new DaoMulticompany($this->db);
		$result = $multicompany->setEntitiesRang($request_data['entities']);
		if ($result < 0) {
			throw new RestException(500, 'Error setting entities display order: '.$multicompany->error);
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Display order updated',
			)
		);
	}

	/**
	 * Promote entity to master
	 *
	 * Promote another entity to become the new master entity (rowid 1), swapping identities
	 * with the current master. This is the single most destructive operation this API exposes:
	 * it rewrites the 'entity' column across every table of the whole database schema, with
	 * foreign key checks disabled for the duration, plus the documents directories. Defaults
	 * to a dry run, and a real (non-dryrun) call is refused unless $confirm_label matches the
	 * target entity's current label exactly.
	 *
	 * @param	int		$id				ID of the entity to promote to master (cannot be 1, already the master). Ex: 3
	 * @param	int		$dryrun			1 = simulate only, roll back, just return the report (default, safer). 0 = actually promote. Ex: 0
	 * @param	string	$confirm_label	Required and must match the target entity's current label exactly when $dryrun=0
	 * @return	array
	 *
	 * @url	PUT	{id}/promotetomaster
	 *
	 * @throws	RestException
	 */
	public function promoteToMaster($id, $dryrun = 1, $confirm_label = '')
	{
		$this->_checkSuperAdmin();
		if (!DolibarrApiAccess::$user->hasRight('multicompany', 'write')) {
			throw new RestException(401);
		}
		if (!getDolGlobalInt('MULTICOMPANY_FEATURES_LEVEL')) {
			throw new RestException(403, 'This feature requires MULTICOMPANY_FEATURES_LEVEL to be at least 1');
		}

		if ((int) $id === 1) {
			throw new RestException(403, 'Entity 1 is already the master entity');
		}

		$multicompany = new DaoMulticompany($this->db);
		// Only label (for the confirm_label check below) and existence are used - not the
		// constants-derived fields.
		$result = $multicompany->fetch($id, null, false);
		if (empty($result)) {
			throw new RestException(404, 'entity not found');
		}

		if (empty($dryrun) && $confirm_label !== $multicompany->label) {
			throw new RestException(400, "'confirm_label' must match the entity's current label exactly to perform a real (non-dryrun) promotion");
		}

		$result = $multicompany->promoteToMaster($id, !empty($dryrun));
		if (empty($result['result']) || $result['result'] < 0) {
			throw new RestException(500, 'Error promoting entity to master: '.$result['error']);
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => !empty($dryrun) ? 'Dry run only, nothing was changed' : 'Entity promoted to master',
				'dryrun' => !empty($dryrun),
				'report' => $result['report'],
			)
		);
	}

	/**
	 * Get sharings by element
	 *
	 * List entities a given record is currently shared with (byelement / per-record sharing
	 * granularity). Deliberately not superadmin-only: this reads the sharing state of a
	 * single record, mirroring userCanManageSharingGranularity()'s own access rule.
	 *
	 * @param	string	$element		Element type: thirdparty, contact, product or category. Ex: thirdparty
	 * @param	int		$element_id	ID of the record. Ex: 42
	 * @return	array					List of entity ids the record is shared with. Ex: [2, 3]
	 *
	 * @url	GET	sharings/{element}/{element_id}
	 *
	 * @throws	RestException
	 */
	public function getSharingsByElement($element, $element_id)
	{
		$this->_checkSharingByElementAccess($element);

		global $conf;
		$multicompany = new DaoMulticompany($this->db);
		// checkaccess=true: same eligible-entities computation (getEntity()) used to invert
		// the exclusion list in setSharingsByElement() below, so GET and PUT stay consistent.
		$list = $multicompany->getListOfSharingsByElement($element, (int) $element_id, $conf->entity, true);
		if (!is_array($list)) {
			throw new RestException(500, 'Error retrieving sharings: '.$multicompany->error);
		}

		// The DAO returns results keyed by element_id (bulk-friendly shape) - flatten to a
		// plain list of entity ids since this endpoint always targets a single record.
		return isset($list[(int) $element_id]) ? array_values($list[(int) $element_id]) : array();
	}

	/**
	 * Set sharings by element
	 *
	 * Set the list of entities a given record is shared with. Replaces the record's full
	 * sharing list - pass an empty array to share with none. 'entities' always means
	 * "shared with", regardless of whether MULTICOMPANY_<ELEMENT>_SHARE_ALL_BY_DEFAULT is
	 * active for this element (in that mode the underlying table actually stores an exclusion
	 * list - this endpoint inverts it automatically).
	 *
	 * @param	string	$element		Element type: thirdparty, contact, product or category. Ex: thirdparty
	 * @param	int		$element_id	ID of the record. Ex: 42
	 * @param	array	$request_data	Request data. Must contain 'entities': array of entity ids to share the record with. Ex: {"entities": [2, 3, 5]}
	 * @return	array
	 *
	 * @url	PUT	sharings/{element}/{element_id}
	 *
	 * @throws	RestException
	 */
	public function setSharingsByElement($element, $element_id, $request_data = null)
	{
		$this->_checkSharingByElementAccess($element);

		if (!isset($request_data['entities']) || !is_array($request_data['entities'])) {
			throw new RestException(400, "'entities' field missing or not an array");
		}
		$entities = array_values(array_unique(array_map('intval', $request_data['entities'])));

		// When the element is configured to share everything by default, the underlying
		// storage actually holds an EXCLUSION list. Invert here so callers never have to
		// know about that internal storage detail - same eligible-entities computation
		// (getEntity()) as the read side, so GET and PUT stay consistent with each other.
		if (isSharingAllByDefault($element)) {
			global $conf;
			$newelement = ($element == 'contact' ? 'thirdparty' : $element);
			$eligible = array_map('intval', array_filter(explode(',', getEntity($newelement)), 'strlen'));

			// Templates are never real sharing partners
			$allentities = new DaoMulticompany($this->db);
			$allentities->getEntities(false, array(), true);
			$templateids = array();
			foreach ($allentities->entities as $otherentity) {
				if ($otherentity->visible == 2) {
					$templateids[] = (int) $otherentity->id;
				}
			}
			$eligible = array_diff($eligible, $templateids);

			$entities = array_values(array_diff($eligible, $entities));
		}

		$multicompany = new DaoMulticompany($this->db);
		$result = $multicompany->setSharingsByElement($element, (int) $element_id, $entities);
		if ($result < 0) {
			throw new RestException(500, 'Error setting sharings: '.$multicompany->error);
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'Sharings updated',
			)
		);
	}

	/**
	 * Check that byelement sharing is enabled (globally and for this element type) and that
	 * the caller is allowed to manage it for that element.
	 *
	 * @param	string	$element	Element type
	 * @return	void
	 *
	 * @throws	RestException
	 */
	private function _checkSharingByElementAccess($element)
	{
		if (!in_array($element, array('thirdparty', 'contact', 'product', 'category'))) {
			throw new RestException(400, "Unsupported element '".$element."'");
		}
		if (!getDolGlobalInt('MULTICOMPANY_SHARING_BYELEMENT_ENABLED')) {
			throw new RestException(403, 'Sharing by element is not enabled on this instance');
		}
		if (!getDolGlobalInt('MULTICOMPANY_'.strtoupper($element).'_SHARING_BYELEMENT_ENABLED')) {
			throw new RestException(403, "Sharing by element is not enabled for '".$element."'");
		}

		// userCanManageSharingGranularity() uses the global variable $user.
		global $user;
		$user = DolibarrApiAccess::$user;

		if (!userCanManageSharingGranularity($element)) {
			throw new RestException(401);
		}
	}

	/**
	 * Restrict access to the superadmin account (admin user of the master entity, entity 0).
	 *
	 * The module's own rights (5001-5003) are documented as "For superadmin users", and
	 * every other entry point that manages entities enforces this exact same check.
	 * hasRight() alone is not enough: it only reflects whether the right was ticked in the
	 * permission UI, and nothing stops that right from being granted to a non-superadmin,
	 * entity-scoped user - who could otherwise read or modify every entity in the install
	 * through this API, not just their own.
	 *
	 * @return	void
	 *
	 * @throws	RestException
	 */
	private function _checkSuperAdmin()
	{
		if (empty(DolibarrApiAccess::$user->admin) || !empty(DolibarrApiAccess::$user->entity)) {
			throw new RestException(403, 'Access reserved to superadmin users');
		}
	}

	/**
	 * Validate fields before creating an object
	 *
	 * @param	array|null	$data	Data to validate
	 * @return	array
	 *
	 * @throws	RestException
	 */
	private function _validate($data)
	{
		$multicompany = array();
		$fields = array('label', 'active', 'visible');

		foreach ($fields as $field) {
			if (!isset($data[$field])) {
				throw new RestException(400, "$field field missing");
			}
			$multicompany[$field] = $data[$field];
		}

		return $multicompany;
	}

	/**
	 * Clean sensible object datas
	 *
	 * @param	object	$object	Object to clean
	 * @return	array			Array of cleaned object properties
	 */
	protected function _cleanObjectDatas($object)
	{
		$object = parent::_cleanObjectDatas($object);

		// Remove constants derived properties
		foreach ($object as $key => $value) {
			if (preg_match('/^MAIN_/', $key)) {
				unset($object->$key);
			}
		}

		unset($object->language);
		unset($object->fk_tables);
		unset($object->import_key);
		unset($object->linkedObjectsIds);
		unset($object->context);
		unset($object->canvas);
		unset($object->fk_project);
		unset($object->contact);
		unset($object->contact_id);
		unset($object->thirdparty);
		unset($object->user);
		unset($object->origin);
		unset($object->origin_id);
		unset($object->ref_ext);
		unset($object->barcode_type);
		unset($object->barcode_type_code);
		unset($object->barcode_type_label);
		unset($object->barcode_type_coder);
		unset($object->mode_reglement_id);
		unset($object->cond_reglement_id);
		unset($object->cond_reglement);
		unset($object->fk_delivery_address);
		unset($object->shipping_method_id);
		unset($object->modelpdf);
		unset($object->fk_account);
		unset($object->note_public);
		unset($object->note_private);
		unset($object->fk_incoterms);
		unset($object->libelle_incoterms);
		unset($object->location_incoterms);
		unset($object->name);
		unset($object->lastname);
		unset($object->firstname);
		unset($object->civility_id);
		unset($object->total_ht);
		unset($object->total_tva);
		unset($object->total_localtax1);
		unset($object->total_localtax2);
		unset($object->total_ttc);
		unset($object->ref);
		unset($object->statut);
		unset($object->note);
		unset($object->demand_reason_id);
		unset($object->transport_mode_id);
		unset($object->shipping_method);
		unset($object->fk_multicurrency);
		unset($object->multicurrency_code);
		unset($object->multicurrency_tx);
		unset($object->multicurrency_total_ht);
		unset($object->multicurrency_total_tva);
		unset($object->multicurrency_total_ttc);
		unset($object->multicurrency_total_localtax1);
		unset($object->multicurrency_total_localtax2);
		unset($object->last_main_doc);
		unset($object->lines);
		unset($object->actiontypecode);
		unset($object->specimen);
		unset($object->totalpaid);
		unset($object->product);
		unset($object->cond_reglement_supplier_id);
		unset($object->deposit_percent);
		unset($object->retained_warranty_fk_cond_reglement);
		unset($object->warehouse_id);

		return $object;
	}
}
