<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/seedservice.class.php
 * \ingroup    dolinova
 * \brief      Demo seed / unseed for all DoliNova-managed business objects (admin only).
 *
 * Records are tagged with import_key = DOLINOVA_DEMO when the column exists.
 * A JSON registry is also stored in const DOLINOVA_DEMO_SEED for reliable purge.
 */

dol_include_once('/dolinova/lib/dolinova.lib.php');

/**
 * Creates and removes a reversible demo dataset.
 */
class DoliNovaSeedService
{
	const IMPORT_KEY = 'DOLINOVA_DEMO';
	const CONST_NAME = 'DOLINOVA_DEMO_SEED';
	/** Explicit opt-in const — seed refused unless set to 1 (never on by default). */
	const ALLOWED_CONST = 'DOLINOVA_DEMO_SEED_ALLOWED';
	const MARKER = '[DoliNova Demo]';

	/** @var DoliDB */
	protected $db;
	/** @var User */
	protected $user;
	/** @var Translate */
	protected $langs;

	/**
	 * @param DoliDB    $db
	 * @param User      $user
	 * @param Translate $langs
	 */
	public function __construct(DoliDB $db, User $user, Translate $langs)
	{
		$this->db = $db;
		$this->user = $user;
		$this->langs = $langs;
	}

	/**
	 * @return array{present:bool,counts:array<string,int>,total:int,createdAt:?string}
	 */
	/**
	 * Whether the admin opted in to demo seeding on this entity.
	 *
	 * @return bool
	 */
	public function isAllowed()
	{
		return getDolGlobalInt(self::ALLOWED_CONST, 0) === 1;
	}

	public function status()
	{
		$reg = $this->loadRegistry();
		$counts = array();
		$total = 0;
		if (!empty($reg['ids']) && is_array($reg['ids'])) {
			foreach ($reg['ids'] as $element => $ids) {
				$n = is_array($ids) ? count($ids) : 0;
				if ($n > 0) {
					$counts[$element] = $n;
					$total += $n;
				}
			}
		}
		return array(
			'allowed' => $this->isAllowed(),
			'present' => $total > 0,
			'counts' => $counts,
			'total' => $total,
			'createdAt' => isset($reg['createdAt']) ? (string) $reg['createdAt'] : null,
		);
	}

