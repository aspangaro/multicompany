<?php
/* Copyright (C) 2009-2025	Regis Houssin			<regis.houssin@inodbox.com>
 * Copyright (C) 2011		Herve Prot			<herve.prot@symeos.com>
 * Copyright (C) 2014		Philippe Grand			<philippe.grand@atoo-net.com>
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

/**
 *	\file		/multicompany/class/actions_multicompany.class.php
 *	\ingroup	multicompany
 *	\brief		File Class multicompany
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
dol_include_once('/multicompany/class/dao_multicompany.class.php');
dol_include_once('/multicompany/lib/multicompany.lib.php');

/**
 *	Class Actions of the module multicompany
 *
 *	Dolibarr core instantiates this class as the global $mc object (see
 *	core/class/conf.class.php: "$mc = new ActionsMulticompany($db)") and delegates
 *	to it every entity scoping decision (getEntity(), switchEntity(), ...), so its
 *	public method signatures are part of the core contract and must not change.
 */
#[\AllowDynamicProperties]
class ActionsMulticompany
{
	/**
	 * @var DoliDB		Database handler
	 */
	public $db;

	/**
	 * @var DaoMulticompany	Inner dao object
	 */
	public $dao;

	public $error;
	public $errors = array();

	/**
	 * @var int		Id of the current entity
	 */
	public $id;

	/**
	 * @var string	Label of the current entity
	 */
	public $label;

	public $description;
	public $url;

	/**
	 * @var int|array	Visible flag of the current entity (2 = template)
	 */
	public $visible;

	/**
	 * @var int|array	Active flag of the current entity
	 */
	public $active;

	/**
	 * @var int		Display order of the current entity
	 */
	public $rang;

	/**
	 * @var array	Options of the current entity (sharings, referents, ...)
	 */
	public $options = array();

	/**
	 * @var array	Entity ids owning records of each element that are shared with the
	 *				current entity: element => array of owner entity ids
	 */
	public $sharings = array();

	/**
	 * @var bool	True when users are managed on the master entity (entity 0)
	 */
	public $transverse_mode = false;

	/**
	 * @var array	Elements stored with entity 0 in transverse mode
	 */
	public $addzero = array();

	/**
	 * @var array	Element types that can be shared, with their configuration
	 */
	public $sharingelements = array();

	/**
	 * @var string	Return of hooks (printed content)
	 */
	public $resprints;

	/**
	 * @var array	Results of hooks
	 */
	public $results = array();

	/**
	 *	Constructor
	 *
	 *	@param	DoliDB		$db			Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
		$this->dao = new DaoMulticompany($db);

		// Elements stored with entity 0 when the transverse mode is enabled
		$this->addzero = array(
			'user',
			'usergroup',
			'cronjob',
			'c_email_templates',
			'email_template',
			'default_values',
			'overwrite_trans'
		);

		// Shareable elements and their configuration
		$this->sharingelements = array(
			'thirdparty' => array(
				'type' => 'element',
				'icon' => 'building',
				'constname' => 'MULTICOMPANY_THIRDPARTY_SHARING_ENABLED',
				'enable' => 'isModEnabled("societe")'
			),
			'contact' => array(
				'type' => 'element',
				'icon' => 'address-card',
				'constname' => 'MULTICOMPANY_CONTACT_SHARING_ENABLED',
				'enable' => 'isModEnabled("societe")'
			),
			'product' => array(
				'type' => 'element',
				'icon' => 'cube',
				'constname' => 'MULTICOMPANY_PRODUCT_SHARING_ENABLED',
				'enable' => '(isModEnabled("product") || isModEnabled("service"))'
			),
			'category' => array(
				'type' => 'element',
				'icon' => 'paperclip',
				'constname' => 'MULTICOMPANY_CATEGORY_SHARING_ENABLED',
				'enable' => 'isModEnabled("categorie")'
			),
			'proposal' => array(
				'type' => 'object',
				'icon' => 'file-signature',
				'constname' => 'MULTICOMPANY_PROPOSAL_SHARING_ENABLED',
				'enable' => 'isModEnabled("propal")',
				'mandatory' => 'thirdparty'
			),
			'order' => array(
				'type' => 'object',
				'icon' => 'file-invoice',
				'constname' => 'MULTICOMPANY_ORDER_SHARING_ENABLED',
				'enable' => 'isModEnabled("commande")',
				'mandatory' => 'thirdparty'
			),
			'invoice' => array(
				'type' => 'object',
				'icon' => 'file-invoice-dollar',
				'constname' => 'MULTICOMPANY_INVOICE_SHARING_ENABLED',
				'enable' => 'isModEnabled("facture")',
				'mandatory' => 'thirdparty'
			)
		);
	}

	/**
	 * Load the current entity configuration. Called by the Dolibarr core (Conf class)
	 * on every page load, once the module is enabled.
	 *
	 *	@param	Conf		$conf		Conf object
	 *	@return	void
	 */
	public function setValues($conf)
	{
		global $mc;

		$this->transverse_mode = (bool) getDolGlobalInt('MULTICOMPANY_TRANSVERSE_MODE');

		if (!empty($conf->entity)) {
			$this->id = $conf->entity;

			$ret = $this->dao->fetch($conf->entity, null, false);
			if ($ret > 0) {
				$this->label			= $this->dao->label;
				$this->description		= $this->dao->description;
				$this->url				= $this->dao->url;
				$this->options			= $this->dao->options;
				$this->visible			= $this->dao->visible;
				$this->active			= $this->dao->active;
				$this->rang				= $this->dao->rang;
			}

			$this->sharings = $this->getSharingList();
		}
	}

