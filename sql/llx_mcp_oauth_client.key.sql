-- Copyright (C) 2026 Corteo
--
-- This program is free software; you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 3 of the License, or
-- (at your option) any later version.

ALTER TABLE llx_mcp_oauth_client ADD UNIQUE INDEX uk_mcp_oauth_client_id(client_id);
