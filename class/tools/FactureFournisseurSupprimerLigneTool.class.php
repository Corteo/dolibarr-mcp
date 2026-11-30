<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/FactureFournisseurSupprimerLigneTool.class.php
 * \ingroup mcp
 * \brief   Tool facture_fournisseur_supprimer_ligne: remove one line from a draft supplier invoice.
 */

require_once __DIR__.'/McpSupplierInvoiceHelper.class.php';

/**
 * Remove one line from a draft supplier invoice.
 */
class FactureFournisseurSupprimerLigneTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'facture_fournisseur_supprimer_ligne';
	}

	/** @return string */
	public function title()
	{
		return 'Remove a supplier invoice line';
	}

	/** @return string */
	public function description()
	{
		return 'Removes one line from a draft supplier invoice (facture fournisseur). Get the line_id with facture_fournisseur_lire. '
			.'To change a line, remove it and add the corrected one with facture_fournisseur_ajouter_lignes. Ask the user to confirm before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = McpSupplierInvoiceHelper::identifierProperties();
		$props['line_id'] = array('type' => 'integer', 'minimum' => 1, 'description' => 'Id of the line, from facture_fournisseur_lire.');
		return array('type' => 'object', 'properties' => $props, 'required' => array('line_id'), 'additionalProperties' => false);
	}

	/** @return bool */
	public function isWrite()
	{
		return true;
	}

	/** @return bool */
	public function isDestructive()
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
		$f = McpSupplierInvoiceHelper::fetchDraft($context, $arguments);
		$lineId = (int) $arguments['line_id'];
		$removed = null;
		foreach ($f->lines as $l) {
			if ((int) $l->id === $lineId) {
				$removed = $l;
			}
		}
		if (!$removed) {
			throw new McpToolException('Line '.$lineId.' is not in supplier invoice '.$f->ref.'. Use facture_fournisseur_lire to get the line ids.');
		}
		if ($f->deleteLine($lineId) <= 0) {
			throw new McpToolException('Line not removed: '.McpProductHelper::errorOf($f));
		}
		$f->fetch($f->id);
		$f->fetch_thirdparty();
		$result = McpSupplierInvoiceHelper::describe($context, $f);
		$result['removed_line'] = array_filter(array(
			'line_id' => $lineId,
			'product_ref' => $removed->product_ref,
			'description' => McpProductHelper::text($removed->desc),
			'quantity' => (float) $removed->qty,
			'total_excl_tax' => (float) $removed->total_ht,
		), function ($v) {
			return $v !== null && $v !== '';
		});
		return $result;
	}
}
