<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

use PHPUnit\Framework\TestCase;

/**
 * Every tool must expose a valid definition (checked without Dolibarr).
 */
class ToolDefinitionsTest extends TestCase
{
	/**
	 * @return McpTool[]
	 */
	private function tools()
	{
		$tools = array();
		foreach (glob(__DIR__.'/../class/tools/*Tool.class.php') as $file) {
			require_once $file;
			$class = basename($file, '.class.php');
			$tools[] = new $class();
		}
		return $tools;
	}

	public function testDefinitionsAreValid()
	{
		$names = array();
		$tools = $this->tools();
		$this->assertGreaterThanOrEqual(6, count($tools));
		foreach ($tools as $tool) {
			$def = $tool->definition();
			$this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]{2,63}$/', $def['name']);
			$this->assertNotContains($def['name'], $names, 'Duplicate tool name');
			$names[] = $def['name'];
			$this->assertNotEmpty($def['title']);
			$this->assertGreaterThan(40, strlen($def['description']), $def['name'].' needs a useful description');
			$this->assertSame('object', $def['inputSchema']['type']);
			$this->assertFalse($def['inputSchema']['additionalProperties']);
			$json = json_encode($def);
			$this->assertNotFalse($json);
			$this->assertStringContainsString('"properties":{', $json);
			foreach ((array) $def['inputSchema']['properties'] as $prop => $schema) {
				$this->assertArrayHasKey('type', $schema, $def['name'].'.'.$prop);
			}
		}
	}

	public function testRegistryListsEveryToolFile()
	{
		require_once __DIR__.'/../lib/mcp.lib.php';
		$registered = array_map(function ($t) {
			return get_class($t);
		}, mcp_build_registry()->all());
		$files = array_map(function ($f) {
			return basename($f, '.class.php');
		}, glob(__DIR__.'/../class/tools/*Tool.class.php'));
		sort($registered);
		sort($files);
		$this->assertSame($files, $registered);
	}
}
