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
 *	\file		/multicompany/core/triggers/interface_50_modMultiCompany.class.php
 *	\ingroup	multicompany
 *	\brief		Trigger file of the multicompany module
 */

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';

/**
 *	Class of triggers for the multicompany module
 */
class InterfaceMultiCompany extends DolibarrTriggers
{
	/**
	 * @var string	Name of the trigger without the interface part
	 */
	public $familyName = 'multicompany';

	/**
	 * Constructor
	 *
	 * @param	DoliDB		$db			Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;

		$this->name = preg_replace('/^Interface/i', '', get_class($this));
		$this->familyName = "multicompany";
		$this->description = "Triggers of the multicompany module";

		$this->version = self::VERSION_DEVELOPMENT;
	}

	/**
	 * Function called when a Dolibarr business event is fired
	 *
	 * @param	string		$action		Event action
	 * @param	object		$object		Object
	 * @param	User		$user		User object
	 * @param	Translate	$langs		Lang object
	 * @param	Conf		$conf		Conf object
	 * @return	int						1 if OK, <0 if KO
	 */
	public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		// These triggers are only logging entries: other modules can hook on them
		// to react to entity lifecycle changes.
		if ($action == 'MULTICOMPANY_CREATE') {
			dol_syslog("Trigger '".$this->name."' for action '$action' - Entity ".(is_object($object) && !empty($object->id) ? $object->id : '')." created", LOG_DEBUG);
		} elseif ($action == 'MULTICOMPANY_MODIFY') {
			dol_syslog("Trigger '".$this->name."' for action '$action' - Entity ".(is_object($object) && !empty($object->id) ? $object->id : '')." modified", LOG_DEBUG);
		} elseif ($action == 'MULTICOMPANY_DELETE') {
			dol_syslog("Trigger '".$this->name."' for action '$action' - Entity ".(is_object($object) && !empty($object->id) ? $object->id : '')." deleted", LOG_DEBUG);
		}

		return 1;
	}
}
