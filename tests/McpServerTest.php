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
 * Read tool used by the tests.
 */
class EchoTool extends McpTool
{
	public function name()
	{
		return 'echo';
	}
	public function title()
	{
		return 'Echo';
	}
	public function description()
	{
		return 'Returns its text';
	}
	public function inputSchema()
	{
		return array(
			'type' => 'object',
			'properties' => array(
				'text' => array('type' => 'string', 'minLength' => 1),
				'times' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 3),
			),
			'required' => array('text'),
			'additionalProperties' => false,
		);
	}
	public function execute(array $arguments, McpContext $context)
	{
		if ($arguments['text'] === 'fail') {
			throw new McpToolException('Asked to fail');
		}
		if ($arguments['text'] === 'crash') {
			throw new RuntimeException('secret detail');
		}
		return array('text' => str_repeat($arguments['text'], isset($arguments['times']) ? $arguments['times'] : 1));
	}
}

/**
 * Write tool used by the tests.
 */
class WriteTool extends EchoTool
{
	public function name()
	{
		return 'write';
	}
	public function isWrite()
	{
		return true;
	}
}

/**
 * Tool reserved to users with a permission.
 */
class AdminOnlyTool extends EchoTool
{
	public $allowed = false;
	public function name()
	{
		return 'admin_only';
	}
	public function isAllowed(McpContext $context)
	{
		return $this->allowed;
	}
}

/**
 * Tests of McpServer.
 */
class McpServerTest extends TestCase
{
	/** @var AdminOnlyTool */
	private $adminOnly;

	private function server($readOnly = false)
	{
		$this->adminOnly = new AdminOnlyTool();
		$registry = new McpToolRegistry();
		$registry->register(new EchoTool())->register(new WriteTool())->register($this->adminOnly);
		return new McpServer($registry, new McpContext(null, null, $readOnly, 'tester'), '1.2.3', 'Be nice');
	}

	private function call($server, $method, $params = null, $id = 1)
	{
		$msg = array('jsonrpc' => '2.0', 'id' => $id, 'method' => $method);
		if ($params !== null) {
			$msg['params'] = $params;
		}
		return $server->handle($msg);
	}

	public function testInitializeNegotiatesSupportedVersion()
	{
		$r = $this->call($this->server(), 'initialize', array('protocolVersion' => '2025-06-18', 'capabilities' => array(), 'clientInfo' => array('name' => 't', 'version' => '1')));
		$this->assertSame('2025-06-18', $r['result']['protocolVersion']);
		$this->assertSame('dolibarr-mcp', $r['result']['serverInfo']['name']);
		$this->assertSame('1.2.3', $r['result']['serverInfo']['version']);
		$this->assertSame(array('listChanged' => false), $r['result']['capabilities']['tools']);
		$this->assertSame('Be nice', $r['result']['instructions']);
	}

	public function testInitializeFallsBackToLatestVersion()
	{
		$r = $this->call($this->server(), 'initialize', array('protocolVersion' => '1999-01-01'));
		$this->assertSame(McpServer::SUPPORTED_PROTOCOL_VERSIONS[0], $r['result']['protocolVersion']);
	}

	public function testPing()
	{
		$r = $this->call($this->server(), 'ping', null, 'abc');
		$this->assertSame('abc', $r['id']);
		$this->assertEquals(new stdClass(), $r['result']);
	}

	public function testNotificationGetsNoResponse()
	{
		$this->assertNull($this->server()->handle(array('jsonrpc' => '2.0', 'method' => 'notifications/initialized')));
	}

	public function testClientResponseIsIgnored()
	{
		$this->assertNull($this->server()->handle(array('jsonrpc' => '2.0', 'id' => 5, 'result' => array())));
	}

	public function testParseError()
	{
		$r = $this->server()->handleRaw('{not json');
		$this->assertSame(McpServer::PARSE_ERROR, $r['error']['code']);
		$this->assertNull($r['id']);
	}

	public function testBatchIsRejected()
	{
		$r = $this->server()->handleRaw('[{"jsonrpc":"2.0","id":1,"method":"ping"}]');
		$this->assertSame(McpServer::INVALID_REQUEST, $r['error']['code']);
	}

	public function testWrongJsonRpcVersion()
	{
		$r = $this->server()->handle(array('jsonrpc' => '1.0', 'id' => 1, 'method' => 'ping'));
		$this->assertSame(McpServer::INVALID_REQUEST, $r['error']['code']);
	}

	public function testUnknownMethod()
	{
		$r = $this->call($this->server(), 'resources/list');
		$this->assertSame(McpServer::METHOD_NOT_FOUND, $r['error']['code']);
	}

	public function testToolsListHidesForbiddenTools()
	{
		$r = $this->call($this->server(), 'tools/list');
		$names = array_column($r['result']['tools'], 'name');
		$this->assertSame(array('echo', 'write'), $names);
		$this->assertTrue($r['result']['tools'][0]['annotations']['readOnlyHint']);
		$this->assertFalse($r['result']['tools'][1]['annotations']['readOnlyHint']);
	}

	public function testToolsListHidesWriteToolsInReadOnlyMode()
	{
		$r = $this->call($this->server(true), 'tools/list');
		$this->assertSame(array('echo'), array_column($r['result']['tools'], 'name'));
	}

	public function testCallTool()
	{
		$r = $this->call($this->server(), 'tools/call', array('name' => 'echo', 'arguments' => array('text' => 'ab', 'times' => 2)));
		$this->assertFalse($r['result']['isError']);
		$this->assertEquals((object) array('text' => 'abab'), $r['result']['structuredContent']);
		$this->assertSame('abab', json_decode($r['result']['content'][0]['text'], true)['text']);
	}

