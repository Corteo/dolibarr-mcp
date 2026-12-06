<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/DocumentsListerTool.class.php
 * \ingroup mcp
 * \brief   Tool documents_lister: files (PDF and attachments) of a proposal, order or invoice.
 */

require_once __DIR__.'/McpDocumentHelper.class.php';

/**
 * Lists the files of a document.
 */
class DocumentsListerTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'documents_lister';
	}

	/** @return string */
	public function title()
	{
		return 'List the files of a document';
	}

	/** @return string */
	public function description()
	{
		return 'Lists the files of a proposal, customer order, customer invoice or supplier invoice: the generated PDF and the attached files, '
			.'with size, date and a download link that opens in Dolibarr (the user must be logged in). Also gives the PDF model of the document, '
			.'the PDF models available, and, for proposals, orders and invoices, the email templates usable with document_envoyer.';
	}

	/** @return array */
	public function inputSchema()
	{
		return array(
			'type' => 'object',
			'properties' => McpDocumentHelper::identifierProperties(array_keys(McpDocumentHelper::KINDS)),
			'required' => array('type'),
			'additionalProperties' => false,
		);
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public function isAllowed(McpContext $context)
	{
		foreach (array_keys(McpDocumentHelper::KINDS) as $kind) {
			if (McpDocumentHelper::canRead($context, $kind)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		$object = McpDocumentHelper::fetch($context, $arguments);
		$kind = $arguments['type'];
		$main = McpDocumentHelper::mainFile($object, $kind);
		$result = array(
			'type' => $kind,
			'id' => (int) $object->id,
			'ref' => $object->ref,
			'thirdparty_name' => is_object($object->thirdparty) ? $object->thirdparty->name : null,
			'pdf_model' => !empty($object->model_pdf) ? $object->model_pdf : null,
			'main_document' => $main !== '' ? basename($main) : null,
			'files' => McpDocumentHelper::files($object, $kind),
			'available_pdf_models' => McpDocumentHelper::models($context->db, $kind),
		);
		if ($kind !== 'supplier_invoice' && McpDocumentHelper::canSend($context, $kind)) {
			$result['email_templates'] = McpDocumentHelper::templates($context, $kind);
		}
		if ($main === '') {
			$result['notes'] = array('This document has no PDF yet. document_generer creates it; document_envoyer creates it when needed.');
		}
		return $result;
	}
}
