<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/McpCallLog.class.php
 * \ingroup mcp
 * \brief   Journal of the MCP tool calls (table llx_mcp_log).
 */

/**
 * Write, read and purge the journal of tool calls.
 */
class McpCallLog
{
	/** Default number of days a call stays in the journal */
	const DEFAULT_RETENTION_DAYS = 90;

	/** Outcomes */
	const OUTCOMES = array('ok', 'error', 'denied', 'invalid', 'failure');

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
	 * Arguments as compact JSON, cut to a reasonable size.
	 *
	 * @param  array $arguments Tool arguments
	 * @param  int   $max       Maximum length
	 * @return string
	 */
	public static function encodeArguments(array $arguments, $max = 4000)
	{
		$json = $arguments ? json_encode($arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '{}';
		if ($json === false) {
			return '';
		}
		return self::cut($json, $max);
	}

	/**
	 * @param  string $text Text
	 * @param  int    $max  Maximum length in characters
	 * @return string
	 */
	public static function cut($text, $max)
	{
		$text = (string) $text;
		if (function_exists('mb_strlen') && mb_strlen($text, 'UTF-8') > $max) {
			return mb_substr($text, 0, $max - 1, 'UTF-8').'…';
		}
		if (!function_exists('mb_strlen') && strlen($text) > $max) {
			return substr($text, 0, $max - 3).'...';
		}
		return $text;
	}

	/**
	 * Record one call.
	 *
	 * @param  array $entry Keys: entity, fk_user, login, auth_type, fk_key, fk_oauth_client, tool, is_write, outcome, arguments (array), message, duration_ms, ip
	 * @return bool
	 */
	public function record(array $entry)
	{
		$db = $this->db;
		$v = function ($k) use ($entry) {
			return isset($entry[$k]) ? $entry[$k] : null;
		};
		$str = function ($value, $max) use ($db) {
			return ($value === null || $value === '') ? 'NULL' : "'".$db->escape(self::cut($value, $max))."'";
		};
		$int = function ($value) {
			return $value === null ? 'NULL' : (string) ((int) $value);
		};
		$outcome = in_array($v('outcome'), self::OUTCOMES, true) ? $v('outcome') : 'error';
		$sql = "INSERT INTO ".$db->prefix()."mcp_log (entity, datec, fk_user, login, auth_type, fk_key, fk_oauth_client, tool, is_write, outcome, arguments, message, duration_ms, ip) VALUES (";
		$sql .= ((int) ($v('entity') ?: 1)).", '".$db->idate(dol_now())."', ".$int($v('fk_user')).", ".$str($v('login'), 64).", ".$str($v('auth_type'), 8).", ";
		$sql .= $int($v('fk_key')).", ".$int($v('fk_oauth_client')).", ".$str((string) $v('tool'), 64).", ".($v('is_write') ? 1 : 0).", '".$db->escape($outcome)."', ";
		$sql .= $str(is_array($v('arguments')) ? self::encodeArguments($v('arguments')) : $v('arguments'), 4000).", ".$str($v('message'), 1000).", ".$int($v('duration_ms')).", ".$str($v('ip'), 64).")";
		if (!$db->query($sql)) {
			$this->error = $db->lasterror();
			return false;
		}
		return true;
	}

	/**
	 * Delete the calls older than the retention.
	 *
	 * @param  int $entity Entity
	 * @param  int $days   Days to keep (0 or less: keep everything)
	 * @return int         Number of deleted rows, -1 on error
	 */
	public function purge($entity, $days)
	{
		if ((int) $days <= 0) {
			return 0;
		}
		$limit = dol_now() - ((int) $days) * 86400;
		$sql = "DELETE FROM ".$this->db->prefix()."mcp_log WHERE entity = ".((int) $entity)." AND datec < '".$this->db->idate($limit)."'";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return (int) $this->db->affected_rows(true);
	}

	/**
	 * Delete every call of an entity.
	 *
	 * @param  int $entity Entity
	 * @return bool
	 */
	public function clear($entity)
	{
		if (!$this->db->query("DELETE FROM ".$this->db->prefix()."mcp_log WHERE entity = ".((int) $entity))) {
			$this->error = $this->db->lasterror();
			return false;
		}
		return true;
	}

	/**
	 * Calls, most recent first.
	 *
	 * @param  int   $entity  Entity
	 * @param  array $filters Keys: fk_user, tool, outcome, write_only
	 * @param  int   $limit   Page size
	 * @param  int   $offset  Offset
	 * @return array          array('total' => int, 'rows' => object[])
	 */
	public function fetchPage($entity, array $filters, $limit = 50, $offset = 0)
	{
		$db = $this->db;
		$where = " WHERE l.entity = ".((int) $entity);
		if (!empty($filters['fk_user'])) {
			$where .= " AND l.fk_user = ".((int) $filters['fk_user']);
		}
		if (!empty($filters['tool'])) {
			$where .= " AND l.tool = '".$db->escape($filters['tool'])."'";
		}
		if (!empty($filters['outcome']) && in_array($filters['outcome'], self::OUTCOMES, true)) {
			$where .= " AND l.outcome = '".$db->escape($filters['outcome'])."'";
		}
		if (!empty($filters['write_only'])) {
			$where .= " AND l.is_write = 1";
		}
		$total = 0;
		$resql = $db->query("SELECT COUNT(l.rowid) as nb FROM ".$db->prefix()."mcp_log as l".$where);
		if ($resql && ($obj = $db->fetch_object($resql))) {
			$total = (int) $obj->nb;
		}
		$sql = "SELECT l.rowid, l.datec, l.fk_user, l.login, l.auth_type, l.fk_key, l.fk_oauth_client, l.tool, l.is_write, l.outcome, l.arguments, l.message, l.duration_ms, l.ip, c.client_name";
		$sql .= " FROM ".$db->prefix()."mcp_log as l LEFT JOIN ".$db->prefix()."mcp_oauth_client as c ON c.rowid = l.fk_oauth_client";
		$sql .= $where." ORDER BY l.datec DESC, l.rowid DESC".$db->plimit((int) $limit, (int) $offset);
		$rows = array();
		$resql = $db->query($sql);
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$rows[] = $obj;
		}
		return array('total' => $total, 'rows' => $rows);
	}

	/**
	 * Tool names present in the journal, for the filter.
	 *
	 * @param  int $entity Entity
	 * @return string[]
	 */
	public function toolNames($entity)
	{
		$out = array();
		$resql = $this->db->query("SELECT DISTINCT tool FROM ".$this->db->prefix()."mcp_log WHERE entity = ".((int) $entity)." ORDER BY tool");
		while ($resql && ($obj = $this->db->fetch_object($resql))) {
			$out[] = $obj->tool;
		}
		return $out;
	}
}
