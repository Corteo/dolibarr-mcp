-- Copyright (C) 2026 Corteo
--
-- This program is free software; you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 3 of the License, or
-- (at your option) any later version.

-- Short-lived OAuth authorization codes. Only a hash of each code is stored.
CREATE TABLE llx_mcp_oauth_code(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	code_hash varchar(128) NOT NULL,
	fk_client integer NOT NULL,
	fk_user integer NOT NULL,
	redirect_uri text NOT NULL,
	code_challenge varchar(128) NOT NULL,
	scope varchar(255),
	resource varchar(512),
	expires_at datetime NOT NULL,
	used smallint DEFAULT 0 NOT NULL
) ENGINE=innodb;
