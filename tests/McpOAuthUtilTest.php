<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../class/McpOAuthUtil.class.php';

/**
 * OAuth helpers: PKCE, redirect URIs, resource indicator, metadata.
 */
class McpOAuthUtilTest extends TestCase
{
	public function testPkceRfc7636Example()
	{
		// Pair computed independently (Python hashlib).
		$verifier = 'dBjftJeZ4CVP-mJ92K9W2xWBvlVXzgvGpRBEyy0_cpE';
		$challenge = 'khrUbBXFZkEfZbAz4MGAbhpJK-M7Vod6ilb2CgIceOk';
		$this->assertTrue(McpOAuthUtil::isValidChallenge($challenge));
		$this->assertTrue(McpOAuthUtil::verifyPkce($verifier, $challenge));
		$this->assertFalse(McpOAuthUtil::verifyPkce($verifier.'x', $challenge));
		$this->assertFalse(McpOAuthUtil::verifyPkce('short', $challenge));
		$this->assertFalse(McpOAuthUtil::verifyPkce(null, $challenge));
		$this->assertFalse(McpOAuthUtil::isValidChallenge('plain-challenge'));
	}

	public function testRandomTokenIsUrlSafeAndUnique()
	{
		$a = McpOAuthUtil::randomToken('dmcpat_');
		$b = McpOAuthUtil::randomToken('dmcpat_');
		$this->assertNotSame($a, $b);
		$this->assertMatchesRegularExpression('/^dmcpat_[A-Za-z0-9\-_]{43}$/', $a);
		$this->assertSame(64, strlen(McpOAuthUtil::hash($a)));
	}

	public function testAcceptableRedirectUris()
	{
		$this->assertTrue(McpOAuthUtil::isAcceptableRedirectUri('https://claude.ai/api/mcp/auth_callback'));
		$this->assertTrue(McpOAuthUtil::isAcceptableRedirectUri('http://localhost:6274/oauth/callback'));
		$this->assertTrue(McpOAuthUtil::isAcceptableRedirectUri('http://127.0.0.1/cb'));
		$this->assertFalse(McpOAuthUtil::isAcceptableRedirectUri('http://example.com/cb'));
		$this->assertFalse(McpOAuthUtil::isAcceptableRedirectUri('https://example.com/cb#frag'));
		$this->assertFalse(McpOAuthUtil::isAcceptableRedirectUri('https://user:pass@example.com/cb'));
		$this->assertFalse(McpOAuthUtil::isAcceptableRedirectUri('javascript:alert(1)'));
		$this->assertFalse(McpOAuthUtil::isAcceptableRedirectUri(array('https://claude.ai/')));
		$allow = array('https://claude.ai/', 'https://claude.com/');
		$this->assertTrue(McpOAuthUtil::isAcceptableRedirectUri('https://claude.ai/api/mcp/auth_callback', $allow));
		$this->assertFalse(McpOAuthUtil::isAcceptableRedirectUri('https://claude.ai.evil.com/cb', $allow));
	}

	public function testRedirectUriMatching()
	{
		$reg = array('https://claude.ai/api/mcp/auth_callback', 'http://127.0.0.1:3000/cb');
		$this->assertTrue(McpOAuthUtil::redirectUriMatches('https://claude.ai/api/mcp/auth_callback', $reg));
		$this->assertFalse(McpOAuthUtil::redirectUriMatches('https://claude.ai/api/mcp/auth_callback/', $reg));
		$this->assertFalse(McpOAuthUtil::redirectUriMatches('https://claude.ai/other', $reg));
		$this->assertTrue(McpOAuthUtil::redirectUriMatches('http://127.0.0.1:51234/cb', $reg), 'loopback port may change');
		$this->assertFalse(McpOAuthUtil::redirectUriMatches('http://127.0.0.1:51234/other', $reg));
		$this->assertFalse(McpOAuthUtil::redirectUriMatches('', $reg));
	}

	public function testAppendQuery()
	{
		$this->assertSame('https://a.b/cb?code=x&state=a%20b', McpOAuthUtil::appendQuery('https://a.b/cb', array('code' => 'x', 'state' => 'a b')));
		$this->assertSame('https://a.b/cb?k=1&code=x', McpOAuthUtil::appendQuery('https://a.b/cb?k=1', array('code' => 'x', 'state' => '')));
	}

	public function testResourceMatches()
	{
		$endpoint = 'https://demo.example.com/custom/mcp/mcp.php';
		$this->assertTrue(McpOAuthUtil::resourceMatches('https://demo.example.com/custom/mcp/mcp.php', $endpoint));
		$this->assertTrue(McpOAuthUtil::resourceMatches('https://DEMO.example.com/custom/mcp/mcp.php/', $endpoint));
		$this->assertTrue(McpOAuthUtil::resourceMatches('https://demo.example.com/custom/mcp', $endpoint));
		$this->assertFalse(McpOAuthUtil::resourceMatches('https://other.example.com/custom/mcp/mcp.php', $endpoint));
		$this->assertFalse(McpOAuthUtil::resourceMatches('not a url', $endpoint));
	}

	public function testMetadata()
	{
		$as = McpOAuthUtil::authorizationServerMetadata('https://d.ex/custom/mcp', 'https://d.ex/custom/mcp/oauth');
		$this->assertSame('https://d.ex/custom/mcp', $as['issuer']);
		$this->assertSame('https://d.ex/custom/mcp/oauth/token.php', $as['token_endpoint']);
		$this->assertSame(array('S256'), $as['code_challenge_methods_supported']);
		$this->assertContains('none', $as['token_endpoint_auth_methods_supported']);
		$pr = McpOAuthUtil::protectedResourceMetadata('https://d.ex/custom/mcp/mcp.php', 'https://d.ex/custom/mcp');
		$this->assertSame(array('https://d.ex/custom/mcp'), $pr['authorization_servers']);
	}
}