	/**
	 * Create demo data (idempotent: purges previous demo first).
	 * Documents (invoices, orders…) stay in draft — never validated.
	 *
	 * @return array{success:bool,message:string,counts:array<string,int>,total:int,errors:string[]}
	 */
	public function seed()
	{
		global $conf;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

		if (!$this->isAllowed()) {
			return array(
				'success' => false,
				'message' => 'DEMO_SEED_NOT_ALLOWED',
				'counts' => array(),
				'total' => 0,
				'errors' => array('Set constant '.self::ALLOWED_CONST.'=1 to enable demo seeding'),
			);
		}

		$this->purge(false);

		$ids = array();
		$errors = array();
		$stamp = dol_print_date(dol_now(), 'dayhourlog');

		// --- Third parties ---
		$socCustomer = $this->createSociete('Client Démo '.$stamp, 1, 0, $ids, $errors);
		$socProspect = $this->createSociete('Prospect Démo '.$stamp, 2, 0, $ids, $errors);
		$socSupplier = null;
		if (isModEnabled('fournisseur') || isModEnabled('supplier_order') || isModEnabled('supplier_invoice')) {
			$socSupplier = $this->createSociete('Fournisseur Démo '.$stamp, 0, 1, $ids, $errors);
		}

		// --- Contacts ---
		if ($socCustomer) {
			$this->createContact($socCustomer, 'Martin', 'Alice', $ids, $errors);
			$this->createContact($socCustomer, 'Dupont', 'Bob', $ids, $errors);
		}

		// --- Products ---
		$prod1 = $this->createProduct('DNSEED-P1-'.$stamp, 'Produit démo A', 0, 49.90, $ids, $errors);
		$prod2 = $this->createProduct('DNSEED-S1-'.$stamp, 'Service démo B', 1, 120.00, $ids, $errors);

		// --- Warehouse / bank ---
		$warehouseId = null;
		if (isModEnabled('stock')) {
			$warehouseId = $this->createWarehouse('DNSEED-WH-'.$stamp, $ids, $errors);
		}
		$bankId = null;
		if (isModEnabled('banque')) {
			$bankId = $this->createBankAccount('DNSEED-BA-'.$stamp, $ids, $errors);
		}

		// --- Project + task ---
		$projectId = null;
		if (isModEnabled('project') && $socCustomer) {
			$projectId = $this->createProject($socCustomer, 'DNSEED-PRJ-'.$stamp, $ids, $errors);
			if ($projectId) {
				$this->createProjectTask($projectId, 'Tâche démo', $ids, $errors);
			}
		}

		// --- Commercial docs (customer) ---
		if ($socCustomer && $prod1) {
			if (isModEnabled('propal')) {
				$this->createPropal($socCustomer, $prod1, $ids, $errors);
			}
			if (isModEnabled('commande')) {
				$this->createCommande($socCustomer, $prod1, $ids, $errors);
			}
			if (isModEnabled('facture')) {
				$this->createFacture($socCustomer, $prod1, $ids, $errors);
			}
		}

		// --- Supplier docs ---
		if ($socSupplier && $prod1) {
			if (isModEnabled('supplier_order') || isModEnabled('fournisseur')) {
				$this->createSupplierOrder($socSupplier, $prod1, $ids, $errors);
			}
			if (isModEnabled('supplier_invoice') || isModEnabled('fournisseur')) {
				$this->createSupplierInvoice($socSupplier, $prod1, $ids, $errors);
			}
		}

		// --- Support / ops ---
		if (isModEnabled('ticket') && $socCustomer) {
			$this->createTicket($socCustomer, $ids, $errors);
		}
		if (isModEnabled('ficheinter') && $socCustomer) {
			$this->createIntervention($socCustomer, $ids, $errors);
		}
		if (isModEnabled('contrat') && $socCustomer) {
			$this->createContrat($socCustomer, $ids, $errors);
		}
		if (isModEnabled('agenda') && $socCustomer) {
			$this->createAction($socCustomer, $ids, $errors);
		}
		if (isModEnabled('expedition') && $socCustomer) {
			$this->createShipping($socCustomer, $ids, $errors);
		}

		// --- HR / members ---
		if (isModEnabled('adherent')) {
			$this->createMember($ids, $errors);
		}
		if (isModEnabled('holiday')) {
			$this->createHoliday($ids, $errors);
		}
		if (isModEnabled('expensereport')) {
			$this->createExpenseReport($ids, $errors);
		}

		$counts = array();
		$total = 0;
		foreach ($ids as $el => $list) {
			$n = count($list);
			$counts[$el] = $n;
			$total += $n;
		}

		$reg = array(
			'version' => 1,
			'createdAt' => gmdate('c'),
			'entity' => (int) $conf->entity,
			'ids' => $ids,
		);
		dolibarr_set_const($this->db, self::CONST_NAME, json_encode($reg), 'chaine', 0, '', $conf->entity);

		return array(
			'success' => $total > 0,
			'message' => $total > 0
				? 'Demo seed created ('.$total.' objects)'
				: 'No object created'.($errors ? ': '.implode('; ', array_slice($errors, 0, 3)) : ''),
			'counts' => $counts,
			'total' => $total,
			'errors' => $errors,
		);
	}

