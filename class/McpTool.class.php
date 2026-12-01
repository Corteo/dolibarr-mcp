<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/McpTool.class.php
 * \ingroup mcp
 * \brief   Base class of every MCP tool.
 */

/**
 * Error the model should see (bad input, object not found, business rule...).
 * The message is returned to the client as a tool result with isError = true.
 */
class McpToolException extends Exception
{
}

/**
 * Main currency of the company. getDolCurrency() only exists since Dolibarr 23.
 *
 * @return string ISO code, e.g. EUR
 */
function mcp_currency()
{
	global $conf;
	return function_exists('getDolCurrency') ? getDolCurrency() : (string) $conf->currency;
}

/**
 * An MCP tool. Subclasses describe their input schema and implement execute().
 */
abstract class McpTool
{
	/**
	 * @return string Unique tool name (snake_case)
	 */
	abstract public function name();

	/**
	 * @return string Human readable title
	 */
	abstract public function title();

	/**
	 * @return string Description shown to the model: what it does, when to use it
	 */
	abstract public function description();

	/**
	 * @return array JSON Schema of the arguments (type object)
	 */
	public function inputSchema()
	{
		return array('type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false);
	}

	/**
	 * @return bool True when the tool changes data in Dolibarr
	 */
	public function isWrite()
	{
		return false;
	}

	/**
	 * @return bool True when the tool can destroy or overwrite data
	 */
	public function isDestructive()
	{
		return false;
	}

	/**
	 * Whether the calling user may use this tool. Tools that are not allowed are hidden from tools/list.
	 *
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public function isAllowed(McpContext $context)
	{
		return true;
	}

	/**
	 * Run the tool.
	 *
	 * @param  array      $arguments Validated arguments
	 * @param  McpContext $context   Caller context
	 * @return array                  Associative array, returned as JSON to the client
	 * @throws McpToolException       For errors the model should see
	 */
	abstract public function execute(array $arguments, McpContext $context);

	/**
	 * Definition sent in tools/list.
	 *
	 * @return array
	 */
	public function definition()
	{
		$schema = $this->inputSchema();
		if (isset($schema['properties']) && is_array($schema['properties']) && empty($schema['properties'])) {
			$schema['properties'] = new stdClass();
		}
		return array(
			'name' => $this->name(),
			'title' => $this->title(),
			'description' => $this->description(),
			'inputSchema' => $schema,
			'annotations' => array(
				'title' => $this->title(),
				'readOnlyHint' => !$this->isWrite(),
				'destructiveHint' => $this->isDestructive(),
				'idempotentHint' => !$this->isWrite(),
				'openWorldHint' => false,
			),
		);
	}
}
