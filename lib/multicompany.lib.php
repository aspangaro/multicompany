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

	if (getDolGlobalInt('MULTICOMPANY_FEATURES_LEVEL') > 1) {
		$head[$h][0] = dol_buildpath("/multicompany/admin/import.php", 1);
		$head[$h][1] = $langs->trans("DolibarrImport");
		$head[$h][2] = 'import';
		$h++;
	}

	$head[$h][0] = dol_buildpath("/multicompany/admin/caches.php", 1);
	$head[$h][1] = $langs->trans("Caches");
	$head[$h][2] = 'caches';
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

/**
 * Build the cache key prefix of this module, namespaced per installation so that
 * a cache server shared by several Dolibarr instances never mixes their entries.
 *
 * @return	string		Cache key prefix
 */
function mcGetCachePrefix()
{
	global $dolibarr_main_db_name;

	return 'mc_'.$dolibarr_main_db_name.'_';
}

/**
 * Get a value from the configured cache engine (Memcached or Redis).
 *
 * @param	string	$key	Cache key (without the module prefix)
 * @return	mixed		The cached value, or false when not found
 */
function getCache($key)
{
	if (empty($key)) {
		return false;
	}
	$prefixed = mcGetCachePrefix().$key;

	if (getDolGlobalInt('MULTICOMPANY_MEMCACHED_ENABLED')) {
		$serveraddress = getDolGlobalString('MULTICOMPANY_MEMCACHED_SERVER', '127.0.0.1:11211');
		$tmparray = explode(':', $serveraddress);
		$host = $tmparray[0];
		$port = (!empty($tmparray[1]) ? (int) $tmparray[1] : 11211);

		if (class_exists('Memcached')) {
			$m = new Memcached();
			$m->addServer($host, $port);
			$res = $m->get($prefixed);
			if ($res !== false && $res !== null) {
				return json_decode($res, true);
			}
			return false;
		}
		if (class_exists('Memcache')) {
			$m = new Memcache();
			@$m->addServer($host, $port);
			$res = @$m->get($prefixed);
			if ($res !== false && $res !== null) {
				return json_decode($res, true);
			}
			return false;
		}
		return false;
	}

	if (getDolGlobalInt('MULTICOMPANY_REDIS_ENABLED') && class_exists('Redis')) {
		$serveraddress = getDolGlobalString('MULTICOMPANY_REDIS_SERVER', '127.0.0.1:6379');
		$tmparray = explode(':', $serveraddress);
		$host = $tmparray[0];
		$port = (!empty($tmparray[1]) ? (int) $tmparray[1] : 6379);

		try {
			$r = new Redis();
			if (!@$r->connect($host, $port)) {
				return false;
			}
			$password = getDolGlobalString('MULTICOMPANY_REDIS_PASSWORD');
			if (!empty($password) && !@$r->auth($password)) {
				return false;
			}
			$res = $r->get($prefixed);
			if ($res !== false && $res !== null) {
				return json_decode($res, true);
			}
			return false;
		} catch (Exception $e) {
			return false;
		}
	}

	return false;
}

/**
 * Store a value in the configured cache engine (Memcached or Redis).
 *
 * @param	string	$key	Cache key (without the module prefix)
 * @param	mixed	$value	Value to cache (must be json encodable)
 * @param	int		$ttl	Lifetime in seconds (3600 by default)
 * @return	bool			True when stored
 */
