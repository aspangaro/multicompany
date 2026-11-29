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
 *	\file		/multicompany/admin/caches.php
 *	\ingroup	multicompany
 *	\brief		Cache engines (Memcached / Redis) configuration page of the multicompany module
 */

// Load Dolibarr environment
require '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/multicompany/lib/multicompany.lib.php');

// Access control: the caches can only be managed by the superadmin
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

$constlist = array(
	'MULTICOMPANY_MEMCACHED_ENABLED',
	'MULTICOMPANY_MEMCACHED_SERVER',
	'MULTICOMPANY_REDIS_ENABLED',
	'MULTICOMPANY_REDIS_SERVER',
	'MULTICOMPANY_REDIS_PASSWORD'
);


/*
 * Actions
 */

if ($action == 'save' && $user->admin && empty($user->entity)) {
	$error = 0;

	$memcached_enabled = GETPOSTINT('memcached_enabled');
	$memcached_server = GETPOST('memcached_server', 'alpha');
	$redis_enabled = GETPOSTINT('redis_enabled');
	$redis_server = GETPOST('redis_server', 'alpha');
	$redis_password = GETPOST('redis_password', 'none'); // keep any character as is

	// Only one engine at a time
	if (!empty($memcached_enabled) && !empty($redis_enabled)) {
		$error++;
		setEventMessages($langs->trans("ErrorOnlyOneCacheEngine"), null, 'errors');
	}

	if (empty($error)) {
		dolibarr_set_const($db, "MULTICOMPANY_MEMCACHED_ENABLED", $memcached_enabled, 'chaine', 0, '', 0);
		dolibarr_set_const($db, "MULTICOMPANY_MEMCACHED_SERVER", $memcached_server, 'chaine', 0, '', 0);
		dolibarr_set_const($db, "MULTICOMPANY_REDIS_ENABLED", $redis_enabled, 'chaine', 0, '', 0);
		dolibarr_set_const($db, "MULTICOMPANY_REDIS_SERVER", $redis_server, 'chaine', 0, '', 0);
		dolibarr_set_const($db, "MULTICOMPANY_REDIS_PASSWORD", $redis_password, 'chaine', 0, '', 0);

		setEventMessages($langs->trans("CacheConfigurationSaved"), null);
	}

	$action = '';
}

if ($action == 'flush' && $user->admin && empty($user->entity)) {
	$result = mcFlushCache();
	if ($result === false) {
		$langs->load("errors");
		setEventMessages($langs->trans("ErrorCacheFlushFailed"), null, 'errors');
	} else {
		setEventMessages($langs->trans("CachesFlushed", (is_int($result) ? $result : 0)), null);
	}

	$action = '';
}


/*
 * View
 */

$form = new Form($db);

llxHeader('', $langs->trans("MultiCompany").' - '.$langs->trans("Caches"));

$head = multicompany_prepare_head();
print dol_get_fiche_head($head, 'caches', $langs->trans("MultiCompany"), -1, 'fa-globe');

print '<div class="opacitymedium">'.$langs->trans("CachesDesc").'</div>';
print '<br>';

print '<form action="'.$_SERVER["PHP_SELF"].'" method="post">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="save">';

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';

print '<tr class="liste_titre">';
print '<td class="titlefield">'.$langs->trans("CacheEngine").'</td>';
print '<td class="center">'.$langs->trans("Status").'</td>';
print '<td>'.$langs->trans("Configuration").'</td>';
print '</tr>';

// Memcached
print '<tr class="oddeven">';
print '<td>';
print img_picto('', 'server', 'class="pictofixedwidth"');
print $langs->trans("Memcached");
if (!class_exists('Memcached') && !class_exists('Memcache')) {
	print ' '.$form->textwithpicto('', $langs->trans("CacheExtensionMissingInfo"), 1, 'warning');
}
print '</td>';
print '<td class="center">';
print $form->selectyesno('memcached_enabled', getDolGlobalInt('MULTICOMPANY_MEMCACHED_ENABLED'), 1);
print '</td>';
print '<td>';
print $langs->trans("ServerAddress").' <input type="text" name="memcached_server" value="'.dol_escape_htmltag(getDolGlobalString('MULTICOMPANY_MEMCACHED_SERVER', '127.0.0.1:11211')).'">';
print '</td>';
print '</tr>';

// Redis
print '<tr class="oddeven">';
print '<td>';
print img_picto('', 'server', 'class="pictofixedwidth"');
print $langs->trans("Redis");
if (!class_exists('Redis')) {
	print ' '.$form->textwithpicto('', $langs->trans("CacheExtensionMissingInfo"), 1, 'warning');
}
print '</td>';
print '<td class="center">';
print $form->selectyesno('redis_enabled', getDolGlobalInt('MULTICOMPANY_REDIS_ENABLED'), 1);
print '</td>';
print '<td>';
print $langs->trans("ServerAddress").' <input type="text" name="redis_server" value="'.dol_escape_htmltag(getDolGlobalString('MULTICOMPANY_REDIS_SERVER', '127.0.0.1:6379')).'">';
print ' &nbsp;'.$langs->trans("Password").' <input type="text" name="redis_password" value="'.dol_escape_htmltag(getDolGlobalString('MULTICOMPANY_REDIS_PASSWORD')).'">';
print '</td>';
print '</tr>';

print '</table>';
print '</div>';

print '<div class="center">';
print '<input type="submit" class="button button-save" name="save" value="'.dol_escape_htmltag($langs->trans("Save")).'">';
print '</div>';

print '</form>';

print '<br>';

// Flush button
$activeengine = 0;
if (getDolGlobalInt('MULTICOMPANY_MEMCACHED_ENABLED') && (class_exists('Memcached') || class_exists('Memcache'))) {
	$activeengine = 1;
}
if (getDolGlobalInt('MULTICOMPANY_REDIS_ENABLED') && class_exists('Redis')) {
	$activeengine = 1;
}

print '<div class="tabsAction">';
if ($activeengine) {
	$flushurl = $_SERVER["PHP_SELF"].'?action=flush&token='.newToken();
	print '<a class="butActionDelete" href="'.dol_escape_htmltag($flushurl).'">'.$langs->trans("FlushCaches").'</a>';
} else {
	print '<span class="butActionRefused classfortooltip" title="'.dol_escape_htmltag($langs->trans("NoCacheEngineEnabled")).'">'.$langs->trans("FlushCaches").'</span>';
}
print '</div>';

print '<br>';
print '<div class="opacitymedium small">';
print $langs->trans("CachesMemcachedWarning");
print '</div>';

print dol_get_fiche_end();

// End of page
llxFooter();
$db->close();
