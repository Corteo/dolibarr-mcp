<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    oauth/metadata.php
 * \ingroup mcp
 * \brief   OAuth authorization server metadata (RFC 8414). Also served as .well-known/openid-configuration
 *          and .well-known/oauth-authorization-server by the module .htaccess.
 */

$mcpPublic = true;
require __DIR__.'/../lib/main_loader.inc.php';
dol_include_once('/mcp/lib/mcp_http.lib.php');
dol_include_once('/mcp/class/McpOAuthUtil.class.php');

mcp_http_cors('GET, OPTIONS');
if (!isModEnabled('mcp') || getDolGlobalInt('MCP_OAUTH_DISABLED')) {
	mcp_http_json(404, array('error' => 'not_found', 'error_description' => 'OAuth is not enabled on this Dolibarr instance'));
}
$urls = mcp_http_urls();
header('Cache-Control: public, max-age=3600');
http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(McpOAuthUtil::authorizationServerMetadata($urls['issuer'], $urls['oauth']), JSON_UNESCAPED_SLASHES);
