<?php
/* Copyright (C) 2007-2011	Laurent Destailleur	<eldy@users.sourceforge.net>
 * Copyright (C) 2008-2025	Regis Houssin		<regis.houssin@inodbox.com>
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
 *	\file		/multicompany/core/login/functions_ldapmc.php
 *	\ingroup	multicompany
 *	\brief		Authentication mode 'ldapmc': LDAP with a per-entity server
 *				configuration (enabled by MULTICOMPANY_LDAP_AUTH_USE_ENTITY_CONFIG).
 *
 *				Each entity authenticates against its own LDAP server: the LDAP
 *				parameters are read from the target entity's own llx_const rows
 *				(the ones written by the LDAP module when its setup page is opened
 *				from inside that entity), falling back to the global
 *				$dolibarr_main_auth_ldap_* parameters of conf.php when the entity
 *				has none. Set $dolibarr_main_authentication to 'ldapmc' to use it.
 */


/**
 * Check validity of user/password/entity
 * If the test fails, the reason must be filled into $_SESSION["dol_loginmesg"]
 *
 * @param	string	$usertotest			Login
 * @param	string	$passwordtotest		Password
 * @param	int		$entitytotest		Numero of instance (always 1 if module multicompany not enabled)
 * @param	string	$context			Context of the login request ('' by default)
 * @return	string						Login if OK, '' if KO
 */
