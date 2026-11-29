<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/McpThirdpartyHelper.class.php
 * \ingroup mcp
 * \brief   Shared code of the thirdparty and contact tools.
 */

require_once __DIR__.'/../McpTool.class.php';
require_once __DIR__.'/McpProductHelper.class.php';

/**
 * Helpers for thirdparty (customers, prospects, suppliers) and contact tools.
 */
class McpThirdpartyHelper
{
	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function canRead(McpContext $context)
	{
		return isModEnabled('societe') && $context->hasRight('societe', 'lire');
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function canWrite(McpContext $context)
	{
		return isModEnabled('societe') && $context->hasRight('societe', 'creer');
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function canReadContacts(McpContext $context)
	{
		return isModEnabled('societe') && $context->hasRight('societe', 'contact', 'lire');
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function canWriteContacts(McpContext $context)
	{
		return isModEnabled('societe') && $context->hasRight('societe', 'contact', 'creer');
	}

	/**
	 * Does the user see every thirdparty, or only those they are sales representative of?
	 *
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function seesAll(McpContext $context)
	{
		return (bool) $context->hasRight('societe', 'client', 'voir');
	}

	/**
	 * SQL restriction to the thirdparties the user may see (as the Dolibarr lists do).
	 *
	 * @param  McpContext $context Caller context
	 * @param  string     $alias   Alias of the societe table
	 * @return string
	 */
	public static function visibilitySql(McpContext $context, $alias = 's')
	{
		$db = $context->db;
		$sql = " AND ".$alias.".entity IN (".getEntity('societe').")";
		if (!self::seesAll($context)) {
			$sql .= " AND EXISTS (SELECT 1 FROM ".$db->prefix()."societe_commerciaux as sc WHERE sc.fk_soc = ".$alias.".rowid AND sc.fk_user = ".((int) $context->user->id).")";
		}
		return $sql;
	}

	/**
	 * JSON Schema properties to identify one thirdparty.
	 *
	 * @return array
	 */
	public static function identifierProperties()
	{
		return array(
			'id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Thirdparty id (rowid). Preferred when known.'),
			'customer_code' => array('type' => 'string', 'minLength' => 1, 'description' => 'Exact customer code, e.g. CU2611-00001.'),
			'supplier_code' => array('type' => 'string', 'minLength' => 1, 'description' => 'Exact supplier code.'),
		);
	}

	/**
	 * Load a thirdparty the user may see.
	 *
	 * @param  McpContext $context   Caller context
	 * @param  array      $arguments Arguments with id, customer_code or supplier_code
	 * @param  string     $prefix    Prefix of the argument names (e.g. "thirdparty_")
	 * @return Societe
	 * @throws McpToolException
	 */
	public static function fetchThirdparty(McpContext $context, array $arguments, $prefix = '')
	{
		require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
		$db = $context->db;
		$id = isset($arguments[$prefix.'id']) ? (int) $arguments[$prefix.'id'] : 0;
		$cc = isset($arguments[$prefix.'customer_code']) ? trim($arguments[$prefix.'customer_code']) : '';
		$sc = isset($arguments[$prefix.'supplier_code']) ? trim($arguments[$prefix.'supplier_code']) : '';
		if ($id <= 0 && $cc === '' && $sc === '') {
			throw new McpToolException('Give the thirdparty '.$prefix.'id, '.$prefix.'customer_code or '.$prefix.'supplier_code. Use tiers_rechercher to find it.');
		}
		if ($id <= 0) {
			$sql = "SELECT s.rowid FROM ".$db->prefix()."societe as s WHERE ";
			$sql .= ($cc !== '' ? "s.code_client = '".$db->escape($cc)."'" : "s.code_fournisseur = '".$db->escape($sc)."'");
			$sql .= self::visibilitySql($context);
			$resql = $db->query($sql);
			$obj = $resql ? $db->fetch_object($resql) : null;
			if (!$obj) {
				throw new McpToolException('Thirdparty not found ('.($cc !== '' ? 'customer code '.$cc : 'supplier code '.$sc).'), or your Dolibarr user is not allowed to see it. Use tiers_rechercher.');
			}
			$id = (int) $obj->rowid;
		}
		$sql = "SELECT s.rowid FROM ".$db->prefix()."societe as s WHERE s.rowid = ".((int) $id).self::visibilitySql($context);
		$resql = $db->query($sql);
		if (!$resql || !$db->fetch_object($resql)) {
			throw new McpToolException('Thirdparty not found (id '.$id.'), or your Dolibarr user is not allowed to see it. Use tiers_rechercher.');
		}
		$s = new Societe($db);
		if ($s->fetch($id) <= 0) {
			throw new McpToolException('Thirdparty not found (id '.$id.').');
		}
		if (($cc !== '' && $s->code_client !== $cc) || ($sc !== '' && $s->code_fournisseur !== $sc)) {
			throw new McpToolException('The identifiers given do not designate the same thirdparty (id '.$s->id.' is '.$s->name.'). Give only one of them.');
		}
		return $s;
	}

	/**
	 * Roles of a thirdparty.
	 *
	 * @param  int $client     Client field (0 none, 1 customer, 2 prospect, 3 both)
	 * @param  int $fournisseur Supplier field
	 * @return string[]
	 */
	public static function roles($client, $fournisseur)
	{
		$roles = array();
		if (in_array((int) $client, array(1, 3), true)) {
			$roles[] = 'customer';
		}
		if (in_array((int) $client, array(2, 3), true)) {
			$roles[] = 'prospect';
		}
		if ((int) $fournisseur === 1) {
			$roles[] = 'supplier';
		}
		return $roles;
	}

	/**
	 * Id of a country from its ISO code.
	 *
	 * @param  DoliDB $db   Database
	 * @param  string $code ISO 3166 alpha-2 code, e.g. FR
	 * @return int
	 * @throws McpToolException
	 */
	public static function countryId($db, $code)
	{
		$resql = $db->query("SELECT rowid FROM ".$db->prefix()."c_country WHERE code = '".$db->escape(strtoupper(trim($code)))."' AND active = 1");
		$obj = $resql ? $db->fetch_object($resql) : null;
		if (!$obj) {
			throw new McpToolException('Unknown country code "'.$code.'". Use the ISO 3166 code, e.g. FR, BE, CH.');
		}
		return (int) $obj->rowid;
	}

	/**
	 * Editable fields shared by tiers_creer and tiers_modifier.
	 *
	 * @return array
	 */
	public static function editableProperties()
	{
		return array(
			'name' => array('type' => 'string', 'minLength' => 1, 'maxLength' => 128, 'description' => 'Company or person name.'),
			'name_alias' => array('type' => 'string', 'maxLength' => 128, 'description' => 'Alias or trade name.'),
			'is_customer' => array('type' => 'boolean', 'description' => 'Customer.'),
			'is_prospect' => array('type' => 'boolean', 'description' => 'Prospect.'),
			'is_supplier' => array('type' => 'boolean', 'description' => 'Supplier (needs a supplier module).'),
			'address' => array('type' => 'string', 'description' => 'Street address.'),
			'zip' => array('type' => 'string', 'maxLength' => 25, 'description' => 'Postal code.'),
			'town' => array('type' => 'string', 'maxLength' => 50, 'description' => 'Town.'),
			'country_code' => array('type' => 'string', 'minLength' => 2, 'maxLength' => 2, 'description' => 'ISO country code, e.g. FR.'),
			'email' => array('type' => 'string', 'maxLength' => 128, 'description' => 'Email.'),
			'phone' => array('type' => 'string', 'maxLength' => 30, 'description' => 'Phone.'),
			'phone_mobile' => array('type' => 'string', 'maxLength' => 30, 'description' => 'Mobile phone.'),
			'url' => array('type' => 'string', 'maxLength' => 255, 'description' => 'Website.'),
			'professional_id_1' => array('type' => 'string', 'maxLength' => 128, 'description' => 'Professional id 1 (in France: SIREN).'),
			'professional_id_2' => array('type' => 'string', 'maxLength' => 128, 'description' => 'Professional id 2 (in France: SIRET).'),
			'vat_number' => array('type' => 'string', 'maxLength' => 20, 'description' => 'Intra-community VAT number.'),
			'note_public' => array('type' => 'string', 'description' => 'Public note.'),
			'note_private' => array('type' => 'string', 'description' => 'Private note.'),
		);
	}

	/**
	 * Copy the given editable fields to the thirdparty.
	 *
	 * @param  McpContext $context   Caller context
	 * @param  Societe    $s         Thirdparty
	 * @param  array      $arguments Arguments
	 * @return string[]               Changed argument names
	 */
	public static function applyEditable(McpContext $context, $s, array $arguments)
	{
		$map = array('name' => 'name', 'name_alias' => 'name_alias', 'address' => 'address', 'zip' => 'zip', 'town' => 'town',
			'email' => 'email', 'phone' => 'phone', 'phone_mobile' => 'phone_mobile', 'url' => 'url', 'professional_id_1' => 'idprof1',
			'professional_id_2' => 'idprof2', 'vat_number' => 'tva_intra', 'note_public' => 'note_public', 'note_private' => 'note_private');
		$changed = array();
		foreach ($map as $arg => $field) {
			if (array_key_exists($arg, $arguments)) {
				$s->$field = trim((string) $arguments[$arg]);
				$changed[] = $arg;
			}
		}
		if (isset($arguments['name'])) {
			$s->nom = $s->name;
		}
		if (isset($arguments['email']) && $s->email !== '' && !isValidEmail($s->email)) {
			throw new McpToolException('Invalid email: '.$s->email);
		}
		if (array_key_exists('country_code', $arguments)) {
			$s->country_id = self::countryId($context->db, $arguments['country_code']);
			$s->country_code = strtoupper($arguments['country_code']);
			$changed[] = 'country_code';
		}
		if (array_key_exists('is_customer', $arguments) || array_key_exists('is_prospect', $arguments)) {
			$cust = array_key_exists('is_customer', $arguments) ? (bool) $arguments['is_customer'] : in_array((int) $s->client, array(1, 3), true);
			$pros = array_key_exists('is_prospect', $arguments) ? (bool) $arguments['is_prospect'] : in_array((int) $s->client, array(2, 3), true);
			$s->client = ($cust ? 1 : 0) + ($pros ? 2 : 0);
			$changed[] = 'is_customer/is_prospect';
		}
		if (array_key_exists('is_supplier', $arguments)) {
			if ($arguments['is_supplier'] && !(isModEnabled('fournisseur') || isModEnabled('supplier_order') || isModEnabled('supplier_invoice'))) {
				throw new McpToolException('No supplier module is enabled in Dolibarr.');
			}
			$s->fournisseur = $arguments['is_supplier'] ? 1 : 0;
			$changed[] = 'is_supplier';
		}
		// Codes are generated by the numbering module when the thirdparty becomes customer or supplier.
		if (in_array((int) $s->client, array(1, 2, 3), true) && empty($s->code_client)) {
			$s->code_client = 'auto';
		}
		if ((int) $s->fournisseur === 1 && empty($s->code_fournisseur)) {
			$s->code_fournisseur = 'auto';
		}
		return $changed;
	}

	/**
	 * Main data of a thirdparty.
	 *
	 * @param  Societe $s Thirdparty
	 * @return array
	 */
	public static function summary($s)
	{
		return array(
			'id' => (int) $s->id,
			'name' => $s->name,
			'name_alias' => $s->name_alias ? $s->name_alias : null,
			'roles' => self::roles($s->client, $s->fournisseur),
			'customer_code' => $s->code_client ? $s->code_client : null,
			'supplier_code' => $s->code_fournisseur ? $s->code_fournisseur : null,
			'individual' => !empty($s->typent_code) && $s->typent_code === 'TE_PRIVATE',
			'active' => (int) $s->status === 1,
			'address' => $s->address ? $s->address : null,
			'zip' => $s->zip ? $s->zip : null,
			'town' => $s->town ? $s->town : null,
			'country_code' => $s->country_code ? $s->country_code : null,
			'email' => $s->email ? $s->email : null,
			'phone' => $s->phone ? $s->phone : null,
			'dolibarr_url' => dol_buildpath('/societe/card.php', 2).'?socid='.((int) $s->id),
		);
	}
}