	/**
	 * Remove demo data.
	 *
	 * @param bool $clearConst
	 * @return array{success:bool,message:string,deleted:int,errors:string[]}
	 */
	public function purge($clearConst = true)
	{
		global $conf;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

		$reg = $this->loadRegistry();
		$deleted = 0;
		$errors = array();

		// Delete in reverse dependency order
		$order = array(
			'project_task', 'shipping', 'facture', 'commande', 'propal',
			'invoice_supplier', 'order_supplier', 'ticket', 'fichinter', 'contrat',
			'action', 'expensereport', 'holiday', 'member', 'project',
			'contact', 'product', 'stock', 'bank_account', 'societe',
		);
		$ids = isset($reg['ids']) && is_array($reg['ids']) ? $reg['ids'] : array();

		foreach ($order as $element) {
			if (empty($ids[$element]) || !is_array($ids[$element])) {
				continue;
			}
			foreach (array_reverse($ids[$element]) as $id) {
				if ($this->deleteObject($element, (int) $id, $errors)) {
					$deleted++;
				}
			}
		}

		// Safety net: wipe leftover rows with our import_key
		$deleted += $this->purgeByImportKey($errors);

		if ($clearConst) {
			dolibarr_del_const($this->db, self::CONST_NAME, $conf->entity);
		}

		return array(
			'success' => true,
			'message' => $deleted > 0 ? 'Demo seed removed ('.$deleted.')' : 'No demo data to remove',
			'deleted' => $deleted,
			'errors' => $errors,
		);
	}

	// ---------------------------------------------------------------------------------------------

	/**
	 * @return array
	 */
	protected function loadRegistry()
	{
		$raw = getDolGlobalString(self::CONST_NAME, '');
		if ($raw === '') {
			return array();
		}
		$data = json_decode($raw, true);
		return is_array($data) ? $data : array();
	}

	/**
	 * @param string $element
	 * @param int    $id
	 * @param array  $ids
	 */
	protected function remember($element, $id, array &$ids)
	{
		if ($id <= 0) {
			return;
		}
		if (!isset($ids[$element])) {
			$ids[$element] = array();
		}
		$ids[$element][] = (int) $id;
	}

	/**
	 * @param CommonObject $obj
	 */
	protected function tag($obj)
	{
		if (property_exists($obj, 'import_key')) {
			$obj->import_key = self::IMPORT_KEY;
		}
	}

