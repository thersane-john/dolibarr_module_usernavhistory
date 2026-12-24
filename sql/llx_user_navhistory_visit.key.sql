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

ALTER TABLE llx_user_navhistory_visit ADD UNIQUE INDEX uk_user_navhistory_visit(entity, fk_user, element_type, element_id, tab, visit_day);
ALTER TABLE llx_user_navhistory_visit ADD INDEX idx_user_navhistory_visit_user_date(fk_user, date_last_view);
ALTER TABLE llx_user_navhistory_visit ADD INDEX idx_user_navhistory_visit_day(visit_day);
ALTER TABLE llx_user_navhistory_visit ADD CONSTRAINT fk_user_navhistory_visit_fk_user FOREIGN KEY (fk_user) REFERENCES llx_user(rowid) ON DELETE CASCADE;
