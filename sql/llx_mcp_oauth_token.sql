-- Copyright (C) 2026 Corteo
--
-- This program is free software; you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 3 of the License, or
-- (at your option) any later version.

-- OAuth access and refresh tokens (one row per pair). Only hashes are stored.
CREATE TABLE llx_mcp_oauth_token(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	fk_client integer NOT NULL,
	fk_user integer NOT NULL,
	access_hash varchar(128) NOT NULL,
	access_expires_at datetime NOT NULL,
	refresh_hash varchar(128),
	refresh_expires_at datetime,
	scope varchar(255),
	datec datetime,
	date_last_use datetime,
	status smallint DEFAULT 1 NOT NULL
) ENGINE=innodb;