	/**
	 * @param string   $nom
	 * @param int      $client
	 * @param int      $fournisseur
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createSociete($nom, $client, $fournisseur, array &$ids, array &$errors)
	{
		if (!isModEnabled('societe')) {
			return null;
		}
		require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
		$o = new Societe($this->db);
		$o->name = $nom;
		$o->client = $client;
		$o->fournisseur = $fournisseur;
		$o->status = 1;
		$o->code_client = 'auto';
		if ($fournisseur) {
			$o->code_fournisseur = 'auto';
		}
		$o->country_id = !empty($GLOBALS['mysoc']->country_id) ? (int) $GLOBALS['mysoc']->country_id : 1;
		$o->address = '1 rue Démo';
		$o->zip = '75001';
		$o->town = 'Paris';
		$o->email = 'demo.'.preg_replace('/\W+/', '', strtolower($nom)).'@example.test';
		$o->phone = '0102030405';
		$o->note_private = self::MARKER;
		$o->stcomm_id = 0;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'societe:'.($o->error ?: 'create failed');
			return null;
		}
		$this->remember('societe', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param int      $socid
	 * @param string   $lastname
	 * @param string   $firstname
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createContact($socid, $lastname, $firstname, array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
		$o = new Contact($this->db);
		$o->lastname = $lastname;
		$o->firstname = $firstname;
		$o->socid = $socid;
		$o->email = strtolower($firstname.'.'.$lastname).'@example.test';
		$o->phone_pro = '0607080910';
		$o->status = 1;
		$o->note_private = self::MARKER;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'contact:'.($o->error ?: 'create failed');
			return null;
		}
		$this->remember('contact', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param string   $ref
	 * @param string   $label
	 * @param int      $type
	 * @param float    $price
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createProduct($ref, $label, $type, $price, array &$ids, array &$errors)
	{
		if (!isModEnabled('product') && !isModEnabled('service')) {
			return null;
		}
		require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
		$o = new Product($this->db);
		$o->ref = $ref;
		$o->label = $label;
		$o->type = $type;
		$o->status = 1;
		$o->status_buy = 1;
		$o->price = $price;
		$o->price_base_type = 'HT';
		$o->tva_tx = 20;
		$o->description = self::MARKER.' '.$label;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'product:'.($o->error ?: 'create failed');
			return null;
		}
		$this->remember('product', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param string   $ref
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createWarehouse($ref, array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/product/stock/class/entrepot.class.php';
		$o = new Entrepot($this->db);
		$o->ref = substr($ref, 0, 24);
		$o->label = 'Entrepôt démo';
		$o->libelle = 'Entrepôt démo';
		$o->description = self::MARKER;
		$o->statut = 1;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'stock:'.($o->error ?: implode(',', $o->errors));
			return null;
		}
		$this->remember('stock', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param string   $ref
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createBankAccount($ref, array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
		$o = new Account($this->db);
		$o->ref = substr(preg_replace('/[^A-Za-z0-9\-]/', '', $ref), 0, 12);
		$o->label = 'Compte démo';
		$o->courant = Account::TYPE_CURRENT;
		$o->clos = 0;
		$o->currency_code = !empty($GLOBALS['conf']->currency) ? $GLOBALS['conf']->currency : 'EUR';
		$o->country_id = !empty($GLOBALS['mysoc']->country_id) ? (int) $GLOBALS['mysoc']->country_id : 1;
		$o->fk_pays = $o->country_id;
		$o->date_solde = dol_now();
		$o->comment = self::MARKER;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'bank_account:'.($o->error ?: implode(',', $o->errors));
			return null;
		}
		$this->remember('bank_account', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param int      $socid
	 * @param string   $ref
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createProject($socid, $ref, array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
		$o = new Project($this->db);
		$o->ref = $ref;
		$o->title = 'Projet démo';
		$o->socid = $socid;
		$o->public = 1;
		$o->status = Project::STATUS_VALIDATED;
		$o->date_start = dol_now();
		$o->description = self::MARKER;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'project:'.($o->error ?: 'create failed');
			return null;
		}
		$this->remember('project', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param int      $projectId
	 * @param string   $label
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createProjectTask($projectId, $label, array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/projet/class/task.class.php';
		$o = new Task($this->db);
		$o->fk_project = $projectId;
		$o->label = $label;
		$o->description = self::MARKER;
		$o->date_start = dol_now();
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'project_task:'.($o->error ?: 'create failed');
			return null;
		}
		$this->remember('project_task', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param int      $socid
	 * @param int      $productId
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createPropal($socid, $productId, array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
		$o = new Propal($this->db);
		$o->socid = $socid;
		$o->date = dol_now();
		$o->note_private = self::MARKER;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'propal:'.($o->error ?: 'create failed');
			return null;
		}
		$o->addline('Ligne démo', 49.90, 1, 20, 0, 0, $productId);
		$this->remember('propal', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param int      $socid
	 * @param int      $productId
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createCommande($socid, $productId, array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
		$o = new Commande($this->db);
		$o->socid = $socid;
		$o->date = dol_now();
		$o->date_commande = dol_now();
		$o->note_private = self::MARKER;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'commande:'.($o->error ?: 'create failed');
			return null;
		}
		$o->addline('Ligne démo', 49.90, 2, 20, 0, 0, $productId);
		$this->remember('commande', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param int      $socid
	 * @param int      $productId
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createFacture($socid, $productId, array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
		$o = new Facture($this->db);
		$o->socid = $socid;
		$o->date = dol_now();
		$o->type = Facture::TYPE_STANDARD;
		$o->note_private = self::MARKER;
		$this->tag($o);
		// Draft only — never call validate() / valid() on demo invoices (legal numbering).
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'facture:'.($o->error ?: 'create failed');
			return null;
		}
		$o->addline('Ligne démo', 49.90, 1, 20, 0, 0, $productId);
		$this->remember('facture', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param int      $socid
	 * @param int      $productId
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createSupplierOrder($socid, $productId, array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.commande.class.php';
		$o = new CommandeFournisseur($this->db);
		$o->socid = $socid;
		$o->date = dol_now();
		$o->note_private = self::MARKER;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'order_supplier:'.($o->error ?: 'create failed');
			return null;
		}
		if (method_exists($o, 'addline')) {
			$o->addline('Ligne démo', 30, 20, 0, 0, 1, $productId);
		}
		$this->remember('order_supplier', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param int      $socid
	 * @param int      $productId
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createSupplierInvoice($socid, $productId, array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';
		$o = new FactureFournisseur($this->db);
		$o->socid = $socid;
		$o->date = dol_now();
		$o->ref_supplier = 'DNSEED-SF-'.dol_print_date(dol_now(), 'dayhourlog');
		$o->note_private = self::MARKER;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'invoice_supplier:'.($o->error ?: 'create failed');
			return null;
		}
		if (method_exists($o, 'addline')) {
			$o->addline('Ligne démo', 1, 30, 20, 0, 0, $productId);
		}
		$this->remember('invoice_supplier', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param int      $socid
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createTicket($socid, array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/ticket/class/ticket.class.php';
		$o = new Ticket($this->db);
		$o->ref = '(PROV)';
		$o->subject = 'Ticket démo '.self::MARKER;
		$o->message = 'Message de démonstration DoliNova.';
		$o->fk_soc = $socid;
		$o->fk_user_create = (int) $this->user->id;
		$o->type_code = 'OTHER';
		$o->category_code = 'OTHER';
		$o->severity_code = 'LOW';
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'ticket:'.($o->error ?: implode(',', $o->errors));
			return null;
		}
		$this->remember('ticket', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param int      $socid
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createIntervention($socid, array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/fichinter/class/fichinter.class.php';
		$o = new Fichinter($this->db);
		$o->socid = $socid;
		$o->datec = dol_now();
		$o->description = self::MARKER;
		$o->note_private = self::MARKER;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'fichinter:'.($o->error ?: 'create failed');
			return null;
		}
		$this->remember('fichinter', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param int      $socid
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createContrat($socid, array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/contrat/class/contrat.class.php';
		$o = new Contrat($this->db);
		$o->socid = $socid;
		$o->date_contrat = dol_now();
		$o->commercial_signature_id = (int) $this->user->id;
		$o->commercial_suivi_id = (int) $this->user->id;
		$o->note_private = self::MARKER;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'contrat:'.($o->error ?: 'create failed');
			return null;
		}
		$this->remember('contrat', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param int      $socid
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createAction($socid, array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/comm/action/class/actioncomm.class.php';
		$o = new ActionComm($this->db);
		$o->type_code = 'AC_OTH';
		$o->label = 'RDV démo '.self::MARKER;
		$o->datep = dol_now();
		$o->datef = $o->datep + 3600;
		$o->percentage = 0;
		$o->socid = $socid;
		$o->userownerid = $this->user->id;
		$o->note_private = self::MARKER;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'action:'.($o->error ?: 'create failed');
			return null;
		}
		$this->remember('action', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param int      $socid
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createShipping($socid, array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/expedition/class/expedition.class.php';
		$o = new Expedition($this->db);
		$o->socid = $socid;
		$o->date_creation = dol_now();
		$o->date_expedition = dol_now();
		$o->note_private = self::MARKER;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'shipping:'.($o->error ?: 'create failed');
			return null;
		}
		// Free product line (DoliNova line.add uses addlinefree the same way)
		$productId = 0;
		if (!empty($ids['product'][0])) {
			$productId = (int) $ids['product'][0];
		}
		if ($productId > 0 && method_exists($o, 'addlinefree')) {
			$lineId = $o->addlinefree(1, 'product', $productId, null, -1, 'Ligne démo '.self::MARKER, 0);
			if ($lineId <= 0) {
				$errors[] = 'shipping:line:'.($o->error ?: 'addlinefree failed');
			}
		}
		$this->remember('shipping', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createMember(array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/adherents/class/adherent.class.php';
		require_once DOL_DOCUMENT_ROOT.'/adherents/class/adherent_type.class.php';
		$type = new AdherentType($this->db);
		$sql = "SELECT rowid FROM ".$this->db->prefix()."adherent_type WHERE entity IN (0,".((int) $GLOBALS['conf']->entity).") ORDER BY rowid ASC LIMIT 1";
		$res = $this->db->query($sql);
		$typeId = 0;
		if ($res && ($obj = $this->db->fetch_object($res))) {
			$typeId = (int) $obj->rowid;
		}
		if ($typeId <= 0) {
			$errors[] = 'member:no adherent type';
			return null;
		}
		$o = new Adherent($this->db);
		$o->typeid = $typeId;
		$o->lastname = 'Adhérent';
		$o->firstname = 'Démo';
		$o->login = 'dnseed'.substr(md5((string) microtime(true)), 0, 6);
		$o->morphy = 'phy';
		$o->statut = 1;
		$o->note_private = self::MARKER;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'member:'.($o->error ?: 'create failed');
			return null;
		}
		$this->remember('member', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createHoliday(array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/holiday/class/holiday.class.php';
		$sql = "SELECT rowid FROM ".$this->db->prefix()."c_holiday_types WHERE active = 1 ORDER BY rowid ASC LIMIT 1";
		$res = $this->db->query($sql);
		$typeId = 0;
		if ($res && ($obj = $this->db->fetch_object($res))) {
			$typeId = (int) $obj->rowid;
		}
		if ($typeId <= 0) {
			$errors[] = 'holiday:no type';
			return null;
		}
		$o = new Holiday($this->db);
		$o->fk_user = (int) $this->user->id;
		$o->fk_user_create = (int) $this->user->id;
		$o->fk_validator = (int) $this->user->id;
		$o->fk_type = $typeId;
		$o->date_debut = dol_time_plus_duree(dol_now(), 14, 'd');
		$o->date_fin = dol_time_plus_duree($o->date_debut, 2, 'd');
		$o->halfday = 0;
		$o->description = self::MARKER;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'holiday:'.($o->error ?: implode(',', $o->errors));
			return null;
		}
		$this->remember('holiday', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param array    $ids
	 * @param string[] $errors
	 * @return int|null
	 */
	protected function createExpenseReport(array &$ids, array &$errors)
	{
		require_once DOL_DOCUMENT_ROOT.'/expensereport/class/expensereport.class.php';
		$o = new ExpenseReport($this->db);
		$o->date_debut = dol_time_plus_duree(dol_now(), -7, 'd');
		$o->date_fin = dol_now();
		$o->fk_user_author = $this->user->id;
		$o->note_private = self::MARKER;
		$this->tag($o);
		$r = $o->create($this->user);
		if ($r <= 0) {
			$errors[] = 'expensereport:'.($o->error ?: 'create failed');
			return null;
		}
		$this->remember('expensereport', (int) $o->id, $ids);
		return (int) $o->id;
	}

