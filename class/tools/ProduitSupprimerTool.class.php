<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/ProduitSupprimerTool.class.php
 * \ingroup mcp
 * \brief   Tool produit_supprimer: delete a product or a service.
 */

require_once __DIR__.'/McpProductHelper.class.php';

/**
 * Delete a product or service that is not used in any document.
 */
class ProduitSupprimerTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'produit_supprimer';
	}

	/** @return string */
	public function title()
	{
		return 'Delete a product';
	}

	/** @return string */
	public function description()
	{
		return 'Deletes one product or service for good, found by id. Dolibarr refuses when it is used in a document (proposal, order, '
			.'invoice...) or has stock movements: then suggest produit_modifier with on_sale and on_purchase false instead. '
			.'Irreversible: always ask the user to confirm, and pass the product ref again in confirm_ref.';
	}

	/** @return array */
	public function inputSchema()
	{
		return array(
			'type' => 'object',
			'properties' => array(
				'id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Product id (see produits_rechercher).'),
				'confirm_ref' => array('type' => 'string', 'minLength' => 1, 'description' => 'The exact ref of the product, as a confirmation.'),
			),
			'required' => array('id', 'confirm_ref'),
			'additionalProperties' => false,
		);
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
		return (isModEnabled('product') && $context->hasRight('produit', 'supprimer'))
			|| (isModEnabled('service') && $context->hasRight('service', 'supprimer'));
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		$p = McpProductHelper::fetchProduct($context, array('id' => (int) $arguments['id']));
		if ($p->ref !== $arguments['confirm_ref']) {
			throw new McpToolException('confirm_ref "'.$arguments['confirm_ref'].'" does not match the ref of product '.$p->id.' ("'.$p->ref.'"). Nothing deleted.');
		}
		$isService = ((int) $p->type === 1);
		if (!$context->hasRight($isService ? 'service' : 'produit', 'supprimer')) {
			throw new McpToolException('Permission denied: your Dolibarr user cannot delete '.($isService ? 'services' : 'products').'.');
		}
		if ($p->isObjectUsed($p->id) || $this->hasStock($context->db, (int) $p->id)) {
			throw new McpToolException('Dolibarr refuses to delete '.$p->ref.': it is used in documents or stock movements. '
				.'You can instead stop selling and buying it with produit_modifier (on_sale false, on_purchase false).');
		}
		$summary = McpProductHelper::summary($p);
		unset($summary['dolibarr_url']);
		$res = $p->delete($context->user);
		if ($res <= 0) {
			throw new McpToolException('Product not deleted: '.McpProductHelper::errorOf($p));
		}
		$summary['deleted'] = true;
		return $summary;
	}

	/**
	 * Has the product stock movements or stock? Product::isObjectUsed() does not check them.
	 *
	 * @param  DoliDB $db        Database
	 * @param  int    $productId Product
	 * @return bool
	 */
	private function hasStock($db, $productId)
	{
		foreach (array("SELECT COUNT(*) as nb FROM ".$db->prefix()."stock_mouvement WHERE fk_product = ".((int) $productId),
			"SELECT COUNT(*) as nb FROM ".$db->prefix()."product_stock WHERE fk_product = ".((int) $productId)." AND reel <> 0") as $sql) {
			$resql = $db->query($sql);
			$obj = $resql ? $db->fetch_object($resql) : null;
			if (!$obj || (int) $obj->nb > 0) {
				return true; // On a query error, refuse rather than risk deleting
			}
		}
		return false;
	}
}
