<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/McpToolRegistry.class.php
 * \ingroup mcp
 * \brief   List of the tools the server exposes.
 */

require_once __DIR__.'/McpTool.class.php';
require_once __DIR__.'/McpContext.class.php';

/**
 * Registry of MCP tools.
 */
class McpToolRegistry
{
	/** @var McpTool[] indexed by name */
	private $tools = array();

	/**
	 * @param  McpTool $tool Tool to add
	 * @return static
	 * @throws InvalidArgumentException When the name is already used
	 */
	public function register(McpTool $tool)
	{
		$name = $tool->name();
		if (isset($this->tools[$name])) {
			throw new InvalidArgumentException('Tool already registered: '.$name);
		}
		$this->tools[$name] = $tool;
		return $this;
	}

	/**
	 * @param  string $name Tool name
	 * @return McpTool|null
	 */
	public function get($name)
	{
		return isset($this->tools[$name]) ? $this->tools[$name] : null;
	}

	/**
	 * @return McpTool[]
	 */
	public function all()
	{
		return array_values($this->tools);
	}

	/**
	 * Tools the caller may see: allowed for the user, and no write tool in read-only mode.
	 *
	 * @param  McpContext $context Caller context
	 * @return McpTool[]
	 */
	public function available(McpContext $context)
	{
		$result = array();
		foreach ($this->tools as $tool) {
			if ($tool->isWrite() && $context->readOnly) {
				continue;
			}
			if (!$tool->isAllowed($context)) {
				continue;
			}
			$result[] = $tool;
		}
		return $result;
	}
}