	/**
	 * @param string   $element
	 * @param int      $id
	 * @param string[] $errors
	 * @return bool
	 */
	protected function deleteObject($element, $id, array &$errors)
	{
		if ($id <= 0) {
			return false;
		}
		$map = array(
			'societe' => array('societe/class/societe.class.php', 'Societe'),
			'contact' => array('contact/class/contact.class.php', 'Contact'),
			'product' => array('product/class/product.class.php', 'Product'),
			'stock' => array('product/stock/class/entrepot.class.php', 'Entrepot'),
			'bank_account' => array('compta/bank/class/account.class.php', 'Account'),
			'project' => array('projet/class/project.class.php', 'Project'),
			'project_task' => array('projet/class/task.class.php', 'Task'),
			'propal' => array('comm/propal/class/propal.class.php', 'Propal'),
			'commande' => array('commande/class/commande.class.php', 'Commande'),
			'facture' => array('compta/facture/class/facture.class.php', 'Facture'),
			'order_supplier' => array('fourn/class/fournisseur.commande.class.php', 'CommandeFournisseur'),
			'invoice_supplier' => array('fourn/class/fournisseur.facture.class.php', 'FactureFournisseur'),
			'ticket' => array('ticket/class/ticket.class.php', 'Ticket'),
			'fichinter' => array('fichinter/class/fichinter.class.php', 'Fichinter'),
			'contrat' => array('contrat/class/contrat.class.php', 'Contrat'),
			'action' => array('comm/action/class/actioncomm.class.php', 'ActionComm'),
			'shipping' => array('expedition/class/expedition.class.php', 'Expedition'),
			'member' => array('adherents/class/adherent.class.php', 'Adherent'),
			'holiday' => array('holiday/class/holiday.class.php', 'Holiday'),
			'expensereport' => array('expensereport/class/expensereport.class.php', 'ExpenseReport'),
		);
		if (!isset($map[$element])) {
			return false;
		}
		require_once DOL_DOCUMENT_ROOT.'/'.$map[$element][0];
		$class = $map[$element][1];
		/** @var CommonObject $o */
		$o = new $class($this->db);
		if ($o->fetch($id) <= 0) {
			return false;
		}
		if (!method_exists($o, 'delete')) {
			return false;
		}
		try {
			// Societe::delete($id, $user) — first arg is the row id, not the user.
			if ($element === 'societe') {
				$r = $o->delete($id, $this->user);
			} else {
				$r = $o->delete($this->user);
			}
		} catch (Throwable $e) {
			$errors[] = $element.'#'.$id.':'.$e->getMessage();
			return false;
		}
		// Dolibarr delete() often returns 0 (not -1) when children block removal.
		if ($r <= 0) {
			$errors[] = $element.'#'.$id.':'.($o->error ?: (is_array($o->errors) ? implode(',', $o->errors) : 'delete failed'));
			return false;
		}
		return true;
	}

