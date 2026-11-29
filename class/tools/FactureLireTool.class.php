<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/FactureLireTool.class.php
 * \ingroup mcp
 * \brief   Tool facture_lire: read one customer invoice.
 */

require_once __DIR__.'/McpInvoiceHelper.class.php';

/**
 * Read one invoice with its lines.
 */
class FactureLireTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'facture_lire';
	}

	/** @return string */
	public function title()
	{
		return 'Read an invoice';
	}

	/** @return string */
	public function description()
	{
		return 'Reads one customer invoice (facture) by id or ref: thirdparty, dates, due date, status, amount paid and remaining, payments, source order or proposal, totals, notes and every line '
			.'with its line_id, product, quantity, unit price excluding tax, discount and VAT rate.';
	}

	/** @return array */
	public function inputSchema()
	{
		return array('type' => 'object', 'properties' => McpInvoiceHelper::identifierProperties(), 'additionalProperties' => false);
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public function isAllowed(McpContext $context)
	{
		return McpInvoiceHelper::canRead($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		$p = McpInvoiceHelper::fetchInvoice($context, $arguments);
		return McpInvoiceHelper::describe($context, $p);
	}
}
