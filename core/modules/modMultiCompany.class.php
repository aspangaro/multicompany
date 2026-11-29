<?php
/* Copyright (C) 2009-2025	Regis Houssin			<regis.houssin@inodbox.com>
 * Copyright (C) 2011		Herve Prot			<herve.prot@symeos.com>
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
 * \defgroup   multicompany     Module multicompany
 * \brief      Descriptor file for module multicompany
 * \file       /multicompany/core/modules/modMultiCompany.class.php
 * \ingroup    multicompany
 * \brief      Description and activation file for module MultiCompany
 */
include_once DOL_DOCUMENT_ROOT . '/core/modules/DolibarrModules.class.php';

/**
 * \class      modMultiCompany
 * \brief      Description and activation class for module MultiCompany
 */
class modMultiCompany extends DolibarrModules
{
	/**
	 * Constructor.
	 *
	 * @param	DoliDB		$db			Database handler
	 */
	public function __construct($db)
	{
		global $langs;

		$this->db = $db;

		// Id for module (must be unique).
		// Use here a free id (See in Home -> System information -> Dolibarr for list of used modules id).
		$this->numero = 500000;
		// Key text used to identify module (for permissions, menus, etc...)
		$this->rights_class = 'multicompany';

		// Family can be 'crm','financial','hr','projects','products','ecm','technic','other'
		// It is used to group modules in module setup page
		$this->family = "base";
		// Gives the possibility to the module, to provide his own family info and position of this family.
		$this->familyinfo = array(
			'multicompany' => array(
				'position' => '001',
				'label' => "MultiCompany Community"
			)
		);
		// Module position in the family
		$this->module_position = 1;
		// Module label (no space allowed), used if translation string 'ModuleXXXName' not found (where XXX is value of numeric property 'numero' of module)
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		// Module description, used if translation string 'ModuleXXXDesc' not found (where XXX is value of numeric property 'numero' of module)
		$this->description = "Multi-Company Management";
		$this->editor_name = 'MultiCompany Community';
		$this->editor_url = 'https://github.com/aspangaro/multicompany';
		// Can be enabled / disabled only in the main company with superadmin account
		$this->core_enabled = 1;
		// Possible values for version are: 'development', 'experimental', 'dolibarr' or version
		$this->version = '1.0.0';
		// Key used in llx_const table to save module status enabled/disabled (where MYMODULE is value of property name of module in uppercase)
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		// Name of png file (without png) used for this module.
		// Png file must be in theme/yourtheme/img directory under name object_pictovalue.png.
		$this->picto = 'fa-globe';

		// Data directories to create when module is enabled.
		$this->dirs = array();

		// Config pages. Put here list of php page names stored in admin directory used to setup module.
		$this->config_page_url = array("multicompany.php@multicompany");

		// Defined all module parts (triggers, login, substitutions, menus, css, etc...)
		$this->module_parts = array(
			'login' => array(
				'data' => 1,
				'entity' => '0'
			),
			'triggers' => array(
				'data' => 1,
				'entity' => '0'
			),
			'hooks' => array(
				'data' => array(
					'login',
					'main',
					'mainloginpage',
					'passwordforgottenpage',
					'admincompany',
					'usercard',
					'userperms',
					'userlist',
					'groupcard',
					'groupperms',
					'thirdpartycard',
					'thirdpartylist',
					'contactcard',
					'contactlist',
					'dictionaryadmin',
					'productcard',
					'productservicelist',
					'categorycard',
					'propalcard',
					'propallist',
					'ordercard',
					'orderlist',
					'invoicecard',
					'invoicelist',
					'projectcard',
					'projectlist'
				),
				'entity' => '0'
			),
			'css' => array(
				'data' => '/multicompany/css/multicompany.css.php',
				'entity' => '0'
			)
		);

		// Dependencies
		$this->depends = array();		// List of modules id that must be enabled if this module is enabled
		$this->requiredby = array();	// List of modules id to disable if this one is disabled
		$this->phpmin = array(7, 4);		// Minimum version of PHP required by module
		$this->need_dolibarr_version = array(20, 0);	// Minimum version of Dolibarr required by module
		$this->langfiles = array("multicompany@multicompany");

		// Constants
		// List of particular constants to add when module is enabled (key, 'chaine', value, desc, visible, 'current' or 'allentities', deleteonunactive)
		$this->const = array(
			1 => array('MULTICOMPANY_MAIN_REWRITE', 'chaine', '0', 'Rewrite the html header to include a different css per entity', 0, 'multicompany', 0),
			2 => array('MULTICOMPANY_MAIN_VERSION', 'chaine', $this->version, '', 0, 'multicompany', 1),
			3 => array('MULTICOMPANY_TRANSVERSE_MODE', 'chaine', '0', 'Users managed in the main entity (entity 0) and shared with other entities', 1, 'multicompany', 1),
			4 => array('MULTICOMPANY_SHARINGS_ENABLED', 'chaine', '1', 'Enable the cross-entity sharing of elements', 1, 'multicompany', 1),
			5 => array('MULTICOMPANY_TEMPLATE_MANAGEMENT', 'chaine', '0', 'Enable the creation of entities and users from templates', 1, 'multicompany', 1),
			6 => array('MULTICOMPANY_FEATURES_LEVEL', 'chaine', '0', 'Level of features to show: 0=stable only (default), 1=stable+experimental', 1, 'multicompany', 1),
			7 => array('MULTICOMPANY_SHARING_BYELEMENT_ENABLED', 'chaine', '0', 'Enable the fine-grained sharing of elements by record (thirdparty, contact, product, category)', 1, 'multicompany', 1),
			8 => array('MULTICOMPANY_THIRDPARTY_SHARING_ENABLED', 'chaine', '0', 'Enable the sharing of third parties between entities', 1, 'multicompany', 1),
			9 => array('MULTICOMPANY_CONTACT_SHARING_ENABLED', 'chaine', '0', 'Enable the sharing of contacts between entities', 1, 'multicompany', 1),
			10 => array('MULTICOMPANY_PRODUCT_SHARING_ENABLED', 'chaine', '0', 'Enable the sharing of products/services between entities', 1, 'multicompany', 1),
			11 => array('MULTICOMPANY_CATEGORY_SHARING_ENABLED', 'chaine', '0', 'Enable the sharing of categories between entities', 1, 'multicompany', 1),
			12 => array('MULTICOMPANY_PROPOSAL_SHARING_ENABLED', 'chaine', '0', 'Enable the sharing of customer proposals between entities', 1, 'multicompany', 1),
			13 => array('MULTICOMPANY_ORDER_SHARING_ENABLED', 'chaine', '0', 'Enable the sharing of customer orders between entities', 1, 'multicompany', 1),
			14 => array('MULTICOMPANY_INVOICE_SHARING_ENABLED', 'chaine', '0', 'Enable the sharing of customer invoices between entities', 1, 'multicompany', 1),
			15 => array('MULTICOMPANY_THIRDPARTY_SHARING_BYELEMENT_ENABLED', 'chaine', '0', 'Enable the fine-grained sharing of third parties', 1, 'multicompany', 1),
			16 => array('MULTICOMPANY_CONTACT_SHARING_BYELEMENT_ENABLED', 'chaine', '0', 'Enable the fine-grained sharing of contacts', 1, 'multicompany', 1),
			17 => array('MULTICOMPANY_PRODUCT_SHARING_BYELEMENT_ENABLED', 'chaine', '0', 'Enable the fine-grained sharing of products/services', 1, 'multicompany', 1),
			18 => array('MULTICOMPANY_CATEGORY_SHARING_BYELEMENT_ENABLED', 'chaine', '0', 'Enable the fine-grained sharing of categories', 1, 'multicompany', 1),
			19 => array('MULTICOMPANY_EXTERNAL_MODULES_SHARING', 'chaine', '', 'External modules elements to include in the sharing feature (serialized array)', 0, 'multicompany', 0),
			20 => array('MULTICOMPANY_MEMCACHED_ENABLED', 'chaine', '0', 'Enable the Memcached cache engine for entity objects and constants', 0, 'multicompany', 0),
			21 => array('MULTICOMPANY_MEMCACHED_SERVER', 'chaine', '127.0.0.1:11211', 'Memcached server address (host:port)', 0, 'multicompany', 0),
			22 => array('MULTICOMPANY_REDIS_ENABLED', 'chaine', '0', 'Enable the Redis cache engine for entity objects and constants', 0, 'multicompany', 0),
			23 => array('MULTICOMPANY_REDIS_SERVER', 'chaine', '127.0.0.1:6379', 'Redis server address (host:port)', 0, 'multicompany', 0),
			24 => array('MULTICOMPANY_REDIS_PASSWORD', 'chaine', '', 'Redis server password (empty for none)', 0, 'multicompany', 0),
			25 => array('MULTICOMPANY_LDAP_AUTH_USE_ENTITY_CONFIG', 'chaine', '0', 'LDAP authentication (mode ldapmc) uses the target entity own LDAP configuration, with fallback to the global conf.php parameters', 1, 'multicompany', 0)
		);

		// Boxes
		$this->boxes = array();		// List of boxes
		$r = 0;

		// Permissions
		$this->rights = array();
		$r = 0;

		$r++;
		$this->rights[$r][self::KEY_ID] = 5001;
		$this->rights[$r][self::KEY_LABEL] = 'Read entities (For superadmin users)';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'read';

		$r++;
		$this->rights[$r][self::KEY_ID] = 5002;
		$this->rights[$r][self::KEY_LABEL] = 'Create/modify entities (For superadmin users)';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'write';

		$r++;
		$this->rights[$r][self::KEY_ID] = 5003;
		$this->rights[$r][self::KEY_LABEL] = 'Delete entities (For superadmin users)';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'delete';

		$r++;
		$this->rights[$r][self::KEY_ID] = 5004;
		$this->rights[$r][self::KEY_LABEL] = 'Manage sharing granularity of shared elements (thirdparties, contacts, products/services, categories)';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'managesharing';

		// Thirdparty sharing (501x)
		$r++;
		$this->rights[$r][self::KEY_ID] = 5011;
		$this->rights[$r][self::KEY_LABEL] = 'Read shared third parties';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'thirdparty';
		$this->rights[$r][self::KEY_SECOND_LEVEL] = 'read';

		$r++;
		$this->rights[$r][self::KEY_ID] = 5012;
		$this->rights[$r][self::KEY_LABEL] = 'Create/modify shared third parties';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'thirdparty';
		$this->rights[$r][self::KEY_SECOND_LEVEL] = 'write';

		$r++;
		$this->rights[$r][self::KEY_ID] = 5013;
		$this->rights[$r][self::KEY_LABEL] = 'Delete shared third parties';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'thirdparty';
		$this->rights[$r][self::KEY_SECOND_LEVEL] = 'delete';

		// Contact sharing (502x)
		$r++;
		$this->rights[$r][self::KEY_ID] = 5021;
		$this->rights[$r][self::KEY_LABEL] = 'Read shared contacts';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'contact';
		$this->rights[$r][self::KEY_SECOND_LEVEL] = 'read';

		$r++;
		$this->rights[$r][self::KEY_ID] = 5022;
		$this->rights[$r][self::KEY_LABEL] = 'Create/modify shared contacts';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'contact';
		$this->rights[$r][self::KEY_SECOND_LEVEL] = 'write';

		$r++;
		$this->rights[$r][self::KEY_ID] = 5023;
		$this->rights[$r][self::KEY_LABEL] = 'Delete shared contacts';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'contact';
		$this->rights[$r][self::KEY_SECOND_LEVEL] = 'delete';

		// Product/service sharing (503x)
		$r++;
		$this->rights[$r][self::KEY_ID] = 5031;
		$this->rights[$r][self::KEY_LABEL] = 'Read shared products/services';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'product';
		$this->rights[$r][self::KEY_SECOND_LEVEL] = 'read';

		$r++;
		$this->rights[$r][self::KEY_ID] = 5032;
		$this->rights[$r][self::KEY_LABEL] = 'Create/modify shared products/services';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'product';
		$this->rights[$r][self::KEY_SECOND_LEVEL] = 'write';

		$r++;
		$this->rights[$r][self::KEY_ID] = 5033;
		$this->rights[$r][self::KEY_LABEL] = 'Delete shared products/services';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'product';
		$this->rights[$r][self::KEY_SECOND_LEVEL] = 'delete';

		// Category sharing (504x)
		$r++;
		$this->rights[$r][self::KEY_ID] = 5041;
		$this->rights[$r][self::KEY_LABEL] = 'Read shared categories';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'category';
		$this->rights[$r][self::KEY_SECOND_LEVEL] = 'read';

		$r++;
		$this->rights[$r][self::KEY_ID] = 5042;
		$this->rights[$r][self::KEY_LABEL] = 'Create/modify shared categories';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'category';
		$this->rights[$r][self::KEY_SECOND_LEVEL] = 'write';

		$r++;
		$this->rights[$r][self::KEY_ID] = 5043;
		$this->rights[$r][self::KEY_LABEL] = 'Delete shared categories';
		$this->rights[$r][self::KEY_FIRST_LEVEL] = 'category';
		$this->rights[$r][self::KEY_SECOND_LEVEL] = 'delete';

		// Main menu entries
		$this->menu = array();		// List of menus to add
		$r = 0;
	}

