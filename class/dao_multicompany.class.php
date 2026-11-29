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
 *		\file       /multicompany/class/dao_multicompany.class.php
 *		\ingroup    multicompany
 *		\brief      Dao class of the module multicompany
 */
require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';
dol_include_once('/multicompany/lib/multicompany.lib.php');

/**
 *		\class      DaoMulticompany
 *		\brief      Dao class of the module multicompany
 */
#[\AllowDynamicProperties]
class DaoMulticompany extends CommonObject
{
	/**
	 * @var string		Id that identifies the managed object
	 */
	public $element = 'entity';

	/**
	 * @var string		Name of table without prefix where object is stored
	 */
	public $table_element = 'entity';

	public $id;
	public $label;
	public $description;
	public $url;

	public $name;
	public $address;
	public $zip;
	public $town;
	public $state_id;
	public $country_id;
	public $country_code;
	public $country_label;

	public $currency_code;
	public $language_code;

	/**
	 * @var array		Decoded JSON "options" column (sharings, referents, ...)
	 */
	public $options = array();

	/**
	 * @var string		JSON encoded version of the options column
	 */
	public $options_json;

	/**
	 * @var array		Loaded entities (array of stdClass with id, label, description, url, options, visible, active, rang)
	 */
	public $entities = array();

	public $visible;
	public $active;
	public $rang;

	/**
	 * @var array		Tables covered by the "sharing by element" feature, element key => owning table name
	 */
	public static $sharingElementsByTable = array(
		'thirdparty' => 'societe',
		'contact' => 'socpeople',
		'product' => 'product',
		'category' => 'categorie'
	);

	/**
	 * Constructor
	 *
	 * @param	DoliDB		$db			Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;

		$this->picto = 'fa-globe';
	}

	/**
	 * Fetch entity
	 *
	 * @param	int  		$id				Id of entity to load
	 * @param	string|null	$url			If set, load the entity matching this redirect domain instead of $id
	 * @param	bool		$getconstants	When true (default), also load the MAIN_% derived properties
	 *									(name, address, zip, town, state, country, currency, language)
	 * @return	int							1 if OK, <0 if KO
	 */
	public function fetch($id = null, $url = null, $getconstants = true)
	{
		global $user;

		if (empty($url) && !empty($id) && !empty($this->id) && (int) $this->id === (int) $id) {
			return 1;
		}

		// Cache lookup (Memcached / Redis, see lib/multicompany.lib.php)
		if (empty($url) && ($cacherow = getCache('mc_entity_'.((int) $id))) !== false && is_array($cacherow) && !empty($cacherow['id'])) {
			foreach ($cacherow as $key => $value) {
				$this->$key = $value;
			}
			if ($getconstants && is_object($user) && !empty($user->login)) {
				$this->getConstants();
			}
			return 1;
		}

		$sql = "SELECT rowid, label, description, url, options, visible, active, rang";
		$sql .= " FROM ".MAIN_DB_PREFIX."entity";
		if (!empty($url)) {
			$sql .= " WHERE url = '".$this->db->escape($url)."'";
		} else {
			$sql .= " WHERE rowid = ".((int) $id);
		}

		$resql = $this->db->query($sql);
		if (empty($resql)) {
			$this->error = $this->db->lasterror();
			return -3;
		}

		if (!$this->db->num_rows($resql)) {
			$this->db->free($resql);
			return -2;
		}

		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);

		$this->id			= $obj->rowid;
		$this->label		= $obj->label;
		$this->description	= $obj->description;
		$this->url			= $obj->url;
		$this->options		= (!empty($obj->options) ? (json_decode($obj->options, true) ?: array()) : array());
		$this->visible		= $obj->visible;
		$this->active		= $obj->active;
		$this->rang			= $obj->rang;

		$this->fetch_optionals();

		// Cache the entity's own row (constants keep their own cache entry)
		setCache('mc_entity_'.$this->id, array(
			'id'			=> $this->id,
			'label'			=> $this->label,
			'description'	=> $this->description,
			'url'			=> $this->url,
			'options'		=> $this->options,
			'visible'		=> $this->visible,
			'active'		=> $this->active,
			'rang'			=> $this->rang,
			'array_options'	=> $this->array_options
		));

		if ($getconstants && is_object($user) && !empty($user->login)) {
			$this->getConstants();
		}