	/**
	 * Build the list of owner entity ids sharing each element with the current entity:
	 * an entity O shares its element E records with the current entity when the current
	 * entity id appears in O's options['sharings'][E].
	 *
	 * @return	array	element => array of owner entity ids
	 */
	private function getSharingList()
	{
		$list = array();

		if (!getDolGlobalInt('MULTICOMPANY_SHARINGS_ENABLED')) {
			return $list;
		}

		$ret = $this->dao->getEntities(true, array(), false);
		if ($ret < 0) {
			return $list;
		}

		foreach ($this->dao->entities as $entity) {
			if (empty($entity->options['sharings']) || !is_array($entity->options['sharings'])) {
				continue;
			}
			foreach ($entity->options['sharings'] as $element => $sharelist) {
				if (!is_array($sharelist)) {
					continue;
				}
				foreach ($sharelist as $entityid) {
					if ((int) $entityid === (int) $this->id) {
						if (!isset($list[$element])) {
							$list[$element] = array();
						}
						$list[$element][] = (int) $entity->id;
					}
				}
			}
		}

		return $list;
	}

	/**
	 * Return the entity filter string for an element (what Dolibarr core puts in the
	 * "entity IN (...)" of most of its SQL queries). Called by the core getEntity()
	 * function on every entity scoped query, so it must be fast.
	 *
	 * @param	string		$element		Table or element name (societe, product, propal, user, ...)
	 * @param	int|string	$shared			1 (default) to apply the sharing configuration, 0 to ignore it
	 * @param	mixed		$currentobject	When a record is being loaded, the object being fetched
	 *										(fine-grained sharing by element is applied to it)
	 * @return	string						Comma separated list of entity ids, without the "IN" nor
	 *										the parenthesis
	 */
	public function getEntity($element, $shared = 1, $currentobject = null)
	{
		global $conf;

		$out = '';

		// Users are stored in entity 0 in transverse mode
		if ($this->transverse_mode && in_array($element, $this->addzero)) {
			$out .= '0,';
		}

		// Customizable dictionaries: when a mode is configured for this dictionary,
		// it overrides the entity scoping entirely
		if (mcIsCustomDict($element)) {
			$dictmode = mcGetDictMode($element);
			if ($dictmode !== null && (int) $conf->entity > 1) {
				if ($dictmode == 1) {
					return (string) ((int) $conf->entity);
				} elseif ($dictmode == 2) {
					return '1,'.((int) $conf->entity);
				} else {
					return '1';
				}
			}
		}

		$out .= (int) $conf->entity;

		$sharekey = $this->getSharingElementKey($element);
		if ($sharekey === null) {
			return $out;
		}

		if (empty($shared) || (int) $conf->entity === 1) {
			return $out;
		}

		if (!getDolGlobalInt('MULTICOMPANY_SHARINGS_ENABLED')) {
			return $out;
		}

		// Coarse sharing: the current entity sees the records of every owner entity
		// that shares this element with it
		if (!empty($this->sharings[$sharekey])) {
			$out .= ','.implode(',', array_unique(array_map('intval', $this->sharings[$sharekey])));
		}

		return $out;
	}