	/**
	 *	Function called when module is enabled.
	 *	The init function add constants, boxes, permissions and menus (defined in constructor) into Dolibarr database.
	 *	It also creates data directories.
	 *
	 *  @param	string	$options	Options when enabling module ('', 'newboxdefonly', 'noboxes')
	 *                              'noboxes' = Do not insert boxes
	 *                              'newboxdefonly' = For boxes, insert def of boxes only and not boxes activation
	 *  @return	int					1 if OK, 0 if KO
	 */
	public function init($options = '')
	{
		$sql = array();

		$ret = $this->load_tables();
		if ($ret < 0) {
			return $ret;
		}

		$ret = $this->setFirstEntity();
		if ($ret < 0) {
			return $ret;
		}

		$ret = $this->_init($sql, $options);
		if ($ret <= 0) {
			return $ret;
		}

		$this->restorePermissionsOnOtherEntities();

		return $ret;
	}

	/**
	 *	Function called when module is disabled.
	 *  Remove from database constants, boxes and permissions from Dolibarr database.
	 *  Data directories are not deleted.
	 *
	 *  @param	string	$options	Options when enabling module ('', 'noboxes')
	 *  @return	int					1 if OK, 0 if KO
	 */
	public function remove($options = '')
	{
		$sql = array(
			"DELETE FROM ".MAIN_DB_PREFIX."const WHERE name = ".$this->db->encrypt('MAIN_MODULE_MULTICOMPANY_CSS', 1),
			"DELETE FROM ".MAIN_DB_PREFIX."const WHERE name = ".$this->db->encrypt('MAIN_MODULE_MULTICOMPANY_LOGIN', 1)
		);

		return $this->_remove($sql, $options);
	}

