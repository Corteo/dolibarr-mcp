<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/McpServer.class.php
 * \ingroup mcp
 * \brief   JSON-RPC 2.0 / MCP protocol handler. Has no dependency on Dolibarr so it can be unit tested alone.
 */

require_once __DIR__.'/McpContext.class.php';
require_once __DIR__.'/McpTool.class.php';
require_once __DIR__.'/McpToolRegistry.class.php';

/**
 * Handles one decoded MCP message and returns the response to send (or null for a notification).
 */
class McpServer
{
	/** Protocol versions this server can speak, newest first. */
	const SUPPORTED_PROTOCOL_VERSIONS = array('2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05');

	const PARSE_ERROR = -32700;
	const INVALID_REQUEST = -32600;
	const METHOD_NOT_FOUND = -32601;
	const INVALID_PARAMS = -32602;
	const INTERNAL_ERROR = -32603;

	/** @var McpToolRegistry */
	private $registry;

	/** @var McpContext */
	private $context;

	/** @var string */
	private $serverVersion;

	/** @var string */
	private $instructions;

	/** @var callable|null  function (string $level, string $message): void */
	private $logger;

	/** @var callable|null  function (array $call): void, called after each tools/call */
	private $recorder;

	/**
	 * @param McpToolRegistry $registry      Registered tools
	 * @param McpContext      $context       Caller context (user, db, read-only flag)
	 * @param string          $serverVersion Version reported in serverInfo
	 * @param string          $instructions  Instructions sent to the client at initialization
	 * @param callable|null   $logger        Optional logger
	 * @param callable|null   $recorder      Optional journal of tool calls: receives tool, is_write, arguments, outcome, message, duration_ms
	 */
	public function __construct(McpToolRegistry $registry, McpContext $context, $serverVersion = '0.0.0', $instructions = '', $logger = null, $recorder = null)
	{
		$this->recorder = $recorder;
		$this->registry = $registry;
		$this->context = $context;
		$this->serverVersion = $serverVersion;
		$this->instructions = $instructions;
		$this->logger = $logger;
	}

	/**
	 * Handle a raw HTTP body.
	 *
	 * @param  string     $body Raw JSON body
	 * @return array|null       Response message, or null when nothing must be returned (notification or response from client)
	 */
	public function handleRaw($body)
	{
		$message = json_decode($body, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			return $this->error(null, self::PARSE_ERROR, 'Parse error: '.json_last_error_msg());
		}
		return $this->handle($message);
	}

	/**
	 * Handle one decoded JSON-RPC message.
	 *
	 * @param  mixed      $message Decoded JSON
	 * @return array|null          Response, or null when nothing must be returned
	 */
	public function handle($message)
	{
		if (!is_array($message) || empty($message) || array_keys($message) === range(0, count($message) - 1)) {
			// Batches were removed from MCP in 2025-06-18: only single objects are accepted.
			return $this->error(null, self::INVALID_REQUEST, 'Invalid Request: expected a single JSON-RPC object');
		}

		$hasId = array_key_exists('id', $message);
		$id = $hasId ? $message['id'] : null;
		if ($hasId && !is_string($id) && !is_int($id)) {
			return $this->error(null, self::INVALID_REQUEST, 'Invalid Request: id must be a string or an integer');
		}

		if (!isset($message['jsonrpc']) || $message['jsonrpc'] !== '2.0') {
			return $this->error($id, self::INVALID_REQUEST, 'Invalid Request: jsonrpc must be "2.0"');
		}

		// A response sent by the client (we never send requests, so just ignore it).
		if (!isset($message['method']) && (array_key_exists('result', $message) || array_key_exists('error', $message))) {
			return null;
		}

		if (!isset($message['method']) || !is_string($message['method'])) {
			return $this->error($id, self::INVALID_REQUEST, 'Invalid Request: method is missing');
		}

		$method = $message['method'];
		$params = isset($message['params']) ? $message['params'] : array();
		if (!is_array($params)) {
			return $this->error($id, self::INVALID_PARAMS, 'Invalid params: params must be an object');
		}

		// Notifications (no id) never get a response.
		if (!$hasId) {
			return null;
		}

		try {
			switch ($method) {
				case 'initialize':
					return $this->result($id, $this->initialize($params));
				case 'ping':
					return $this->result($id, new stdClass());
				case 'tools/list':
					return $this->result($id, $this->listTools());
				case 'tools/call':
					return $this->callTool($id, $params);
				default:
					return $this->error($id, self::METHOD_NOT_FOUND, 'Method not found: '.$method);
			}
		} catch (Throwable $e) {
			$this->log('error', 'MCP internal error on '.$method.': '.$e->getMessage());
			return $this->error($id, self::INTERNAL_ERROR, 'Internal error');
		}
	}

