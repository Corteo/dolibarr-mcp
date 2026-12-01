<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/DocumentGenererTool.class.php
 * \ingroup mcp
 * \brief   Tool document_generer: (re)generate the PDF of a proposal, order or invoice.
 */

require_once __DIR__.'/McpDocumentHelper.class.php';

/**
 * Generates the PDF of a document, as the "Generate" button of the cards.
 */
class DocumentGenererTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'document_generer';
	}

	/** @return string */
	public function title()
	{
		return 'Generate the PDF of a document';
	}

	/** @return string */
	public function description()
	{
		return 'Generates or regenerates the PDF of a proposal, customer order, customer invoice or supplier invoice, like the "Generate" button of its card. '
			.'By default it uses the PDF model of the document and the language of the thirdparty; model and lang can be given (models from documents_lister). '
			.'The previous PDF of the same name is replaced. Ask the user to confirm before calling it.';
	}

	/** @return array */
	public function inputSchema()
	{
		$properties = McpDocumentHelper::identifierProperties(array_keys(McpDocumentHelper::KINDS));
		$properties['model'] = array('type' => 'string', 'minLength' => 1, 'description' => 'PDF model, e.g. azur, cyan, einstein, crabe, sponge. Default: the model of the document.');
		$properties['lang'] = array('type' => 'string', 'pattern' => '^[a-z]{2}_[A-Z]{2}$', 'description' => 'Language of the PDF, e.g. fr_FR or en_US. Default: the language of the thirdparty when Dolibarr is multilingual.');
		return array('type' => 'object', 'properties' => $properties, 'required' => array('type'), 'additionalProperties' => false);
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
		foreach (array_keys(McpDocumentHelper::KINDS) as $kind) {
			if (McpDocumentHelper::canGenerate($context, $kind)) {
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
		if (!McpDocumentHelper::canGenerate($context, $kind)) {
			throw new McpToolException('Permission denied: generating the PDF needs the right to create or modify this kind of document.');
		}
		$model = isset($arguments['model']) ? trim($arguments['model']) : '';
		if ($model !== '') {
			$models = McpDocumentHelper::models($context->db, $kind);
			if ($models && !in_array($model, $models, true)) {
				throw new McpToolException('Unknown or disabled PDF model "'.$model.'". Enabled models: '.implode(', ', $models).'.');
			}
		}
		$outputlangs = McpDocumentHelper::outputLangs($object, $kind, isset($arguments['lang']) ? $arguments['lang'] : '');
		$file = McpDocumentHelper::generate($object, $kind, $model, $outputlangs);
		list(, $rel) = McpDocumentHelper::directory($object, $kind);
		return array(
			'generated' => true,
			'type' => $kind,
			'id' => (int) $object->id,
			'ref' => $object->ref,
			'pdf_model' => !empty($object->model_pdf) ? $object->model_pdf : $model,
			'lang' => $outputlangs->defaultlang,
			'file' => basename($file),
			'size_bytes' => (int) filesize($file),
			'download_url' => McpDocumentHelper::downloadUrl($object, $kind, $rel.'/'.basename($file)),
		);
	}
}
