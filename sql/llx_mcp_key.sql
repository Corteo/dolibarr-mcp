-- Copyright (C) 2026 Corteo
--
-- This program is free software; you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 3 of the License, or
-- (at your option) any later version.

-- Access keys of the MCP server. Only a hash of each key is stored.
CREATE TABLE llx_mcp_key(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	fk_user integer NOT NULL,
	label varchar(128),
	key_prefix varchar(16) NOT NULL,
	key_hash varchar(128) NOT NULL,
	datec datetime,
	date_last_use datetime,
	fk_user_creat integer,
	status smallint DEFAULT 1 NOT NULL
) ENGINE=innodb;