	/**
	 * @param  array $params initialize params
	 * @return array
	 */
	private function initialize(array $params)
	{
		$requested = isset($params['protocolVersion']) ? (string) $params['protocolVersion'] : '';
		$version = in_array($requested, self::SUPPORTED_PROTOCOL_VERSIONS, true) ? $requested : self::SUPPORTED_PROTOCOL_VERSIONS[0];

		$result = array(
			'protocolVersion' => $version,
			'capabilities' => array(
				'tools' => array('listChanged' => false),
			),
			'serverInfo' => array(
				'name' => 'dolibarr-mcp',
				'title' => 'Dolibarr',
				'version' => $this->serverVersion,
			),
		);
		if ($this->instructions !== '') {
			$result['instructions'] = $this->instructions;
		}
		return $result;
	}

	/**
	 * @return array
	 */
	private function listTools()
	{
		$tools = array();
		foreach ($this->registry->available($this->context) as $tool) {
			$tools[] = $tool->definition();
		}
		return array('tools' => $tools);
	}

	/**
	 * @param  string|int $id     Request id
	 * @param  array      $params tools/call params
	 * @return array
	 */
	private function callTool($id, array $params)
	{
		$start = microtime(true);
		list($response, $outcome, $message, $tool) = $this->runTool($id, $params);
		if ($this->recorder) {
			$name = isset($params['name']) && is_string($params['name']) ? $params['name'] : '';
			try {
				call_user_func($this->recorder, array(
					'tool' => $name !== '' ? $name : '?',
					'is_write' => $tool ? $tool->isWrite() : false,
					'arguments' => (isset($params['arguments']) && is_array($params['arguments'])) ? $params['arguments'] : array(),
					'outcome' => $outcome,
					'message' => $message,
					'duration_ms' => (int) round((microtime(true) - $start) * 1000),
				));
			} catch (Throwable $e) {
				$this->log('error', 'MCP journal failed: '.$e->getMessage());
			}
		}
		return $response;
	}

	/**
	 * Run a tool call.
	 *
	 * @param  string|int $id     Request id
	 * @param  array      $params tools/call params
	 * @return array              array(response, outcome, message, McpTool|null)
	 */
	private function runTool($id, array $params)
	{
		$name = isset($params['name']) ? $params['name'] : null;
		if (!is_string($name) || $name === '') {
			return array($this->error($id, self::INVALID_PARAMS, 'Invalid params: tool name is missing'), 'invalid', 'Tool name is missing', null);
		}

		$tool = $this->registry->get($name);
		if ($tool === null) {
			return array($this->error($id, self::INVALID_PARAMS, 'Unknown tool: '.$name), 'invalid', 'Unknown tool', null);
		}

		$arguments = isset($params['arguments']) ? $params['arguments'] : array();
		if (!is_array($arguments)) {
			return array($this->error($id, self::INVALID_PARAMS, 'Invalid params: arguments must be an object'), 'invalid', 'Arguments must be an object', $tool);
		}

		if ($tool->isWrite() && $this->context->readOnly) {
			return array($this->result($id, $this->toolError('The MCP server is in read-only mode: '.$name.' is disabled. An administrator can change this in the module setup.')), 'denied', 'Read-only mode', $tool);
		}
		if (!$tool->isAllowed($this->context)) {
			return array($this->result($id, $this->toolError('Permission denied: your Dolibarr user is not allowed to use '.$name.'.')), 'denied', 'Permission denied', $tool);
		}

		$errors = McpSchemaValidator::validate($arguments, $tool->inputSchema());
		if (!empty($errors)) {
			return array($this->result($id, $this->toolError('Invalid arguments: '.implode('; ', $errors))), 'invalid', implode('; ', $errors), $tool);
		}

		try {
			$data = $tool->execute($arguments, $this->context);
		} catch (McpToolException $e) {
			return array($this->result($id, $this->toolError($e->getMessage())), 'error', $e->getMessage(), $tool);
		} catch (Throwable $e) {
			$this->log('error', 'MCP tool '.$name.' failed: '.$e->getMessage());
			return array($this->result($id, $this->toolError('The tool '.$name.' failed with an unexpected error. See the Dolibarr logs.')), 'failure', $e->getMessage(), $tool);
		}

		$this->log('info', 'MCP tool '.$name.' called by '.$this->context->userLogin);

		return array($this->result($id, array(
			'content' => array(
				array('type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)),
			),
			'structuredContent' => (object) $data,
			'isError' => false,
		)), 'ok', '', $tool);
	}

	/**
	 * @param  string $message Error message for the model
	 * @return array
	 */
	private function toolError($message)
	{
		return array(
			'content' => array(array('type' => 'text', 'text' => $message)),
			'isError' => true,
		);
	}

	/**
	 * @param  string|int $id     Request id
	 * @param  mixed      $result Result payload
	 * @return array
	 */
	private function result($id, $result)
	{
		return array('jsonrpc' => '2.0', 'id' => $id, 'result' => $result);
	}

	/**
	 * @param  string|int|null $id      Request id
	 * @param  int             $code    JSON-RPC error code
	 * @param  string          $message Message
	 * @return array
	 */
	private function error($id, $code, $message)
	{
		return array('jsonrpc' => '2.0', 'id' => $id, 'error' => array('code' => $code, 'message' => $message));
	}

	/**
	 * @param  string $level   info|error
	 * @param  string $message Message
	 * @return void
	 */
	private function log($level, $message)
	{
		if ($this->logger) {
			call_user_func($this->logger, $level, $message);
		}
	}
}

/**
 * Minimal JSON Schema validator for tool arguments (object, required, type, enum, min/max, minLength/maxLength).
 */
class McpSchemaValidator
{
	/**
	 * @param  array $arguments Arguments sent by the client
	 * @param  array $schema    Tool input schema (type object)
	 * @return string[]         Error messages, empty when valid
	 */
	public static function validate(array $arguments, array $schema)
	{
		$errors = array();
		$properties = isset($schema['properties']) ? (array) $schema['properties'] : array();

		foreach (isset($schema['required']) ? $schema['required'] : array() as $req) {
			if (!array_key_exists($req, $arguments) || $arguments[$req] === null) {
				$errors[] = $req.' is required';
			}
		}

		foreach ($arguments as $key => $value) {
			if (!isset($properties[$key])) {
				if (isset($schema['additionalProperties']) && $schema['additionalProperties'] === false) {
					$errors[] = $key.' is not an accepted argument';
				}
				continue;
			}
			if ($value === null) {
				continue;
			}
			$errors = array_merge($errors, self::validateValue($key, $value, $properties[$key]));
		}

		return $errors;
	}

