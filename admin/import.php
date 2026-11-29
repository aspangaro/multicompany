<?php
/* Copyright (C) 2009-2025	Regis Houssin			<regis.houssin@inodbox.com>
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
 *	\file		/multicompany/admin/import.php
 *	\ingroup	multicompany
 *	\brief		Import an existing standalone Dolibarr database into a new entity
 *				(experimental feature, requires MULTICOMPANY_FEATURES_LEVEL > 1)
 *
 *				The import keeps the source rowids, so it is only possible when
 *				those ids are free in the target tables: the tool checks every
 *				collision before writing anything and aborts on the first one.
 */

// Load Dolibarr environment
require '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/database.lib.php';
dol_include_once('/multicompany/class/dao_multicompany.class.php');
dol_include_once('/multicompany/lib/multicompany.lib.php');

// Access control: the import can only be run by the superadmin
if (empty($user->admin) || !empty($user->entity)) {
	accessforbidden();
}
if (getDolGlobalInt('MULTICOMPANY_FEATURES_LEVEL') <= 1) {
	accessforbidden();
}

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */
$langs->loadLangs(array("admin", "companies"));
$langs->load('multicompany@multicompany');

$action = GETPOST('action', 'aZ09');

// The main data tables to import, in dependency order, with their extrafields table
$importtables = array(
	'societe'	=> array('extrafields' => 'societe_extrafields'),
	'socpeople'	=> array('extrafields' => 'socpeople_extrafields'),
	'product'	=> array('extrafields' => 'product_extrafields'),
	'categorie'	=> array('extrafields' => 'categorie_extrafields')
);


/*
 * Helpers
 */

/**
 * Open a connection to a source Dolibarr database
 *
 * @param	string	$type		Database driver ('mysqli', 'pgsql', ...)
 * @param	string	$host		Host
 * @param	int		$port		Port
 * @param	string	$user		User
 * @param	string	$pass		Password
 * @param	string	$name		Database name
 * @return	DoliDB|int			The DoliDB handler, or -1 if the connection failed
 */
function mcOpenSourceDatabase($type, $host, $port, $user, $pass, $name)
{
	$dbhandle = getDoliDBInstance($type, $host, $user, $pass, $name, $port);
	if (!is_object($dbhandle) || !$dbhandle->connected) {
		return -1;
	}

	return $dbhandle;
}

/**
 * Return the columns of a table on a given connection
 *
 * @param	DoliDB	$sourcedb	Database handler
 * @param	string	$prefix		Table prefix on the source database
 * @param	string	$table		Table name without prefix
 * @return	array				Column names
 */
function mcSourceColumns($sourcedb, $prefix, $table)
{
	$columns = array();
	$fields = $sourcedb->DDLInfoTable($prefix.$table);
	if (is_array($fields)) {
		foreach ($fields as $field) {
			if (is_array($field) && !empty($field[0])) {
				$columns[] = $field[0];
			}
		}
	}

	return $columns;
}

/**
 * Copy the rows of one table from the source database into the target entity.
 * Keeps the source rowids: the caller must have checked the collisions before.
 *
 * @param	DoliDB	$sourcedb		Source database handler
 * @param	string	$sourceprefix	Source table prefix
 * @param	string	$table			Table name without prefix
 * @param	bool	$hasentity		Whether the table has an entity column
 * @param	int		$newentity		Target entity id
 * @param	int[]	$parentids		When the table has no entity column, copy only rows whose fk_object is in this list
 * @return	int						Number of imported rows, <0 if KO
 */
