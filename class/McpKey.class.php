<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/McpKey.class.php
 * \ingroup mcp
 * \brief   Access keys of the MCP server (table llx_mcp_key).
 *
 * A key looks like "dmcp_" + 12 chars of prefix + "_" + 40 chars of secret.
 * The prefix is stored in clear to find the row, the whole key is stored as a SHA-256 hash.
 * Keys are long random strings, so a fast hash is enough (no brute force possible).
 */

/**
 * Create, list, revoke and check MCP access keys.
 */
class McpKey
{
	const STATUS_REVOKED = 0;
	const STATUS_ACTIVE = 1;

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
	 * Generate a new key for a user. The clear key is returned once and never stored.
	 *
	 * @param  int    $fkUser  User the key acts as
	 * @param  string $label   Label (e.g. "Claude Desktop")
	 * @param  User   $creator User creating the key
	 * @param  int    $entity  Entity
	 * @return string|false    Clear key, or false on error
	 */
	public function create($fkUser, $label, $creator, $entity)
	{
		$prefix = bin2hex(random_bytes(6));
		$secret = bin2hex(random_bytes(20));
		$clear = 'dmcp_'.$prefix.'_'.$secret;

		$sql = "INSERT INTO ".$this->db->prefix()."mcp_key (entity, fk_user, label, key_prefix, key_hash, datec, fk_user_creat, status)";
		$sql .= " VALUES (".((int) $entity).", ".((int) $fkUser).", '".$this->db->escape(dol_trunc($label, 128, 'right', 'UTF-8', 1))."',";
		$sql .= " '".$this->db->escape($prefix)."', '".$this->db->escape(hash('sha256', $clear))."',";
		$sql .= " '".$this->db->idate(dol_now())."', ".((int) $creator->id).", ".self::STATUS_ACTIVE.")";

		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return false;
		}
		return $clear;
	}

	/**
	 * Find the user id of a clear key. Updates the last use date.
	 *
	 * @param  string    $clear Key sent by the client
	 * @return array|false      array('rowid', 'fk_user', 'entity') or false when the key is unknown or revoked
	 */
	public function authenticate($clear)
	{
		if (!preg_match('/^dmcp_([0-9a-f]{12})_[0-9a-f]{40}$/', $clear, $m)) {
			return false;
		}

		$sql = "SELECT rowid, fk_user, entity, key_hash FROM ".$this->db->prefix()."mcp_key";
		$sql .= " WHERE key_prefix = '".$this->db->escape($m[1])."' AND status = ".self::STATUS_ACTIVE;
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return false;
		}
		$obj = $this->db->fetch_object($resql);
		if (!$obj || !hash_equals($obj->key_hash, hash('sha256', $clear))) {
			return false;
		}

		$this->db->query("UPDATE ".$this->db->prefix()."mcp_key SET date_last_use = '".$this->db->idate(dol_now())."' WHERE rowid = ".((int) $obj->rowid));

		return array('rowid' => (int) $obj->rowid, 'fk_user' => (int) $obj->fk_user, 'entity' => (int) $obj->entity);
	}

	/**
	 * Revoke a key.
	 *
	 * @param  int $id     Key id
	 * @param  int $entity Entity
	 * @return bool
	 */
	public function revoke($id, $entity)
	{
		$sql = "UPDATE ".$this->db->prefix()."mcp_key SET status = ".self::STATUS_REVOKED;
		$sql .= " WHERE rowid = ".((int) $id)." AND entity = ".((int) $entity);
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return false;
		}
		return true;
	}

	/**
	 * List the keys of an entity, newest first.
	 *
	 * @param  int   $entity Entity
	 * @return array         List of stdClass rows (with the user login)
	 */
	public function fetchAll($entity)
	{
		$rows = array();
		$sql = "SELECT k.rowid, k.fk_user, k.label, k.key_prefix, k.datec, k.date_last_use, k.status, u.login";
		$sql .= " FROM ".$this->db->prefix()."mcp_key as k";
		$sql .= " LEFT JOIN ".$this->db->prefix()."user as u ON u.rowid = k.fk_user";
		$sql .= " WHERE k.entity = ".((int) $entity);
		$sql .= " ORDER BY k.status DESC, k.datec DESC";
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
}
