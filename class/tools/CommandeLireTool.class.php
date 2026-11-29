<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/CommandeLireTool.class.php
 * \ingroup mcp
 * \brief   Tool commande_lire: read one customer order.
 */

require_once __DIR__.'/McpOrderHelper.class.php';

/**
 * Read one order with its lines.
 */
class CommandeLireTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'commande_lire';
	}

	/** @return string */
	public function title()
	{
		return 'Read an order';
	}

	/** @return string */
	public function description()
	{
		return 'Reads one customer order (commande) by id or ref: thirdparty, dates, status, payment terms, totals, notes and every line '
			.'with its line_id, product, quantity, unit price excluding tax, discount and VAT rate.';
	}

	/** @return array */
	public function inputSchema()
	{
		return array('type' => 'object', 'properties' => McpOrderHelper::identifierProperties(), 'additionalProperties' => false);
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public function isAllowed(McpContext $context)
	{
		return McpOrderHelper::canRead($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		$p = McpOrderHelper::fetchOrder($context, $arguments);
		return McpOrderHelper::describe($context, $p);
	}
}