function mcImportTable($sourcedb, $sourceprefix, $table, $hasentity, $newentity, $parentids = array())
{
	global $db;

	$columns = mcSourceColumns($sourcedb, $sourceprefix, $table);
	if (empty($columns)) {
		return -1;
	}

	$sql = "SELECT ".join(", ", $columns);
	$sql .= " FROM ".$sourceprefix.$table;
	if ($hasentity) {
		$sql .= " WHERE entity = 1";
	} elseif (!empty($parentids)) {
		$sql .= " WHERE fk_object IN (".$sourcedb->sanitize(join(", ", array_map('intval', $parentids))).")";
	} else {
		return 0;
	}

	$resql = $sourcedb->query($sql);
	if (!$resql) {
		return -1;
	}

	$rows = array();
	while ($obj = $sourcedb->fetch_object($resql)) {
		$rows[] = $obj;
	}
	$sourcedb->free($resql);

	$nb = 0;
	foreach ($rows as $obj) {
		$sqlinsert = "INSERT INTO ".MAIN_DB_PREFIX.$db->sanitize($table)." (";
		$sqlinsert .= join(", ", $columns);
		$sqlinsert .= ") VALUES (";
		$first = true;
		foreach ($columns as $column) {
			$sqlinsert .= ($first ? '' : ', ');
			$first = false;
			$value = $obj->$column;
			if ($hasentity && $column == 'entity') {
				$sqlinsert .= ((int) $newentity);
			} elseif (is_null($value)) {
				$sqlinsert .= "null";
			} elseif (is_numeric($value) && (string) (int) $value === (string) $value) {
				$sqlinsert .= ((int) $value);
			} else {
				$sqlinsert .= "'".$db->escape((string) $value)."'";
			}
		}
		$sqlinsert .= ")";

		if (!$db->query($sqlinsert)) {
			return -1;
		}
		$nb++;
	}

	return $nb;
}

/**
 * Check that the target table has no row with one of the source ids
 *
 * @param	DoliDB	$sourcedb		Source database handler
 * @param	string	$sourceprefix	Source table prefix
 * @param	string	$table			Table name without prefix
 * @param	bool	$hasentity		Whether the table has an entity column
 * @return	int[]|int				Array of source rowids (entity filter applied), or -1 if a collision was found
 */
function mcCheckCollisions($sourcedb, $sourceprefix, $table, $hasentity)
{
	global $db;

	$sql = "SELECT rowid FROM ".$sourceprefix.$table;
	if ($hasentity) {
		$sql .= " WHERE entity = 1";
	}
	$resql = $sourcedb->query($sql);
	if (!$resql) {
		return -1;
	}

	$ids = array();
	while ($obj = $sourcedb->fetch_object($resql)) {
		$ids[] = (int) $obj->rowid;
	}
	$sourcedb->free($resql);

	if (empty($ids)) {
		return array();
	}

	$sql = "SELECT COUNT(*) as nb FROM ".MAIN_DB_PREFIX.$db->sanitize($table);
	$sql .= " WHERE rowid IN (".$db->sanitize(join(", ", $ids)).")";
	$resql = $db->query($sql);
	if ($resql) {
		$obj = $db->fetch_object($resql);
		$db->free($resql);
		if ($obj && $obj->nb > 0) {
			return -1;
		}
	}

	return $ids;
}


/*
 * Actions
 */

$report = array();
$error = 0;