	public function testCallUnknownToolIsProtocolError()
	{
		$r = $this->call($this->server(), 'tools/call', array('name' => 'nope'));
		$this->assertSame(McpServer::INVALID_PARAMS, $r['error']['code']);
	}

	public function testInvalidArgumentsAreToolErrors()
	{
		$server = $this->server();
		$cases = array(
			array(),                                   // missing required
			array('text' => 3),                        // wrong type
			array('text' => ''),                       // too short
			array('text' => 'a', 'times' => 9),        // above maximum
			array('text' => 'a', 'other' => true),     // unknown argument
		);
		foreach ($cases as $args) {
			$r = $this->call($server, 'tools/call', array('name' => 'echo', 'arguments' => $args));
			$this->assertTrue($r['result']['isError'], json_encode($args));
			$this->assertStringStartsWith('Invalid arguments', $r['result']['content'][0]['text']);
		}
	}

	public function testToolExceptionMessageIsReturned()
	{
		$r = $this->call($this->server(), 'tools/call', array('name' => 'echo', 'arguments' => array('text' => 'fail')));
		$this->assertTrue($r['result']['isError']);
		$this->assertSame('Asked to fail', $r['result']['content'][0]['text']);
	}

	public function testUnexpectedExceptionDoesNotLeakDetails()
	{
		$r = $this->call($this->server(), 'tools/call', array('name' => 'echo', 'arguments' => array('text' => 'crash')));
		$this->assertTrue($r['result']['isError']);
		$this->assertStringNotContainsString('secret detail', $r['result']['content'][0]['text']);
	}

	public function testWriteToolRefusedInReadOnlyMode()
	{
		$r = $this->call($this->server(true), 'tools/call', array('name' => 'write', 'arguments' => array('text' => 'x')));
		$this->assertTrue($r['result']['isError']);
		$this->assertStringContainsString('read-only', $r['result']['content'][0]['text']);
	}

	public function testForbiddenToolIsRefused()
	{
		$r = $this->call($this->server(), 'tools/call', array('name' => 'admin_only', 'arguments' => array('text' => 'x')));
		$this->assertTrue($r['result']['isError']);
		$this->assertStringContainsString('Permission denied', $r['result']['content'][0]['text']);
	}

	public function testUnknownArgumentOnToolWithoutArguments()
	{
		$registry = new McpToolRegistry();
		$registry->register(new DolibarrLessTool());
		$server = new McpServer($registry, new McpContext());
		$r = $this->call($server, 'tools/call', array('name' => 'noargs', 'arguments' => array('x' => 'y')));
		$this->assertArrayHasKey('result', $r);
		$this->assertTrue($r['result']['isError']);
		$this->assertSame('Invalid arguments: x is not an accepted argument', $r['result']['content'][0]['text']);
	}

	public function testEveryToolCallIsRecorded()
	{
		$calls = array();
		$registry = new McpToolRegistry();
		$registry->register(new EchoTool())->register(new WriteTool())->register(new AdminOnlyTool());
		$server = new McpServer($registry, new McpContext(null, null, true, 'tester'), '1', '', null, function ($call) use (&$calls) {
			$calls[] = $call;
		});
		$this->call($server, 'tools/call', array('name' => 'echo', 'arguments' => array('text' => 'ab')));
		$this->call($server, 'tools/call', array('name' => 'echo', 'arguments' => array('text' => 'fail')));
		$this->call($server, 'tools/call', array('name' => 'echo', 'arguments' => array('text' => 'crash')));
		$this->call($server, 'tools/call', array('name' => 'echo', 'arguments' => array()));
		$this->call($server, 'tools/call', array('name' => 'write', 'arguments' => array('text' => 'x')));
		$this->call($server, 'tools/call', array('name' => 'admin_only', 'arguments' => array('text' => 'x')));
		$this->call($server, 'tools/call', array('name' => 'nope'));
		$this->call($server, 'tools/list');

		$this->assertCount(7, $calls);
		$this->assertSame(array('ok', 'error', 'failure', 'invalid', 'denied', 'denied', 'invalid'), array_column($calls, 'outcome'));
		$this->assertSame(array('echo', 'echo', 'echo', 'echo', 'write', 'admin_only', 'nope'), array_column($calls, 'tool'));
		$this->assertSame(array('text' => 'ab'), $calls[0]['arguments']);
		$this->assertSame('', $calls[0]['message']);
		$this->assertSame('Asked to fail', $calls[1]['message']);
		$this->assertSame('secret detail', $calls[2]['message']);
		$this->assertFalse($calls[0]['is_write']);
		$this->assertTrue($calls[4]['is_write']);
		$this->assertIsInt($calls[0]['duration_ms']);
	}

	public function testRecorderFailureDoesNotBreakTheCall()
	{
		$registry = new McpToolRegistry();
		$registry->register(new EchoTool());
		$server = new McpServer($registry, new McpContext(), '1', '', null, function ($call) {
			throw new RuntimeException('journal down');
		});
		$r = $this->call($server, 'tools/call', array('name' => 'echo', 'arguments' => array('text' => 'ab')));
		$this->assertFalse($r['result']['isError']);
	}

	public function testEmptyPropertiesAreEncodedAsObject()
	{
		$tool = new DolibarrLessTool();
		$this->assertSame('{"type":"object","properties":{},"additionalProperties":false}', json_encode($tool->definition()['inputSchema']));
	}
}

/**
 * Tool without arguments.
 */
class DolibarrLessTool extends McpTool
{
	public function name()
	{
		return 'noargs';
	}
	public function title()
	{
		return 'No args';
	}
	public function description()
	{
		return 'No arguments';
	}
	public function execute(array $arguments, McpContext $context)
	{
		return array();
	}
}