		return 1;
	}

	/**
	 * Create entity
	 *
	 * @param	User	$user			Object of user that asks creation
	 * @param	int		$call_trigger	false = no, true = yes
	 * @return	int						>= 0 if OK (entity id), < 0 if KO
	 */
	public function create(User $user, $call_trigger = true)
	{
		$error = 0;

		// Clean parameters
		$this->label			= trim($this->label);
		$this->description		= trim($this->description);
		$this->url				= trim($this->url);
		$this->options_json		= json_encode($this->options);

		dol_syslog(get_class($this)."::create ".$this->label);

		$this->db->begin();

		$now = dol_now();

		// New entities go to the end of the display order, not the SQL default of 0
		$nextrang = 1;
		$sqlrang = "SELECT MAX(rang) as maxrang FROM ".MAIN_DB_PREFIX."entity";
		$resqlrang = $this->db->query($sqlrang);
		if ($resqlrang) {
			$objrang = $this->db->fetch_object($resqlrang);
			if ($objrang) {
				$nextrang = ((int) $objrang->maxrang) + 1;
			}
			$this->db->free($resqlrang);
		}

		$sql = "INSERT INTO ".MAIN_DB_PREFIX."entity (";
		$sql .= "label";
		$sql .= ", description";
		$sql .= ", url";
		$sql .= ", datec";
		$sql .= ", fk_user_creat";
		$sql .= ", options";
		$sql .= ", visible";
		$sql .= ", active";
		$sql .= ", rang";
		$sql .= ") VALUES (";
		$sql .= "'".$this->db->escape($this->label)."'";
		$sql .= ", '".$this->db->escape($this->description)."'";
		$sql .= ", ".(!empty($this->url) ? "'".$this->db->escape($this->url)."'" : "null");
		$sql .= ", '".$this->db->idate($now)."'";
		$sql .= ", ".((int) $user->id);
		$sql .= ", '".$this->db->escape($this->options_json)."'";
		$sql .= ", ".(!empty($this->visible) ? (int) $this->visible : 0);
		$sql .= ", ".(!empty($this->active) ? (int) $this->active : 0);
		$sql .= ", ".((int) $nextrang);
		$sql .= ")";

		dol_syslog(get_class($this)."::create sql=".$sql, LOG_DEBUG);
		$resql = $this->db->query($sql);
		if (!empty($resql)) {
			$this->id = $this->db->last_insert_id(MAIN_DB_PREFIX."entity");

			if (!getDolGlobalInt('MAIN_EXTRAFIELDS_DISABLED')) {
				$result = $this->insertExtraFields();
				if ($result < 0) {
					$error++;
				}
			}
		} else {
			$error++;
			$this->error = $this->db->lasterror();
		}

		if (empty($error) && $call_trigger) {
			// Call trigger
			$result = $this->call_trigger('MULTICOMPANY_CREATE', $user);
			if ($result < 0) {
				$error++;
			}
			// End call triggers
		}

		if (empty($error)) {
			$this->db->commit();
			return $this->id;
		} else {
			$this->error .= ($this->error ? ' ' : '').$this->db->lasterror();
			dol_syslog(get_class($this)."::create failed ".$this->error, LOG_ERR);
			$this->db->rollback();
			return -1;
		}
	}

	/**
	 * Update entity
	 *
	 * @param	int		$id				Id of entity (deprecated, use 0 here and call update on a fetched object)
	 * @param	User	$user			User who asks the update
	 * @param	int		$call_trigger	false = no, true = yes
	 * @return	int						<0 if KO, >=0 if OK
	 */
	public function update($id, User $user, $call_trigger = true)
	{
		$error = 0;

		if (empty($id)) {
			$id = $this->id;
		}

		// Clean parameters
		$this->label			= trim($this->label);
		$this->description		= trim($this->description);
		$this->url				= trim($this->url);
		$this->options_json		= json_encode($this->options);

		dol_syslog(get_class($this)."::update id=".$id." label=".$this->label);

		$this->db->begin();

		$sql = "UPDATE ".MAIN_DB_PREFIX."entity SET";
		$sql .= " label = '".$this->db->escape($this->label)."'";
		$sql .= ", description = '".$this->db->escape($this->description)."'";
		$sql .= ", url = ".(!empty($this->url) ? "'".$this->db->escape($this->url)."'" : "null");
		$sql .= ", options = '".$this->db->escape($this->options_json)."'";
		$sql .= " WHERE rowid = ".((int) $id);

		dol_syslog(get_class($this)."::update sql=".$sql, LOG_DEBUG);
		$resql = $this->db->query($sql);
		if (!empty($resql)) {
			if (!getDolGlobalInt('MAIN_EXTRAFIELDS_DISABLED')) {
				$result = $this->insertExtraFields();
				if ($result < 0) {
					$error++;
				}
			}
		} else {
			$error++;
			$this->error = $this->db->lasterror();
		}

		if (empty($error) && $call_trigger) {
			// Call trigger
			$result = $this->call_trigger('MULTICOMPANY_MODIFY', $user);
			if ($result < 0) {
				$error++;
			}
			// End call triggers
		}

		if (empty($error)) {
			$this->db->commit();
			clearCache('mc_entity_'.((int) $id));
			clearCache('mc_constants_'.((int) $id));
			return 1;
		} else {
			$this->error .= ($this->error ? ' ' : '').$this->db->lasterror();
			dol_syslog(get_class($this)."::update failed ".$this->error, LOG_ERR);
			$this->db->rollback();
			return -1;
		}
	}

	/**
	 * Delete entity
	 *
	 * @param	int		$id				Id of entity to delete
	 * @param	int		$call_trigger	false = no, true = yes (ignored when $dryrun is true)
	 * @param	int		$deletedocuments	1 = also delete the entity's DOL_DATA_ROOT/<id> documents directory, 0 = keep it (default)
	 * @param	bool	$dryrun			If true, run everything for real then roll back and report only
	 * @return	array					array('result' => 1|-1, 'error' => string, 'report' => array('counts' => array(table => count), 'directories' => array(), 'warnings' => array()))
	 */
	public function delete($id, $call_trigger = true, $deletedocuments = 0, $dryrun = false)
	{
		global $user;

		$id = (int) $id;
		$error = 0;
		$report = array('counts' => array(), 'directories' => array(), 'warnings' => array());

		if ($id == 1) {
			$this->error = 'The master entity (id 1) can not be deleted';
			return array('result' => -1, 'error' => $this->error, 'report' => $report);
		}

		$this->db->begin();

		if (empty($error) && !empty($call_trigger) && !$dryrun) {
			// Call trigger
			$this->id = $id;
			$result = $this->call_trigger('MULTICOMPANY_DELETE', $user);
			if ($result < 0) {
				$error++;
			}
			// End call triggers
		}

		if (empty($error)) {
			$sql = "DELETE FROM ".MAIN_DB_PREFIX."const";
			$sql .= " WHERE entity = ".$id;
			dol_syslog(get_class($this)."::delete sql=".$sql, LOG_DEBUG);
			$resql = $this->db->query($sql);
			if ($resql) {
				$constcount = (int) $this->db->affected_rows($resql);
				if ($constcount > 0) {
					$report['counts']['const'] = $constcount;
				}

				$tablecounts = array();
				$resultRecords = $this->deleteEntityRecords($id, $tablecounts);
				if ($resultRecords < 0) {
					$error++;
				}
				$report['counts'] = $report['counts'] + $tablecounts;

				$resultCrossSharing = $this->cleanupCrossEntitySharingReferences($id);
				if ($resultCrossSharing < 0) {
					$error++;
				} elseif ($resultCrossSharing > 0) {
					$report['counts']['entity_sharing_references_cleaned'] = $resultCrossSharing;
				}
			} else {
				$error++;
				$this->error = $this->db->lasterror();
				dol_syslog(get_class($this)."::delete error ".$this->error, LOG_ERR);
			}
		}

		// Remove extrafields
		if (empty($error)) {
			$this->id = $id;
			$result = $this->deleteExtraFields();
			if ($result < 0) {
				$error++;
				dol_syslog(get_class($this)."::delete extrafields error ".$this->error, LOG_ERR);
			}
		}

		if (empty($error)) {
			$sql = "DELETE FROM ".MAIN_DB_PREFIX."entity";
			$sql .= " WHERE rowid = ".$id;
			dol_syslog(get_class($this)."::delete sql=".$sql, LOG_DEBUG);
			if (!$this->db->query($sql)) {
				$error++;
				$this->error = $this->db->lasterror();
				dol_syslog(get_class($this)."::delete error ".$this->error, LOG_ERR);
			}
		}

		// Informational only (read-only check): whether this entity has a documents directory
		if (empty($error) && $id > 1 && is_dir(DOL_DATA_ROOT.'/'.$id)) {
			$report['directories'][] = (string) $id;
		}

		if (!empty($error)) {
			dol_syslog(get_class($this)."::delete failed ".$this->error);
			$this->db->rollback();
			return array('result' => -1, 'error' => $this->error, 'report' => $report);
		}

		if ($dryrun) {
			$this->db->rollback();
			return array('result' => 1, 'error' => '', 'report' => $report);
		}

		dol_syslog(get_class($this)."::delete success id=".$id);
		$this->db->commit();
		clearCache('mc_entity_'.((int) $id));
		clearCache('mc_constants_'.((int) $id));

		// Remove the entity's own documents directory (DOL_DATA_ROOT/<entity id>), only if the
		// admin explicitly opted in. Done after the DB transaction is committed: a filesystem
		// delete cannot be rolled back. Entity 1 uses DOL_DATA_ROOT directly and is never
		// concerned (it can not be deleted anyway).
		if (!empty($deletedocuments) && $id > 1) {
			require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
			$entitydir = DOL_DATA_ROOT.'/'.$id;
			if (dol_is_dir($entitydir)) {
				$result = dol_delete_dir_recursive($entitydir);
				if (empty($result)) {
					dol_syslog(get_class($this)."::delete failed to remove documents directory ".$entitydir, LOG_WARNING);
					$report['warnings'][] = 'Failed to remove documents directory '.$entitydir.' - verify its state manually.';
				}
			}
		}

		return array('result' => 1, 'error' => '', 'report' => $report);
	}

	/**
	 * Swap an entity with the master entity (rowid 1): every table's own 'entity' column is
	 * swapped between the two ids, the sharing configuration stored in every entity's options
	 * is remapped, and the per-entity documents directories are swapped too. Both entities keep
	 * all their data - only their identity (which numeric id represents which real company)
	 * changes.
	 *
	 * @param	int		$id			Entity id to promote to master (must not be 1)
	 * @param	bool	$dryrun		If true, run everything for real then roll back and report only
	 *								(no filesystem change)
	 * @return	array				array('result' => 1|-1, 'error' => string, 'report' => array('counts' => array(table => count), 'directories' => array(), 'warnings' => array()))
	 */
	public function promoteToMaster($id, $dryrun = false)
	{
		$id = (int) $id;
		$error = 0;
		$report = array('counts' => array(), 'directories' => array(), 'warnings' => array());

		if ($id <= 1) {
			$this->error = 'Entity 1 is already the master entity';
			return array('result' => -1, 'error' => $this->error, 'report' => $report);
		}

		if ($this->fetch($id, null, false) <= 0) {
			$this->error = 'Entity not found';
			return array('result' => -1, 'error' => $this->error, 'report' => $report);
		}

		$this->db->begin();

		// A temporary slot value guaranteed not to collide with any real entity id
		$tmpslot = 0;
		$sqlslot = "SELECT MAX(rowid) as maxid FROM ".MAIN_DB_PREFIX."entity";
		$resqlslot = $this->db->query($sqlslot);
		if ($resqlslot) {
			$objslot = $this->db->fetch_object($resqlslot);
			if ($objslot) {
				$tmpslot = ((int) $objslot->maxid) + 1000;
			}
			$this->db->free($resqlslot);
		}
		if (empty($tmpslot)) {
			$tmpslot = $id + 100000;
		}

		// Disable FK checks: rows of many interlinked tables are rewritten at once and
		// honoring a specific order is neither practical nor necessary. Restored at the end.
		$this->db->query("SET FOREIGN_KEY_CHECKS=0");

		// Swap the 'entity' column values of every table (the llx_entity rows themselves are
		// handled separately below, their identity is the rowid, not an entity column)
		$tables = $this->db->DDLListTables($this->db->database_name);
		if (is_array($tables)) {
			foreach ($tables as $table) {
				$tablewithoutprefix = str_replace(MAIN_DB_PREFIX, '', $table);
				if ($tablewithoutprefix === 'entity') {
					continue;
				}

				$fields = $this->db->DDLInfoTable($table);
				$hasEntity = false;
				if (is_array($fields)) {
					foreach ($fields as $field) {
						if (is_array($field) && in_array('entity', $field)) {
							$hasEntity = true;
							break;
						}
					}
				}
				if (!$hasEntity) {
					continue;
				}

				// 3 steps swap: 1 -> tmp, id -> 1, tmp -> id
				$sql = "UPDATE ".$table." SET entity = ".$tmpslot." WHERE entity = 1";
				if (!$this->db->query($sql)) {
					$error++;
					$this->error = $this->db->lasterror();
				}
				$sql = "UPDATE ".$table." SET entity = 1 WHERE entity = ".$id;
				if (!$this->db->query($sql)) {
					$error++;
					$this->error = $this->db->lasterror();
				}
				$sql = "UPDATE ".$table." SET entity = ".$id." WHERE entity = ".$tmpslot;
				$resql = $this->db->query($sql);
				if ($resql) {
					$nb = (int) $this->db->affected_rows($resql);
					if ($nb > 0) {
						$report['counts'][$tablewithoutprefix] = $nb;
					}
				} else {
					$error++;
					$this->error = $this->db->lasterror();
				}
			}
		}

		// Swap the identity of the two llx_entity rows themselves (label, description, url):
		// the row that keeps rowid 1 must describe the promoted company.
		if (empty($error)) {
			$sql1 = "SELECT label, description, url FROM ".MAIN_DB_PREFIX."entity WHERE rowid = 1";
			$resql1 = $this->db->query($sql1);
			$sql2 = "SELECT label, description, url FROM ".MAIN_DB_PREFIX."entity WHERE rowid = ".((int) $id);
			$resql2 = $this->db->query($sql2);
			if ($resql1 && $resql2) {
				$obj1 = $this->db->fetch_object($resql1);
				$obj2 = $this->db->fetch_object($resql2);
				if ($obj1 && $obj2) {
					$sqlu1 = "UPDATE ".MAIN_DB_PREFIX."entity SET";
					$sqlu1 .= " label = '".$this->db->escape($obj2->label)."'";
					$sqlu1 .= ", description = ".($obj2->description !== null ? "'".$this->db->escape($obj2->description)."'" : "null");
					$sqlu1 .= ", url = ".(!empty($obj2->url) ? "'".$this->db->escape($obj2->url)."'" : "null");
					$sqlu1 .= " WHERE rowid = 1";
					if (!$this->db->query($sqlu1)) {
						$error++;
						$this->error = $this->db->lasterror();
					}
					$sqlu2 = "UPDATE ".MAIN_DB_PREFIX."entity SET";
					$sqlu2 .= " label = '".$this->db->escape($obj1->label)."'";
					$sqlu2 .= ", description = ".($obj1->description !== null ? "'".$this->db->escape($obj1->description)."'" : "null");
					$sqlu2 .= ", url = ".(!empty($obj1->url) ? "'".$this->db->escape($obj1->url)."'" : "null");
					$sqlu2 .= " WHERE rowid = ".((int) $id);
					if (!$this->db->query($sqlu2)) {
						$error++;
						$this->error = $this->db->lasterror();
					}
				} else {
					$error++;
					$this->error = 'Entity not found';
				}
				$this->db->free($resql1);
				$this->db->free($resql2);
			} else {
				$error++;
				$this->error = $this->db->lasterror();
			}
		}

		// Remap the cross-entity sharing configuration stored in every entity's options
		// (coarse sharing lists and numbering referents) from the old ids to the new ones
		if (empty($error)) {
			$result = $this->remapEntitySharingReferences(1, $id);
			if ($result < 0) {
				$error++;
			}
		}

		$this->db->query("SET FOREIGN_KEY_CHECKS=1");

		if (!empty($error)) {
			dol_syslog(get_class($this)."::promoteToMaster failed ".$this->error);
			$this->db->rollback();
			return array('result' => -1, 'error' => $this->error, 'report' => $report);
		}

		if ($dryrun) {
			$this->db->rollback();
			return array('result' => 1, 'error' => '', 'report' => $report);
		}

		$this->db->commit();
		dol_syslog(get_class($this)."::promoteToMaster success id=".$id);

		// Every cached entity object and constants set is now stale: flush them all
		$sqlflush = "SELECT rowid FROM ".MAIN_DB_PREFIX."entity";
		$resqlflush = $this->db->query($sqlflush);
		if ($resqlflush) {
			while ($objflush = $this->db->fetch_object($resqlflush)) {
				clearCache('mc_entity_'.((int) $objflush->rowid));
				clearCache('mc_constants_'.((int) $objflush->rowid));
			}
			$this->db->free($resqlflush);
		}

		// Swap the per-entity documents directories: the master entity's documents live in
		// DOL_DATA_ROOT/<module> while other entities live in DOL_DATA_ROOT/<id>/<module>.
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		$dirhandleshared = array();
		$dirhandleentity = array();
		$handle = @opendir(DOL_DATA_ROOT);
		if ($handle) {
			while (($entry = readdir($handle)) !== false) {
				$path = DOL_DATA_ROOT.'/'.$entry;
				if ($entry == '.' || $entry == '..' || !is_dir($path)) {
					continue;
				}
				if (preg_match('/^[0-9]+$/', $entry)) {
					if ((int) $entry === $id) {
						$sub = @opendir($path);
						if ($sub) {
							while (($subentry = readdir($sub)) !== false) {
								if ($subentry != '.' && $subentry != '..' && is_dir($path.'/'.$subentry)) {
									$dirhandleentity[] = $subentry;
								}
							}
							closedir($sub);
						}
					}
					continue;
				}
				$dirhandleshared[] = $entry;
			}
			closedir($handle);
		}

		// Entity documents directories involved in the swap
		if (!empty($dirhandleshared) || !empty($dirhandleentity)) {
			$report['directories'][] = 'root (entity 1)';
			$report['directories'][] = (string) $id;
		}

		$tmpdir = DOL_DATA_ROOT.'/.mcpromote'.(int) $id;
		if (is_dir($tmpdir)) {
			dol_delete_dir_recursive($tmpdir);
		}
		if (dol_mkdir($tmpdir) >= 0 || is_dir($tmpdir)) {
			// Move root/<module> to tmp, then <id>/<module> to root, then tmp/<module> to <id>
			foreach ($dirhandleshared as $module) {
				if (!dol_move(DOL_DATA_ROOT.'/'.$module, $tmpdir.'/'.$module)) {
					$report['warnings'][] = 'Failed to move documents directory '.$module.' into the temporary swap directory.';
				}
			}
			if (!is_dir(DOL_DATA_ROOT.'/'.$id)) {
				dol_mkdir(DOL_DATA_ROOT.'/'.$id);
			}
			foreach ($dirhandleentity as $module) {
				if (!dol_move(DOL_DATA_ROOT.'/'.$id.'/'.$module, DOL_DATA_ROOT.'/'.$module)) {
					$report['warnings'][] = 'Failed to move documents directory '.$id.'/'.$module.' to the root documents directory.';
				}
			}
			foreach ($dirhandleshared as $module) {
				if (is_dir($tmpdir.'/'.$module)) {
					if (!dol_move($tmpdir.'/'.$module, DOL_DATA_ROOT.'/'.$id.'/'.$module)) {
						$report['warnings'][] = 'Failed to move documents directory '.$module.' to '.$id.'/ - verify its state manually.';
					}
				}
			}
			dol_delete_dir_recursive($tmpdir);
		} else {
			$report['warnings'][] = 'Failed to create the temporary swap directory, documents directories were left untouched.';
		}

		return array('result' => 1, 'error' => '', 'report' => $report);
	}

	/**
	 * Remap the entity ids stored inside every entity's options (coarse sharing lists and
	 * numbering referents) after two entities swapped identities. Every occurrence of the
	 * first id becomes the second one and vice versa.
	 *
	 * @param	int		$id1	First entity id of the swap
	 * @param	int		$id2	Second entity id of the swap
	 * @return	int				1 if OK, -1 if KO
	 */
	private function remapEntitySharingReferences($id1, $id2)
	{
		$id1 = (int) $id1;
		$id2 = (int) $id2;

		$sql = "SELECT rowid, options FROM ".MAIN_DB_PREFIX."entity";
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
			if (empty($obj->options)) {
				continue;
			}
			$options = json_decode($obj->options, true);
			if (!is_array($options)) {
				continue;
			}

			$changed = false;
			if (isset($options['sharings']) && is_array($options['sharings'])) {
				foreach ($options['sharings'] as $element => $list) {
					if (!is_array($list)) {
						continue;
					}
					$newlist = array();
					foreach ($list as $entityid) {
						if ((int) $entityid === $id1) {
							$newlist[] = $id2;
						} elseif ((int) $entityid === $id2) {
							$newlist[] = $id1;
						} else {
							$newlist[] = $entityid;
						}
					}
					if ($newlist != $list) {
						$changed = true;
						$options['sharings'][$element] = $newlist;
					}
				}
			}
			foreach ($options as $key => $value) {
				if (preg_match('/_referent$/', $key)) {
					if ((int) $value === $id1) {
						$options[$key] = $id2;
						$changed = true;
					} elseif ((int) $value === $id2) {
						$options[$key] = $id1;
						$changed = true;
					}
				}
			}

			if ($changed) {
				$sqlu = "UPDATE ".MAIN_DB_PREFIX."entity SET options = '".$this->db->escape(json_encode($options))."'";
				$sqlu .= " WHERE rowid = ".((int) $obj->rowid);
				if (!$this->db->query($sqlu)) {
					$this->error = $this->db->lasterror();
					return -1;
				}
			}
		}

		return 1;
	}

	/**
	 * Remove all references other entities keep to the entity being deleted: the
	 * coarse sharing lists and numbering referents stored in their options, and
	 * the fine-grained (byelement) sharing grants on records the deleted entity owned.
	 *
	 * @param	int		$id		Entity id being deleted
	 * @return	int				Number of references cleaned, <0 if KO
	 */
	private function cleanupCrossEntitySharingReferences($id)
	{
		$id = (int) $id;
		$cleaned = 0;

		$sql = "SELECT rowid, options FROM ".MAIN_DB_PREFIX."entity WHERE rowid <> ".$id;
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
			if (empty($obj->options)) {
				continue;
			}
			$options = json_decode($obj->options, true);
			if (!is_array($options)) {
				continue;
			}

			$changed = false;
			if (isset($options['sharings']) && is_array($options['sharings'])) {
				foreach ($options['sharings'] as $element => $list) {
					if (is_array($list) && in_array((string) $id, array_map('strval', $list))) {
						$newlist = array();
						foreach ($list as $entityid) {
							if ((int) $entityid !== $id) {
								$newlist[] = $entityid;
							}
						}
						$options['sharings'][$element] = (!empty($newlist) ? $newlist : null);
						$changed = true;
						$cleaned++;
					}
				}
			}
			foreach ($options as $key => $value) {
				if (preg_match('/_referent$/', $key) && (int) $value === $id) {
					$options[$key] = null;
					$changed = true;
					$cleaned++;
				}
			}

			if ($changed) {
				$sqlu = "UPDATE ".MAIN_DB_PREFIX."entity SET options = '".$this->db->escape(json_encode($options))."'";
				$sqlu .= " WHERE rowid = ".((int) $obj->rowid);
				if (!$this->db->query($sqlu)) {
					$this->error = $this->db->lasterror();
					return -1;
				}
			}
		}

		// Per element: remove the fine-grained sharing grants on records that belonged to the
		// deleted entity (their owning table rows are already gone at this point)
		foreach (self::$sharingElementsByTable as $element => $table) {
			$sql = "DELETE FROM ".MAIN_DB_PREFIX."entity_element_sharing";
			$sql .= " WHERE element = '".$this->db->escape($element)."'";
			$sql .= " AND fk_element NOT IN (SELECT rowid FROM ".MAIN_DB_PREFIX.$this->db->sanitize($table).")";
			dol_syslog(get_class($this)."::cleanupCrossEntitySharingReferences sql=".$sql, LOG_DEBUG);
			$resql = $this->db->query($sql);
			if ($resql) {
				$cleaned += (int) $this->db->affected_rows($resql);
			} else {
				$this->error = $this->db->lasterror();
				return -1;
			}
		}

		return $cleaned;
	}

	/**
	 * Remove all records of an entity, discovered from the live database schema so that
	 * tables of third-party/custom modules are covered too. Always called from within
	 * delete()'s already open transaction.
	 *
	 * @param	int		$id			Entity id
	 * @param	array	$counts		Filled with table => number of rows deleted from it
	 * @return	int					1 if OK, -1 if KO
	 */
	private function deleteEntityRecords($id, &$counts = array())
	{
		$error = 0;
		$id = (int) $id;

		// FK checks are disabled for the whole operation and restored at the end
		$this->db->query("SET FOREIGN_KEY_CHECKS=0");

		$tables = $this->db->DDLListTables($this->db->database_name);
		if (!is_array($tables) || empty($tables)) {
			$this->db->query("SET FOREIGN_KEY_CHECKS=1");
			return 0;
		}

		$existingTables = array();
		foreach ($tables as $table) {
			$existingTables[str_replace(MAIN_DB_PREFIX, '', $table)] = true;
		}

		// deletedIds[table] = array('rowidcol' => 'rowid'|'id', 'ids' => [...]) for every table
		// rows have been deleted from so far, grown by the cascade below
		$deletedIds = array();

		// Phase 1: delete rows from every table that has its own 'entity' column
		foreach ($tables as $table) {
			$tablewithoutprefix = str_replace(MAIN_DB_PREFIX, '', $table);

			// llx_user_param has no "rowid" nor "id" column
			if ($tablewithoutprefix === 'user_param') {
				continue;
			}

			$fields = $this->db->DDLInfoTable($table);
			$hasEntity = false;
			if (is_array($fields)) {
				foreach ($fields as $field) {
					if (is_array($field) && in_array('entity', $field)) {
						$hasEntity = true;
						break;
					}
				}
			}
			if (!$hasEntity) {
				continue;
			}

			$rowIdColumnName = (is_array($fields) && !empty($fields[0]) && in_array('rowid', $fields[0])) ? 'rowid' : 'id';
			$objIds = $this->getIdByForeignKey($tablewithoutprefix, $id, 'entity', $rowIdColumnName);
			if ($objIds === -1) {
				$error++;
				$this->error = $this->db->lasterror();
				dol_syslog(get_class($this)."::deleteEntityRecords error ".$this->error, LOG_ERR);
				continue;
			}
			if (empty($objIds)) {
				continue;
			}

			$deletedIds[$tablewithoutprefix] = array('rowidcol' => $rowIdColumnName, 'ids' => $objIds);

			$sql = "DELETE FROM ".$table." WHERE ".$rowIdColumnName." IN (".join(", ", $objIds).")";
			dol_syslog(get_class($this)."::deleteEntityRecords sql=".$sql, LOG_DEBUG);
			if (!$this->db->query($sql)) {
				$error++;
				$this->error = $this->db->lasterror();
				dol_syslog(get_class($this)."::deleteEntityRecords error ".$this->error, LOG_ERR);
			}
		}

		// Phase 1.5: the fine-grained sharing table keeps grants that give other entities
		// access to records owned by the deleted entity, reachable only through fk_element
		if (array_key_exists('entity_element_sharing', $existingTables)) {
			foreach (self::$sharingElementsByTable as $ownerTable => $elementKey) {
				if (empty($deletedIds[$ownerTable]['ids'])) {
					continue;
				}
				$sql = "DELETE FROM ".MAIN_DB_PREFIX."entity_element_sharing";
				$sql .= " WHERE element = '".$this->db->escape($elementKey)."'";
				$sql .= " AND fk_element IN (".join(", ", $deletedIds[$ownerTable]['ids']).")";
				dol_syslog(get_class($this)."::deleteEntityRecords sql=".$sql, LOG_DEBUG);
				if (!$this->db->query($sql)) {
					$error++;
					$this->error = $this->db->lasterror();
					dol_syslog(get_class($this)."::deleteEntityRecords error ".$this->error, LOG_ERR);
				}
			}
		}

		// Phase 2: transitively cascade-delete any table (core or custom module alike) that
		// references a row just deleted, discovered dynamically from the real database schema:
		// a) tables with a real declared foreign key pointing at the deleted row,
		// b) tables that merely follow the fk_soc / fk_product / fk_projet naming convention.
		$fkelements = array('societe' => 'fk_soc', 'product' => 'fk_product', 'projet' => 'fk_projet');
		$queue = array_keys($deletedIds);
		$processed = array();
		while (!empty($queue)) {
			$parentTable = array_shift($queue);
			if (isset($processed[$parentTable]) || empty($deletedIds[$parentTable]['ids'])) {
				continue;
			}
			$processed[$parentTable] = true;
			$parentIds = $deletedIds[$parentTable]['ids'];
			$parentRowIdCol = $deletedIds[$parentTable]['rowidcol'];

			$childColumns = array();

			$sql = "SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE";
			$sql .= " WHERE TABLE_SCHEMA = '".$this->db->escape($this->db->database_name)."'";
			$sql .= " AND REFERENCED_TABLE_NAME = '".$this->db->escape(MAIN_DB_PREFIX.$parentTable)."'";
			$sql .= " AND REFERENCED_COLUMN_NAME = '".$this->db->escape($parentRowIdCol)."'";
			$resql = $this->db->query($sql);
			if ($resql) {
				while ($obj = $this->db->fetch_object($resql)) {
					$childColumns[str_replace(MAIN_DB_PREFIX, '', $obj->TABLE_NAME)][] = $obj->COLUMN_NAME;
				}
			}

			if (!empty($fkelements[$parentTable])) {
				$fkElement = $fkelements[$parentTable];
				$sql = "SELECT DISTINCT TABLE_NAME FROM information_schema.COLUMNS";
				$sql .= " WHERE TABLE_SCHEMA = '".$this->db->escape($this->db->database_name)."'";
				$sql .= " AND COLUMN_NAME = '".$this->db->escape($fkElement)."'";
				$sql .= " AND TABLE_NAME LIKE '".$this->db->escape(MAIN_DB_PREFIX)."%'";
				$resql = $this->db->query($sql);
				if ($resql) {
					while ($obj = $this->db->fetch_object($resql)) {
						$childTable = str_replace(MAIN_DB_PREFIX, '', $obj->TABLE_NAME);
						if (empty($childColumns[$childTable]) || !in_array($fkElement, $childColumns[$childTable])) {
							$childColumns[$childTable][] = $fkElement;
						}
					}
				}
			}

			foreach ($childColumns as $childTable => $columns) {
				if ($childTable === $parentTable || !array_key_exists($childTable, $existingTables)) {
					continue;
				}

				$childFields = $this->db->DDLInfoTable(MAIN_DB_PREFIX.$childTable);

				// A child table with its own 'entity' column is independently entity-scoped:
				// phase 1 already deleted every row it owns for the entity being deleted, so
				// any row still found here belongs to another, surviving entity and must never
				// be touched - only tables without their own entity column are true fragments
				// of the parent (line items, extrafields, ...) and keep cascading.
				$childHasEntity = false;
				if (is_array($childFields)) {
					foreach ($childFields as $field) {
						if (is_array($field) && in_array('entity', $field)) {
							$childHasEntity = true;
							break;
						}
					}
				}
				if ($childHasEntity) {
					continue;
				}

				$childRowIdCol = null;
				if (is_array($childFields) && !empty($childFields[0])) {
					if (in_array('rowid', $childFields[0])) {
						$childRowIdCol = 'rowid';
					} elseif (in_array('id', $childFields[0])) {
						$childRowIdCol = 'id';
					}
				}

				foreach (array_unique($columns) as $column) {
					$matchedIds = array();
					if ($childRowIdCol) {
						$sql = "SELECT ".$childRowIdCol." FROM ".MAIN_DB_PREFIX.$this->db->sanitize($childTable);
						$sql .= " WHERE ".$column." IN (".join(", ", $parentIds).")";
						$resql = $this->db->query($sql);
						if ($resql) {
							while ($obj = $this->db->fetch_object($resql)) {
								$matchedIds[] = $obj->$childRowIdCol;
							}
						}
					}

					$sql = "DELETE FROM ".MAIN_DB_PREFIX.$this->db->sanitize($childTable);
					$sql .= " WHERE ".$column." IN (".join(", ", $parentIds).")";
					dol_syslog(get_class($this)."::deleteEntityRecords sql=".$sql, LOG_DEBUG);
					if (!$this->db->query($sql)) {
						$error++;
						$this->error = $this->db->lasterror();
						dol_syslog(get_class($this)."::deleteEntityRecords error ".$this->error, LOG_ERR);
					}

					if ($childRowIdCol && !empty($matchedIds)) {
						if (!isset($deletedIds[$childTable])) {
							$deletedIds[$childTable] = array('rowidcol' => $childRowIdCol, 'ids' => array());
						}
						$deletedIds[$childTable]['ids'] = array_unique(array_merge($deletedIds[$childTable]['ids'], $matchedIds));
						if (!isset($processed[$childTable])) {
							$queue[] = $childTable;
						}
					}
				}
			}
		}

		$this->db->query("SET FOREIGN_KEY_CHECKS=1");

		foreach ($deletedIds as $table => $info) {
			if (!empty($info['ids'])) {
				$counts[$table] = count($info['ids']);
			}
		}

		// No commit()/rollback() here: the caller owns the transaction
		if (empty($error)) {
			dol_syslog(get_class($this)."::deleteEntityRecords success entity=".$id);
			return 1;
		} else {
			dol_syslog(get_class($this)."::deleteEntityRecords failed ".$this->error);
			return -1;
		}
	}

	/**
	 * Get all rowids from a table by foreign key / value couple
	 *
	 * @param	string	$table			Table name without prefix
	 * @param	int		$id				Value of the foreign key
	 * @param	string	$foreignkey		Name of the foreign key column
	 * @param	string	$fieldname		Name of the row id column
	 * @return	int[]|int				Array of ids, -1 if KO
	 */
	private function getIdByForeignKey($table, $id, $foreignkey = 'entity', $fieldname = 'rowid')
	{
		$objIds = array();
		$foreignkey = (!empty($foreignkey) ? $foreignkey : 'entity');
		$fieldname = (!empty($fieldname) ? $fieldname : 'rowid');

		$sql = "SELECT ".$fieldname." FROM ".MAIN_DB_PREFIX.$this->db->sanitize($table);
		$sql .= " WHERE ".$foreignkey." = ".((int) $id);
		$resql = $this->db->query($sql);
		if (!empty($resql)) {
			$num = $this->db->num_rows($resql);
			$i = 0;
			while ($i < $num) {
				$obj = $this->db->fetch_object($resql);
				$objIds[] = $obj->$fieldname;
				$i++;
			}
			$this->db->free($resql);
		} else {
			$this->error = $this->db->lasterror();
			return -1;
		}

		return $objIds;
	}

	/**
	 * Load the list of entities into $this->entities
	 *
	 * @param	bool	$active				Only load active entities
	 * @param	array	$arrayofids			Restrict to these entity ids
	 * @param	bool	$includetemplates	Also load template entities (visible = 2)
	 * @return	int							Number of loaded entities, <0 if KO
	 */
	public function getEntities($active = false, $arrayofids = array(), $includetemplates = true)
	{
		$this->entities = array();

		$sql = "SELECT rowid, label, description, url, options, visible, active, rang";
		$sql .= " FROM ".MAIN_DB_PREFIX."entity";
		$sql .= " WHERE 1 = 1";
		if ($active) {
			$sql .= " AND active = 1";
		}
		if (!empty($arrayofids)) {
			$sql .= " AND rowid IN (".$this->db->sanitize(join(",", array_map('intval', $arrayofids))).")";
		}
		if (!$includetemplates) {
			$sql .= " AND visible <> 2";
		}
		$sql .= " ORDER BY rang ASC, rowid ASC";

		dol_syslog(get_class($this)."::getEntities sql=".$sql, LOG_DEBUG);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		while ($obj = $this->db->fetch_object($resql)) {
			$entity = new stdClass();
			$entity->id				= $obj->rowid;
			$entity->label			= $obj->label;
			$entity->description	= $obj->description;
			$entity->url			= $obj->url;
			$entity->options		= (!empty($obj->options) ? (json_decode($obj->options, true) ?: array()) : array());
			$entity->visible		= $obj->visible;
			$entity->active			= $obj->active;
			$entity->rang			= $obj->rang;
			$this->entities[$obj->rowid] = $entity;
		}
		$this->db->free($resql);

		return count($this->entities);
	}

	/**
	 * Get the list of visible entities as an array id => label, used by the login page
	 * entity selector and by the core entity switch page.
	 *
	 * @param	bool	$includetemplates	Also include template entities (visible = 2)
	 * @param	bool	$activeonly			Restrict to active entities
	 * @return	array						Array id => label, empty array if KO
	 */
	public function getEntitiesList($includetemplates = false, $activeonly = true)
	{
		$list = array();

		$sql = "SELECT rowid, label FROM ".MAIN_DB_PREFIX."entity WHERE 1 = 1";
		if ($activeonly) {
			$sql .= " AND active = 1";
		}
		if (!$includetemplates) {
			$sql .= " AND visible <> 2";
		}
		$sql .= " ORDER BY rang ASC, rowid ASC";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return array();
		}

		while ($obj = $this->db->fetch_object($resql)) {
			$list[$obj->rowid] = $obj->label;
		}
		$this->db->free($resql);

		return $list;
	}

	/**
	 * Load the MAIN_% constants of the entity and derive the company identity properties
	 *
	 * @return	int		1 if OK, -1 if KO
	 */
	public function getConstants()
	{
		$cachekey = 'mc_constants_'.((int) $this->id);
		$constants = getCache($cachekey);
		if ($constants === false || !is_array($constants)) {
			$sql = "SELECT name, value FROM ".MAIN_DB_PREFIX."const";
			$sql .= " WHERE entity = ".((int) $this->id);

			$resql = $this->db->query($sql);
			if (!$resql) {
				$this->error = $this->db->lasterror();
				return -1;
			}

			$constants = array();
			while ($obj = $this->db->fetch_object($resql)) {
				$constants[$obj->name] = $obj->value;
			}
			$this->db->free($resql);

			setCache($cachekey, $constants);
		}

		$this->name = '';
		$this->address = '';
		$this->zip = '';
		$this->town = '';
		$this->state_id = '';
		$this->country_id = '';
		$this->country_code = '';
		$this->country_label = '';
		$this->currency_code = '';
		$this->language_code = '';

		foreach ($constants as $name => $value) {
			switch ($name) {
				case 'MAIN_INFO_SOCIETE_NOM':
					$this->name = $value;
					break;
				case 'MAIN_INFO_SOCIETE_ADDRESS':
					$this->address = $value;
					break;
				case 'MAIN_INFO_SOCIETE_ZIP':
					$this->zip = $value;
					break;
				case 'MAIN_INFO_SOCIETE_TOWN':
					$this->town = $value;
					break;
				case 'MAIN_INFO_SOCIETE_STATE':
					$this->state_id = $value;
					break;
				case 'MAIN_INFO_SOCIETE_COUNTRY':
					$tmparray = explode(':', $value);
					$this->country_id = (isset($tmparray[0]) ? $tmparray[0] : '');
					$this->country_code = (isset($tmparray[1]) ? $tmparray[1] : '');
					$this->country_label = (isset($tmparray[2]) ? $tmparray[2] : '');
					break;
				case 'MAIN_MONNAIE':
					$this->currency_code = $value;
					break;
				case 'MAIN_LANG_DEFAULT':
					$this->language_code = $value;
					break;
			}
		}

		return 1;
	}

	/**
	 * Set status of an entity (active or visible column)
	 *
	 * @param	int		$id			Id of entity
	 * @param	string	$type		Type of status (visible or active)
	 * @param	int		$value		Value of status (0: disable, 1: enable)
	 * @return	int					1 if OK, -1 if KO
	 */
	public function setEntity($id, $type = 'active', $value)
	{
		if (!in_array($type, array('active', 'visible'))) {
			$this->error = 'BadStatusType';
			return -1;
		}

		$this->db->begin();

		$sql = "UPDATE ".MAIN_DB_PREFIX."entity";
		$sql .= " SET ".$type." = ".((int) $value);
		$sql .= " WHERE rowid = ".((int) $id);

		dol_syslog(get_class($this)."::setEntity sql=".$sql, LOG_DEBUG);
		$resql = $this->db->query($sql);
		if (!empty($resql)) {
			$this->db->commit();
			clearCache('mc_entity_'.((int) $id));
			clearCache('mc_constants_'.((int) $id));
			return 1;
		} else {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}
	}

	/**
	 * Rewrite every entity's rang into a dense 0..N-1 sequence, keeping their current
	 * relative order (rang ASC, rowid ASC). Called lazily the first time
	 * setEntitiesRang() finds duplicate rang values (a fresh install has every row at
	 * the SQL default of 0).
	 *
	 * @return	int		1 if OK, -1 if KO
	 */
	private function normalizeEntitiesRang()
	{
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."entity ORDER BY rang ASC, rowid ASC";
		$resql = $this->db->query($sql);
		if (empty($resql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		$rang = 0;
		while ($obj = $this->db->fetch_object($resql)) {
			$sqlupdate = "UPDATE ".MAIN_DB_PREFIX."entity SET rang = ".((int) $rang)." WHERE rowid = ".((int) $obj->rowid);
			if (empty($this->db->query($sqlupdate))) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			$rang++;
		}
		$this->db->free($resql);

		return 1;
	}

	/**
	 * Set the display order (rang) of a set of entities: the rang values currently used by
	 * exactly the given entities are redistributed among them, in the given order. Entities
	 * not included keep their own rang unchanged.
	 *
	 * @param	int[]	$orderedids		Entity ids, in the new display order
	 * @return	int						1 if OK, -1 if KO
	 */
	public function setEntitiesRang($orderedids)
	{
		$orderedids = array_values(array_unique(array_map('intval', $orderedids)));
		if (empty($orderedids)) {
			$this->error = 'ErrorBadParameters';
			return -1;
		}

		$this->db->begin();

		$sql = "SELECT rang FROM ".MAIN_DB_PREFIX."entity";
		$sql .= " WHERE rowid IN (".implode(',', $orderedids).")";
		$sql .= " ORDER BY rang ASC, rowid ASC";

		$resql = $this->db->query($sql);
		if (empty($resql)) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}

		$slots = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$slots[] = (int) $obj->rang;
		}
		$this->db->free($resql);

		// Self-healing: on a table where rang was never set, dedupe into a dense sequence once
		if (count(array_unique($slots)) < count($slots)) {
			if ($this->normalizeEntitiesRang() < 0) {
				$this->db->rollback();
				return -1;
			}

			$resql = $this->db->query($sql);
			if (empty($resql)) {
				$this->error = $this->db->lasterror();
				$this->db->rollback();
				return -1;
			}
			$slots = array();
			while ($obj = $this->db->fetch_object($resql)) {
				$slots[] = (int) $obj->rang;
			}
			$this->db->free($resql);
		}

		$err = 0;
		foreach ($orderedids as $key => $entityid) {
			$sqlupdate = "UPDATE ".MAIN_DB_PREFIX."entity SET rang = ".((int) $slots[$key])." WHERE rowid = ".((int) $entityid);
			if (empty($this->db->query($sqlupdate))) {
				$err++;
			}
		}

		if ($err) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}

		$this->db->commit();
		return 1;
	}

	/**
	 * Get the entities a set of records of an element is shared with, from the point of view
	 * of the current entity (fine-grained / byelement sharing).
	 *
	 * @param	string	$element		Element type: thirdparty, contact, product or category
	 * @param	array	$elementids	Ids of the records
	 * @param	int		$entityid		Id of the viewing entity
	 * @param	bool	$checkaccess	When true, the eligible entities (getEntity()) are used to
	 *									invert the stored exclusion list in "share all by default"
	 *									mode, so GET and PUT sides stay consistent
	 * @return	array|int				Array keyed by element id, each holding the list of sharing
	 *									entity ids, -1 if KO
	 */
	public function getListOfSharingsByElement($element, $elementids, $entityid, $checkaccess = false)
	{
		if (!is_array($elementids)) {
			$elementids = array($elementids);
		}
		$elementids = array_map('intval', $elementids);
		$list = array();
		foreach ($elementids as $elementid) {
			$list[$elementid] = array();
		}

		$sql = "SELECT fk_element, entity FROM ".MAIN_DB_PREFIX."entity_element_sharing";
		$sql .= " WHERE element = '".$this->db->escape($element)."'";
		$sql .= " AND fk_element IN (".$this->db->sanitize(join(",", $elementids)).")";
		$sql .= " AND entity = ".((int) $entityid);

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		$stored = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$stored[(int) $obj->fk_element][] = (int) $obj->entity;
		}
		$this->db->free($resql);

		if ($checkaccess && isSharingAllByDefault($element)) {
			// In "share all by default" mode the stored rows are the EXCLUSION list: the
			// sharing list is the eligible entities minus the stored ones
			$newelement = ($element == 'contact' ? 'thirdparty' : $element);
			$eligible = array_map('intval', array_filter(explode(',', getEntity($newelement)), 'strlen'));

			// Template entities are never real sharing partners
			if (empty($this->entities)) {
				$this->getEntities(false, array(), true);
			}
			$templateids = array();
			foreach ($this->entities as $otherentity) {
				if ($otherentity->visible == 2) {
					$templateids[] = (int) $otherentity->id;
				}
			}
			$eligible = array_diff($eligible, $templateids);

			foreach ($list as $elementid => $nothing) {
				$list[$elementid] = array_values(array_diff($eligible, isset($stored[$elementid]) ? $stored[$elementid] : array()));
			}
		} else {
			foreach ($stored as $elementid => $entityids) {
				$list[$elementid] = $entityids;
			}
		}

		return $list;
	}

	/**
	 * Set the list of entities a record of an element is shared with (fine-grained /
	 * byelement sharing), replacing any previous list. In "share all by default" mode the
	 * caller must pass the EXCLUSION list instead (see the API layer, which does the inversion).
	 *
	 * @param	string	$element		Element type: thirdparty, contact, product or category
	 * @param	int		$elementid		Id of the record
	 * @param	array	$entities		Array of viewing entity ids
	 * @return	int						1 if OK, -1 if KO
	 */
	public function setSharingsByElement($element, $elementid, $entities)
	{
		global $user;

		$this->db->begin();

		$sql = "DELETE FROM ".MAIN_DB_PREFIX."entity_element_sharing";
		$sql .= " WHERE element = '".$this->db->escape($element)."'";
		$sql .= " AND fk_element = ".((int) $elementid);
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}

		$now = dol_now();
		foreach (array_unique(array_map('intval', (array) $entities)) as $entityid) {
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."entity_element_sharing (";
			$sql .= "entity, element, fk_element, datec, fk_user_creat";
			$sql .= ") VALUES (";
			$sql .= ((int) $entityid);
			$sql .= ", '".$this->db->escape($element)."'";
			$sql .= ", ".((int) $elementid);
			$sql .= ", '".$this->db->idate($now)."'";
			$sql .= ", ".(is_object($user) ? (int) $user->id : 0);
			$sql .= ")";
			if (!$this->db->query($sql)) {
				$this->error = $this->db->lasterror();
				$this->db->rollback();
				return -1;
			}
		}

		$this->db->commit();
		return 1;
	}
}