	/**
	 * Safety net: find leftover rows tagged with IMPORT_KEY and delete via object API
	 * (respects child lines / FK), then attempt a raw DELETE for anything still left.
	 *
	 * @param string[] $errors
	 * @return int
	 */
	protected function purgeByImportKey(array &$errors)
	{
		$tableToElement = array(
			'projet_task' => 'project_task',
			'expedition' => 'shipping',
			'facture' => 'facture',
			'commande' => 'commande',
			'propal' => 'propal',
			'facture_fourn' => 'invoice_supplier',
			'commande_fournisseur' => 'order_supplier',
			'ticket' => 'ticket',
			'fichinter' => 'fichinter',
			'contrat' => 'contrat',
			'actioncomm' => 'action',
			'expensereport' => 'expensereport',
			'holiday' => 'holiday',
			'adherent' => 'member',
			'projet' => 'project',
			'socpeople' => 'contact',
			'product' => 'product',
			'entrepot' => 'stock',
			'bank_account' => 'bank_account',
			'societe' => 'societe',
		);
		// Dependency order (children first)
		$order = array(
			'projet_task', 'expedition', 'facture', 'commande', 'propal',
			'facture_fourn', 'commande_fournisseur', 'ticket', 'fichinter', 'contrat',
			'actioncomm', 'expensereport', 'holiday', 'adherent', 'projet',
			'socpeople', 'product', 'entrepot', 'bank_account', 'societe',
		);

		$n = 0;
		foreach ($order as $table) {
			if (!dolinova_table_has_column($this->db, $table, 'import_key')) {
				continue;
			}
			$full = $this->db->prefix().$table;
			$res = $this->db->query("SELECT rowid FROM ".$full." WHERE import_key = '".$this->db->escape(self::IMPORT_KEY)."'");
			if (!$res) {
				continue;
			}
			$element = $tableToElement[$table];
			while ($obj = $this->db->fetch_object($res)) {
				if ($this->deleteObject($element, (int) $obj->rowid, $errors)) {
					$n++;
				}
			}
		}

		// Last resort raw DELETE (may still fail on FK — logged as soft errors)
		foreach ($order as $table) {
			if (!dolinova_table_has_column($this->db, $table, 'import_key')) {
				continue;
			}
			$full = $this->db->prefix().$table;
			$sql = "DELETE FROM ".$full." WHERE import_key = '".$this->db->escape(self::IMPORT_KEY)."'";
			$res = $this->db->query($sql);
			if ($res) {
				$n += (int) $this->db->affected_rows($res);
			} elseif ($this->db->lasterror()) {
				$errors[] = 'purgeByImportKey:'.$table.':'.$this->db->lasterror();
			}
		}
		return $n;
	}
}
