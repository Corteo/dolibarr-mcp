<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/McpOAuthUtil.class.php
 * \ingroup mcp
 * \brief   OAuth helpers with no dependency on Dolibarr (unit tested).
 */

/**
 * PKCE, redirect URI checks, random secrets, metadata documents.
 */
class McpOAuthUtil
{
	/** Lifetime of an authorization code, in seconds. */
	const CODE_TTL = 300;

	/** Lifetime of an access token, in seconds. */
	const ACCESS_TTL = 3600;

	/** Lifetime of a refresh token, in seconds. */
	const REFRESH_TTL = 2592000;

	/** The only scope of this server. */
	const SCOPE = 'mcp';

	/**
	 * Random URL-safe secret.
	 *
	 * @param  string $prefix Prefix (e.g. "dmcpat_")
	 * @param  int    $bytes  Entropy in bytes
	 * @return string
	 */
	public static function randomToken($prefix = '', $bytes = 32)
	{
		return $prefix.rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
	}

	/**
	 * Hash stored in the database for a secret.
	 *
	 * @param  string $secret Secret
	 * @return string
	 */
	public static function hash($secret)
	{
		return hash('sha256', (string) $secret);
	}

	/**
	 * Check a PKCE code verifier against its S256 challenge (RFC 7636).
	 *
	 * @param  string $verifier  code_verifier sent to the token endpoint
	 * @param  string $challenge code_challenge sent to the authorization endpoint
	 * @return bool
	 */
	public static function verifyPkce($verifier, $challenge)
	{
		if (!is_string($verifier) || !preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $verifier)) {
			return false;
		}
		$computed = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
		return hash_equals((string) $challenge, $computed);
	}

	/**
	 * Is a code_challenge well formed (S256: 43 base64url chars)?
	 *
	 * @param  string $challenge Challenge
	 * @return bool
	 */
	public static function isValidChallenge($challenge)
	{
		return is_string($challenge) && (bool) preg_match('/^[A-Za-z0-9\-_]{43}$/', $challenge);
	}

	/**
	 * Is a redirect URI acceptable at registration?
	 * HTTPS anywhere, HTTP only on the loopback interface, no fragment, no credentials.
	 *
	 * @param  string   $uri     Redirect URI
	 * @param  string[] $allowed Optional allowlist of URI prefixes (empty: any URI that passes the rules)
	 * @return bool
	 */
	public static function isAcceptableRedirectUri($uri, array $allowed = array())
	{
		if (!is_string($uri) || strlen($uri) > 2000) {
			return false;
		}
		$parts = parse_url($uri);
		if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
			return false;
		}
		if (isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
			return false;
		}
		$scheme = strtolower($parts['scheme']);
		$host = strtolower($parts['host']);
		if ($scheme === 'http') {
			if (!in_array($host, array('localhost', '127.0.0.1', '[::1]'), true)) {
				return false;
			}
		} elseif ($scheme !== 'https') {
			return false;
		}
		if (!empty($allowed)) {
			foreach ($allowed as $prefix) {
				$prefix = trim($prefix);
				if ($prefix !== '' && strpos($uri, $prefix) === 0) {
					return true;
				}
			}
			return false;
		}
		return true;
	}

	/**
	 * Does a redirect URI sent to /authorize or /token match a registered one?
	 * Exact match, except the port of a loopback URI which may change (RFC 8252 section 7.3).
	 *
	 * @param  string   $uri        URI received
	 * @param  string[] $registered Registered URIs
	 * @return bool
	 */
	public static function redirectUriMatches($uri, array $registered)
	{
		if (!is_string($uri) || $uri === '') {
			return false;
		}
		foreach ($registered as $reg) {
			if ($uri === $reg) {
				return true;
			}
			$a = parse_url($uri);
			$b = parse_url($reg);
			if ($a && $b && isset($a['scheme'], $b['scheme']) && $a['scheme'] === 'http' && $b['scheme'] === 'http'
				&& isset($a['host'], $b['host']) && $a['host'] === $b['host'] && in_array($a['host'], array('localhost', '127.0.0.1', '[::1]'), true)) {
				$pa = isset($a['path']) ? $a['path'] : '';
				$pb = isset($b['path']) ? $b['path'] : '';
				$qa = isset($a['query']) ? $a['query'] : '';
				$qb = isset($b['query']) ? $b['query'] : '';
				if ($pa === $pb && $qa === $qb) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Add query parameters to a redirect URI.
	 *
	 * @param  string $uri    Redirect URI
	 * @param  array  $params Parameters
	 * @return string
	 */
	public static function appendQuery($uri, array $params)
	{
		$params = array_filter($params, function ($v) {
			return $v !== null && $v !== '';
		});
		return $uri.(strpos($uri, '?') === false ? '?' : '&').http_build_query($params, '', '&', PHP_QUERY_RFC3986);
	}

	/**
	 * Is the resource indicator (RFC 8707) this MCP server? Trailing slash and case of the host are ignored.
	 *
	 * @param  string $resource Value received
	 * @param  string $endpoint URL of mcp.php
	 * @return bool
	 */
	public static function resourceMatches($resource, $endpoint)
	{
		$norm = function ($u) {
			$p = parse_url($u);
			if (!$p || empty($p['host'])) {
				return '';
			}
			$port = isset($p['port']) ? ':'.$p['port'] : '';
			return strtolower($p['scheme']).'://'.strtolower($p['host']).$port.rtrim(isset($p['path']) ? $p['path'] : '', '/');
		};
		$r = $norm($resource);
		$e = $norm($endpoint);
		if ($r === '' || $e === '') {
			return false;
		}
		// The client may use the endpoint or its folder as resource.
		return $r === $e || $r === rtrim(dirname($e), '/');
	}

	/**
	 * Authorization server metadata (RFC 8414).
	 *
	 * @param  string $issuer  Issuer URL (module base URL)
	 * @param  string $baseUrl URL of the oauth folder
	 * @return array
	 */
	public static function authorizationServerMetadata($issuer, $baseUrl)
	{
		return array(
			'issuer' => $issuer,
			'authorization_endpoint' => $baseUrl.'/authorize.php',
			'token_endpoint' => $baseUrl.'/token.php',
			'registration_endpoint' => $baseUrl.'/register.php',
			'revocation_endpoint' => $baseUrl.'/revoke.php',
			'scopes_supported' => array(self::SCOPE),
			'response_types_supported' => array('code'),
			'response_modes_supported' => array('query'),
			'grant_types_supported' => array('authorization_code', 'refresh_token'),
			'token_endpoint_auth_methods_supported' => array('none', 'client_secret_post', 'client_secret_basic'),
			'revocation_endpoint_auth_methods_supported' => array('none', 'client_secret_post', 'client_secret_basic'),
			'code_challenge_methods_supported' => array('S256'),
			'client_id_metadata_document_supported' => false,
		);
	}

	/**
	 * Protected resource metadata (RFC 9728).
	 *
	 * @param  string $resource Resource URL (mcp.php)
	 * @param  string $issuer   Authorization server issuer
	 * @return array
	 */
	public static function protectedResourceMetadata($resource, $issuer)
	{
		return array(
			'resource' => $resource,
			'authorization_servers' => array($issuer),
			'scopes_supported' => array(self::SCOPE),
			'bearer_methods_supported' => array('header'),
			'resource_name' => 'Dolibarr',
		);
	}
}
