<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../class/McpCallLog.class.php';

/**
 * Pure helpers of McpCallLog (no database).
 */
class McpCallLogTest extends TestCase
{
	public function testArgumentsAreCompactJson()
	{
		$this->assertSame('{"ref":"PRÉ-1","qty":2}', McpCallLog::encodeArguments(array('ref' => 'PRÉ-1', 'qty' => 2)));
		$this->assertSame('{}', McpCallLog::encodeArguments(array()));
	}

	public function testLongArgumentsAreCut()
	{
		$json = McpCallLog::encodeArguments(array('note' => str_repeat('é', 5000)), 100);
		$this->assertSame(100, mb_strlen($json, 'UTF-8'));
		$this->assertStringEndsWith('…', $json);
	}

	public function testShortTextIsKept()
	{
		$this->assertSame('abc', McpCallLog::cut('abc', 3));
	}
}