function check_user_password_ldapmc($usertotest, $passwordtotest, $entitytotest, $context = '')
{
	global $db, $conf, $langs, $mc;
	global $dolibarr_main_auth_ldap_host, $dolibarr_main_auth_ldap_port;
	global $dolibarr_main_auth_ldap_version, $dolibarr_main_auth_ldap_servertype;
	global $dolibarr_main_auth_ldap_login_attribute, $dolibarr_main_auth_ldap_dn;
	global $dolibarr_main_auth_ldap_admin_login, $dolibarr_main_auth_ldap_admin_pass;
	global $dolibarr_main_auth_ldap_filter;

	$login = '';

	if (!function_exists("ldap_connect")) {
		dol_syslog("functions_ldapmc::check_user_password_ldapmc Authentication KO, LDAP functions are disabled on this PHP", LOG_ERR);
		sleep(1);
		$langs->loadLangs(array('main', 'other'));
		$_SESSION["dol_loginmesg"] = $langs->transnoentitiesnoconv("ErrorLDAPFunctionsAreDisabledOnThisPHP").' '.$langs->transnoentitiesnoconv("TryAnotherConnectionMode");
		return '';
	}

	if (empty($usertotest)) {
		return '';
	}

	// Force master entity in transversal mode
	$entity = $entitytotest;
	if (isModEnabled('multicompany') && getDolGlobalString('MULTICOMPANY_TRANSVERSE_MODE')) {
		$entity = 1;
	}

	// Default parameters come from conf.php globals
	$ldaphost			= $dolibarr_main_auth_ldap_host;
	$ldapport			= $dolibarr_main_auth_ldap_port;
	$ldapversion		= $dolibarr_main_auth_ldap_version;
	$ldapservertype		= (empty($dolibarr_main_auth_ldap_servertype) ? 'openldap' : $dolibarr_main_auth_ldap_servertype);
	$ldapuserattr		= $dolibarr_main_auth_ldap_login_attribute;
	$ldapdn				= $dolibarr_main_auth_ldap_dn;
	$ldapadminlogin		= $dolibarr_main_auth_ldap_admin_login;
	$ldapadminpass		= $dolibarr_main_auth_ldap_admin_pass;
	$ldapfilter			= $dolibarr_main_auth_ldap_filter;

	// Per-entity configuration: read the entity's own LDAP_* constants
	if (isModEnabled('multicompany') && getDolGlobalInt('MULTICOMPANY_LDAP_AUTH_USE_ENTITY_CONFIG') && !empty($entity)) {
		$entityconf = array();

		$sql = "SELECT name, value FROM ".MAIN_DB_PREFIX."const";
		$sql .= " WHERE entity = ".((int) $entity);
		$sql .= " AND name IN ('LDAP_HOST', 'LDAP_PORT', 'LDAP_SERVER_TYPE', 'LDAP_PROTOCOL_VERSION', 'LDAP_ADMIN_LOGIN', 'LDAP_ADMIN_PASS', 'LDAP_FIELD_LOGIN', 'LDAP_USER_DN', 'LDAP_FILTER')";
		$resql = $db->query($sql);
		if ($resql) {
			while ($obj = $db->fetch_object($resql)) {
				$entityconf[$obj->name] = $obj->value;
			}
			$db->free($resql);
		}

		if (!empty($entityconf['LDAP_HOST'])) {
			$ldaphost = $entityconf['LDAP_HOST'];
			$ldapport = (!empty($entityconf['LDAP_PORT']) ? $entityconf['LDAP_PORT'] : 389);
			$ldapservertype = (!empty($entityconf['LDAP_SERVER_TYPE']) ? $entityconf['LDAP_SERVER_TYPE'] : 'openldap');
			$ldapversion = (!empty($entityconf['LDAP_PROTOCOL_VERSION']) ? $entityconf['LDAP_PROTOCOL_VERSION'] : 3);
			$ldapuserattr = (!empty($entityconf['LDAP_FIELD_LOGIN']) ? $entityconf['LDAP_FIELD_LOGIN'] : 'uid');
			$ldapdn = (!empty($entityconf['LDAP_USER_DN']) ? $entityconf['LDAP_USER_DN'] : '');
			$ldapadminlogin = (!empty($entityconf['LDAP_ADMIN_LOGIN']) ? $entityconf['LDAP_ADMIN_LOGIN'] : '');
			$ldapadminpass = (!empty($entityconf['LDAP_ADMIN_PASS']) ? $entityconf['LDAP_ADMIN_PASS'] : '');
			if (!empty($entityconf['LDAP_FILTER'])) {
				$ldapfilter = $entityconf['LDAP_FILTER'];
			}
			dol_syslog("functions_ldapmc::check_user_password_ldapmc using entity ".((int) $entity)." own LDAP configuration", LOG_DEBUG);
		}
	}

	dol_syslog("functions_ldapmc::check_user_password_ldapmc usertotest=".$usertotest." entitytotest=".$entitytotest);

	require_once DOL_DOCUMENT_ROOT.'/core/class/ldap.class.php';
	$ldap = new Ldap();
	$ldap->server = explode(',', (string) $ldaphost);
	$ldap->serverPort = $ldapport;
	$ldap->ldapProtocolVersion = $ldapversion;
	$ldap->serverType = $ldapservertype;
	$ldap->searchUser = $ldapadminlogin;
	$ldap->searchPassword = $ldapadminpass;

	// User search filter
	$userSearchFilter = "";
	if (empty($ldapfilter)) {
		$userSearchFilter = "(".$ldapuserattr."=".ldap_escape($usertotest, '', LDAP_ESCAPE_FILTER).")";
	} else {
		$userSearchFilter = str_replace('%1%', ldap_escape($usertotest, '', LDAP_ESCAPE_FILTER), $ldapfilter);
	}

	$resultFetchLdapUser = 0;

	// If admin login or ldap auth filter provided: fetch the user DN first
	if ($ldapadminlogin || $ldapfilter) {
		$result = $ldap->connectBind();
		if ($result > 0) {
			$resultFetchLdapUser = $ldap->fetch($usertotest, $userSearchFilter);
		}
		$ldap->unbind();
	}

	// Forge the LDAP user DN and password to test the bind with them
	$ldap->searchUser = $ldapuserattr."=".ldap_escape($usertotest, '', LDAP_ESCAPE_DN).",".$ldapdn;
	if ($resultFetchLdapUser && !empty($ldap->ldapUserDN)) {
		$ldap->searchUser = $ldap->ldapUserDN;
	}
	$ldap->searchPassword = $passwordtotest;

	$result = $ldap->connectBind();
	if ($result > 0) {
		if ($result == 2) {
			// Connection is ok for user/pass into LDAP
			$login = $usertotest;
			if (getDolGlobalString('LDAP_FIELD_LOGIN') && !empty($ldap->login)) {
				$login = $ldap->login;
			}
			dol_syslog("functions_ldapmc::check_user_password_ldapmc authentication ok for '".$login."'");

			// We must check the entity access the same way the core handlers do
			if (isModEnabled('multicompany') && is_object($mc)) {
				$usertmp = new User($db);
				$usertmp->fetch(0, $login);
				$ret = $mc->checkRight($usertmp->id, (string) $entitytotest);
				if ($ret < 0) {
					dol_syslog("functions_ldapmc::check_user_password_ldapmc Authentication KO entity '".$entitytotest."' not allowed for user id '".$usertmp->id."'", LOG_NOTICE);
					$login = '';
				}
				unset($usertmp);
			}
		} else {
			dol_syslog("functions_ldapmc::check_user_password_ldapmc Authentication KO bad user/password for '".$usertotest."'", LOG_NOTICE);
			sleep(1);
			$langs->loadLangs(array('main', 'other'));
			$_SESSION["dol_loginmesg"] = $langs->transnoentitiesnoconv("ErrorBadLoginPassword");
		}
	} else {
		dol_syslog("functions_ldapmc::check_user_password_ldapmc Authentication KO failed to connect to LDAP for '".$usertotest."'", LOG_NOTICE);
		sleep(1);
		$langs->loadLangs(array('main', 'other', 'errors'));
		$_SESSION["dol_loginmesg"] = ($ldap->error ? $ldap->error : $langs->transnoentitiesnoconv("ErrorBadLoginPassword"));
	}
	$ldap->unbind();

	return $login;
}
