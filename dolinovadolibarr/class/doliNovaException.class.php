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
 * \file       class/doliNovaException.class.php
 * \ingroup    dolinova
 * \brief      Business exception of the DoliNova gateway (contract error codes, docs/specifications/01-contrat-gateway.md §5)
 */

/**
 * Error with a contract code. Never name a property "code": it would clash with Exception::$code (int).
 * Carries one or several errors (one per invalid field) and optional structured data (ex: CONFLICT server version).
 */
class DoliNovaException extends Exception
{
	/** @var string Contract code of the first error */
	public $errorCode;

	/** @var string|null Field of the first error */
	public $field;

	/** @var array|null Structured data returned in the envelope (data) */
	public $data;

	/** @var string|null Raw Dolibarr message key of the first error */
	public $dolibarrError;

	/** @var array[] All errors: each array(code, message, field?, dolibarrError?) */
	protected $errorList = array();

	/**
	 * @param string      $errorCode     Contract code (VALIDATION_FAILED, NOT_FOUND, ...)
	 * @param string      $message       Translated message
	 * @param string|null $field         Field concerned
	 * @param string|null $dolibarrError Raw Dolibarr message key
	 * @param array|null  $data          Structured data for the envelope
	 */
	public function __construct($errorCode, $message = '', $field = null, $dolibarrError = null, $data = null)
	{
		parent::__construct($message !== '' ? $message : $errorCode);
		$this->errorCode = $errorCode;
		$this->field = $field;
		$this->dolibarrError = $dolibarrError;
		$this->data = is_array($data) ? $data : null;
		$this->errorList[] = $this->buildError($errorCode, $this->getMessage(), $field, $dolibarrError);
	}

	/**
	 * @param string      $code          Code
	 * @param string      $message       Message
	 * @param string|null $field         Field
	 * @param string|null $dolibarrError Dolibarr key
	 * @return array
	 */
	protected function buildError($code, $message, $field, $dolibarrError)
	{
		$err = array('code' => $code, 'message' => $message);
		if ($field !== null && $field !== '') {
			$err['field'] = $field;
		}
		if ($dolibarrError !== null && $dolibarrError !== '') {
			$err['dolibarrError'] = $dolibarrError;
		}
		return $err;
	}

	/**
	 * @return string
	 */
	public function getErrorCode()
	{
		return $this->errorCode;
	}

	/**
	 * @return array|null
	 */
	public function getData()
	{
		return $this->data;
	}

	/**
	 * Add another error (ex: several invalid fields).
	 *
	 * @param string      $code          Code
	 * @param string      $message       Message
	 * @param string|null $field         Field
	 * @param string|null $dolibarrError Dolibarr key
	 * @return self
	 */
	public function addError($code, $message, $field = null, $dolibarrError = null)
	{
		$this->errorList[] = $this->buildError($code, $message, $field, $dolibarrError);
		return $this;
	}

	/**
	 * @return array[] Errors for the envelope
	 */
	public function toErrors()
	{
		return $this->errorList;
	}

	/**
	 * @return array First error
	 */
	public function toArray()
	{
		return $this->errorList[0];
	}

	/**
	 * Build the exception from the error state of a Dolibarr object after a failed create/update/delete.
	 * Messages are translated without HTML (transnoentitiesnoconv); keys are classified by pattern.
	 *
	 * @param CommonObject $object     Object
	 * @param Translate    $langs      Translator
	 * @param int          $resultCode Value returned by the Dolibarr method (<= 0)
	 * @param string|null  $fieldHint  Field to attach when the key gives no clue
	 * @return DoliNovaException
	 */
	public static function fromDolibarr($object, $langs, $resultCode = -1, $fieldHint = null)
	{
		$keys = array();
		if (!empty($object->errors) && is_array($object->errors)) {
			foreach ($object->errors as $err) {
				if (is_string($err) && $err !== '') {
					$keys[] = $err;
				}
			}
		}
		if (empty($keys) && !empty($object->error) && is_string($object->error)) {
			foreach (explode(',', $object->error) as $err) {
				$err = trim($err);
				if ($err !== '') {
					$keys[] = $err;
				}
			}
		}
		$keys = array_values(array_unique($keys));
		if (empty($keys)) {
			// Returned codes of Societe::create/update when no message was set
			if ($resultCode === -3) {
				$keys[] = 'ErrorCustomerCodeAlreadyUsed';
			} elseif ($resultCode === -4) {
				$keys[] = 'ErrorSupplierCodeAlreadyUsed';
			} elseif ($resultCode === 0) {
				$keys[] = 'ErrorRecordHasChildren';
			}
		}
		if (empty($keys)) {
			return new DoliNovaException('DOLIBARR_ERROR', $langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'), $fieldHint);
		}

		$exception = null;
		foreach ($keys as $key) {
			list($code, $field) = self::classify($key);
			if ($field === null) {
				$field = $fieldHint;
			}
			$message = $langs->transnoentitiesnoconv($key);
			if ($exception === null) {
				$exception = new DoliNovaException($code, $message, $field, $key);
			} else {
				$exception->addError($code, $message, $field, $key);
			}
		}
		return $exception;
	}

	/**
	 * Contract code and field from a Dolibarr message key.
	 *
	 * @param string $key Dolibarr key (ex: ErrorBadEMailSyntax)
	 * @return array      array(code, field|null)
	 */
	protected static function classify($key)
	{
		if (preg_match('/CustomerCode.*(AlreadyUsed|Exist)/i', $key)) {
			return array('DUPLICATE', 'code_client');
		}
		if (preg_match('/SupplierCode.*(AlreadyUsed|Exist)/i', $key)) {
			return array('DUPLICATE', 'code_fournisseur');
		}
		if (preg_match('/AlreadyExist|AlreadyUsed|Duplicate/i', $key)) {
			return array('DUPLICATE', null);
		}
		if (preg_match('/ObjectUsed|CannotBeDeleted|HasChildren|CantDelete|ErrorRecordIsUsed/i', $key)) {
			return array('STATUS_FORBIDS', null);
		}
		if (preg_match('/NotEnoughPermission|Forbidden|PermissionDenied/i', $key)) {
			return array('FORBIDDEN', null);
		}
		if (preg_match('/RecordNotFound|NotFound/i', $key)) {
			return array('NOT_FOUND', null);
		}
		if (preg_match('/BadEMailSyntax|BadEmail/i', $key)) {
			return array('VALIDATION_FAILED', 'email');
		}
		if (preg_match('/BadUrl/i', $key)) {
			return array('VALIDATION_FAILED', 'url');
		}
		if (preg_match('/ThirdPartyName|ErrorFieldRequired.*(Name|Nom)/i', $key)) {
			return array('VALIDATION_FAILED', 'nom');
		}
		if (strpos($key, 'Error') === 0) {
			return array('VALIDATION_FAILED', null);
		}
		return array('DOLIBARR_ERROR', null);
	}
}
