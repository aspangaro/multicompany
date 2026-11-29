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
 *	\file		/multicompany/core/ajax/functions.php
 *	\ingroup	multicompany
 *	\brief		Ajax endpoint of the multicompany module (fine-grained sharing widget)
 */

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');	// Disabling token renewal, the token is checked at the start of the page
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
if (!defined('NOREQUIRESOC')) {
	define('NOREQUIRESOC', '1');
}

require '../../../main.inc.php';
dol_include_once('/multicompany/class/dao_multicompany.class.php');
dol_include_once('/multicompany/lib/multicompany.lib.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

$action = GETPOST('action', 'aZ09');


/*
 * Actions
 */

if ($action == 'setSharingsByElement') {
	$element = GETPOST('element', 'aZ09');
	$fk_element = GETPOSTINT('fk_element');
	$entities = GETPOST('entities', 'array');

	$outjson = array('success' => 0, 'error' => '');

	if (!in_array($element, array('thirdparty', 'contact', 'product', 'category'))) {
		$outjson['error'] = "Unsupported element '".$element."'";
	} elseif (empty($fk_element)) {
		$outjson['error'] = 'Missing record id';
	} elseif (!getDolGlobalInt('MULTICOMPANY_SHARING_BYELEMENT_ENABLED')) {
		$langs->load('multicompany@multicompany');
		$outjson['error'] = $langs->transnoentitiesnoconv("SharingByElementNotEnabled");
	} elseif (!getDolGlobalInt('MULTICOMPANY_'.strtoupper($element).'_SHARING_BYELEMENT_ENABLED')) {
		$langs->load('multicompany@multicompany');
		$outjson['error'] = $langs->transnoentitiesnoconv("SharingByElementNotEnabled");
	} elseif (!userCanManageSharingGranularity($element)) {
		$langs->load("errors");
		$outjson['error'] = $langs->transnoentitiesnoconv("ErrorForbidden");
	} else {
		$entities = array_values(array_unique(array_map('intval', $entities)));

		// In "share all by default" mode, the underlying storage holds the EXCLUSION
		// list: invert here so the caller (the card widget) always sends "share with"
		$dao = new DaoMulticompany($db);
		if (isSharingAllByDefault($element)) {
			$newelement = ($element == 'contact' ? 'thirdparty' : $element);
			$eligible = array_map('intval', array_filter(explode(',', getEntity($newelement)), 'strlen'));

			// Templates are never real sharing partners
			$dao->getEntities(false, array(), true);
			$templateids = array();
			foreach ($dao->entities as $otherentity) {
				if ($otherentity->visible == 2) {
					$templateids[] = (int) $otherentity->id;
				}
			}
			$eligible = array_diff($eligible, $templateids);

			$entities = array_values(array_diff($eligible, $entities));
		}

		$result = $dao->setSharingsByElement($element, $fk_element, $entities);
		if ($result < 0) {
			$outjson['error'] = $dao->error;
		} else {
			$outjson['success'] = 1;
		}
	}

	header('Content-Type: application/json');
	echo json_encode($outjson);
	$db->close();
	exit;
}

// No known action
header('Content-Type: application/json');
echo json_encode(array('success' => 0, 'error' => 'Unknown action'));
$db->close();
exit;
