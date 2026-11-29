<?php
/* Copyright (C) 2011-2025	Regis Houssin			<regis.houssin@inodbox.com>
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
 *	\file		/multicompany/lib/multicompany.lib.php
 *	\brief		Ensemble of base functions for the MultiCompany module
 *	\ingroup	multicompany
 */

/**
 * Prepare array with list of module setup tabs
 *
 * @return	array		Array of tabs
 */
function multicompany_prepare_head()
{
	global $conf, $langs;

	$langs->load('multicompany@multicompany');

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/multicompany/admin/multicompany.php", 1);
	$head[$h][1] = $langs->trans("Entities");
	$head[$h][2] = 'entities';
	$h++;

	$head[$h][0] = dol_buildpath("/multicompany/admin/options.php", 1);
	$head[$h][1] = $langs->trans("Options");
	$head[$h][2] = 'options';
	$h++;

	$head[$h][0] = dol_buildpath("/multicompany/admin/about.php", 1);
	$head[$h][1] = $langs->trans("About");
	$head[$h][2] = 'about';
	$h++;

	complete_head_from_modules($conf, $langs, null, $head, $h, 'multicompany');

	return $head;
}

/**
 * Check multicompany version against the Dolibarr version
 *
 * @return	int		0 = OK
 *					1 = Multicompany is older than Dolibarr
 *					-1 = Dolibarr is older than MultiCompany
 *					-2 = Multicompany needs upgrade (disable/enable module)
 */
function checkMultiCompanyVersion()
{
	$out = 0;

	$dolversion = explode('.', DOL_VERSION);

	if (!getDolGlobalString('MULTICOMPANY_MAIN_VERSION')) {
		$out = -2;
	} else {
		$mcversion = explode('.', getDolGlobalString('MULTICOMPANY_MAIN_VERSION'));
		$out = version_compare($mcversion[0], $dolversion[0]);
	}

	return $out;
}

/**
 * Whether an element is configured to be shared with every eligible entity by default,
 * in which case the fine-grained sharing table stores the EXCLUSION list instead
 * of the sharing list.
 *
 * @param	string	$element	Element type (thirdparty, contact, product, category)
 * @return	bool
 */
function isSharingAllByDefault($element)
{
	return (bool) getDolGlobalInt('MULTICOMPANY_'.strtoupper($element).'_SHARE_ALL_BY_DEFAULT');
}

/**
 * Whether the current user is allowed to manage the sharing granularity of an element
 * (fine-grained "sharing by element" widget): the superadmin, or any user granted the
 * module's managesharing right (5004).
 *
 * @param	string	$element	Element type (thirdparty, contact, product, category)
 * @return	bool
 */
function userCanManageSharingGranularity($element)
{
	global $user;

	if (!is_object($user)) {
		return false;
	}

	// The superadmin manages everything
	if (!empty($user->admin) && empty($user->entity)) {
		return true;
	}

	return $user->hasRight('multicompany', 'managesharing');
}

/**
 * On/off ajax button for a MULTICOMPANY_* constant, mirroring the core
 * ajax_constantonoff() helper but keeping the entity scope of the module (entity 0),
 * so the option is set once for the whole installation.
 *
 * @param	string	$code	Name of constant
 * @return	string			HTML
 */
function ajax_mcconstantonoff($code)
{
	global $conf, $langs, $user;

	$out = "\n<!-- Ajax code to switch constant ".$code." -->".'

	<script type="text/javascript">
		$(document).ready(function() {
			$("#set_'.$code.'").click(function() {
				$.post(\''.DOL_URL_ROOT.'/core/ajax/constantonoff.php\', {
					action: "set",
					name: "'.$code.'",
					entity: "0",
					token: \''.currentToken().'\'
				}, function() {
					location.reload();
				});
			});

			$("#del_'.$code.'").click(function() {
				$.post(\''.DOL_URL_ROOT.'/core/ajax/constantonoff.php\', {
					action: "del",
					name: "'.$code.'",
					entity: "0",
					token: \''.currentToken().'\'
				}, function() {
					location.reload();
				});
			});
		});
	</script>'."\n";

	$out .= '<span id="set_'.$code.'" class="linkobject '.(getDolGlobalInt($code) ? 'hideobject' : '').'">'.img_picto($langs->trans("Disabled"), 'switch_off', '', false, 0, 0, '', '', 2).'</span>';
	$out .= '<span id="del_'.$code.'" class="linkobject '.(getDolGlobalInt($code) ? '' : 'hideobject').'">'.img_picto($langs->trans("Enabled"), 'switch_on', '', false, 0, 0, '', '', 2).'</span>';
	$out .= "\n";

	return $out;
}