if ($action == 'test' || $action == 'import') {
	$sourcetype = GETPOST('sourcetype', 'aZ09');
	$sourcehost = GETPOST('sourcehost', 'alpha');
	$sourceport = GETPOSTINT('sourceport');
	$sourceuser = GETPOST('sourceuser', 'alpha');
	$sourcepass = GETPOST('sourcepass', 'none');
	$sourcename = GETPOST('sourcename', 'alpha');
	$sourceprefix = GETPOST('sourceprefix', 'aZ09');
	if (empty($sourceprefix)) {
		$sourceprefix = 'llx_';
	}

	$sourcedb = mcOpenSourceDatabase($sourcetype, $sourcehost, $sourceport, $sourceuser, $sourcepass, $sourcename);
	if ($sourcedb === -1) {
		setEventMessages($langs->trans("ImportSourceConnectionFailed"), null, 'errors');
		$action = '';
	} else {
		// Count what would be imported
		foreach ($importtables as $table => $tableparams) {
			$columns = mcSourceColumns($sourcedb, $sourceprefix, $table);
			$hasentity = in_array('entity', $columns);

			$ids = mcCheckCollisions($sourcedb, $sourceprefix, $table, $hasentity);
			if ($ids === -1) {
				$report[$table] = $langs->trans("ImportIdCollision");
				$error++;
			} else {
				$report[$table] = count($ids);
			}
		}

		if ($action == 'test') {
			$sourcedb->close();
			$action = 'testresult';
		} elseif (empty($error)) {
			$targetlabel = GETPOST('targetlabel', 'alpha');
			$copydocuments = GETPOSTINT('copydocuments');
			$sourcedocroot = GETPOST('sourcedocroot', 'alpha');

			if (empty($targetlabel)) {
				setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("Label")), null, 'errors');
				$error++;
			} else {
				$db->begin();

				// 1) create the target entity
				$dao = new DaoMulticompany($db);
				$dao->label = $targetlabel;
				$dao->description = $langs->trans("ImportedFromDatabase", $sourcename);
				$dao->visible = 1;
				$dao->active = 1;
				$dao->options = array('sharings' => array(), 'importedfrom' => $sourcename);
				$newentityid = $dao->create($user, false);
				if ($newentityid < 0) {
					$error++;
					setEventMessages($dao->error, $dao->errors, 'errors');
				}

				// 2) copy the source llx_const rows (entity 1) into the new entity
				if (empty($error)) {
					$sql = "SELECT name, type, value, note, visible FROM ".$sourceprefix."const WHERE entity = 1";
					$resql = $sourcedb->query($sql);
					if ($resql) {
						$nbconst = 0;
						while ($obj = $sourcedb->fetch_object($resql)) {
							$sqlinsert = "INSERT INTO ".MAIN_DB_PREFIX."const (name, type, value, note, visible, entity)";
							$sqlinsert .= " VALUES ('".$db->escape($obj->name)."', '".$db->escape($obj->type)."'";
							$sqlinsert .= ", '".$db->escape($obj->value)."', ".($obj->note !== null ? "'".$db->escape($obj->note)."'" : "null");
							$sqlinsert .= ", ".((int) $obj->visible).", ".((int) $newentityid).")";
							if (!$db->query($sqlinsert)) {
								$error++;
								setEventMessages($db->lasterror(), null, 'errors');
								break;
							}
							$nbconst++;
						}
						$sourcedb->free($resql);
						$report['const'] = $nbconst;
					} else {
						$error++;
						setEventMessages($langs->trans("ImportSourceReadFailed"), null, 'errors');
					}
				}

				// 3) copy the data tables, main tables first then their extrafields
				if (empty($error)) {
					foreach ($importtables as $table => $tableparams) {
						$columns = mcSourceColumns($sourcedb, $sourceprefix, $table);
						$hasentity = in_array('entity', $columns);

						$ids = mcCheckCollisions($sourcedb, $sourceprefix, $table, $hasentity);
						if ($ids === -1) {
							$error++;
							$report[$table] = $langs->trans("ImportIdCollision");
							break;
						}

						$nbrows = mcImportTable($sourcedb, $sourceprefix, $table, $hasentity, $newentityid);
						if ($nbrows < 0) {
							$error++;
							$report[$table] = $langs->trans("ImportFailed");
							break;
						}
						$report[$table] = $nbrows;

						// extrafields of this table (no entity column, rows follow the parent ids)
						if (!empty($tableparams['extrafields'])) {
							$nbrows = mcImportTable($sourcedb, $sourceprefix, $tableparams['extrafields'], false, $newentityid, $ids);
							if ($nbrows < 0) {
								$error++;
								$report[$tableparams['extrafields']] = $langs->trans("ImportFailed");
								break;
							}
							$report[$tableparams['extrafields']] = $nbrows;
						}
					}
				}

				if (empty($error)) {
					$db->commit();
					setEventMessages($langs->trans("ImportDone", $targetlabel), null);
				} else {
					$db->rollback();
					setEventMessages($langs->trans("ImportFailed"), null, 'errors');
				}

				// 4) documents directory copy (after the DB commit: not rollbackable)
				if (empty($error) && !empty($copydocuments) && !empty($sourcedocroot) && is_dir($sourcedocroot)) {
					$handle = @opendir($sourcedocroot);
					if ($handle) {
						while (($entry = readdir($handle)) !== false) {
							if ($entry == '.' || $entry == '..' || !is_dir($sourcedocroot.'/'.$entry)) {
								continue;
							}
							dolCopyDir($sourcedocroot.'/'.$entry, DOL_DATA_ROOT.'/'.$newentityid.'/'.$entry, 1, 1);
						}
						closedir($handle);
					}
				}

				$sourcedb->close();
				$action = 'importresult';
			}
		}
	}
}


