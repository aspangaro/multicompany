<?php
/* Copyright (C) 2025		Multicompany Community	<https://github.com/aspangaro/multicompany>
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
 *	\file		/multicompany/scripts/migrate_from_historical.php
 *	\ingroup	multicompany
 *	\brief		Migration script from the historical multicompany module to this
 *				community rewrite. Safe to run twice (idempotent), never drops any
 *				data, prints a report of every check and every change.
 *
 *				Usage: php migrate_from_historical.php [--dryrun]
 *
 *				Run it from the Dolibarr web server user, with the module files
 *				already replaced by this rewrite, and the module DISABLED (or
 *				before enabling it again). It can also be used as a pure
 *				compatibility checker with --dryrun.
 */

if (!defined('NOLOGIN')) {
	define('NOLOGIN', '1');
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}

// Locate the Dolibarr root (this script lives in htdocs/custom/multicompany/scripts)
$dolroot = dirname(__DIR__);
while (!empty($dolroot) && $dolroot != '/' && $dolroot != '.' && !file_exists($dolroot.'/master.inc.php')) {
	$dolroot = dirname($dolroot);
}
if (!file_exists($dolroot.'/master.inc.php')) {
	echo "Error: Dolibarr master.inc.php not found - run this script from inside a Dolibarr installation\n";
	exit(1);
}

require $dolroot.'/master.inc.php';

if (empty($dolibarr_main_db_name)) {
	$databasename = $db->database_name;
} else {
	$databasename = $dolibarr_main_db_name;
}

// Module descriptor, for the version and the default constants
include_once $dolroot.'/custom/multicompany/core/modules/modMultiCompany.class.php';
if (!class_exists('modMultiCompany')) {
	echo "Error: modMultiCompany class not found - is this rewrite installed in htdocs/custom/multicompany ?\n";
	exit(1);
}
$module = new modMultiCompany($db);

$dryrun = in_array('--dryrun', $_SERVER['argv']);

$checks = array();	// check label => status string
$actions = array();	// performed (or simulated) actions


/*
 * Helpers
 */

/**
 * Return the column names of a table (without prefix), or an empty array
 *
 * @param	string	$table		Table name without prefix
 * @return	array				Column names
 */
function getTableColumns($table)
{
	global $db;

	$columns = array();
	$fields = $db->DDLInfoTable(MAIN_DB_PREFIX.$table);
	if (is_array($fields)) {
		foreach ($fields as $field) {
			if (is_array($field) && !empty($field[0])) {
				// First cell of each DDLInfoTable row is the column name
				$columns[] = $field[0];
			}
		}
	}

	return $columns;
}

/**
 * Add a column to a table when missing, with the given DDL fragment
 *
 * @param	string	$table			Table name without prefix
 * @param	string	$column			Column name
 * @param	string	$ddlfragment	Full "ADD COLUMN ..." DDL fragment
 * @return	void
 */
function addColumnIfMissing($table, $column, $ddlfragment)
{
	global $db, $dryrun, $actions, $checks;

	if (in_array($column, getTableColumns($table))) {
		$checks["column {$table}.{$column}"] = "OK";
		return;
	}

	if (!$dryrun) {
		$sql = "ALTER TABLE ".MAIN_DB_PREFIX.$db->sanitize($table)." ADD COLUMN ".$ddlfragment;
		if (!$db->query($sql)) {
			$checks["column {$table}.{$column}"] = "FAILED: ".$db->lasterror();
			return;
		}
	}
	$actions[] = "added column {$table}.{$column}";
	$checks["column {$table}.{$column}"] = "added";
}

/**
 * Whether a table (without prefix) exists
 *
 * @param	string	$table		Table name without prefix
 * @return	bool
 */
function tableExists($table)
{
	global $db, $databasename;

	$sql = "SELECT TABLE_NAME FROM information_schema.TABLES";
	$sql .= " WHERE TABLE_SCHEMA = '".$db->escape($databasename)."'";
	$sql .= " AND TABLE_NAME = '".$db->escape(MAIN_DB_PREFIX.$table)."'";
	$resql = $db->query($sql);
	if (!$resql) {
		return false;
	}
	$obj = $db->fetch_object($resql);
	$db->free($resql);

	return !empty($obj);
}

/**
 * Whether an index exists on a table
 *
 * @param	string	$table			Table name without prefix
 * @param	string	$indexname		Index name
 * @return	bool
 */