	/**
	 * @param  string $key   Argument name
	 * @param  mixed  $value Value
	 * @param  array  $prop  Property schema
	 * @return string[]
	 */
	private static function validateValue($key, $value, array $prop)
	{
		$errors = array();
		$type = isset($prop['type']) ? $prop['type'] : null;

		if ($type !== null && !self::matchesType($value, $type)) {
			return array($key.' must be of type '.(is_array($type) ? implode('|', $type) : $type));
		}
		if (isset($prop['enum']) && !in_array($value, $prop['enum'], true)) {
			$errors[] = $key.' must be one of: '.implode(', ', array_map('strval', $prop['enum']));
		}
		if (is_string($value)) {
			if (isset($prop['minLength']) && mb_strlen($value) < $prop['minLength']) {
				$errors[] = $key.' must have at least '.$prop['minLength'].' characters';
			}
			if (isset($prop['maxLength']) && mb_strlen($value) > $prop['maxLength']) {
				$errors[] = $key.' must have at most '.$prop['maxLength'].' characters';
			}
		}
		if (is_int($value) || is_float($value)) {
			if (isset($prop['minimum']) && $value < $prop['minimum']) {
				$errors[] = $key.' must be >= '.$prop['minimum'];
			}
			if (isset($prop['maximum']) && $value > $prop['maximum']) {
				$errors[] = $key.' must be <= '.$prop['maximum'];
			}
		}
		return $errors;
	}

	/**
	 * @param  mixed           $value Value
	 * @param  string|string[] $type  JSON Schema type(s)
	 * @return bool
	 */
	private static function matchesType($value, $type)
	{
		foreach ((array) $type as $t) {
			switch ($t) {
				case 'string':
					if (is_string($value)) {
						return true;
					}
					break;
				case 'integer':
					if (is_int($value) || (is_float($value) && floor($value) == $value)) {
						return true;
					}
					break;
				case 'number':
					if (is_int($value) || is_float($value)) {
						return true;
					}
					break;
				case 'boolean':
					if (is_bool($value)) {
						return true;
					}
					break;
				case 'array':
					if (is_array($value) && ($value === array() || array_keys($value) === range(0, count($value) - 1))) {
						return true;
					}
					break;
				case 'object':
					if (is_array($value) && ($value === array() || array_keys($value) !== range(0, count($value) - 1))) {
						return true;
					}
					break;
				case 'null':
					if ($value === null) {
						return true;
					}
					break;
			}
		}
		return false;
	}
}
