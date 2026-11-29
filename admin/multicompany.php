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
 *	\file		/multicompany/admin/multicompany.php
 *	\ingroup	multicompany
 *	\brief		Entities setup page of the multicompany module
 */

// Load Dolibarr environment
require '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcompany.class.php';
dol_include_once('/multicompany/class/dao_multicompany.class.php');
dol_include_once('/multicompany/class/actions_multicompany.class.php');
dol_include_once('/multicompany/lib/multicompany.lib.php');

// Access control: the entities can only be managed by the superadmin
if (empty($user->admin) || !empty($user->entity)) {
	accessforbidden();
}

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */
$langs->loadLangs(array("admin", "companies", "dict"));
$langs->load('multicompany@multicompany');

$action = GETPOST('action', 'aZ09');
$id = GETPOSTINT('id');
$confirm = GETPOST('confirm');
$cancel = GETPOST('cancel', 'alpha');

$dao = new DaoMulticompany($db);
$mcstatic = new ActionsMulticompany($db);

$error = 0;


/*
 * Actions
 */

if ($cancel) {
	$action = '';
	header("Location: ".$_SERVER["PHP_SELF"]);
	exit;
}

if (($action == 'create' || $action == 'update') && $user->admin && empty($user->entity)) {
	$label = GETPOST('label', 'alpha');
	$description = GETPOST('description');
	$url = GETPOST('url', 'alpha');
	$name = GETPOST('name', 'alpha');
	$address = GETPOST('address');
	$town = GETPOST('town', 'alpha');
	$zipcode = GETPOST('zipcode', 'alpha');
	$country_id = GETPOSTINT('country_id');
	$state_id = GETPOSTINT('departement_id');
	$currency_code = GETPOST('currency_code', 'alpha');
	$langcode = GETPOST('main_lang_default', 'alpha');
	$visible = (GETPOST('visible', 'alpha') == 'yes' || GETPOSTINT('visible') == 1) ? 1 : 0;
	$active = (GETPOST('active', 'alpha') == 'yes' || GETPOSTINT('active') == 1) ? 1 : 0;

	if (empty($label)) {
		$error++;
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("Label")), null, 'errors');
		$action = ($action == 'update' ? 'edit' : 'create');
	}
	if (empty($name)) {
		$error++;
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("EntityCompanyName")), null, 'errors');
		$action = ($action == 'update' ? 'edit' : 'create');
	}

	// Label must be unique
	if (empty($error)) {
		$ret = $dao->getEntities(false, array(), true);
		if ($ret > 0) {
			foreach ($dao->entities as $entity) {
				if ($action == 'update' && $entity->id == $id) {
					continue;
				}
				if (dol_strtolower($entity->label) == dol_strtolower($label)) {
					$error++;
				}
			}
			if ($error) {
				setEventMessages($langs->trans("ErrorEntityLabelAlreadyExist"), null, 'errors');
				$action = ($action == 'update' ? 'edit' : 'create');
			}
		}
	}

	$templateid = GETPOSTINT('templateid');

	if (empty($error)) {
		$db->begin();

		if ($action == 'create') {
			$dao = new DaoMulticompany($db);
			$dao->label = $label;
			$dao->description = $description;
			$dao->url = $url;
			$dao->visible = (!empty($visible) ? 1 : 0);
			$dao->active = (!empty($active) ? 1 : 0);
			$dao->options = array('sharings' => array());
			if (!empty($templateid)) {
				// Keep a record of the source template on the created entity
				$dao->options['createdfromtemplate'] = (int) $templateid;
			}

			$ret = $dao->create($user);
			if ($ret < 0) {
				$error++;
				setEventMessages($dao->error, $dao->errors, 'errors');
			} elseif (!empty($templateid)) {
				// Seed the new entity with a copy of the template's own llx_const and
				// boxes definitions rows (module states, boxes activation, ...)
				$sqlcopy = "INSERT INTO ".MAIN_DB_PREFIX."const (name, type, value, note, visible, entity)";
				$sqlcopy .= " SELECT name, type, value, note, visible, ".((int) $dao->id);
				$sqlcopy .= " FROM ".MAIN_DB_PREFIX."const WHERE entity = ".((int) $templateid);
				if (!$db->query($sqlcopy)) {
					$error++;
					setEventMessages($db->lasterror(), null, 'errors');
				}

				$sqlboxes = "INSERT INTO ".MAIN_DB_PREFIX."boxes_def (file, title, note, position, entity)";
				$sqlboxes .= " SELECT file, title, note, position, ".((int) $dao->id);
				$sqlboxes .= " FROM ".MAIN_DB_PREFIX."boxes_def WHERE entity = ".((int) $templateid);
				$db->query($sqlboxes);	// boxes are not blocking on failure
			}
		} else {
			$ret = $dao->fetch($id, null, false);
			if ($ret < 0) {
				$error++;
				setEventMessages($langs->trans("ErrorEntityIsNotValid"), null, 'errors');
			} else {
				$dao->label = $label;
				$dao->description = $description;
				$dao->url = $url;

				if (getDolGlobalInt('MULTICOMPANY_SHARINGS_ENABLED')) {
					foreach ($mcstatic->sharingelements as $element => $params) {
						if (!getDolGlobalInt($params['constname'])) {
							continue;
						}
						if ($params['type'] == 'object' && ($params['mandatory'] ?? '') == 'thirdparty'
							&& !getDolGlobalInt('MULTICOMPANY_THIRDPARTY_SHARING_ENABLED')) {
							continue;
						}
						$shareentities = GETPOST($element.'_to', 'array');
						$shareentities = array_unique(array_map('intval', $shareentities));
						// Drop the hidden empty marker and any invalid value
						$cleanlist = array();
						foreach ($shareentities as $shareentity) {
							if ((int) $shareentity > 0) {
								$cleanlist[] = (int) $shareentity;
							}
						}
						$shareentities = $cleanlist;
						sort($shareentities);
						$dao->options['sharings'][$element] = (!empty($shareentities) ? $shareentities : null);
					}
				}

				$ret = $dao->update($dao->id, $user);
				if ($ret <= 0) {
					$error++;
					setEventMessages($dao->error, $dao->errors, 'errors');
				}
			}
		}

		if (empty($error)) {
			// Company identity of the entity, stored as its own constants
			$country = getCountry($country_id, 'all');
			$country_code = $country['code'];
			$country_label = $country['label'];

			dolibarr_set_const($db, "MAIN_INFO_SOCIETE_COUNTRY", $country_id.':'.$country_code.':'.$country_label, 'chaine', 0, '', $dao->id);
			dolibarr_set_const($db, "MAIN_INFO_SOCIETE_NOM", $name, 'chaine', 0, '', $dao->id);
			dolibarr_set_const($db, "MAIN_INFO_SOCIETE_ADDRESS", $address, 'chaine', 0, '', $dao->id);
			dolibarr_set_const($db, "MAIN_INFO_SOCIETE_TOWN", $town, 'chaine', 0, '', $dao->id);
			dolibarr_set_const($db, "MAIN_INFO_SOCIETE_ZIP", $zipcode, 'chaine', 0, '', $dao->id);
			dolibarr_set_const($db, "MAIN_INFO_SOCIETE_STATE", $state_id, 'chaine', 0, '', $dao->id);
			dolibarr_set_const($db, "MAIN_MONNAIE", $currency_code, 'chaine', 0, '', $dao->id);
			dolibarr_set_const($db, "MAIN_LANG_DEFAULT", $langcode, 'chaine', 0, '', $dao->id);
		}

		if (empty($error)) {
			$db->commit();
			setEventMessages($langs->trans("EntitySaved"), null);
			header("Location: ".$_SERVER["PHP_SELF"]);
			exit;
		} else {
			$db->rollback();
		}
	}
}

