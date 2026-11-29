-- Copyright (C) 2026 Corteo
--
-- This program is free software; you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 3 of the License, or
-- (at your option) any later version.

-- OAuth clients registered by MCP clients (dynamic client registration, RFC 7591).
CREATE TABLE llx_mcp_oauth_client(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	client_id varchar(64) NOT NULL,
	client_secret_hash varchar(128),
	client_name varchar(255),
	redirect_uris text NOT NULL,
	auth_method varchar(32) DEFAULT 'none' NOT NULL,
	datec datetime,
	status smallint DEFAULT 1 NOT NULL
) ENGINE=innodb;
