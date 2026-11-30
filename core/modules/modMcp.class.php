<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \defgroup   mcp     Module MCP
 * \brief      MCP (Model Context Protocol) server for Dolibarr.
 *
 * \file       core/modules/modMcp.class.php
 * \ingroup    mcp
 * \brief      Description and activation file of the module MCP
 */
include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Description and activation class of the module MCP
 */
class modMcp extends DolibarrModules
{
	/**
	 * Constructor. Define names, constants, directories, boxes, permissions
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;

		// TODO Reserve an id on https://wiki.dolibarr.org/index.php/List_of_modules_id before publishing.
		$this->numero = 436500;
		$this->rights_class = 'mcp';
		$this->family = "interface";
		$this->module_position = '90';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = "McpModuleDescription";
		$this->descriptionlong = "McpModuleDescriptionLong";
		$this->editor_name = 'Corteo';
		$this->editor_url = 'https://github.com/Corteo/dolibarr-mcp';
		$this->version = '0.10.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'technic';

		$this->module_parts = array();
		$this->dirs = array();
		$this->config_page_url = array("setup.php@mcp");

		$this->hidden = false;
		$this->depends = array();
		$this->requiredby = array();
		$this->conflictwith = array();
		$this->langfiles = array("mcp@mcp");
		$this->phpmin = array(7, 4);
		$this->need_dolibarr_version = array(20, 0);

		$this->const = array(
			0 => array('MCP_READONLY', 'chaine', '1', 'Read-only mode: write tools are disabled', 0, 'current', 0),
		);

		$this->tabs = array();
		$this->dictionaries = array();
		$this->boxes = array();
		$this->cronjobs = array();

		// Permissions
		$this->rights = array();
		$r = 0;
		$this->rights[$r][0] = $this->numero.'01';
		$this->rights[$r][1] = 'Use the MCP server (connect an AI assistant with an access key)';
		$this->rights[$r][4] = 'use';
		$this->rights[$r][5] = '';
		$r++;

		$this->menu = array();
	}

	/**
	 * Function called when module is enabled.
	 *
	 * @param  string $options Options when enabling module ('', 'noboxes')
	 * @return int             1 if OK, 0 if KO
	 */
	public function init($options = '')
	{
		$result = $this->_load_tables('/mcp/sql/');
		if ($result < 0) {
			return -1;
		}

		$this->remove($options);

		$sql = array();
		return $this->_init($sql, $options);
	}

	/**
	 * Function called when module is disabled. The keys table is kept.
	 *
	 * @param  string $options Options when disabling module ('', 'noboxes')
	 * @return int             1 if OK, 0 if KO
	 */
	public function remove($options = '')
	{
		$sql = array();
		return $this->_remove($sql, $options);
	}
}