if ($action == 'setstatus' && $user->admin && empty($user->entity)) {
	$type = GETPOST('type', 'aZ09');
	$value = GETPOSTINT('value');

	$ret = $dao->setEntity($id, $type, $value);
	if ($ret < 0) {
		setEventMessages($dao->error, $dao->errors, 'errors');
	}

	$action = '';
}

if ($action == 'confirm_delete' && $confirm == 'yes' && $user->admin && empty($user->entity)) {
	$deletedocuments = GETPOSTINT('deletedocuments');

	$ret = $dao->delete($id, true, $deletedocuments, false);
	if (empty($ret['result']) || $ret['result'] < 0) {
		setEventMessages($ret['error'], null, 'errors');
	} else {
		$message = $langs->trans("EntityDeleted");
		if (!empty($ret['report']['warnings'])) {
			$message .= ' - '.implode(' ', $ret['report']['warnings']);
		}
		setEventMessages($message, null);
	}

	$action = '';
}


/*
 * View
 */

$form = new Form($db);
$formcompany = new FormCompany($db);

$help_url = '';
$page_name = "MultiCompanySetup";

llxHeader('', $langs->trans("MultiCompany").' - '.$langs->trans("Entities"), $help_url);

// Direct delete of the master entity must never happen
if ($id == 1 && in_array($action, array('delete', 'confirm_delete'))) {
	$action = '';
}

