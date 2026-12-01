<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/McpDocumentHelper.class.php
 * \ingroup mcp
 * \brief   Shared code of the document tools: files of a proposal, order or invoice, PDF generation and sending by email.
 */

require_once __DIR__.'/McpProposalHelper.class.php';
require_once __DIR__.'/McpOrderHelper.class.php';
require_once __DIR__.'/McpInvoiceHelper.class.php';
require_once __DIR__.'/McpSupplierInvoiceHelper.class.php';

/**
 * Helpers for documents_lister, document_generer and document_envoyer.
 */
class McpDocumentHelper
{
	/**
	 * Settings of each kind of document, as in the cards of Dolibarr (card_presend.tpl.php and actions_sendmails.inc.php).
	 */
	const KINDS = array(
		'proposal' => array(
			'modulepart' => 'propal', 'model_type' => 'propal', 'template' => 'propal_send', 'topic' => 'SendPropalRef',
			'trigger' => 'PROPAL_SENTBYMAIL', 'autocopy' => 'MAIN_MAIL_AUTOCOPY_PROPOSAL_TO', 'trackid' => 'pro',
			'contact' => 'CUSTOMER', 'sender' => '', 'langs' => array('propal'), 'search' => 'devis_rechercher',
		),
		'order' => array(
			'modulepart' => 'commande', 'model_type' => 'order', 'template' => 'order_send', 'topic' => 'SendOrderRef',
			'trigger' => 'ORDER_SENTBYMAIL', 'autocopy' => 'MAIN_MAIL_AUTOCOPY_ORDER_TO', 'trackid' => 'ord',
			'contact' => 'CUSTOMER', 'sender' => 'COMMANDE_EMAIL_SENDER', 'langs' => array('orders'), 'search' => 'commandes_rechercher',
		),
		'invoice' => array(
			'modulepart' => 'facture', 'model_type' => 'invoice', 'template' => 'facture_send', 'topic' => 'SendBillRef',
			'trigger' => 'BILL_SENTBYMAIL', 'autocopy' => 'MAIN_MAIL_AUTOCOPY_INVOICE_TO', 'trackid' => 'inv',
			'contact' => 'BILLING', 'sender' => 'INVOICE_EMAIL_SENDER', 'langs' => array('bills'), 'search' => 'factures_rechercher',
		),
		'supplier_invoice' => array(
			'modulepart' => 'facture_fournisseur', 'model_type' => 'invoice_supplier', 'langs' => array('bills'), 'search' => 'factures_fournisseurs_rechercher',
		),
	);

