<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/McpOAuth.class.php
 * \ingroup mcp
 * \brief   OAuth 2.1 authorization server storage: clients, codes, tokens.
 */

require_once __DIR__.'/McpOAuthUtil.class.php';

/**
 * OAuth storage and rules, on the Dolibarr database.
 */
class McpOAuth
{
	const ACCESS_PREFIX = 'dmcpat_';
	const REFRESH_PREFIX = 'dmcprt_';

	/** @var DoliDB */
	private $db;

	/** @var string */
	public $error = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Register a client (RFC 7591).
	 *
	 * @param  string   $name         Client name
	 * @param  string[] $redirectUris Redirect URIs, already validated
	 * @param  string   $authMethod   none, client_secret_post or client_secret_basic
	 * @param  int      $entity       Entity
	 * @return array|false            array(client_id, client_secret|null) or false
	 */
	public function registerClient($name, array $redirectUris, $authMethod, $entity)
	{
		$clientId = McpOAuthUtil::randomToken('dmcpc_', 18);
		$secret = null;
		if ($authMethod !== 'none') {
			$secret = McpOAuthUtil::randomToken('', 32);
		}
		$sql = "INSERT INTO ".$this->db->prefix()."mcp_oauth_client (entity, client_id, client_secret_hash, client_name, redirect_uris, auth_method, datec, status)";
		$sql .= " VALUES (".((int) $entity).", '".$this->db->escape($clientId)."',";
		$sql .= " ".($secret === null ? "NULL" : "'".$this->db->escape(McpOAuthUtil::hash($secret))."'").",";
		$sql .= " '".$this->db->escape(dol_trunc($name, 255, 'right', 'UTF-8', 1))."',";
		$sql .= " '".$this->db->escape(json_encode(array_values($redirectUris)))."',";
		$sql .= " '".$this->db->escape($authMethod)."', '".$this->db->idate(dol_now())."', 1)";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return false;
		}
		return array('client_id' => $clientId, 'client_secret' => $secret);
	}

	/**
	 * Load an active client.
	 *
	 * @param  string $clientId Client id
	 * @return stdClass|null    With rowid, client_id, client_secret_hash, client_name, redirect_uris (array), auth_method, entity
	 */
	public function getClient($clientId)
	{
		if (!is_string($clientId) || $clientId === '' || strlen($clientId) > 64) {
			return null;
		}
		$sql = "SELECT rowid, entity, client_id, client_secret_hash, client_name, redirect_uris, auth_method FROM ".$this->db->prefix()."mcp_oauth_client";
		$sql .= " WHERE client_id = '".$this->db->escape($clientId)."' AND status = 1";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return null;
		}
		$obj = $this->db->fetch_object($resql);
		if (!$obj) {
			return null;
		}
		$uris = json_decode($obj->redirect_uris, true);
		$obj->redirect_uris = is_array($uris) ? $uris : array();
		$obj->entity = (int) $obj->entity;
		$obj->rowid = (int) $obj->rowid;
		return $obj;
	}

	/**
	 * Check the client credentials sent to the token endpoint.
	 *
	 * @param  stdClass    $client Client
	 * @param  string|null $secret Secret received (null when none)
	 * @return bool
	 */
	public function checkClientSecret($client, $secret)
	{
		if ($client->auth_method === 'none') {
			return true;
		}
		return is_string($secret) && $secret !== '' && hash_equals((string) $client->client_secret_hash, McpOAuthUtil::hash($secret));
	}

	/**
	 * Create an authorization code.
	 *
	 * @param  stdClass $client      Client
	 * @param  int      $fkUser      User who consented
	 * @param  string   $redirectUri Redirect URI used
	 * @param  string   $challenge   PKCE challenge (S256)
	 * @param  string   $scope       Scope
	 * @param  string   $resource    Resource indicator
	 * @return string|false          Clear code
	 */
	public function createCode($client, $fkUser, $redirectUri, $challenge, $scope, $resource)
	{
		$code = McpOAuthUtil::randomToken('dmcpac_', 32);
		$sql = "INSERT INTO ".$this->db->prefix()."mcp_oauth_code (entity, code_hash, fk_client, fk_user, redirect_uri, code_challenge, scope, resource, expires_at, used)";
		$sql .= " VALUES (".((int) $client->entity).", '".$this->db->escape(McpOAuthUtil::hash($code))."', ".((int) $client->rowid).", ".((int) $fkUser).",";
		$sql .= " '".$this->db->escape($redirectUri)."', '".$this->db->escape($challenge)."', '".$this->db->escape($scope)."',";
		$sql .= " '".$this->db->escape(dol_trunc($resource, 512, 'right', 'UTF-8', 1))."', '".$this->db->idate(dol_now() + McpOAuthUtil::CODE_TTL)."', 0)";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return false;
		}
		return $code;
	}

	/**
	 * Use an authorization code once and issue tokens.
	 *
	 * @param  stdClass $client      Client
	 * @param  string   $code        Code received
	 * @param  string   $redirectUri Redirect URI received
	 * @param  string   $verifier    PKCE verifier received
	 * @return array                 Token response, or array('error' => ..., 'error_description' => ...)
	 */
	public function exchangeCode($client, $code, $redirectUri, $verifier)
	{
		$this->purgeExpired();

		$sql = "SELECT rowid, fk_client, fk_user, entity, redirect_uri, code_challenge, scope, expires_at, used FROM ".$this->db->prefix()."mcp_oauth_code";
		$sql .= " WHERE code_hash = '".$this->db->escape(McpOAuthUtil::hash($code))."'";
		$resql = $this->db->query($sql);
		$obj = $resql ? $this->db->fetch_object($resql) : null;
		if (!$obj || (int) $obj->fk_client !== (int) $client->rowid) {
			return self::err('invalid_grant', 'Unknown authorization code');
		}
		if ((int) $obj->used) {
			// A code used twice may have been stolen: revoke what was issued with it.
			$this->revokeUserClient((int) $obj->fk_user, (int) $obj->fk_client);
			return self::err('invalid_grant', 'Authorization code already used');
		}
		// Mark used first, atomically.
		$resup = $this->db->query("UPDATE ".$this->db->prefix()."mcp_oauth_code SET used = 1 WHERE rowid = ".((int) $obj->rowid)." AND used = 0");
		if (!$resup || $this->db->affected_rows($resup) < 1) {
			return self::err('invalid_grant', 'Authorization code already used');
		}
		if ($this->db->jdate($obj->expires_at) < dol_now()) {
			return self::err('invalid_grant', 'Authorization code expired');
		}
		if ($redirectUri !== $obj->redirect_uri) {
			return self::err('invalid_grant', 'redirect_uri does not match the authorization request');
		}
		if (!McpOAuthUtil::verifyPkce($verifier, $obj->code_challenge)) {
			return self::err('invalid_grant', 'Invalid code_verifier');
		}

		return $this->issueTokens((int) $client->rowid, (int) $obj->fk_user, (int) $obj->entity, $obj->scope);
	}

	/**
	 * Exchange a refresh token for a new pair (rotation).
	 *
	 * @param  stdClass $client  Client
	 * @param  string   $refresh Refresh token received
	 * @return array             Token response or error
	 */
	public function refresh($client, $refresh)
	{
		$sql = "SELECT rowid, fk_client, fk_user, entity, scope, refresh_expires_at, status FROM ".$this->db->prefix()."mcp_oauth_token";
		$sql .= " WHERE refresh_hash = '".$this->db->escape(McpOAuthUtil::hash($refresh))."'";
		$resql = $this->db->query($sql);
		$obj = $resql ? $this->db->fetch_object($resql) : null;
		if (!$obj || (int) $obj->fk_client !== (int) $client->rowid) {
			return self::err('invalid_grant', 'Unknown refresh token');
		}
		if ((int) $obj->status !== 1) {
			// Reuse of a rotated refresh token: revoke the whole family.
			$this->revokeUserClient((int) $obj->fk_user, (int) $obj->fk_client);
			return self::err('invalid_grant', 'Refresh token already used or revoked');
		}
		if ($this->db->jdate($obj->refresh_expires_at) < dol_now()) {
			return self::err('invalid_grant', 'Refresh token expired');
		}
		$resup = $this->db->query("UPDATE ".$this->db->prefix()."mcp_oauth_token SET status = 0 WHERE rowid = ".((int) $obj->rowid)." AND status = 1");
		if (!$resup || $this->db->affected_rows($resup) < 1) {
			return self::err('invalid_grant', 'Refresh token already used');
		}
		return $this->issueTokens((int) $obj->fk_client, (int) $obj->fk_user, (int) $obj->entity, $obj->scope);
	}

	/**
	 * Find the user of an access token. Updates the last use date.
	 *
	 * @param  string     $token Access token
	 * @return array|false       array('fk_user', 'entity', 'fk_client') or false
	 */
	public function authenticate($token)
	{
		if (!is_string($token) || strpos($token, self::ACCESS_PREFIX) !== 0) {
			return false;
		}
		$sql = "SELECT rowid, fk_user, entity, fk_client, access_expires_at FROM ".$this->db->prefix()."mcp_oauth_token";
		$sql .= " WHERE access_hash = '".$this->db->escape(McpOAuthUtil::hash($token))."' AND status = 1";
		$resql = $this->db->query($sql);
		$obj = $resql ? $this->db->fetch_object($resql) : null;
		if (!$obj || $this->db->jdate($obj->access_expires_at) < dol_now()) {
			return false;
		}
		// Check the client is still active.
		$resc = $this->db->query("SELECT status FROM ".$this->db->prefix()."mcp_oauth_client WHERE rowid = ".((int) $obj->fk_client));
		$c = $resc ? $this->db->fetch_object($resc) : null;
		if (!$c || (int) $c->status !== 1) {
			return false;
		}
		$this->db->query("UPDATE ".$this->db->prefix()."mcp_oauth_token SET date_last_use = '".$this->db->idate(dol_now())."' WHERE rowid = ".((int) $obj->rowid));
		return array('fk_user' => (int) $obj->fk_user, 'entity' => (int) $obj->entity, 'fk_client' => (int) $obj->fk_client);
	}

	/**
	 * Revoke a token given by a client (RFC 7009). Unknown tokens are ignored.
	 *
	 * @param  stdClass $client Client
	 * @param  string   $token  Access or refresh token
	 * @return void
	 */
	public function revokeToken($client, $token)
	{
		$hash = $this->db->escape(McpOAuthUtil::hash($token));
		$sql = "UPDATE ".$this->db->prefix()."mcp_oauth_token SET status = 0";
		$sql .= " WHERE fk_client = ".((int) $client->rowid)." AND (access_hash = '".$hash."' OR refresh_hash = '".$hash."')";
		$this->db->query($sql);
	}

	/**
	 * Active connections (one line per user and client), for the admin page.
	 *
	 * @param  int   $entity Entity
	 * @return array
	 */
	public function fetchConnections($entity)
	{
		$rows = array();
		$sql = "SELECT t.fk_user, t.fk_client, c.client_name, u.login, MIN(t.datec) as datec, MAX(t.date_last_use) as date_last_use";
		$sql .= " FROM ".$this->db->prefix()."mcp_oauth_token as t";
		$sql .= " INNER JOIN ".$this->db->prefix()."mcp_oauth_client as c ON c.rowid = t.fk_client";
		$sql .= " LEFT JOIN ".$this->db->prefix()."user as u ON u.rowid = t.fk_user";
		$sql .= " WHERE t.entity = ".((int) $entity)." AND t.status = 1 AND c.status = 1";
		$sql .= " AND (t.refresh_expires_at > '".$this->db->idate(dol_now())."' OR t.access_expires_at > '".$this->db->idate(dol_now())."')";
		$sql .= " GROUP BY t.fk_user, t.fk_client, c.client_name, u.login";
		$sql .= " ORDER BY date_last_use DESC";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return $rows;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$obj->datec = $this->db->jdate($obj->datec);
			$obj->date_last_use = $this->db->jdate($obj->date_last_use);
			$rows[] = $obj;
		}
		return $rows;
	}

	/**
	 * Revoke every token of a user for a client.
	 *
	 * @param  int $fkUser   User
	 * @param  int $fkClient Client
	 * @return bool
	 */
	public function revokeUserClient($fkUser, $fkClient)
	{
		$sql = "UPDATE ".$this->db->prefix()."mcp_oauth_token SET status = 0 WHERE fk_user = ".((int) $fkUser)." AND fk_client = ".((int) $fkClient);
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return false;
		}
		return true;
	}

	/**
	 * Issue a new access + refresh token pair.
	 *
	 * @param  int    $fkClient Client
	 * @param  int    $fkUser   User
	 * @param  int    $entity   Entity
	 * @param  string $scope    Scope
	 * @return array            Token response or error
	 */
	private function issueTokens($fkClient, $fkUser, $entity, $scope)
	{
		$access = McpOAuthUtil::randomToken(self::ACCESS_PREFIX, 32);
		$refresh = McpOAuthUtil::randomToken(self::REFRESH_PREFIX, 32);
		$now = dol_now();
		$sql = "INSERT INTO ".$this->db->prefix()."mcp_oauth_token (entity, fk_client, fk_user, access_hash, access_expires_at, refresh_hash, refresh_expires_at, scope, datec, status)";
		$sql .= " VALUES (".((int) $entity).", ".((int) $fkClient).", ".((int) $fkUser).",";
		$sql .= " '".$this->db->escape(McpOAuthUtil::hash($access))."', '".$this->db->idate($now + McpOAuthUtil::ACCESS_TTL)."',";
		$sql .= " '".$this->db->escape(McpOAuthUtil::hash($refresh))."', '".$this->db->idate($now + McpOAuthUtil::REFRESH_TTL)."',";
		$sql .= " '".$this->db->escape($scope ? $scope : McpOAuthUtil::SCOPE)."', '".$this->db->idate($now)."', 1)";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return self::err('server_error', 'Could not store the token');
		}
		return array(
			'access_token' => $access,
			'token_type' => 'Bearer',
			'expires_in' => McpOAuthUtil::ACCESS_TTL,
			'refresh_token' => $refresh,
			'scope' => $scope ? $scope : McpOAuthUtil::SCOPE,
		);
	}

	/**
	 * Delete expired codes and tokens.
	 *
	 * @return void
	 */
	private function purgeExpired()
	{
		$now = $this->db->idate(dol_now());
		$this->db->query("DELETE FROM ".$this->db->prefix()."mcp_oauth_code WHERE expires_at < '".$this->db->idate(dol_now() - 86400)."'");
		$this->db->query("DELETE FROM ".$this->db->prefix()."mcp_oauth_token WHERE refresh_expires_at < '".$now."' AND access_expires_at < '".$now."'");
	}

	/**
	 * @param  string $code        OAuth error code
	 * @param  string $description Description
	 * @return array
	 */
	private static function err($code, $description)
	{
		return array('error' => $code, 'error_description' => $description);
	}
}