if ($action == 'delete' && $id > 1) {
	$ret = $dao->fetch($id, null, false);
	if ($ret > 0) {
		print $form->formconfirm($_SERVER["PHP_SELF"].'?id='.((int) $id), $langs->trans("DeleteEntity"), $langs->trans("ConfirmDeleteEntity", $dao->label), "confirm_delete", '', "", 0, 300, 500);
	}
}

if ($action == 'create' || $action == 'edit') {
	$daoedit = new DaoMulticompany($db);
	if ($action == 'edit') {
		$ret = $daoedit->fetch($id, null, false);
		if ($ret <= 0) {
			$langs->load("errors");
			setEventMessages($langs->trans("ErrorEntityIsNotValid"), null, 'errors');
			$action = '';
		}
	}

	if ($action == 'create' || $action == 'edit') {
		if ($action == 'edit') {
			$daoedit->getConstants();
		}

		print load_fiche_titre(($action == 'edit' ? $langs->trans("EditEntity") : $langs->trans("NewEntity")), '', 'title_setup');

		print '<form action="'.$_SERVER["PHP_SELF"].'" method="post">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="'.($action == 'edit' ? 'update' : 'create').'">';
		if ($action == 'edit') {
			print '<input type="hidden" name="id" value="'.((int) $daoedit->id).'">';
		}

		print '<table class="border centpercent">';

		// Label
		$label = GETPOSTISSET('label') ? GETPOST('label', 'alpha') : ($action == 'edit' ? $daoedit->label : '');
		print '<tr><td class="fieldrequired">'.$langs->trans("Label").'</td>';
		print '<td><input class="minwidth300" type="text" name="label" value="'.dol_escape_htmltag($label).'"></td></tr>';

		// Description
		$description = GETPOSTISSET('description') ? GETPOST('description', 'restricthtml') : ($action == 'edit' ? $daoedit->description : '');
		print '<tr><td class="tdtop">'.$langs->trans("Description").'</td>';
		print '<td><textarea class="quatrevingtpercent" name="description" rows="3">'.dol_escape_htmltag($description).'</textarea></td></tr>';

		// Url
		$urlvalue = GETPOSTISSET('url') ? GETPOST('url', 'alpha') : ($action == 'edit' ? $daoedit->url : '');
		print '<tr><td>'.$langs->trans("RedirectDomainName").'</td>';
		print '<td><input class="minwidth300" type="text" name="url" value="'.dol_escape_htmltag($urlvalue).'"></td>';
		print '<td class="opacitymedium">'.$langs->trans("RedirectDomainNameInfo").'</td></tr>';

		// Creation from a template entity (MULTICOMPANY_TEMPLATE_MANAGEMENT)
		if ($action == 'create' && getDolGlobalInt('MULTICOMPANY_TEMPLATE_MANAGEMENT')) {
			$daoedit->getEntities(false, array(), true);
			$templates = array();
			foreach ($daoedit->entities as $entitycandidate) {
				if ($entitycandidate->visible == 2) {
					$templates[$entitycandidate->id] = $entitycandidate->label;
				}
			}
			if (!empty($templates)) {
				print '<tr><td>'.$langs->trans("CreateFromTemplate").'</td>';
				print '<td colspan="2">';
				print img_picto('', 'clone', 'class="pictofixedwidth"');
				print '<select class="flat" name="templateid">';
				print '<option value="0" selected>'.$langs->trans("NoTemplate").'</option>';
				foreach ($templates as $templatekey => $templatelabel) {
					print '<option value="'.((int) $templatekey).'">'.dol_escape_htmltag($templatelabel).'</option>';
				}
				print '</select>';
				print '</td></tr>';
			}
		}

		// Visible / Active (the yesno select posts 'yes'/'no', the entity row stores 0/1)
		$visible = GETPOSTISSET('visible') ? ((GETPOST('visible', 'alpha') == 'yes' || GETPOSTINT('visible') == 1) ? 1 : 0) : ($action == 'edit' ? $daoedit->visible : 1);
		$active = GETPOSTISSET('active') ? ((GETPOST('active', 'alpha') == 'yes' || GETPOSTINT('active') == 1) ? 1 : 0) : ($action == 'edit' ? $daoedit->active : 1);
		print '<tr><td>'.$langs->trans("Visible").'</td>';
		print '<td>'.$form->selectyesno('visible', $visible, 1).'</td></tr>';
		print '<tr><td>'.$langs->trans("Active").'</td>';
		print '<td>'.$form->selectyesno('active', $active, 1).'</td></tr>';

		// Company identity
		$name = GETPOSTISSET('name') ? GETPOST('name', 'alpha') : ($action == 'edit' ? $daoedit->name : '');
		$address = GETPOSTISSET('address') ? GETPOST('address', 'restricthtml') : ($action == 'edit' ? $daoedit->address : '');
		$town = GETPOSTISSET('town') ? GETPOST('town', 'alpha') : ($action == 'edit' ? $daoedit->town : '');
		$zipcode = GETPOSTISSET('zipcode') ? GETPOST('zipcode', 'alpha') : ($action == 'edit' ? $daoedit->zip : '');
		$country_id = GETPOSTISSET('country_id') ? GETPOSTINT('country_id') : ($action == 'edit' ? (int) $daoedit->country_id : 0);
		$currency_code = GETPOSTISSET('currency_code') ? GETPOST('currency_code', 'alpha') : ($action == 'edit' ? $daoedit->currency_code : '');

		print '<tr><td class="fieldrequired">'.$langs->trans("EntityCompanyName").'</td>';
		print '<td colspan="2"><input class="minwidth300" type="text" name="name" value="'.dol_escape_htmltag($name).'"></td></tr>';
		print '<tr><td class="tdtop">'.$langs->trans("EntityCompanyAddress").'</td>';
		print '<td colspan="2"><textarea class="quatrevingtpercent" name="address" rows="2">'.dol_escape_htmltag($address).'</textarea></td></tr>';
		print '<tr><td>'.$langs->trans("Zip").'</td>';
		print '<td colspan="2"><input type="text" name="zipcode" value="'.dol_escape_htmltag($zipcode).'"></td></tr>';
		print '<tr><td>'.$langs->trans("Town").'</td>';
		print '<td colspan="2"><input class="minwidth300" type="text" name="town" value="'.dol_escape_htmltag($town).'"></td></tr>';
		print '<tr><td>'.$langs->trans("Country").'</td>';
		print '<td colspan="2">';
		print img_picto('', 'globe-americas', 'class="pictofixedwidth"');
		print $formcompany->select_country($country_id, 'country_id');
		print '</td></tr>';
		print '<tr><td>'.$langs->trans("Currency").'</td>';
		print '<td colspan="2">';
		// Keep it simple and portable: a free text input for the ISO currency code
		print '<input type="text" name="currency_code" value="'.dol_escape_htmltag($currency_code).'">';
		print '</td></tr>';
		print '<tr><td>'.$langs->trans("DefaultLanguage").'</td>';
		print '<td colspan="2">';
		$langvalue = GETPOSTISSET('main_lang_default') ? GETPOST('main_lang_default', 'alpha') : ($action == 'edit' ? $daoedit->language_code : '');
		if (method_exists($form, 'selectLanguage')) {
			print img_picto('', 'language', 'class="pictofixedwidth"');
			print $form->selectLanguage($langvalue, 'main_lang_default', 1);
		} else {
			print '<input type="text" name="main_lang_default" value="'.dol_escape_htmltag($langvalue).'">';
		}
		print '</td></tr>';

		// Sharings
		if (getDolGlobalInt('MULTICOMPANY_SHARINGS_ENABLED') && $action == 'edit') {
			$daoedit->getEntities(false, array($daoedit->id), true);

			foreach ($mcstatic->sharingelements as $element => $params) {
				if (!getDolGlobalInt($params['constname'])) {
					continue;
				}
				if ($params['type'] == 'object' && ($params['mandatory'] ?? '') == 'thirdparty'
					&& !getDolGlobalInt('MULTICOMPANY_THIRDPARTY_SHARING_ENABLED')) {
					continue;
				}

				$sharelist = (!empty($daoedit->options['sharings'][$element]) && is_array($daoedit->options['sharings'][$element])) ? $daoedit->options['sharings'][$element] : array();

				print '<tr><td class="tdtop">'.$langs->trans("ShareElementWith", $langs->transnoentities(ucfirst($element))).'</td>';
				print '<td colspan="2">';
				print '<input type="hidden" name="'.$element.'_to[]" value="-1">'; // empty marker
				foreach ($daoedit->entities as $otherentity) {
					if ($otherentity->id == $daoedit->id || $otherentity->visible == 2) {
						continue;
					}
					print '<label class="multisharing"><input type="checkbox" class="flat" name="'.$element.'_to[]" value="'.((int) $otherentity->id).'"'.(in_array((int) $otherentity->id, array_map('intval', $sharelist)) ? ' checked' : '').'> ';
					print dol_escape_htmltag($otherentity->label);
					print '</label> ';
				}
				print '</td></tr>';
			}
		}

		print '</table>';

		print '<div class="center">';
		print '<input type="submit" class="button button-save" name="save" value="'.dol_escape_htmltag($langs->trans("Save")).'">';
		print ' &nbsp; ';
		print '<input type="submit" class="button button-cancel" name="cancel" value="'.dol_escape_htmltag($langs->trans("Cancel")).'">';
		print '</div>';

		print '</form>';
		print '<br>';
	}
}

