<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file       class/workflowservice.class.php
 * \ingroup    dolinova
 * \brief      Commercial document workflows: validate, convert, PDF, mail, payment.
 */

dol_include_once('/dolinova/class/objectservice.class.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');

/**
 * Workflow helpers for document elements.
 */
class DoliNovaWorkflowService
{
	/** @var DoliNovaObjectService */
	public $svc;

	/** @var DoliDB */
	public $db;

	/** @var User */
	public $user;

	/** @var Translate */
	public $langs;

	/**
	 * @param DoliDB    $db    DB
	 * @param User      $user  User
	 * @param Translate $langs Langs
	 */
	public function __construct($db, $user, $langs)
	{
		$this->svc = new DoliNovaObjectService($db, $user, $langs);
		$this->db = $db;
		$this->user = $user;
		$this->langs = $langs;
	}

	/**
	 * @param array $req Envelope
	 * @return array
	 */
	public function requireDocumentDescriptor(array $req)
	{
		$descriptor = $this->svc->requireDescriptor($req);
		if (empty($descriptor['document'])) {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'element');
		}
		return $descriptor;
	}

	/**
	 * Validate a draft document.
	 *
	 * @param array $descriptor Descriptor
	 * @param int   $id         Id
	 * @return array
	 */
	public function validate(array $descriptor, $id)
	{
		$object = $this->svc->fetchVisible($descriptor, $id);
		$this->svc->requireRight($descriptor, 'update');

		$element = $descriptor['element'];
		$result = 0;
		if ($element === 'facture') {
			$result = $object->validate($this->user);
		} else {
			$result = $object->valid($this->user);
		}
		if ($result < 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}

		$object = $this->svc->fetchVisible($descriptor, $id);
		list($serialized, $readonly) = $this->svc->serializeObject($descriptor, $object);
		return array(
			'id' => (int) $object->id,
			'ref' => (string) $object->ref,
			'status' => isset($object->status) ? (int) $object->status : (int) $object->statut,
			'object' => $serialized,
			'readonly' => $readonly,
		);
	}

	/**
	 * Convert propal→commande or commande→facture.
	 *
	 * @param array  $descriptor Source descriptor
	 * @param int    $id         Source id
	 * @param string $target     Target element
	 * @return array
	 */
	public function convert(array $descriptor, $id, $target)
	{
		$source = $this->svc->fetchVisible($descriptor, $id);
		$this->svc->requireRight($descriptor, 'read');

		$element = $descriptor['element'];
		$target = (string) $target;
		$newId = 0;
		$newElement = '';

		if ($element === 'propal' && $target === 'commande') {
			if (!isModEnabled('commande')) {
				throw new DoliNovaException('MODULE_DISABLED', $this->langs->transnoentitiesnoconv('DoliNovaErrModuleDisabled'), 'commande');
			}
			require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
			$commande = new Commande($this->db);
			$result = $commande->createFromProposal($source, $this->user);
			if ($result <= 0) {
				throw DoliNovaException::fromDolibarr($commande, $this->langs, $result);
			}
			$newId = (int) $commande->id;
			$newElement = 'commande';
		} elseif ($element === 'commande' && ($target === 'facture' || $target === 'invoice')) {
			if (!isModEnabled('facture')) {
				throw new DoliNovaException('MODULE_DISABLED', $this->langs->transnoentitiesnoconv('DoliNovaErrModuleDisabled'), 'facture');
			}
			require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
			$facture = new Facture($this->db);
			$result = $facture->createFromOrder($source, $this->user);
			if ($result <= 0) {
				throw DoliNovaException::fromDolibarr($facture, $this->langs, $result);
			}
			$newId = (int) $facture->id;
			$newElement = 'facture';
		} elseif ($element === 'propal' && ($target === 'facture' || $target === 'invoice')) {
			// propal → order → invoice is two steps; do order then invoice when both modules exist
			$orderPayload = $this->convert($descriptor, $id, 'commande');
			$orderDesc = $this->svc->requireDescriptor(array('element' => 'commande'));
			return $this->convert($orderDesc, $orderPayload['id'], 'facture');
		} else {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'target');
		}

		$targetDesc = $this->svc->descriptors->load($newElement);
		if ($targetDesc === null) {
			throw new DoliNovaException('MODULE_DISABLED', $this->langs->transnoentitiesnoconv('DoliNovaErrModuleDisabled'), $newElement);
		}
		$object = $this->svc->fetchVisible($targetDesc, $newId);
		list($serialized, $readonly) = $this->svc->serializeObject($targetDesc, $object);
		return array(
			'id' => $newId,
			'element' => $newElement,
			'ref' => (string) $object->ref,
			'object' => $serialized,
			'readonly' => $readonly,
		);
	}

	/**
	 * Generate PDF and return download metadata (+ optional base64 preview).
	 *
	 * @param array $descriptor Descriptor
	 * @param int   $id         Id
	 * @param array $params     Optional model
	 * @return array
	 */
	public function buildDoc(array $descriptor, $id, array $params = array())
	{
		global $conf, $langs;

		$object = $this->svc->fetchVisible($descriptor, $id);
		$this->svc->requireRight($descriptor, 'read');

		$this->langs->loadLangs(array('main', 'companies', 'propal', 'orders', 'bills', 'products'));
		$model = !empty($params['model']) ? (string) $params['model'] : '';
		$result = $object->generateDocument($model, $this->langs);
		if ($result <= 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}

		$object->fetch($object->id);
		$rel = !empty($object->last_main_doc) ? (string) $object->last_main_doc : '';
		if ($rel === '') {
			throw new DoliNovaException('DOLIBARR_ERROR', $this->langs->transnoentitiesnoconv('ErrorFailToCreateFile'));
		}

		$full = dolinova_resolve_doc_path($object);
		$filename = basename($rel);
		$downloadUrl = dol_buildpath('/dolinova/ajax/document.php', 1).'?element='.urlencode($descriptor['element']).'&id='.((int) $object->id);

		$out = array(
			'id' => (int) $object->id,
			'filename' => $filename,
			'path' => $rel,
			'url' => $downloadUrl,
		);

		if ($full !== '' && is_readable($full) && filesize($full) > 0 && filesize($full) < 2 * 1024 * 1024) {
			$out['contentBase64'] = base64_encode((string) file_get_contents($full));
			$out['mime'] = 'application/pdf';
		}

		return $out;
	}

	/**
	 * Send document by email to the third party (and optional extra recipients).
	 *
	 * @param array $descriptor Descriptor
	 * @param int   $id         Id
	 * @param array $params     to, subject, message, attachPdf
	 * @return array
	 */
	public function sendMail(array $descriptor, $id, array $params = array())
	{
		global $conf, $mysoc;

		require_once DOL_DOCUMENT_ROOT.'/core/class/CMailFile.class.php';
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

		$object = $this->svc->fetchVisible($descriptor, $id);
		$this->svc->requireRight($descriptor, 'read');
		$object->fetch_thirdparty();

		$to = !empty($params['to']) ? (string) $params['to'] : '';
		if ($to === '' && !empty($object->thirdparty->email)) {
			$to = $object->thirdparty->email;
		}
		if ($to === '' || !isValidEmail($to)) {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('ErrorBadEMail', $to), 'to');
		}

		$subject = !empty($params['subject']) ? (string) $params['subject'] : ($this->langs->transnoentitiesnoconv('Send').' '.$object->ref);
		$message = !empty($params['message']) ? (string) $params['message'] : $this->langs->transnoentitiesnoconv('MailSentBy').' '.$mysoc->name;

		$filepath = array();
		$filename = array();
		$mimetype = array();
		if (!isset($params['attachPdf']) || !empty($params['attachPdf'])) {
			if (empty($object->last_main_doc)) {
				$object->generateDocument('', $this->langs);
				$object->fetch($object->id);
			}
			if (!empty($object->last_main_doc)) {
				$full = dolinova_resolve_doc_path($object);
				if ($full !== '' && is_readable($full)) {
					$filepath[] = $full;
					$filename[] = basename($object->last_main_doc);
					$mimetype[] = 'application/pdf';
				}
			}
		}

		$from = getDolGlobalString('MAIN_MAIL_EMAIL_FROM', $this->user->email);
		$mail = new CMailFile($subject, $to, $from, $message, $filepath, $mimetype, $filename);
		if (!$mail->sendfile()) {
			throw new DoliNovaException('DOLIBARR_ERROR', $mail->error ? $mail->error : $this->langs->transnoentitiesnoconv('ErrorFailedToSendMail'));
		}

		return array(
			'id' => (int) $object->id,
			'to' => $to,
			'sent' => true,
		);
	}

	/**
	 * Register a payment on a customer invoice.
	 *
	 * @param array $descriptor Descriptor (must be facture)
	 * @param int   $id         Invoice id
	 * @param array $params     amount, date, accountId, modeId
	 * @return array
	 */
	public function addPayment(array $descriptor, $id, array $params = array())
	{
		if ($descriptor['element'] !== 'facture') {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'element');
		}
		if (!isModEnabled('facture')) {
			throw new DoliNovaException('MODULE_DISABLED', $this->langs->transnoentitiesnoconv('DoliNovaErrModuleDisabled'), 'facture');
		}

		$this->svc->requireRight($descriptor, 'update');
		$facture = $this->svc->fetchVisible($descriptor, $id);

		require_once DOL_DOCUMENT_ROOT.'/compta/paiement/class/paiement.class.php';

		$amount = isset($params['amount']) ? (float) $params['amount'] : (float) $facture->total_ttc;
		if ($amount <= 0) {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('ErrorFieldRequired', 'Amount'), 'amount');
		}
		$date = !empty($params['date']) ? dol_stringtotime((string) $params['date']) : dol_now();
		$accountId = !empty($params['accountId']) ? (int) $params['accountId'] : 0;
		$modeId = !empty($params['modeId']) ? (int) $params['modeId'] : 0;

		if ($accountId <= 0 && isModEnabled('banque')) {
			$sql = "SELECT rowid FROM ".$this->db->prefix()."bank_account WHERE entity IN (".getEntity('bank_account').") AND clos = 0 ORDER BY rowid ASC LIMIT 1";
			$res = $this->db->query($sql);
			if ($res && ($obj = $this->db->fetch_object($res))) {
				$accountId = (int) $obj->rowid;
			}
		}
		if ($modeId <= 0) {
			$sql = "SELECT id FROM ".$this->db->prefix()."c_paiement WHERE active = 1 ORDER BY id ASC LIMIT 1";
			$res = $this->db->query($sql);
			if ($res && ($obj = $this->db->fetch_object($res))) {
				$modeId = (int) $obj->id;
			}
		}

		$paiement = new Paiement($this->db);
		$paiement->datepaye = $date;
		$paiement->amounts = array($facture->id => $amount);
		$paiement->paiementid = $modeId;
		$paiement->paiementcode = '';
		$paiement->num_payment = !empty($params['num']) ? (string) $params['num'] : '';
		$paiement->note_public = !empty($params['note']) ? (string) $params['note'] : '';

		$payId = $paiement->create($this->user, 1);
		if ($payId < 0) {
			throw DoliNovaException::fromDolibarr($paiement, $this->langs, $payId);
		}

		if (isModEnabled('banque') && $accountId > 0) {
			$result = $paiement->addPaymentToBank($this->user, 'payment', '(CustomerInvoicePayment)', $accountId, '', '');
			if ($result < 0) {
				throw DoliNovaException::fromDolibarr($paiement, $this->langs, $result);
			}
		}

		$facture = $this->svc->fetchVisible($descriptor, $id);
		list($serialized, $readonly) = $this->svc->serializeObject($descriptor, $facture);
		return array(
			'paymentId' => (int) $payId,
			'id' => (int) $facture->id,
			'object' => $serialized,
			'readonly' => $readonly,
			'paye' => !empty($facture->paye) ? 1 : 0,
		);
	}
}
