<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/FactureFournisseurLireTool.class.php
 * \ingroup mcp
 * \brief   Tool facture_fournisseur_lire: read one supplier invoice.
 */

require_once __DIR__.'/McpSupplierInvoiceHelper.class.php';

/**
 * Read one supplier invoice with its lines.
 */
class FactureFournisseurLireTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'facture_fournisseur_lire';
	}

	/** @return string */
	public function title()
	{
		return 'Read a supplier invoice';
	}

	/** @return string */
	public function description()
	{
		return 'Reads one supplier invoice (facture fournisseur) by id or Dolibarr ref: supplier, supplier invoice number, dates, due date, status, amount paid and remaining, payments, totals, notes '
			.'and every line with its line_id, product, quantity, unit price excluding tax, discount and VAT rate.';
	}

	/** @return array */
	public function inputSchema()
	{
		return array('type' => 'object', 'properties' => McpSupplierInvoiceHelper::identifierProperties(), 'additionalProperties' => false);
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public function isAllowed(McpContext $context)
	{
		return McpSupplierInvoiceHelper::canRead($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		$f = McpSupplierInvoiceHelper::fetchInvoice($context, $arguments);
		return McpSupplierInvoiceHelper::describe($context, $f);
	}
}
