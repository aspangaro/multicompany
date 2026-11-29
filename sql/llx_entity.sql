-- Copyright (C) 2009-2025	Regis Houssin			<regis.houssin@inodbox.com>
-- Copyright (C) 2025		Multicompany Community	<https://github.com/aspangaro/multicompany>
--
-- This program is free software; you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program. If not, see <https://www.gnu.org/licenses/>.

CREATE TABLE llx_entity(
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	label varchar(255) NOT NULL,
	description text,
	url varchar(255),
	datec datetime,
	tms timestamp,
	fk_user_creat integer,
	fk_user_modif integer,
	entity integer DEFAULT 1 NOT NULL,
	visible tinyint DEFAULT 1 NOT NULL,
	active tinyint DEFAULT 1 NOT NULL,
	rang integer DEFAULT 0 NOT NULL,
	options text
) ENGINE=innodb;