	/**
	 *	Create tables and keys required by module.
	 *	This function is called by this->init.
	 *
	 *	@return	int		<=0 if KO, >0 if OK
	 */
	private function load_tables()
	{
		return $this->_load_tables('/multicompany/sql/');
	}

	/**
	 *	Set the first (master) entity if the entity table is still empty.
	 *
	 *	@return	int
	 */
	private function setFirstEntity()
	{
		global $user, $langs;

		$langs->load('multicompany@multicompany');

		$num = 0;

		$sql = 'SELECT rowid FROM '.MAIN_DB_PREFIX.'entity';
		$resql = $this->db->query($sql);
		if ($resql) {
			$num = $this->db->num_rows($resql);
			$this->db->free($resql);
		} else {
			$this->error = $this->db->lasterror();
			return -2;
		}

		if ($num == 0) {
			$this->db->begin();

			$now = dol_now();
			$label = $langs->trans("MasterEntity");
			$description = $langs->trans("MasterEntityDesc");

			$sql = "INSERT INTO ".MAIN_DB_PREFIX."entity (";
			$sql .= "rowid";
			$sql .= ", label";
			$sql .= ", description";
			$sql .= ", datec";
			$sql .= ", fk_user_creat";
			$sql .= ") VALUES (";
			$sql .= 1;
			$sql .= ", '".$this->db->escape($label)."'";
			$sql .= ", '".$this->db->escape($description)."'";
			$sql .= ", '".$this->db->idate($now)."'";
			$sql .= ", ".((int) $user->id);
			$sql .= ")";

			if ($this->db->query($sql)) {
				$this->db->commit();
				return 1;
			} else {
				$this->error = $this->db->lasterror();
				$this->db->rollback();
				return -1;
			}
		}

		return 0;
	}

	/**
	 *	Recreate this module's llx_rights_def rows on every other entity, not just the
	 *	current one - core's own DolibarrModules::_init() only ever calls
	 *	insert_permissions(1, null, 1), which defaults to $conf->entity alone.
	 *
	 *	With core_enabled = 1, delete_permissions() (run on deactivation) removes this
	 *	module's llx_rights_def rows for every entity at once, but reactivating only
	 *	restores them for the entity the (de)activation was run from. Without this
	 *	repair, the other entities' users silently lose every multicompany right until
	 *	an admin opens a user's Permissions tab in that specific entity.
	 *
	 *	@return	int		1 if OK, 0 if KO
	 */
	private function restorePermissionsOnOtherEntities()
	{
		global $conf;

		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."entity WHERE rowid <> ".((int) $conf->entity);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return 0;
		}

		$err = 0;
		while ($obj = $this->db->fetch_object($resql)) {
			// reinitadminperms=0: only backfill the permission catalog itself, don't touch
			// which admins already have what granted on this other entity.
			$err += $this->insert_permissions(0, $obj->rowid, 1);
		}
		$this->db->free($resql);

		return $err ? 0 : 1;
	}
}
