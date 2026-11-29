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
 *	\file		/multicompany/admin/options.php
 *	\ingroup	multicompany
 *	\brief		Options page of the multicompany module
 */

// Load Dolibarr environment
require '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/multicompany/class/actions_multicompany.class.php');
dol_include_once('/multicompany/lib/multicompany.lib.php');
dol_include_once('/multicompany/class/dao_multicompany.class.php');

// Access control: the options can only be managed by the superadmin
if (empty($user->admin) || !empty($user->entity)) {
	accessforbidden();
}

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */
$langs->loadLangs(array("admin"));
$langs->load('multicompany@multicompany');

$action = GETPOST('action', 'aZ09');

$mcstatic = new ActionsMulticompany($db);

// Constants of the module, saved for the whole installation (entity 0)
$constlist = array(
	'MULTICOMPANY_TRANSVERSE_MODE',
	'MULTICOMPANY_SHARINGS_ENABLED',
	'MULTICOMPANY_TEMPLATE_MANAGEMENT',
	'MULTICOMPANY_FEATURES_LEVEL',
	'MULTICOMPANY_SHARING_BYELEMENT_ENABLED',
	'MULTICOMPANY_THIRDPARTY_SHARING_ENABLED',
	'MULTICOMPANY_CONTACT_SHARING_ENABLED',
	'MULTICOMPANY_PRODUCT_SHARING_ENABLED',
	'MULTICOMPANY_CATEGORY_SHARING_ENABLED',
	'MULTICOMPANY_PROPOSAL_SHARING_ENABLED',
	'MULTICOMPANY_ORDER_SHARING_ENABLED',
	'MULTICOMPANY_INVOICE_SHARING_ENABLED',
	'MULTICOMPANY_THIRDPARTY_SHARING_BYELEMENT_ENABLED',
	'MULTICOMPANY_CONTACT_SHARING_BYELEMENT_ENABLED',
	'MULTICOMPANY_PRODUCT_SHARING_BYELEMENT_ENABLED',
	'MULTICOMPANY_CATEGORY_SHARING_BYELEMENT_ENABLED',
	'MULTICOMPANY_THIRDPARTY_SHARE_ALL_BY_DEFAULT',
	'MULTICOMPANY_CONTACT_SHARE_ALL_BY_DEFAULT',
	'MULTICOMPANY_PRODUCT_SHARE_ALL_BY_DEFAULT',
	'MULTICOMPANY_CATEGORY_SHARE_ALL_BY_DEFAULT'
);

$consttitles = array(
	'MULTICOMPANY_TRANSVERSE_MODE' => array('TransverseMode', 'TransverseModeInfo'),
	'MULTICOMPANY_SHARINGS_ENABLED' => array('Sharings', 'SharingsInfo'),
	'MULTICOMPANY_TEMPLATE_MANAGEMENT' => array('TemplateManagement', 'TemplateManagementInfo'),
	'MULTICOMPANY_FEATURES_LEVEL' => array('FeaturesLevel', 'FeaturesLevelInfo'),
	'MULTICOMPANY_SHARING_BYELEMENT_ENABLED' => array('SharingsByElement', 'SharingsByElementInfo'),
	'MULTICOMPANY_THIRDPARTY_SHARING_ENABLED' => array('ThirdpartySharing', 'ThirdpartySharingInfo'),
	'MULTICOMPANY_CONTACT_SHARING_ENABLED' => array('ContactSharing', 'ContactSharingInfo'),
	'MULTICOMPANY_PRODUCT_SHARING_ENABLED' => array('ProductSharing', 'ProductSharingInfo'),
	'MULTICOMPANY_CATEGORY_SHARING_ENABLED' => array('CategorySharing', 'CategorySharingInfo'),
	'MULTICOMPANY_PROPOSAL_SHARING_ENABLED' => array('ProposalSharing', 'ProposalSharingInfo'),
	'MULTICOMPANY_ORDER_SHARING_ENABLED' => array('OrderSharing', 'OrderSharingInfo'),
	'MULTICOMPANY_INVOICE_SHARING_ENABLED' => array('InvoiceSharing', 'InvoiceSharingInfo'),
	'MULTICOMPANY_THIRDPARTY_SHARING_BYELEMENT_ENABLED' => array('ThirdpartySharingByElement', 'SharingByElementOfElementInfo'),
	'MULTICOMPANY_CONTACT_SHARING_BYELEMENT_ENABLED' => array('ContactSharingByElement', 'SharingByElementOfElementInfo'),
	'MULTICOMPANY_PRODUCT_SHARING_BYELEMENT_ENABLED' => array('ProductSharingByElement', 'SharingByElementOfElementInfo'),
	'MULTICOMPANY_CATEGORY_SHARING_BYELEMENT_ENABLED' => array('CategorySharingByElement', 'SharingByElementOfElementInfo'),
	'MULTICOMPANY_THIRDPARTY_SHARE_ALL_BY_DEFAULT' => array('ThirdpartyShareAllByDefault', 'ShareAllByDefaultInfo'),
	'MULTICOMPANY_CONTACT_SHARE_ALL_BY_DEFAULT' => array('ContactShareAllByDefault', 'ShareAllByDefaultInfo'),
	'MULTICOMPANY_PRODUCT_SHARE_ALL_BY_DEFAULT' => array('ProductShareAllByDefault', 'ShareAllByDefaultInfo'),
	'MULTICOMPANY_CATEGORY_SHARE_ALL_BY_DEFAULT' => array('CategoryShareAllByDefault', 'ShareAllByDefaultInfo')
);


