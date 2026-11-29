<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/ContactCreerTool.class.php
 * \ingroup mcp
 * \brief   Tool contact_creer: create a contact, usually attached to a thirdparty.
 */

require_once __DIR__.'/McpContactFields.class.php';

/**
 * Create a contact.
 */
class ContactCreerTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'contact_creer';
	}

	/** @return string */
	public function title()
	{
		return 'Create a contact';
	}

	/** @return string */
	public function description()
	{
		return 'Creates a contact person (address book), attached to the thirdparty given by thirdparty_id (see tiers_rechercher), '
			.'or standalone. Required: lastname. Check with tiers_lire that the contact does not exist yet, and ask the user to confirm before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = array('thirdparty_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Thirdparty the contact works for.'));
		$props = array_merge($props, McpContactFields::properties());
		return array('type' => 'object', 'properties' => $props, 'required' => array('lastname'), 'additionalProperties' => false);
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
		return McpThirdpartyHelper::canWriteContacts($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
		$c = new Contact($context->db);
		$c->statut = 1;
		$c->priv = 0;
		if (!empty($arguments['thirdparty_id'])) {
			if (!McpThirdpartyHelper::canRead($context)) {
				throw new McpToolException('Permission denied: your Dolibarr user cannot read thirdparties.');
			}
			$s = McpThirdpartyHelper::fetchThirdparty($context, array('id' => (int) $arguments['thirdparty_id']));
			$c->socid = (int) $s->id;
			$c->fk_soc = (int) $s->id;
		} elseif (!$context->hasRight('societe', 'client', 'voir')) {
			throw new McpToolException('Give thirdparty_id: your Dolibarr user can only create contacts of its own thirdparties.');
		}
		McpContactFields::apply($c, $arguments);
		$id = $c->create($context->user);
		if ($id <= 0) {
			throw new McpToolException('Contact not created: '.McpProductHelper::errorOf($c));
		}
		$c->fetch($id);
		$result = McpContactFields::summary($c);
		$result['created'] = true;
		return $result;
	}
}