	/**
	 * Return the sharing element key of a table or element name, or null when the
	 * element can not be shared
	 *
	 * @param	string	$element	Table or element name
	 * @return	string|null
	 */
	public function getSharingElementKey($element)
	{
		// Map the table / element names used by the Dolibarr core to the sharing
		// element keys of this module
		$mapping = array(
			'societe'			=> 'thirdparty',
			'thirdparty'		=> 'thirdparty',
			'company'			=> 'thirdparty',
			'socpeople'			=> 'contact',
			'contact'			=> 'contact',
			'product'			=> 'product',
			'service'			=> 'product',
			'productprice'		=> 'product',
			'categorie'			=> 'category',
			'category'			=> 'category',
			'propal'			=> 'proposal',
			'proposal'			=> 'proposal',
			'commande'			=> 'order',
			'order'				=> 'order',
			'facture'			=> 'invoice',
			'invoice'			=> 'invoice',
			'facturerec'		=> 'invoice',
			'user'				=> 'user',
			'usergroup'			=> 'usergroup'
		);

		if (!isset($mapping[$element])) {
			return null;
		}

		if (!isset($this->sharingelements[$mapping[$element]])) {
			return null;
		}

		return $mapping[$element];
	}

	/**
	 * Load the properties of an entity (id, label, description, url, visible, active,
	 * rang, options) into this object
	 *
	 * @param	int		$entity		Entity id
	 * @return	void
	 */
	public function getInfo($entity)
	{
		$ret = $this->dao->fetch($entity, null, false);
		if ($ret > 0) {
			$this->id			= $this->dao->id;
			$this->label		= $this->dao->label;
			$this->description	= $this->dao->description;
			$this->url			= $this->dao->url;
			$this->options		= $this->dao->options;
			$this->visible		= $this->dao->visible;
			$this->active		= $this->dao->active;
			$this->rang			= $this->dao->rang;
		}
	}

	/**
	 * Get the list of entities as an array id => label. Called by the core entity switch
	 * page (core/multicompany_page.php) with getEntitiesList(true, false, true).
	 *
	 * @param	bool	$includetemplates	Also include template entities (visible = 2)
	 * @param	bool	$activeonly			Restrict to active entities
	 * @param	bool	$sort				Sort by display order (rang) - ignored, always sorted
	 * @return	array						Array id => label
	 */
	public function getEntitiesList($includetemplates = false, $activeonly = true, $sort = true)
	{
		return $this->dao->getEntitiesList($includetemplates, $activeonly);
	}

	/**
	 * Check if a user can access an entity. Called by the core login process in
	 * transverse mode (core/login/functions_dolibarr.php) and by the core entity
	 * switch page.
	 *
	 * @param	int		$id				User rowid
	 * @param	string	$entitytotest	Entity id to test access to
	 * @return	int						1 if OK, -1 if KO
	 */
	public function checkRight($id, $entitytotest)
	{
		$id = (int) $id;
		$entitytotest = (int) $entitytotest;

		$sql = "SELECT admin, entity FROM ".MAIN_DB_PREFIX."user";
		$sql .= " WHERE rowid = ".$id;
		$resql = $this->db->query($sql);
		if (!$resql) {
			return -1;
		}

		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);
		if (empty($obj)) {
			return -1;
		}

		// Superadmin (admin user of the master entity) can access every entity
		if (!empty($obj->admin) && (int) $obj->entity === 0) {
			return 1;
		}