/*
 * Actions
 */

if ($action == 'set' || $action == 'del') {
	$name = GETPOST('name', 'aZ09');
	$value = GETPOST('value', 'alpha');

	if (in_array($name, $constlist)) {
		if ($action == 'set') {
			dolibarr_set_const($db, $name, ($value !== '' ? $value : 1), 'chaine', 0, '', 0);
		} else {
			dolibarr_del_const($db, $name, 0);
		}
	}

	header("Location: ".$_SERVER["PHP_SELF"]);
	exit;
}


if ($action == 'savedicts' && $user->admin && empty($user->entity)) {
	$dicts = mcGetCustomDicts();
	foreach (array_keys($dicts) as $dicttable) {
		$mode = GETPOST('dict_'.$dicttable, 'int');
		if ($mode === '' || $mode === null) {
			$mode = 0;
		}
		$mode = max(0, min(2, (int) $mode));
		dolibarr_set_const($db, 'MULTICOMPANY_'.strtoupper($dicttable).'_CUSTOM_ENABLED', $mode, 'chaine', 0, '', 0);
	}

	// Per-entity LDAP authentication switch
	$ldapuseentity = GETPOSTINT('MULTICOMPANY_LDAP_AUTH_USE_ENTITY_CONFIG');
	dolibarr_set_const($db, "MULTICOMPANY_LDAP_AUTH_USE_ENTITY_CONFIG", $ldapuseentity, 'chaine', 0, '', 0);

	setEventMessages($langs->trans("DictionariesConfigurationSaved"), null);

	header("Location: ".$_SERVER["PHP_SELF"]);
	exit;
}


/*
 * View
 */

$form = new Form($db);

$help_url = '';

llxHeader('', $langs->trans("MultiCompany").' - '.$langs->trans("Options"), $help_url);

// Tabs
$head = multicompany_prepare_head();
print dol_get_fiche_head($head, 'options', $langs->trans("MultiCompany"), -1, 'fa-globe');

print '<div class="opacitymedium">'.$langs->trans("OptionsDesc").'</div>';
print '<br>';

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';

print '<tr class="liste_titre">';
print '<td>'.$langs->trans("Option").'</td>';
print '<td class="center">'.$langs->trans("Status").'</td>';
print '<td class="center">'.$langs->trans("Action").'</td>';
print '</tr>';