if (empty($action) || $action == 'confirm_delete') {
	$head = multicompany_prepare_head();
	print dol_get_fiche_head($head, 'entities', $langs->trans("MultiCompany"), -1, 'fa-globe');

	print '<div class="opacitymedium">'.$langs->trans("MultiCompanySetupDesc").'</div>';
	print '<br>';

	$ret = $dao->getEntities(false, array(), true);
	if ($ret < 0) {
		dol_print_error($db);
	} else {
		print '<div class="div-table-responsive">';
		print '<table class="noborder centpercent">';

		print '<tr class="liste_titre">';
		print '<td>'.$langs->trans("ID").'</td>';
		print '<td>'.$langs->trans("Label").'</td>';
		print '<td class="minwidth200">'.$langs->trans("Description").'</td>';
		print '<td>'.$langs->trans("RedirectDomainName").'</td>';
		print '<td class="center">'.$langs->trans("Rank").'</td>';
		print '<td class="center">'.$langs->trans("Visible").'</td>';
		print '<td class="center">'.$langs->trans("Active").'</td>';
		print '<td class="right">'.$langs->trans("Actions").'</td>';
		print '</tr>';

		foreach ($dao->entities as $entity) {
			print '<tr class="oddeven">';

			print '<td>'.((int) $entity->id == 1 ? img_picto($langs->trans("MasterEntity"), 'star', 'class="pictofixedwidth"') : '').(int) $entity->id.'</td>';

			print '<td>';
			$editurl = $_SERVER["PHP_SELF"].'?action=edit&id='.((int) $entity->id).'&token='.newToken();
			print '<a href="'.dol_escape_htmltag($editurl).'">'.dol_escape_htmltag($entity->label).'</a>';
			if ((int) $entity->id == 1) {
				print ' <span class="opacitymedium">('.$langs->trans("MasterEntity").')</span>';
			}
			if ($entity->visible == 2) {
				print ' '.img_picto($langs->trans("TemplateOfEntity"), 'clone');
				print ' <span class="opacitymedium">('.$langs->trans("TemplateOfEntity").')</span>';
			}
			if (!empty($entity->options['createdfromtemplate'])) {
				print ' <span class="opacitymedium">('.$langs->trans("CreatedFromTemplate").')</span>';
			}
			print '</td>';

			print '<td>'.dolPrintText($entity->description).'</td>';
			print '<td>'.dolPrintLabel($entity->url).'</td>';
			print '<td class="center">'.(int) $entity->rang.'</td>';

			// Visible toggle
			print '<td class="center">';
			$toggleurl = $_SERVER["PHP_SELF"].'?action=setstatus&type=visible&id='.((int) $entity->id).'&value='.($entity->visible ? 0 : 1).'&token='.newToken();
			print '<a href="'.dol_escape_htmltag($toggleurl).'">';
			print ($entity->visible ? img_picto($langs->trans("Enabled"), 'switch_on') : img_picto($langs->trans("Disabled"), 'switch_off'));
			print '</a>';
			print '</td>';

			// Active toggle
			print '<td class="center">';
			$toggleurl = $_SERVER["PHP_SELF"].'?action=setstatus&type=active&id='.((int) $entity->id).'&value='.($entity->active ? 0 : 1).'&token='.newToken();
			print '<a href="'.dol_escape_htmltag($toggleurl).'">';
			print ($entity->active ? img_picto($langs->trans("Enabled"), 'switch_on') : img_picto($langs->trans("Disabled"), 'switch_off'));
			print '</a>';
			print '</td>';

			// Actions
			print '<td class="right nowrap">';
			$editurl = $_SERVER["PHP_SELF"].'?action=edit&id='.((int) $entity->id).'&token='.newToken();
			print '<a class="editfielda paddingleft" href="'.dol_escape_htmltag($editurl).'">'.img_picto($langs->trans("Modify"), 'edit').'</a>';
			if ((int) $entity->id > 1) {
				$deleteurl = $_SERVER["PHP_SELF"].'?action=delete&id='.((int) $entity->id).'&token='.newToken();
				print ' <a class="paddingleft" href="'.dol_escape_htmltag($deleteurl).'">'.img_picto($langs->trans("Delete"), 'delete').'</a>';
			}
			print '</td>';

			print '</tr>';
		}

		print '</table>';
		print '</div>';

		$newurl = $_SERVER["PHP_SELF"].'?action=create&token='.newToken();
		print '<div class="tabsAction">';
		print '<a class="butAction" href="'.dol_escape_htmltag($newurl).'">'.$langs->trans("NewEntity").'</a>';
		print '</div>';

		print dol_get_fiche_end();
	}
}

// End of page
llxFooter();
$db->close();
