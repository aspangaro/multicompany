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
 *	\file		/multicompany/admin/about.php
 *	\ingroup	multicompany
 *	\brief		About page of the multicompany module
 */

// Load Dolibarr environment
require '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/multicompany/lib/multicompany.lib.php');

// Access control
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


/*
 * View
 */

llxHeader('', $langs->trans("MultiCompany").' - '.$langs->trans("About"));

$head = multicompany_prepare_head();
print dol_get_fiche_head($head, 'about', $langs->trans("MultiCompany"), -1, 'fa-globe');

$version = getDolGlobalString('MULTICOMPANY_MAIN_VERSION');

print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td class="titlefield">'.$langs->trans("Infos").'</td><td></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans("Version").'</td><td>'.dol_escape_htmltag($version).'</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans("ModuleId").'</td><td>500000</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans("Editor").'</td><td>'.$langs->trans("MulticompanyCommunity").'</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans("Website").'</td><td><a href="https://github.com/aspangaro/multicompany" target="_blank">github.com/aspangaro/multicompany</a></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans("License").'</td><td><a href="https://www.gnu.org/licenses/gpl-3.0.html" target="_blank">GNU GPL v3</a></td></tr>';
print '</table>';

print '<br>';

print '<div class="opacitymedium">';
print $langs->trans("MulticompanyAboutText");
print '</div>';

print dol_get_fiche_end();

// End of page
llxFooter();
$db->close();
