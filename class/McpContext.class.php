<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/McpContext.class.php
 * \ingroup mcp
 * \brief   Who is calling the MCP server and with which settings.
 */

/**
 * Context passed to every tool.
 */
class McpContext
{
	/** @var mixed  Dolibarr DoliDB handler (null in unit tests) */
	public $db;

	/** @var mixed  Dolibarr User authenticated by the MCP key (null in unit tests) */
	public $user;

	/** @var string Login of the user, for logs */
	public $userLogin = '';

	/** @var bool   When true, write tools are hidden and refused */
	public $readOnly = false;

	/**
	 * @param mixed  $db        Database handler
	 * @param mixed  $user      Authenticated user
	 * @param bool   $readOnly  Read-only mode
	 * @param string $userLogin Login, for logs
	 */
	public function __construct($db = null, $user = null, $readOnly = false, $userLogin = '')
	{
		$this->db = $db;
		$this->user = $user;
		$this->readOnly = (bool) $readOnly;
		$this->userLogin = $userLogin !== '' ? $userLogin : ((is_object($user) && isset($user->login)) ? $user->login : '');
	}

	/**
	 * Check a Dolibarr permission of the calling user.
	 *
	 * @param  string $module     Module rights class (e.g. 'produit')
	 * @param  string $permlevel1 Level 1 (e.g. 'lire')
	 * @param  string $permlevel2 Level 2 (optional)
	 * @return bool
	 */
	public function hasRight($module, $permlevel1, $permlevel2 = '')
	{
		if (!is_object($this->user) || !method_exists($this->user, 'hasRight')) {
			return false;
		}
		return (bool) $this->user->hasRight($module, $permlevel1, $permlevel2);
	}
}
