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

-- Fine-grained sharing ("sharing by element"): which entity (column entity,
-- the viewer) a given record (fk_element of type element) is shared with.
-- In "share all by default" mode, the rows hold the exclusion list instead
-- (entities the record is NOT shared with).
CREATE TABLE llx_entity_element_sharing(
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	entity integer NOT NULL,
	element varchar(64) NOT NULL,
	fk_element integer NOT NULL,
	datec datetime,
	fk_user_creat integer
) ENGINE=innodb;