/*
 * View
 */

$form = new Form($db);

llxHeader('', $langs->trans("MultiCompany").' - '.$langs->trans("DolibarrImport"));

$head = multicompany_prepare_head();
print dol_get_fiche_head($head, 'import', $langs->trans("MultiCompany"), -1, 'fa-globe');

print '<div class="opacitymedium">'.$langs->trans("ImportDesc").'</div>';
print '<br>';

// Connection and import form
print '<form action="'.$_SERVER["PHP_SELF"].'" method="post">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="import">';

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';

print '<tr class="liste_titre">';
print '<td class="titlefield">'.$langs->trans("SourceDatabase").'</td>';
print '<td></td>';
print '</tr>';

print '<tr class="oddeven"><td>'.$langs->trans("Type").'</td>';
print '<td><select class="flat" name="sourcetype"><option value="mysqli">MySQL / MariaDB</option><option value="pgsql">PostgreSQL</option></select></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans("Host").'</td>';
print '<td><input type="text" name="sourcehost" value="127.0.0.1"></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans("Port").'</td>';
print '<td><input type="text" name="sourceport" value="3306"></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans("User").'</td>';
print '<td><input type="text" name="sourceuser"></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans("Password").'</td>';
print '<td><input type="password" name="sourcepass"></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans("DatabaseName").'</td>';
print '<td><input type="text" name="sourcename"></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans("TablePrefix").'</td>';
print '<td><input type="text" name="sourceprefix" value="llx_"></td></tr>';
print '<tr class="oddeven"><td>'.$form->textwithpicto($langs->trans("SourceDocumentsRoot"), $langs->trans("SourceDocumentsRootInfo"), 1).'</td>';
print '<td><input class="minwidth500" type="text" name="sourcedocroot" value="'.dol_escape_htmltag(DOL_DOCUMENT_ROOT.'/../documents').'"></td></tr>';

print '<tr class="liste_titre">';
print '<td>'.$langs->trans("TargetEntity").'</td>';
print '<td></td>';
print '</tr>';

print '<tr class="oddeven"><td class="fieldrequired">'.$langs->trans("Label").'</td>';
print '<td><input type="text" name="targetlabel"></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans("CopyDocuments").'</td>';
print '<td>'.$form->selectyesno('copydocuments', 0, 1).'</td></tr>';

print '</table>';
print '</div>';

print '<br>';
print '<div class="center">';
print '<input type="submit" class="button button-save" name="import" value="'.dol_escape_htmltag($langs->trans("LaunchImport")).'">';
print '</div>';

print '</form>';

// Result report
if (!empty($report)) {
	print '<br>';
	print load_fiche_titre($langs->trans("ImportReport"), '', 'technic');

	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre"><td>'.$langs->trans("Table").'</td><td class="right">'.$langs->trans("Value").'</td></tr>';
	foreach ($report as $reporttable => $reportvalue) {
		print '<tr class="oddeven"><td>'.dol_escape_htmltag($reporttable).'</td><td class="right">'.(is_string($reportvalue) ? dol_escape_htmltag($reportvalue) : (int) $reportvalue).'</td></tr>';
	}
	print '</table>';
	print '</div>';
}

print '<br>';
print '<div class="opacitymedium small">';
print $langs->trans("ImportLimitations");
print '</div>';

print dol_get_fiche_end();

// End of page
llxFooter();
$db->close();