function indexExists($table, $indexname)
{
	global $db, $databasename;

	$sql = "SELECT INDEX_NAME FROM information_schema.STATISTICS";
	$sql .= " WHERE TABLE_SCHEMA = '".$db->escape($databasename)."'";
	$sql .= " AND TABLE_NAME = '".$db->escape(MAIN_DB_PREFIX.$table)."'";
	$sql .= " AND INDEX_NAME = '".$db->escape($indexname)."'";
	$resql = $db->query($sql);
	if (!$resql) {
		return false;
	}
	$obj = $db->fetch_object($resql);
	$db->free($resql);

	return !empty($obj);
}

/**
 * Return the current value of a constant, or null when it does not exist
 *
 * @param	string	$name		Constant name
 * @return	string|null
 */
function getExistingConstant($name)
{
	global $db;

	$sql = "SELECT value FROM ".MAIN_DB_PREFIX."const WHERE name = '".$db->escape($name)."'";
	$resql = $db->query($sql);
	if (!$resql) {
		return null;
	}
	$obj = $db->fetch_object($resql);
	$db->free($resql);

	return ($obj ? $obj->value : null);
}


/*
 * Step 0: report header
 */

echo "=== multicompany community rewrite - migration from the historical module ===\n";
echo "Dolibarr root      : {$dolroot}\n";
echo "Database           : {$databasename}\n";
echo "Rewrite version    : {$module->version}\n";
echo "Installed version   : ".getExistingConstant('MULTICOMPANY_MAIN_VERSION')."\n";
echo "Mode               : ".($dryrun ? "DRY RUN (nothing will be written)" : "MIGRATE")."\n";
echo "\n";


/*
 * Step 1: llx_entity table and its columns
 */

if (!tableExists('entity')) {
	$createsql = "CREATE TABLE ".MAIN_DB_PREFIX."entity(";
	$createsql .= " rowid integer AUTO_INCREMENT PRIMARY KEY";
	$createsql .= ", label varchar(255) NOT NULL";
	$createsql .= ", description text";
	$createsql .= ", url varchar(255)";
	$createsql .= ", datec datetime";
	$createsql .= ", tms timestamp";
	$createsql .= ", fk_user_creat integer";
	$createsql .= ", fk_user_modif integer";
	$createsql .= ", entity integer DEFAULT 1 NOT NULL";
	$createsql .= ", visible tinyint DEFAULT 1 NOT NULL";
	$createsql .= ", active tinyint DEFAULT 1 NOT NULL";
	$createsql .= ", rang integer DEFAULT 0 NOT NULL";
	$createsql .= ", options text";
	$createsql .= ") ENGINE=innodb";

	if (!$dryrun) {
		if (!$db->query($createsql)) {
			$checks['table entity'] = "FAILED: ".$db->lasterror();
		} else {
			$checks['table entity'] = "created";
			$actions[] = "created table llx_entity";
		}
	} else {
		$checks['table entity'] = "would be created";
	}
} else {
	$checks['table entity'] = "OK";
}

addColumnIfMissing('entity', 'url', "url varchar(255) NULL");
addColumnIfMissing('entity', 'options', "options text NULL");
addColumnIfMissing('entity', 'rang', "rang integer DEFAULT 0 NOT NULL");
addColumnIfMissing('entity', 'visible', "visible tinyint DEFAULT 1 NOT NULL");
addColumnIfMissing('entity', 'active', "active tinyint DEFAULT 1 NOT NULL");
addColumnIfMissing('entity', 'fk_user_modif', "fk_user_modif integer NULL");


/*
 * Step 2: llx_entity_element_sharing table and its index
 */

if (!tableExists('entity_element_sharing')) {
	$createsql = "CREATE TABLE ".MAIN_DB_PREFIX."entity_element_sharing(";
	$createsql .= " rowid integer AUTO_INCREMENT PRIMARY KEY";
	$createsql .= ", entity integer NOT NULL";
	$createsql .= ", element varchar(64) NOT NULL";
	$createsql .= ", fk_element integer NOT NULL";
	$createsql .= ", datec datetime";
	$createsql .= ", fk_user_creat integer";
	$createsql .= ") ENGINE=innodb";

	if (!$dryrun) {
		if (!$db->query($createsql)) {
			$checks['table entity_element_sharing'] = "FAILED: ".$db->lasterror();
		} else {
			$checks['table entity_element_sharing'] = "created";
			$actions[] = "created table llx_entity_element_sharing";
		}
	} else {
		$checks['table entity_element_sharing'] = "would be created";
	}
} else {
	$checks['table entity_element_sharing'] = "OK";
}