function setCache($key, $value, $ttl = 3600)
{
	if (empty($key)) {
		return false;
	}
	$prefixed = mcGetCachePrefix().$key;
	$encoded = json_encode($value);
	$ttl = max(60, (int) $ttl);

	if (getDolGlobalInt('MULTICOMPANY_MEMCACHED_ENABLED')) {
		$serveraddress = getDolGlobalString('MULTICOMPANY_MEMCACHED_SERVER', '127.0.0.1:11211');
		$tmparray = explode(':', $serveraddress);
		$host = $tmparray[0];
		$port = (!empty($tmparray[1]) ? (int) $tmparray[1] : 11211);

		if (class_exists('Memcached')) {
			$m = new Memcached();
			$m->addServer($host, $port);
			return ($m->set($prefixed, $encoded, $ttl) ? true : false);
		}
		if (class_exists('Memcache')) {
			$m = new Memcache();
			@$m->addServer($host, $port);
			return (@$m->set($prefixed, $encoded, 0, $ttl) ? true : false);
		}
		return false;
	}

	if (getDolGlobalInt('MULTICOMPANY_REDIS_ENABLED') && class_exists('Redis')) {
		$serveraddress = getDolGlobalString('MULTICOMPANY_REDIS_SERVER', '127.0.0.1:6379');
		$tmparray = explode(':', $serveraddress);
		$host = $tmparray[0];
		$port = (!empty($tmparray[1]) ? (int) $tmparray[1] : 6379);

		try {
			$r = new Redis();
			if (!@$r->connect($host, $port)) {
				return false;
			}
			$password = getDolGlobalString('MULTICOMPANY_REDIS_PASSWORD');
			if (!empty($password) && !@$r->auth($password)) {
				return false;
			}
			return ($r->setex($prefixed, $ttl, $encoded) ? true : false);
		} catch (Exception $e) {
			return false;
		}
	}

	return false;
}

/**
 * Remove a key from the configured cache engine (Memcached or Redis).
 *
 * @param	string	$key	Cache key (without the module prefix)
 * @return	bool			True when deleted or not existing
 */
function clearCache($key)
{
	if (empty($key)) {
		return false;
	}
	$prefixed = mcGetCachePrefix().$key;

	if (getDolGlobalInt('MULTICOMPANY_MEMCACHED_ENABLED')) {
		$serveraddress = getDolGlobalString('MULTICOMPANY_MEMCACHED_SERVER', '127.0.0.1:11211');
		$tmparray = explode(':', $serveraddress);
		$host = $tmparray[0];
		$port = (!empty($tmparray[1]) ? (int) $tmparray[1] : 11211);

		if (class_exists('Memcached')) {
			$m = new Memcached();
			$m->addServer($host, $port);
			$m->delete($prefixed);
			return true;
		}
		if (class_exists('Memcache')) {
			$m = new Memcache();
			@$m->addServer($host, $port);
			@$m->delete($prefixed);
			return true;
		}
		return false;
	}

	if (getDolGlobalInt('MULTICOMPANY_REDIS_ENABLED') && class_exists('Redis')) {
		$serveraddress = getDolGlobalString('MULTICOMPANY_REDIS_SERVER', '127.0.0.1:6379');
		$tmparray = explode(':', $serveraddress);
		$host = $tmparray[0];
		$port = (!empty($tmparray[1]) ? (int) $tmparray[1] : 6379);

		try {
			$r = new Redis();
			if (!@$r->connect($host, $port)) {
				return false;
			}
			$password = getDolGlobalString('MULTICOMPANY_REDIS_PASSWORD');
			if (!empty($password) && !@$r->auth($password)) {
				return false;
			}
			$r->del($prefixed);
			return true;
		} catch (Exception $e) {
			return false;
		}
	}

	return false;
}

/**
 * Flush every entry of this module from the configured cache engine.
 *
 * Memcached has no enumeration: the whole server is flushed, which is the
 * historical module behavior too - acceptable for a dedicated cache server,
 * and the reason why this only ever runs from the explicit admin button.
 * Redis can enumerate: only this module's own entries are deleted, so a
 * server shared with other applications is left untouched.
 *
 * @return	bool|int		True (Redis: number of deleted keys), false if no engine available
 */
