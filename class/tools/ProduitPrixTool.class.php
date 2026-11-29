<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/ProduitPrixTool.class.php
 * \ingroup mcp
 * \brief   Tool produit_prix: selling and purchase prices of one product.
 */

require_once __DIR__.'/McpProductHelper.class.php';

/**
 * Selling prices (base, per segment, per quantity, per customer) and supplier prices of a product.
 */
class ProduitPrixTool extends McpTool
{
	/**
	 * @return string
	 */
	public function name()
	{
		return 'produit_prix';
	}

	/**
	 * @return string
	 */
	public function title()
	{
		return 'Product prices';
	}

	/**
	 * @return string
	 */
	public function description()
	{
		return 'Returns the prices of one product or service, found by id, ref or barcode: base selling price, prices per customer segment, '
			.'prices per quantity and per customer when these options are enabled in Dolibarr, and supplier purchase prices. '
			.'With thirdparty_id, also returns the price Dolibarr would apply to that customer.';
	}

	/**
	 * @return array
	 */
	public function inputSchema()
	{
		$props = McpProductHelper::identifierProperties();
		$props['thirdparty_id'] = array('type' => 'integer', 'minimum' => 1, 'description' => 'Optional customer (thirdparty id) to compute its applicable price and list only its specific prices.');
		$props['include_supplier_prices'] = array('type' => 'boolean', 'description' => 'Default true.');
		return array('type' => 'object', 'properties' => $props, 'additionalProperties' => false);
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public function isAllowed(McpContext $context)
	{
		return count(McpProductHelper::readableTypes($context)) > 0;
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		global $conf, $mysoc;

		$db = $context->db;
		$p = McpProductHelper::fetchProduct($context, $arguments);

		$data = array(
			'id' => (int) $p->id,
			'ref' => $p->ref,
			'label' => $p->label,
			'currency' => $conf->currency,
			'base_price' => self::price($p->price, $p->price_ttc, $p->price_base_type, $p->tva_tx, $p->price_min, $p->price_min_ttc),
		);

		// Prices per customer segment
		if (getDolGlobalString('PRODUIT_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES')) {
			$levels = array();
			$max = getDolGlobalInt('PRODUIT_MULTIPRICES_LIMIT');
			for ($i = 1; $i <= $max; $i++) {
				if (!isset($p->multiprices[$i])) {
					continue;
				}
				$level = self::price(
					$p->multiprices[$i],
					isset($p->multiprices_ttc[$i]) ? $p->multiprices_ttc[$i] : null,
					isset($p->multiprices_base_type[$i]) ? $p->multiprices_base_type[$i] : 'HT',
					isset($p->multiprices_tva_tx[$i]) ? $p->multiprices_tva_tx[$i] : $p->tva_tx,
					isset($p->multiprices_min[$i]) ? $p->multiprices_min[$i] : null,
					isset($p->multiprices_min_ttc[$i]) ? $p->multiprices_min_ttc[$i] : null
				);
				$level['level'] = $i;
				$label = getDolGlobalString('PRODUIT_MULTIPRICES_LABEL'.$i);
				if ($label !== '') {
					$level['label'] = $label;
				}
				$levels[] = $level;
			}
			$data['segment_prices'] = $levels;
		}

		// Prices per quantity (single price mode)
		if (!empty($p->prices_by_qty[0]) && !empty($p->prices_by_qty_list[0]) && is_array($p->prices_by_qty_list[0])) {
			$data['quantity_prices'] = array();
			foreach ($p->prices_by_qty_list[0] as $row) {
				$data['quantity_prices'][] = array(
					'min_quantity' => McpProductHelper::num($row['quantity']),
					'unit_price' => McpProductHelper::num($row['unitprice']),
					'total_price' => McpProductHelper::num($row['price']),
					'discount_percent' => McpProductHelper::num($row['remise_percent']),
					'base' => $row['price_base_type'] === 'TTC' ? 'incl_tax' : 'excl_tax',
				);
			}
		}

		$thirdpartyId = isset($arguments['thirdparty_id']) ? (int) $arguments['thirdparty_id'] : 0;
		$canReadThirdparties = isModEnabled('societe') && $context->hasRight('societe', 'lire');
		if ($thirdpartyId && !$canReadThirdparties) {
			throw new McpToolException('thirdparty_id needs the permission to read third parties.');
		}

		// Prices per customer
		if ($canReadThirdparties && (getDolGlobalString('PRODUIT_CUSTOMER_PRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_AND_MULTIPRICES'))) {
			require_once DOL_DOCUMENT_ROOT.'/product/class/productcustomerprice.class.php';
			$pcp = new ProductCustomerPrice($db);
			$filter = '(t.fk_product:=:'.((int) $p->id).')';
			if ($thirdpartyId) {
				$filter .= ' AND (t.fk_soc:=:'.$thirdpartyId.')';
			}
			$data['customer_prices'] = array();
			if ($pcp->fetchAll('ASC', 'soc.nom', 50, 0, $filter) >= 0) {
				foreach ($pcp->lines as $line) {
					$row = self::price($line->price, $line->price_ttc, $line->price_base_type, $line->tva_tx, $line->price_min, $line->price_min_ttc);
					$row['thirdparty'] = array('id' => (int) $line->fk_soc, 'name' => $line->socname);
					if (!empty($line->ref_customer)) {
						$row['customer_ref'] = $line->ref_customer;
					}
					if (!empty($line->discount_percent)) {
						$row['discount_percent'] = (float) $line->discount_percent;
					}
					if (!empty($line->date_begin) || !empty($line->date_end)) {
						$row['valid_from'] = $line->date_begin ? dol_print_date($line->date_begin, 'day', 'gmt') : null;
						$row['valid_until'] = $line->date_end ? dol_print_date($line->date_end, 'day', 'gmt') : null;
					}
					$data['customer_prices'][] = $row;
				}
			}
		}

		// Price applicable to one customer
		if ($thirdpartyId) {
			require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
			$soc = new Societe($db);
			if ($soc->fetch($thirdpartyId) <= 0) {
				throw new McpToolException('Third party not found (id '.$thirdpartyId.').');
			}
			$sell = $p->getSellPrice($mysoc, $soc);
			if (is_array($sell)) {
				$applied = self::price($sell['pu_ht'], $sell['pu_ttc'], $sell['price_base_type'], $sell['tva_tx'], isset($sell['price_min']) ? $sell['price_min'] : null, null);
				if (!empty($sell['remise_percent'])) {
					$applied['discount_percent'] = (float) $sell['remise_percent'];
				}
				$applied['thirdparty'] = array('id' => (int) $soc->id, 'name' => $soc->name);
				$data['price_for_thirdparty'] = $applied;
			}
		}

		// Supplier prices
		$includeSupplier = !isset($arguments['include_supplier_prices']) || $arguments['include_supplier_prices'];
		if ($includeSupplier && isModEnabled('fournisseur') && ($context->hasRight('fournisseur', 'lire') || $context->hasRight('supplier_order', 'lire'))) {
			require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.product.class.php';
			$pf = new ProductFournisseur($db);
			$list = $pf->list_product_fournisseur_price($p->id, 's.nom,pfp.quantity', 'ASC,ASC', 50);
			$data['supplier_prices'] = array();
			if (is_array($list)) {
				foreach ($list as $sp) {
					$data['supplier_prices'][] = array(
						'supplier' => array('id' => (int) $sp->fourn_id, 'name' => $sp->fourn_name),
						'supplier_ref' => $sp->ref_supplier,
						'min_quantity' => McpProductHelper::num($sp->fourn_qty),
						'unit_price_excl_tax' => McpProductHelper::num($sp->fourn_unitprice),
						'price_excl_tax_for_min_quantity' => McpProductHelper::num($sp->fourn_price),
						'discount_percent' => McpProductHelper::num($sp->fourn_remise_percent),
						'vat_rate' => McpProductHelper::num($sp->fourn_tva_tx),
						'delivery_days' => $sp->delivery_time_days !== null && $sp->delivery_time_days !== '' ? (int) $sp->delivery_time_days : null,
					);
				}
			}
		}

		return $data;
	}

	/**
	 * Format one price.
	 *
	 * @param  mixed  $ht       Price excl. tax
	 * @param  mixed  $ttc      Price incl. tax
	 * @param  string $base     HT or TTC
	 * @param  mixed  $vat      VAT rate
	 * @param  mixed  $minHt    Minimum price excl. tax
	 * @param  mixed  $minTtc   Minimum price incl. tax
	 * @return array
	 */
	private static function price($ht, $ttc, $base, $vat, $minHt, $minTtc)
	{
		$row = array(
			'excl_tax' => McpProductHelper::num($ht),
			'incl_tax' => McpProductHelper::num($ttc),
			'base' => $base === 'TTC' ? 'incl_tax' : 'excl_tax',
			'vat_rate' => McpProductHelper::num($vat),
		);
		if (!empty($minHt) && (float) $minHt > 0) {
			$row['min_excl_tax'] = (float) $minHt;
			if ($minTtc !== null) {
				$row['min_incl_tax'] = McpProductHelper::num($minTtc);
			}
		}
		return $row;
	}
}