if (tableExists('entity_element_sharing') || $dryrun) {
	if (!indexExists('entity_element_sharing', 'idx_entity_element_sharing')) {
		$indexsql = "ALTER TABLE ".MAIN_DB_PREFIX."entity_element_sharing";
		$indexsql .= " ADD INDEX idx_entity_element_sharing (element, fk_element, entity)";

		if (!$dryrun && tableExists('entity_element_sharing')) {
			if (!$db->query($indexsql)) {
				$checks['index idx_entity_element_sharing'] = "FAILED: ".$db->lasterror();
			} else {
				$checks['index idx_entity_element_sharing'] = "created";
				$actions[] = "added index idx_entity_element_sharing";
			}
		} elseif ($dryrun) {
			$checks['index idx_entity_element_sharing'] = "would be created";
		}
	} else {
		$checks['index idx_entity_element_sharing'] = "OK";
	}
}


/*
 * Step 3: master entity row
 */

$numentities = 0;
$sql = "SELECT COUNT(*) as nb FROM ".MAIN_DB_PREFIX."entity";
$resql = $db->query($sql);
if ($resql) {
	$obj = $db->fetch_object($resql);
	$numentities = ($obj ? (int) $obj->nb : 0);
	$db->free($resql);
}

if (!tableExists('entity')) {
	$checks['master entity row'] = "SKIPPED (llx_entity missing)";
} elseif ($numentities == 0) {
	$insertsql = "INSERT INTO ".MAIN_DB_PREFIX."entity (rowid, label, description, datec, fk_user_creat)";
	$insertsql .= " VALUES (1, 'Master entity', 'First entity of this Dolibarr installation'";
	$insertsql .= ", '".$db->idate(dol_now())."', 0)";

	if (!$dryrun) {
		if (!$db->query($insertsql)) {
			$checks['master entity row'] = "FAILED: ".$db->lasterror();
		} else {
			$checks['master entity row'] = "created";
			$actions[] = "created master entity row (rowid 1)";
		}
	} else {
		$checks['master entity row'] = "would be created";
	}
} else {
	$checks['master entity row'] = "OK ({$numentities} entities found)";
}


/*
 * Step 4: constants backfill (only the absent ones, existing values are kept)
 */

$addedconstants = 0;
foreach ($module->const as $key => $const) {
	$constname = $const[0];
	$consttype = $const[1];
	$constvalue = $const[2];

	if (getExistingConstant($constname) === null) {
		if (!$dryrun) {
			dolibarr_set_const($db, $constname, $constvalue, $consttype, 0, '', 0);
		}
		$addedconstants++;
		$actions[] = "added constant {$constname}";
	}
}
$checks['module constants'] = "OK ({$addedconstants} added)".($addedconstants && $dryrun ? " [simulated]" : "");


/*
 * Step 5: version constant
 */

$oldversion = getExistingConstant('MULTICOMPANY_MAIN_VERSION');
if ($oldversion !== $module->version) {
	if (!$dryrun) {
		dolibarr_set_const($db, 'MULTICOMPANY_MAIN_VERSION', $module->version, 'chaine', 0, '', 0);
	}
	$actions[] = "updated MULTICOMPANY_MAIN_VERSION from ".($oldversion ?: 'none')." to ".$module->version;
	$checks['version constant'] = "updated";
} else {
	$checks['version constant'] = "OK";
}


/*
 * Report
 */

echo "--- Checks ------------------------------------------------------------------\n";
foreach ($checks as $label => $status) {
	echo str_pad($label, 45).$status."\n";
}

echo "\n--- Actions ".($dryrun ? "(simulated, --dryrun)" : "(performed)")." ---------------------------\n";
if (empty($actions)) {
	echo "(nothing to do - the installation is already up to date)\n";
}
foreach ($actions as $action) {
	echo "- ".$action."\n";
}

echo "\nNotes:\n";
echo "- The module directory name, llx_const entries (MAIN_MODULE_MULTICOMPANY) and\n";
echo "  llx_rights_def rows (module 'multicompany') are identical between the historical\n";
echo "  module and this rewrite: no data has to be converted, only the files differ.\n";
echo "- After migrating, disable then re-enable the module once, from the master entity,\n";
echo "  with the superadmin account, so the core refreshes its module registration.\n";
echo ($dryrun ? "\nDry run only - nothing was written. Rerun without --dryrun to migrate.\n" : "\nMigration done.\n");

exit(0);