foreach ($constlist as $constname) {
	$titles = $consttitles[$constname];

	print '<tr class="oddeven">';
	print '<td>';
	print '<span class="pictofixedwidth">'; // placeholder to keep alignment with switches
	print '</span>';
	print $langs->trans($titles[0]);
	print ' <span class="opacitymedium">('.$constname.')</span>';
	if (!empty($titles[1])) {
		print ' '.$form->textwithpicto('', $langs->trans($titles[1]), 1, 'help');
	}
	print '</td>';

	// Status
	print '<td class="center">';
	print (getDolGlobalInt($constname) ? $langs->trans("Enabled") : $langs->trans("Disabled"));
	print '</td>';

	// Action
	print '<td class="center">';
	if (getDolGlobalInt($constname)) {
		$url = $_SERVER["PHP_SELF"].'?action=del&name='.$constname.'&token='.newToken();
		print '<a class="reposition" href="'.dol_escape_htmltag($url).'">'.$langs->trans("Disable").'</a>';
	} else {
		$url = $_SERVER["PHP_SELF"].'?action=set&name='.$constname.'&value=1&token='.newToken();
		print '<a class="reposition" href="'.dol_escape_htmltag($url).'">'.$langs->trans("Enable").'</a>';
	}
	print '</td>';

	print '</tr>';
}

print '</table>';
print '</div>';

// Customizable dictionaries
$dicts = mcGetCustomDicts();

print '<br>';
print load_fiche_titre($langs->trans("CustomDictionaries"), '', 'book');

print '<form action="'.$_SERVER["PHP_SELF"].'" method="post">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="savedicts">';

print '<div class="opacitymedium">'.$langs->trans("CustomDictionariesDesc").'</div>';
print '<br>';

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';

print '<tr class="liste_titre">';
print '<td>'.$langs->trans("Dictionary").'</td>';
print '<td class="center">'.$langs->trans("DictionaryMode").'</td>';
print '</tr>';

$dictmodes = array(
	0 => $langs->trans("DictionaryOfMasterEntity"),
	1 => $langs->trans("DictionaryOfCurrentEntity"),
	2 => $langs->trans("DictionaryOfCurrentAndMasterEntity")
);

foreach ($dicts as $dicttable => $dictparams) {
	$currentmode = getDolGlobalString('MULTICOMPANY_'.strtoupper($dicttable).'_CUSTOM_ENABLED');
	$currentmode = ($currentmode === '' ? 0 : (int) $currentmode);

	print '<tr class="oddeven">';
	print '<td>';
	print img_picto('', 'book', 'class="pictofixedwidth"');
	print $langs->trans($dictparams['label']);
	print ' <span class="opacitymedium">('.MAIN_DB_PREFIX.$dicttable.')</span>';
	print '</td>';
	print '<td class="center">';
	print '<select class="flat" name="dict_'.$dicttable.'">';
	foreach ($dictmodes as $modekey => $modelabel) {
		print '<option value="'.$modekey.'"'.($currentmode === $modekey ? ' selected' : '').'>'.dol_escape_htmltag($modelabel).'</option>';
	}
	print '</select>';
	print '</td>';
	print '</tr>';
}

// Per-entity LDAP authentication switch (login handler 'ldapmc')
print '<tr class="oddeven">';
print '<td>';
print img_picto('', 'globe', 'class="pictofixedwidth"');
print $langs->trans("LdapAuthUseEntityConfig");
print ' '.$form->textwithpicto('', $langs->trans("LdapAuthUseEntityConfigInfo"), 1, 'help');
print '</td>';
print '<td class="center">';
print $form->selectyesno('MULTICOMPANY_LDAP_AUTH_USE_ENTITY_CONFIG', getDolGlobalInt('MULTICOMPANY_LDAP_AUTH_USE_ENTITY_CONFIG'), 1);
print '</td>';
print '</tr>';

print '</table>';
print '</div>';

print '<div class="center">';
print '<input type="submit" class="button button-save" name="save" value="'.dol_escape_htmltag($langs->trans("Save")).'">';
print '</div>';

print '</form>';

print '<br>';
print '<div class="opacitymedium small">';
print $langs->trans("OptionsWarning");
print '</div>';

print dol_get_fiche_end();

// End of page
llxFooter();
$db->close();