		// A user stored in the entity can access it
		if ((int) $obj->entity === $entitytotest) {
			return 1;
		}

		// In transverse mode, users are stored in entity 0: access to an entity is
		// granted when the user has at least one right defined in that entity
		if ($this->transverse_mode) {
			$sql = "SELECT COUNT(ur.rowid) as nb";
			$sql .= " FROM ".MAIN_DB_PREFIX."user_rights as ur";
			$sql .= " INNER JOIN ".MAIN_DB_PREFIX."rights_def as r ON ur.fk_id = r.id";
			$sql .= " WHERE ur.fk_user = ".$id;
			$sql .= " AND r.entity = ".$entitytotest;
			$resql = $this->db->query($sql);
			if ($resql) {
				$objcount = $this->db->fetch_object($resql);
				$this->db->free($resql);
				if ($objcount && $objcount->nb > 0) {
					return 1;
				}
			}
		}

		return -1;
	}

	/**
	 * Switch the current session to another entity. Called by the core entity switch
	 * page (core/multicompany_page.php, action=switchentity).
	 *
	 * @param	int		$entityid	Entity id to switch to
	 * @return	int					1 if OK, -1 if KO
	 */
	public function switchEntity($entityid)
	{
		global $user;

		$entityid = (int) $entityid;

		if (empty($entityid)) {
			return -1;
		}

		// The target entity must exist and be active
		$sql = "SELECT rowid, active, visible FROM ".MAIN_DB_PREFIX."entity";
		$sql .= " WHERE rowid = ".$entityid;
		$resql = $this->db->query($sql);
		if (!$resql) {
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);
		if (empty($obj) || empty($obj->active) || (int) $obj->visible === 2) {
			return -1;
		}

		// A non superadmin user can only switch to an entity he has access to
		if (!empty($user->admin) && empty($user->entity)) {
			// Superadmin can switch everywhere
		} elseif (getDolGlobalInt('MULTICOMPANY_TRANSVERSE_MODE')) {
			if ($this->checkRight($user->id, (string) $entityid) < 0) {
				return -1;
			}
		} elseif ((int) $user->entity !== $entityid) {
			// Outside transverse mode, a user is bound to his own entity: the entity
			// switch page is not reachable then (the core also checks this)
			return -1;
		}

		$_SESSION['dol_entity'] = $entityid;

		// Optional new session after switching, to isolate the entity context
		if (getDolGlobalInt('MULTICOMPANY_OPEN_NEW_SESSION_AFTER_SWITCHING')) {
			$keepuser = isset($_SESSION['dol_login']) ? $_SESSION['dol_login'] : '';
			session_regenerate_id(true);
			if (!empty($keepuser)) {
				$_SESSION['dol_entity'] = $entityid;
			}
		}

		dol_syslog("ActionsMulticompany::switchEntity to entity ".$entityid);

		return 1;
	}

	/**
	 *	Return HTML select list of entities. Used by the login page selector of this
	 *	module (hook mainloginpage).
	 *
	 *	@param	int		$selected	Preselected entity id
	 *	@param	string	$htmlname	Name of HTML select
	 *	@param	string	$moreparam	More param on select
	 *	@return	string				HTML select
	 */
	public function select_entities($selected = '', $htmlname = 'entity', $moreparam = '')
	{
		global $langs;

		$out = '';

		$entities = $this->getEntitiesList(false, true, true);
		if (count($entities) <= 0) {
			return $out;
		}

		$out .= '<select id="'.$htmlname.'" class="flat" name="'.$htmlname.'"'.($moreparam ? ' '.$moreparam : '').'>';
		foreach ($entities as $id => $label) {
			$out .= '<option value="'.((int) $id).'"'.(((string) $selected === (string) $id) ? ' selected="selected"' : '').'>';
			$out .= dol_escape_htmltag($label);
			$out .= '</option>';
		}
		$out .= '</select>';

		return $out;
	}

	/**
	 * Hook called on the login page: add the entity selector when there is more than
	 * one visible entity.
	 *
	 * @param	array	$parameters		Hook parameters
	 * @param	object	$object			Object (not used)
	 * @param	string	$action			Current action
	 * @return	int						0 (hook output is added through $this->resprints)
	 */
	public function mainloginpage($parameters, &$object, &$action = '')
	{
		global $conf, $langs;

		if (!isModEnabled('multicompany')) {
			return 0;
		}
		if (getDolGlobalInt('MULTICOMPANY_TRANSVERSE_MODE')) {
			// In transverse mode the entity selector is not used: access is decided
			// per user right, the user lands on the entity selected at login
			return 0;
		}

		$langs->load('multicompany@multicompany');

		$entities = $this->getEntitiesList(false, true, true);
		if (count($entities) <= 1) {
			return 0;
		}

		$selected = '';
		if (!empty($conf->global->MULTICOMPANY_LAST_ENTITY)) {
			$selected = $conf->global->MULTICOMPANY_LAST_ENTITY;
		}

		$this->resprints .= '<div class="tagtable left centpercent">';
		$this->resprints .= '<div class="login_table_extra_line_title">'.$langs->trans("Entity").'</div>';
		$this->resprints .= '<div class="tagtd login_table_extra_line_content">';
		$this->resprints .= $this->select_entities($selected, 'entity');
		$this->resprints .= '</div></div>';

		return 0;
	}

	/**
	 * Hook called on the object cards (extrafields area): print the fine-grained
	 * "sharing by element" box for the supported elements, when the feature is
	 * enabled and the user is allowed to manage the sharing granularity.
	 *
	 * @param	array	$parameters		Hook parameters
	 * @param	object	$object			The card object
	 * @param	string	$action			Current action
	 * @return	int						0 (hook output is added through $this->resprints)
	 */
	public function formObjectOptions($parameters, &$object, &$action = '')
	{
		global $conf, $langs;

		if (!is_object($object) || empty($object->id) || ($action != '' && $action != 'view' && $action != 'updateedit')) {
			return 0;
		}
		if (!isModEnabled('multicompany') || !getDolGlobalInt('MULTICOMPANY_SHARING_BYELEMENT_ENABLED')) {
			return 0;
		}

		// Map the Dolibarr element name to the sharing element key
		$elementmap = array(
			'societe'		=> 'thirdparty',
			'thirdparty'	=> 'thirdparty',
			'contact'		=> 'contact',
			'socpeople'		=> 'contact',
			'product'		=> 'product',
			'service'		=> 'product',
			'categorie'		=> 'category',
			'category'		=> 'category'
		);
		if (empty($object->element) || !isset($elementmap[$object->element])) {
			return 0;
		}
		$element = $elementmap[$object->element];

		if (!getDolGlobalInt('MULTICOMPANY_'.strtoupper($element).'_SHARING_BYELEMENT_ENABLED')) {
			return 0;
		}
		if (!userCanManageSharingGranularity($element)) {
			return 0;
		}

		$langs->load('multicompany@multicompany');

		// Entities eligible as sharing partners: every other active, non-template entity
		$this->dao->getEntities(true, array(), false);
		$eligible = array();
		foreach ($this->dao->entities as $otherentity) {
			if ((int) $otherentity->id !== (int) $conf->entity && $otherentity->visible != 2) {
				$eligible[(int) $otherentity->id] = $otherentity->label;
			}
		}
		if (empty($eligible)) {
			return 0;
		}

		// Current sharings of this record, with the same eligible-entities computation
		// the read side of the REST API uses (inversion in "share all by default" mode)
		$sharings = $this->dao->getListOfSharingsByElement($element, (int) $object->id, (int) $conf->entity, true);
		$current = (is_array($sharings) && isset($sharings[(int) $object->id]) && is_array($sharings[(int) $object->id])) ? $sharings[(int) $object->id] : array();

		$out = '';
		$out .= '<!-- multicompany sharing by element -->'."\n";
		$out .= '<script type="text/javascript">'."\n";
		$out .= '	$(document).ready(function() {'."\n";
		$out .= '		$("#mcbyelement-save").click(function() {'."\n";
		$out .= '			var entities = [];'."\n";
		$out .= '			$(".mcbyelement-checkbox:checked").each(function() { entities.push($(this).val()); });'."\n";
		$out .= '			$.post(\''.dol_buildpath('/multicompany/core/ajax/functions.php', 1).'\', {'."\n";
		$out .= '				action: "setSharingsByElement",'."\n";
		$out .= '				element: "'.$element.'",'."\n";
		$out .= '				fk_element: '.((int) $object->id).','."\n";
		$out .= '				entities: entities,'."\n";
		$out .= '				token: \''.currentToken().'\''."\n";
		$out .= '			}).always(function() { location.reload(); });'."\n";
		$out .= '		});'."\n";
		$out .= '	});'."\n";
		$out .= '</script>'."\n";

		$out .= '<tr><td class="tdtop">'.$langs->trans("SharedWithEntities").'</td>';
		$out .= '<td colspan="3">';
		foreach ($eligible as $entityid => $entitylabel) {
			$out .= '<label class="multisharing">';
			$out .= '<input type="checkbox" class="flat mcbyelement-checkbox" value="'.((int) $entityid).'"'.(in_array($entityid, array_map('intval', $current)) ? ' checked' : '').'> ';
			$out .= dol_escape_htmltag($entitylabel);
			$out .= '</label> ';
		}
		$out .= ' <input type="button" id="mcbyelement-save" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans("Save")).'">';
		$out .= '</td></tr>'."\n";

		$this->resprints .= $out;

		return 0;
	}

	/**
	 * Hook called on each row of a dictionary list (admin/dict.php). In "master
	 * dictionary extended by this entity" mode (2), the rows owned by the master
	 * entity must stay read-only from here: acting on them would change the master
	 * dictionary for every entity at once. We only collect the row ids; the
	 * printCommonFooter() hook then neutralizes their action buttons.
	 *
	 * @param	array	$parameters		Hook parameters ('fieldlist', 'tabname')
	 * @param	object	$object			Current dictionary row
	 * @param	string	$action			Current action
	 * @return	int						0
	 */
	public function viewDictionaryFieldlist($parameters, &$object, &$action = '')
	{
		global $conf;

		if (!isModEnabled('multicompany') || empty($parameters['tabname']) || !is_object($object) || !isset($object->entity)) {
			return 0;
		}

		$table = str_replace(MAIN_DB_PREFIX, '', $parameters['tabname']);
		if (!mcIsCustomDict($table) || (int) mcGetDictMode($table) !== 2) {
			return 0;
		}

		if ((int) $object->entity !== (int) $conf->entity && !empty($object->rowid)) {
			$this->results[] = (int) $object->rowid;
		}

		return 0;
	}

	/**
	 * Hook called at the bottom of every page: neutralize the action buttons of the
	 * master entity dictionary rows collected by viewDictionaryFieldlist().
	 *
	 * @param	array	$parameters		Hook parameters
	 * @param	object	$object			Current object
	 * @param	string	$action			Current action
	 * @return	int						0
	 */
	public function printCommonFooter($parameters, &$object, &$action = '')
	{
		global $conf;

		if (empty($this->results) || !is_array($this->results) || empty($parameters['context']) || strpos((string) $parameters['context'], 'dictionaryadmin') === false) {
			return 0;
		}

		$foreignids = array_values(array_unique(array_map('intval', $this->results)));

		$this->resprints .= '<script type="text/javascript">'."\n";
		$this->resprints .= '	$(document).ready(function() {'."\n";
		$this->resprints .= '		var foreignids = '.json_encode($foreignids).';'."\n";
		$this->resprints .= '		$.each(foreignids, function(i, rowid) {'."\n";
		$this->resprints .= '			$("a[href*='rowid=" + rowid + "']").each(function() {'."\n";
		$this->resprints .= '				$(this).css({opacity: 0.3, "pointer-events": "none"});'."\n";
		$this->resprints .= '			});'."\n";
		$this->resprints .= '		});'."\n";
		$this->resprints .= '	});'."\n";
		$this->resprints .= '</script>'."\n";

		return 0;
	}
}