function mcFlushCache()
{
	$prefix = mcGetCachePrefix();

	if (getDolGlobalInt('MULTICOMPANY_MEMCACHED_ENABLED')) {
		$serveraddress = getDolGlobalString('MULTICOMPANY_MEMCACHED_SERVER', '127.0.0.1:11211');
		$tmparray = explode(':', $serveraddress);
		$host = $tmparray[0];
		$port = (!empty($tmparray[1]) ? (int) $tmparray[1] : 11211);

		if (class_exists('Memcached')) {
			$m = new Memcached();
			$m->addServer($host, $port);
			return ($m->flush() ? true : false);
		}
		if (class_exists('Memcache')) {
			$m = new Memcache();
			@$m->addServer($host, $port);
			return (@$m->flush() ? true : false);
		}
		return false;
	}

	if (getDolGlobalInt('MULTICOMPANY_REDIS_ENABLED') && class_exists('Redis')) {
		$serveraddress = getDolGlobalString('MULTICOMPANY_REDIS_SERVER', '127.0.0.1:6379');
		$tmparray = explode(':', $serveraddress);
		$host = $tmparray[0];
		$port = (!empty($tmparray[1]) ? (int) $tmparray[1] : 6379);

		try {
			$r = new Redis();
			if (!@$r->connect($host, $port)) {
				return false;
			}
			$password = getDolGlobalString('MULTICOMPANY_REDIS_PASSWORD');
			if (!empty($password) && !@$r->auth($password)) {
				return false;
			}

			$deleted = 0;
			$r->setOption(Redis::OPT_SCAN, Redis::SCAN_RETRY);
			$it = null;
			$maxloops = 1000;
			$pattern = addcslashes($prefix, '*?[]^\\').'*';
			while ($maxloops-- > 0 && ($keys = $r->scan($it, $pattern, 500)) !== false) {
				if (!empty($keys)) {
					$deleted += (int) $r->del($keys);
				}
			}
			return $deleted;
		} catch (Exception $e) {
			return false;
		}
	}

	return false;
}

/**
 * The dictionaries that can be customized per entity. Each entry:
 * table name (without prefix) => array('label' => translation key, 'uniquekey' => natural key columns)
 *
 * @return	array<string,array{label:string,uniquekey?:array<string>}>
 */
function mcGetCustomDicts()
{
	return array(
		'c_paiement'			=> array('label' => 'DictionaryPaymentModes'),
		'c_payment_term'		=> array('label' => 'DictionaryPaymentConditions'),
		'c_tva'					=> array('label' => 'DictionaryVAT', 'uniquekey' => array('code', 'taux')),
		'c_socialnetworks'		=> array('label' => 'DictionarySocialNetworks'),
		'c_type_container'		=> array('label' => 'DictionaryTypeOfContainer'),
		'c_ticket_type'			=> array('label' => 'TicketTypeRequest'),
		'c_ticket_severity'		=> array('label' => 'TicketSeverity'),
		'c_ticket_category'		=> array('label' => 'TicketCategory'),
		'c_holiday_types'		=> array('label' => 'DictionaryHolidayTypes'),
		'c_hrm_public_holiday'	=> array('label' => 'DictionaryPublicHolidays'),
		'accounting_journal'		=> array('label' => 'AccountingJournal')
	);
}

/**
 * Whether a table (without prefix) is one of the customizable dictionaries
 *
 * @param	string	$table		Table name without prefix
 * @return	bool
 */
function mcIsCustomDict($table)
{
	$table = preg_replace('/^'.preg_quote(MAIN_DB_PREFIX, '/').'/', '', (string) $table);

	return array_key_exists($table, mcGetCustomDicts());
}

/**
 * Customization mode of a dictionary for the current entity:
 * 0 = master entity dictionary used as is,
 * 1 = own dictionary,
 * 2 = master dictionary extended by this entity.
 * Returns null when the mode was never configured (no override applied, native
 * Dolibarr behavior): an existing installation must not see its dictionaries
 * change scope just because the module was activated.
 *
 * @param	string	$table		Table name without prefix
 * @return	int|null
 */
function mcGetDictMode($table)
{
	$table = preg_replace('/^'.preg_quote(MAIN_DB_PREFIX, '/').'/', '', (string) $table);

	$dicts = mcGetCustomDicts();
	if (!isset($dicts[$table])) {
		return null;
	}

	$constname = 'MULTICOMPANY_'.strtoupper($table).'_CUSTOM_ENABLED';
	$value = getDolGlobalString($constname);
	if ($value === '') {
		return null;
	}

	$mode = (int) $value;

	return (($mode >= 0 && $mode <= 2) ? $mode : null);
}