	/**
	 * JSON schema properties that designate a document.
	 *
	 * @param  string[] $kinds Kinds accepted by the tool
	 * @return array
	 */
	public static function identifierProperties(array $kinds)
	{
		return array(
			'type' => array('type' => 'string', 'enum' => $kinds, 'description' => 'Kind of document: '.implode(', ', $kinds).'.'),
			'id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Id (rowid) of the proposal, order or invoice. Preferred when known.'),
			'ref' => array('type' => 'string', 'minLength' => 1, 'description' => 'Exact ref, e.g. PR2611-0004, CO2611-0002 or FA2611-0007.'),
		);
	}

	/**
	 * @param  McpContext $context Caller context
	 * @param  string     $kind    Kind of document
	 * @return bool
	 */
	public static function canRead(McpContext $context, $kind)
	{
		switch ($kind) {
			case 'proposal':
				return McpProposalHelper::canRead($context);
			case 'order':
				return McpOrderHelper::canRead($context);
			case 'invoice':
				return McpInvoiceHelper::canRead($context);
			case 'supplier_invoice':
				return McpSupplierInvoiceHelper::canRead($context);
		}
		return false;
	}

	/**
	 * Right to (re)generate the PDF: the "create" right, as for the builddoc action of the cards.
	 *
	 * @param  McpContext $context Caller context
	 * @param  string     $kind    Kind of document
	 * @return bool
	 */
	public static function canGenerate(McpContext $context, $kind)
	{
		switch ($kind) {
			case 'proposal':
				return McpProposalHelper::canWrite($context);
			case 'order':
				return McpOrderHelper::canWrite($context);
			case 'invoice':
				return McpInvoiceHelper::canWrite($context);
			case 'supplier_invoice':
				return McpSupplierInvoiceHelper::canWrite($context);
		}
		return false;
	}

	/**
	 * Right to send by email, same rules as $usercansend in the cards.
	 *
	 * @param  McpContext $context Caller context
	 * @param  string     $kind    Kind of document
	 * @return bool
	 */
	public static function canSend(McpContext $context, $kind)
	{
		$advanced = getDolGlobalString('MAIN_USE_ADVANCED_PERMS');
		switch ($kind) {
			case 'proposal':
				return McpProposalHelper::canRead($context) && (!$advanced || $context->hasRight('propal', 'propal_advance', 'send'));
			case 'order':
				return McpOrderHelper::canRead($context) && (!$advanced || $context->hasRight('commande', 'order_advance', 'send'));
			case 'invoice':
				return McpInvoiceHelper::canRead($context) && (!$advanced || $context->hasRight('facture', 'invoice_advance', 'send'));
		}
		return false;
	}

	/**
	 * Load the document, checking that the user may see it.
	 *
	 * @param  McpContext $context   Caller context
	 * @param  array      $arguments Arguments with type and id or ref
	 * @return CommonObject
	 * @throws McpToolException
	 */
	public static function fetch(McpContext $context, array $arguments)
	{
		$kind = isset($arguments['type']) ? $arguments['type'] : '';
		if (!isset(self::KINDS[$kind])) {
			throw new McpToolException('Give the type of document: proposal, order, invoice or supplier_invoice.');
		}
		if (!self::canRead($context, $kind)) {
			throw new McpToolException('Permission denied: your Dolibarr user cannot read this kind of document, or the module is disabled.');
		}
		$ids = array_intersect_key($arguments, array('id' => 1, 'ref' => 1));
		switch ($kind) {
			case 'proposal':
				return McpProposalHelper::fetchProposal($context, $ids);
			case 'order':
				return McpOrderHelper::fetchOrder($context, $ids);
			case 'invoice':
				return McpInvoiceHelper::fetchInvoice($context, $ids);
			default:
				return McpSupplierInvoiceHelper::fetchInvoice($context, $ids);
		}
	}

	/**
	 * Directory of the files of a document, and its path relative to the module root (used by document.php).
	 *
	 * @param  CommonObject $object Document
	 * @param  string       $kind   Kind of document
	 * @return array                array(root dir, relative dir)
	 */
	public static function directory($object, $kind)
	{
		global $conf;
		$entity = !empty($object->entity) ? $object->entity : $conf->entity;
		$ref = dol_sanitizeFileName($object->ref);
		switch ($kind) {
			case 'proposal':
				$root = $conf->propal->multidir_output[$entity];
				$rel = $ref;
				break;
			case 'order':
				$root = !empty($conf->order->multidir_output[$entity]) ? $conf->order->multidir_output[$entity] : $conf->commande->multidir_output[$entity];
				$rel = $ref;
				break;
			case 'invoice':
				$root = !empty($conf->invoice->multidir_output[$entity]) ? $conf->invoice->multidir_output[$entity] : $conf->facture->multidir_output[$entity];
				$rel = $ref;
				break;
			default:
				$root = !empty($conf->fournisseur->facture->multidir_output[$entity]) ? $conf->fournisseur->facture->multidir_output[$entity] : $conf->fournisseur->facture->dir_output;
				$rel = get_exdir($object->id, 2, 0, 0, $object, 'invoice_supplier').$ref;
				break;
		}
		return array($root, $rel);
	}

	/**
	 * Files attached to a document, newest first.
	 *
	 * @param  CommonObject $object Document
	 * @param  string       $kind   Kind of document
	 * @return array
	 */
	public static function files($object, $kind)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		list($root, $rel) = self::directory($object, $kind);
		if (empty($root) || !is_dir($root.'/'.$rel)) {
			return array();
		}
		$main = self::mainFile($object, $kind);
		$files = array();
		foreach (dol_dir_list($root.'/'.$rel, 'files', 0, '', '(\.meta|_preview.*\.png)$', 'date', SORT_DESC, 1) as $file) {
			$files[] = array(
				'name' => $file['name'],
				'size_bytes' => (int) $file['size'],
				'date' => dol_print_date($file['date'], '%Y-%m-%d %H:%M:%S'),
				'main_document' => $main !== '' && realpath($file['fullname']) === $main,
				'download_url' => self::downloadUrl($object, $kind, $rel.'/'.$file['name']),
			);
		}
		return $files;
	}

	/**
	 * Full path of the main PDF (the one attached when sending), or '' when there is none.
	 *
	 * @param  CommonObject $object Document
	 * @param  string       $kind   Kind of document
	 * @return string
	 */
	public static function mainFile($object, $kind)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		list($root, $rel) = self::directory($object, $kind);
		if (!empty($object->last_main_doc)) {
			$file = realpath(DOL_DATA_ROOT.'/'.$object->last_main_doc);
			$dir = realpath($root.'/'.$rel);
			if ($file !== false && $dir !== false && strpos($file, $dir.DIRECTORY_SEPARATOR) === 0 && is_readable($file)) {
				return $file;
			}
		}
		if (empty($root) || !is_dir($root.'/'.$rel)) {
			return '';
		}
		$ref = dol_sanitizeFileName($object->ref);
		$found = dol_most_recent_file($root.'/'.$rel, preg_quote($ref, '/').'[^\-]+');
		return !empty($found['fullname']) ? (string) realpath($found['fullname']) : '';
	}

	/**
	 * Link to download a file through Dolibarr (the user must be logged in to Dolibarr in the browser).
	 *
	 * @param  CommonObject $object  Document
	 * @param  string       $kind    Kind of document
	 * @param  string       $relpath Path relative to the module root
	 * @return string
	 */
	public static function downloadUrl($object, $kind, $relpath)
	{
		global $conf;
		$entity = !empty($object->entity) ? $object->entity : $conf->entity;
		return dol_buildpath('/document.php', 2).'?modulepart='.self::KINDS[$kind]['modulepart'].'&entity='.((int) $entity).'&file='.urlencode($relpath);
	}

	/**
	 * PDF models enabled for this kind of document (Setup > Modules > ... > Document models).
	 *
	 * @param  DoliDB $db   Database
	 * @param  string $kind Kind of document
	 * @return string[]
	 */
	public static function models($db, $kind)
	{
		$sql = "SELECT DISTINCT nom FROM ".$db->prefix()."document_model WHERE type = '".$db->escape(self::KINDS[$kind]['model_type'])."' AND entity IN (".getEntity('document_model').") ORDER BY nom";
		$resql = $db->query($sql);
		$models = array();
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$models[] = $obj->nom;
		}
		return $models;
	}

	/**
	 * Language of the documents sent to the thirdparty, as in the cards.
	 *
	 * @param  CommonObject $object Document with its thirdparty
	 * @param  string       $kind   Kind of document
	 * @param  string       $lang   Language asked for, e.g. en_US, or ''
	 * @return Translate
	 */
	public static function outputLangs($object, $kind, $lang = '')
	{
		global $langs, $conf;
		$newlang = $lang;
		if ($newlang === '' && getDolGlobalInt('MAIN_MULTILANGS') && is_object($object->thirdparty) && !empty($object->thirdparty->default_lang)) {
			$newlang = $object->thirdparty->default_lang;
		}
		$outputlangs = $langs;
		if ($newlang !== '' && $newlang !== $langs->defaultlang) {
			$outputlangs = new Translate('', $conf);
			$outputlangs->setDefaultLang($newlang);
		}
		$outputlangs->loadLangs(array_merge(array('main', 'companies', 'commercial', 'mails', 'other', 'products'), self::KINDS[$kind]['langs']));
		return $outputlangs;
	}

	/**
	 * (Re)generate the PDF of a document.
	 *
	 * @param  CommonObject $object      Document
	 * @param  string       $kind        Kind of document
	 * @param  string       $model       PDF model, or '' for the document's own model or the default one
	 * @param  Translate    $outputlangs Language of the PDF
	 * @return string                    Full path of the generated file
	 * @throws McpToolException
	 */
	public static function generate($object, $kind, $model, $outputlangs)
	{
		if ($model === '') {
			$model = !empty($object->model_pdf) ? $object->model_pdf : getDolGlobalString(array(
				'proposal' => 'PROPALE_ADDON_PDF', 'order' => 'COMMANDE_ADDON_PDF', 'invoice' => 'FACTURE_ADDON_PDF', 'supplier_invoice' => 'INVOICE_SUPPLIER_ADDON_PDF',
			)[$kind]);
		}
		if ($model === '') {
			throw new McpToolException('No PDF model is set for this kind of document. Choose one in the setup of the module in Dolibarr, or pass model.');
		}
		try {
			$result = $object->generateDocument($model, $outputlangs);
		} catch (Throwable $e) {
			throw new McpToolException('The PDF was not generated: '.$e->getMessage());
		}
		if ($result <= 0) {
			throw new McpToolException('The PDF was not generated: '.McpProductHelper::errorOf($object));
		}
		$file = self::mainFile($object, $kind);
		if ($file === '') {
			throw new McpToolException('The PDF was generated but could not be found in the documents directory.');
		}
		return $file;
	}

	/**
	 * Email templates usable for this kind of document (Setup > Emails > Email templates).
	 *
	 * @param  McpContext $context Caller context
	 * @param  string     $kind    Kind of document
	 * @return array
	 */
	public static function templates(McpContext $context, $kind)
	{
		$db = $context->db;
		$type = self::KINDS[$kind]['template'];
		$base = preg_replace('/_send$/', '', $type);
		$sql = "SELECT rowid, label, lang, topic, module FROM ".$db->prefix()."c_email_templates";
		$sql .= " WHERE type_template IN ('".$db->escape($type)."', '".$db->escape($base)."', 'all') AND active = 1";
		$sql .= " AND (private = 0 OR fk_user = ".((int) $context->user->id).")";
		$sql .= " AND entity IN (".getEntity('c_email_templates').")";
		$sql .= " ORDER BY position, lang, label";
		$resql = $db->query($sql);
		$list = array();
		while ($resql && ($obj = $db->fetch_object($resql))) {
			if ($obj->module && !isModEnabled($obj->module)) {
				continue;
			}
			$reg = array();
			$label = preg_match('/^\((.*)\)$/', $obj->label, $reg) ? $GLOBALS['langs']->transnoentitiesnoconv($reg[1]) : $obj->label;
			$list[] = array_filter(array('id' => (int) $obj->rowid, 'label' => $label, 'lang' => $obj->lang, 'subject' => $obj->topic), function ($v) {
				return $v !== null && $v !== '';
			});
		}
		return $list;
	}
}
