<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/TiersLireTool.class.php
 * \ingroup mcp
 * \brief   Tool tiers_lire: full card of a thirdparty and its contacts.
 */

require_once __DIR__.'/McpThirdpartyHelper.class.php';

/**
 * Read a thirdparty.
 */
class TiersLireTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'tiers_lire';
	}

	/** @return string */
	public function title()
	{
		return 'Read a thirdparty';
	}

	/** @return string */
	public function description()
	{
		return 'Returns the full card of one thirdparty found by id, customer_code or supplier_code: name, roles, codes, address, '
			.'phones, email, professional ids, VAT number, notes, categories, sales representatives and its contacts (when allowed).';
	}

	/** @return array */
	public function inputSchema()
	{
		return array('type' => 'object', 'properties' => McpThirdpartyHelper::identifierProperties(), 'additionalProperties' => false);
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public function isAllowed(McpContext $context)
	{
		return McpThirdpartyHelper::canRead($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		$db = $context->db;
		$s = McpThirdpartyHelper::fetchThirdparty($context, $arguments);
		$data = McpThirdpartyHelper::summary($s);
		$url = $data['dolibarr_url'];
		unset($data['dolibarr_url']);
		$data += array(
			'phone_mobile' => $s->phone_mobile ? $s->phone_mobile : null,
			'url' => $s->url ? $s->url : null,
			'professional_id_1' => $s->idprof1 ? $s->idprof1 : null,
			'professional_id_2' => $s->idprof2 ? $s->idprof2 : null,
			'vat_number' => $s->tva_intra ? $s->tva_intra : null,
			'note_public' => McpProductHelper::text($s->note_public),
			'created_at' => McpProductHelper::date($s->date_creation),
			'modified_at' => McpProductHelper::date($s->date_modification),
		);
		if ($context->hasRight('societe', 'lire') && !empty($s->note_private)) {
			$data['note_private'] = McpProductHelper::text($s->note_private);
		}

		$reps = array();
		foreach ((array) $s->getSalesRepresentatives($context->user) as $r) {
			$reps[] = array('id' => (int) $r['id'], 'name' => trim($r['firstname'].' '.$r['lastname']));
		}
		$data['sales_representatives'] = $reps;

		if (isModEnabled('categorie') && $context->hasRight('categorie', 'lire')) {
			require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
			$cat = new Categorie($db);
			$data['categories'] = array();
			foreach (array('customer' => Categorie::TYPE_CUSTOMER, 'supplier' => Categorie::TYPE_SUPPLIER) as $kind => $type) {
				$list = $cat->containing($s->id, $type);
				if (is_array($list)) {
					foreach ($list as $c) {
						$data['categories'][] = array('id' => (int) $c->id, 'label' => $c->label, 'kind' => $kind);
					}
				}
			}
		}

		if (McpThirdpartyHelper::canReadContacts($context)) {
			$sql = "SELECT rowid, civility, lastname, firstname, poste, email, phone, phone_mobile, statut FROM ".$db->prefix()."socpeople";
			$sql .= " WHERE fk_soc = ".((int) $s->id)." AND entity IN (".getEntity('contact').")";
			$sql .= " AND (priv = 0 OR fk_user_creat = ".((int) $context->user->id).")";
			$sql .= " ORDER BY lastname, firstname".$db->plimit(50, 0);
			$resql = $db->query($sql);
			$contacts = array();
			while ($resql && ($o = $db->fetch_object($resql))) {
				$contacts[] = array_filter(array(
					'id' => (int) $o->rowid,
					'civility' => $o->civility,
					'firstname' => $o->firstname,
					'lastname' => $o->lastname,
					'job' => $o->poste,
					'email' => $o->email,
					'phone' => $o->phone,
					'phone_mobile' => $o->phone_mobile,
					'active' => (int) $o->statut === 1,
				), function ($v) {
					return $v !== null && $v !== '';
				});
			}
			$data['contacts'] = $contacts;
		}
		$data['dolibarr_url'] = $url;
		return $data;
	}
}
