-- Copyright (C) ---Put here your own copyright and developer email---
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program.  If not, see https://www.gnu.org/licenses/.

-- One line per user, object, tab and day
CREATE TABLE llx_user_navhistory_visit(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	fk_user integer NOT NULL,
	element_type varchar(64) NOT NULL,
	element_id integer NOT NULL,
	tab varchar(64) DEFAULT '' NOT NULL,
	visit_day date NOT NULL,
	date_last_view datetime NOT NULL,
	nb_visits integer DEFAULT 1 NOT NULL,
	label varchar(255) NOT NULL,
	tab_label varchar(128),
	url varchar(512) NOT NULL,
	picto varchar(128),
	mainmenu varchar(64),
	object_module varchar(64),
	object_element varchar(64) NOT NULL,
	object_table varchar(128)
) ENGINE=innodb;
