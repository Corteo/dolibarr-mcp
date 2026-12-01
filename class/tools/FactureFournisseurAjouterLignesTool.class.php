<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/FactureFournisseurAjouterLignesTool.class.php
 * \ingroup mcp
 * \brief   Tool facture_fournisseur_ajouter_lignes: add lines to a draft supplier invoice.
 */

require_once __DIR__.'/McpSupplierInvoiceHelper.class.php';

/**
 * Add lines to a draft supplier invoice.
 */
class FactureFournisseurAjouterLignesTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'facture_fournisseur_ajouter_lignes';
	}

	/** @return string */
	public function title()
	{
		return 'Add lines to a supplier invoice';
	}

	/** @return string */
	public function description()
	{
		return 'Adds lines at the end of a draft supplier invoice (facture fournisseur). Each line is a product (its purchase price from this supplier is used '
			.'unless unit_price is given) or a free line with a description and a unit_price. All lines are added, or none. '
			.'Ask the user to confirm the lines and prices before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = McpSupplierInvoiceHelper::identifierProperties();
		$props['lines'] = array('type' => 'array', 'items' => McpSupplierInvoiceHelper::lineSchema(), 'minItems' => 1, 'maxItems' => 100, 'description' => 'Lines to add, in order.');
		$props['expected_total_incl_tax'] = array('type' => 'number', 'description' => 'Total including tax printed on the supplier invoice, to check the lines against it.');
		return array('type' => 'object', 'properties' => $props, 'required' => array('lines'), 'additionalProperties' => false);
	}

	/** @return bool */
	public function isWrite()
	{
		return true;
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public function isAllowed(McpContext $context)
	{
		return McpSupplierInvoiceHelper::canWrite($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		$db = $context->db;
		$f = McpSupplierInvoiceHelper::fetchDraft($context, $arguments);
		$before = count($f->lines);

		$db->begin();
		try {
			$warnings = McpSupplierInvoiceHelper::addLines($context, $f, $arguments['lines']);
		} catch (Exception $e) {
			$db->rollback();
			throw new McpToolException('No line added. '.$e->getMessage());
		}
		$db->commit();

		$f->fetch($f->id);
		$f->fetch_thirdparty();
		$result = McpSupplierInvoiceHelper::describe($context, $f);
		$result['lines_added'] = count($f->lines) - $before;
		$check = McpSupplierInvoiceHelper::totalWarning($f, $arguments);
		if ($check) {
			$warnings[] = $check;
		}
		if ($warnings) {
			$result['warnings'] = $warnings;
		}
		return $result;
	}
}
