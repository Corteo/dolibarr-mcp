-- Copyright (C) 2026 Corteo
--
-- This program is free software; you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 3 of the License, or
-- (at your option) any later version.

-- Journal of the MCP tool calls.
CREATE TABLE llx_mcp_log(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	datec datetime NOT NULL,
	fk_user integer,
	login varchar(64),
	auth_type varchar(8),
	fk_key integer,
	fk_oauth_client integer,
	tool varchar(64) NOT NULL,
	is_write smallint DEFAULT 0 NOT NULL,
	outcome varchar(16) NOT NULL,
	arguments text,
	message text,
	duration_ms integer,
	ip varchar(64)
) ENGINE=innodb;
