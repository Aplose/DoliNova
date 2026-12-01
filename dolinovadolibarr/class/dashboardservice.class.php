<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/dashboardservice.class.php
 * \ingroup    dolinova
 * \brief      Configurable home dashboard: KPIs + Chart.js series for the current entity.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
dol_include_once('/dolinova/class/doliNovaException.class.php');
dol_include_once('/dolinova/class/objectservice.class.php');

/**
 * Dashboard stats builder.
 */
class DoliNovaDashboardService
{
	/** @var array<string,array{label:string,icon:string,route:?string}> */
	public static $kpiDefs = array(
		'tiers_total' => array('label' => 'DoliNovaDashKpiTiersTotal', 'icon' => 'groups', 'route' => '/societe'),
		'tiers_customers' => array('label' => 'DoliNovaDashKpiTiersCustomers', 'icon' => 'handshake', 'route' => '/societe'),
		'tiers_prospects' => array('label' => 'DoliNovaDashKpiTiersProspects', 'icon' => 'travel_explore', 'route' => '/societe'),
		'tiers_suppliers' => array('label' => 'DoliNovaDashKpiTiersSuppliers', 'icon' => 'local_shipping', 'route' => '/societe'),
		'contacts_total' => array('label' => 'DoliNovaDashKpiContactsTotal', 'icon' => 'person', 'route' => '/contact'),
		'contacts_orphan' => array('label' => 'DoliNovaDashKpiContactsOrphan', 'icon' => 'person_off', 'route' => '/contact'),
		'invoices_unpaid' => array('label' => 'DoliNovaDashKpiInvoicesUnpaid', 'icon' => 'receipt_long', 'route' => '/facture'),
		'turnover_month' => array('label' => 'DoliNovaDashKpiTurnoverMonth', 'icon' => 'payments', 'route' => '/facture'),
		'tickets_open' => array('label' => 'DoliNovaDashKpiTicketsOpen', 'icon' => 'confirmation_number', 'route' => '/ticket'),
		'projects_open' => array('label' => 'DoliNovaDashKpiProjectsOpen', 'icon' => 'account_tree', 'route' => '/project'),
	);

	/** @var array<string,array{label:string,type:string}> */
	public static $chartDefs = array(
		'tiers_by_type' => array('label' => 'DoliNovaDashChartTiersByType', 'type' => 'doughnut'),
		'tiers_monthly' => array('label' => 'DoliNovaDashChartTiersMonthly', 'type' => 'line'),
		'contacts_monthly' => array('label' => 'DoliNovaDashChartContactsMonthly', 'type' => 'bar'),
		'turnover_monthly' => array('label' => 'DoliNovaDashChartTurnoverMonthly', 'type' => 'bar'),
	);

	/** @var DoliDB */
	protected $db;
	/** @var User */
	protected $user;
	/** @var Translate */
	protected $langs;

	public function __construct($db, $user, $langs)
	{
		$this->db = $db;
		$this->user = $user;
		$this->langs = $langs;
		$this->langs->loadLangs(array('companies', 'dolinova@dolinova'));
	}

	/**
	 * Default / stored widget configuration for the current entity.
	 *
	 * @return array{kpis:string[],charts:string[]}
	 */
	public function getConfig()
	{
		$raw = getDolGlobalString('DOLINOVA_DASHBOARD_CONFIG', '');
		$decoded = $raw !== '' ? json_decode($raw, true) : null;
		if (!is_array($decoded)) {
			$decoded = array();
		}
		$kpis = isset($decoded['kpis']) && is_array($decoded['kpis']) ? $decoded['kpis'] : array_keys(self::$kpiDefs);
		$charts = isset($decoded['charts']) && is_array($decoded['charts']) ? $decoded['charts'] : array_keys(self::$chartDefs);
		$kpis = array_values(array_filter($kpis, function ($id) {
			return isset(self::$kpiDefs[$id]);
		}));
		$charts = array_values(array_filter($charts, function ($id) {
			return isset(self::$chartDefs[$id]);
		}));
		if (empty($kpis)) {
			$kpis = array_keys(self::$kpiDefs);
		}
		return array('kpis' => $kpis, 'charts' => $charts);
	}

	/**
	 * @param array $config
	 * @return array{kpis:string[],charts:string[]}
	 * @throws DoliNovaException
	 */
	public function saveConfig(array $config)
	{
		global $conf;

		dol_include_once('/dolinova/lib/dolinova.lib.php');
		if (!dolinova_is_any_admin($this->user)) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$kpis = isset($config['kpis']) && is_array($config['kpis']) ? $config['kpis'] : array();
		$charts = isset($config['charts']) && is_array($config['charts']) ? $config['charts'] : array();
		$kpis = array_values(array_unique(array_filter($kpis, function ($id) {
			return is_string($id) && isset(self::$kpiDefs[$id]);
		})));
		$charts = array_values(array_unique(array_filter($charts, function ($id) {
			return is_string($id) && isset(self::$chartDefs[$id]);
		})));
		$payload = json_encode(array('kpis' => $kpis, 'charts' => $charts));
		dolibarr_set_const($this->db, 'DOLINOVA_DASHBOARD_CONFIG', $payload, 'chaine', 0, '', $conf->entity);
		return array('kpis' => $kpis, 'charts' => $charts);
	}

	/**
	 * Full dashboard payload for the home screen.
	 *
	 * @return array
	 */
	public function build()
	{
		$config = $this->getConfig();
		$svc = new DoliNovaObjectService($this->db, $this->user, $this->langs);

		$kpis = array();
		foreach ($config['kpis'] as $id) {
			$def = self::$kpiDefs[$id];
			$kpis[] = array(
				'id' => $id,
				'label' => $this->langs->transnoentitiesnoconv($def['label']),
				'icon' => $def['icon'],
				'route' => $def['route'],
				'value' => $this->kpiValue($id, $svc),
			);
		}

		$charts = array();
		foreach ($config['charts'] as $id) {
			$def = self::$chartDefs[$id];
			$charts[] = array(
				'id' => $id,
				'label' => $this->langs->transnoentitiesnoconv($def['label']),
				'type' => $def['type'],
				'data' => $this->chartData($id, $svc),
			);
		}

		$catalog = array(
			'kpis' => array(),
			'charts' => array(),
		);
		foreach (self::$kpiDefs as $id => $def) {
			$catalog['kpis'][] = array('id' => $id, 'label' => $this->langs->transnoentitiesnoconv($def['label']), 'icon' => $def['icon']);
		}
		foreach (self::$chartDefs as $id => $def) {
			$catalog['charts'][] = array('id' => $id, 'label' => $this->langs->transnoentitiesnoconv($def['label']), 'type' => $def['type']);
		}

		return array(
			'config' => $config,
			'catalog' => $catalog,
			'kpis' => $kpis,
			'charts' => $charts,
		);
	}

	/**
	 * @param string                 $id
	 * @param DoliNovaObjectService  $svc
	 * @return int|float
	 */
	protected function kpiValue($id, $svc)
	{
		switch ($id) {
			case 'tiers_total':
				return $this->countSociete($svc, '');
			case 'tiers_customers':
				return $this->countSociete($svc, ' AND s.client IN (1,3)');
			case 'tiers_prospects':
				return $this->countSociete($svc, ' AND s.client IN (2,3)');
			case 'tiers_suppliers':
				return $this->countSociete($svc, ' AND s.fournisseur = 1');
			case 'contacts_total':
				return $this->countContact($svc, '');
			case 'contacts_orphan':
				return $this->countContact($svc, ' AND s.fk_soc IS NULL');
			case 'invoices_unpaid':
				return $this->countUnpaidInvoices($svc);
			case 'turnover_month':
				return $this->sumTurnoverMonth($svc);
			case 'tickets_open':
				return $this->countOpenTickets($svc);
			case 'projects_open':
				return $this->countOpenProjects($svc);
			default:
				return 0;
		}
	}

	/**
	 * @param string                $id
	 * @param DoliNovaObjectService $svc
	 * @return array{labels:string[],datasets:array}
	 */
	protected function chartData($id, $svc)
	{
		switch ($id) {
			case 'tiers_by_type':
				return $this->chartTiersByType($svc);
			case 'tiers_monthly':
				return $this->chartMonthly($svc, 'societe', 'datec');
			case 'contacts_monthly':
				return $this->chartMonthly($svc, 'contact', 'datec');
			case 'turnover_monthly':
				return $this->chartTurnoverMonthly($svc);
			default:
				return array('labels' => array(), 'datasets' => array());
		}
	}

	/**
	 * @param DoliNovaObjectService $svc Service
	 * @return int
	 */
	protected function countUnpaidInvoices($svc)
	{
		$descriptor = $svc->descriptors->load('facture');
		if ($descriptor === null || !$svc->descriptors->isExposed($descriptor)) {
			return 0;
		}
		$table = $svc->tableOf($descriptor);
		$sql = "SELECT COUNT(*) as nb FROM ".$this->db->prefix().$table." as s WHERE 1=1".$svc->visibilityWhere($descriptor, 's');
		$sql .= " AND s.fk_statut = 1 AND s.paye = 0";
		$res = $this->db->query($sql);
		if ($res && ($obj = $this->db->fetch_object($res))) {
			return (int) $obj->nb;
		}
		return 0;
	}

	/**
	 * @param DoliNovaObjectService $svc Service
	 * @return int
	 */
	protected function countOpenTickets($svc)
	{
		$descriptor = $svc->descriptors->load('ticket');
		if ($descriptor === null || !$svc->descriptors->isExposed($descriptor)) {
			return 0;
		}
		$table = $svc->tableOf($descriptor);
		$sql = "SELECT COUNT(*) as nb FROM ".$this->db->prefix().$table." as s WHERE 1=1".$svc->visibilityWhere($descriptor, 's');
		$sql .= " AND s.fk_statut NOT IN (8,9)"; // not closed / deleted
		$res = $this->db->query($sql);
		if ($res && ($obj = $this->db->fetch_object($res))) {
			return (int) $obj->nb;
		}
		return 0;
	}

	/**
	 * @param DoliNovaObjectService $svc Service
	 * @return int
	 */
	protected function countOpenProjects($svc)
	{
		$descriptor = $svc->descriptors->load('project');
		if ($descriptor === null || !$svc->descriptors->isExposed($descriptor)) {
			return 0;
		}
		$table = $svc->tableOf($descriptor);
		$sql = "SELECT COUNT(*) as nb FROM ".$this->db->prefix().$table." as s WHERE 1=1".$svc->visibilityWhere($descriptor, 's');
		$sql .= " AND s.fk_statut = 1";
		$res = $this->db->query($sql);
		if ($res && ($obj = $this->db->fetch_object($res))) {
			return (int) $obj->nb;
		}
		return 0;
	}

	/**
	 * @param DoliNovaObjectService $svc Service
	 * @return float
	 */
	protected function sumTurnoverMonth($svc)
	{
		$descriptor = $svc->descriptors->load('facture');
		if ($descriptor === null || !$svc->descriptors->isExposed($descriptor)) {
			return 0;
		}
		$table = $svc->tableOf($descriptor);
		$start = dol_mktime(0, 0, 0, (int) date('n'), 1, (int) date('Y'));
		$sql = "SELECT SUM(s.total_ht) as amount FROM ".$this->db->prefix().$table." as s WHERE 1=1".$svc->visibilityWhere($descriptor, 's');
		$sql .= " AND s.fk_statut > 0 AND s.datef >= '".$this->db->idate($start)."'";
		$res = $this->db->query($sql);
		if ($res && ($obj = $this->db->fetch_object($res))) {
			return (float) $obj->amount;
		}
		return 0.0;
	}

	/**
	 * @param DoliNovaObjectService $svc Service
	 * @return array
	 */
	protected function chartTurnoverMonthly($svc)
	{
		$labels = array();
		$values = array();
		$descriptor = $svc->descriptors->load('facture');
		for ($i = 11; $i >= 0; $i--) {
			$ts = dol_time_plus_duree(dol_now(), -$i, 'm');
			$labels[] = dol_print_date($ts, '%m/%Y');
			$values[] = 0.0;
		}
		if ($descriptor === null || !$svc->descriptors->isExposed($descriptor)) {
			return array(
				'labels' => $labels,
				'datasets' => array(array('label' => $this->langs->transnoentitiesnoconv('AmountHT'), 'data' => $values)),
			);
		}
		$table = $svc->tableOf($descriptor);
		$start = dol_time_plus_duree(dol_mktime(0, 0, 0, (int) date('n'), 1, (int) date('Y')), -11, 'm');
		$sql = "SELECT DATE_FORMAT(s.datef, '%Y-%m') as ym, SUM(s.total_ht) as amount";
		$sql .= " FROM ".$this->db->prefix().$table." as s WHERE 1=1".$svc->visibilityWhere($descriptor, 's');
		$sql .= " AND s.fk_statut > 0 AND s.datef >= '".$this->db->idate($start)."'";
		$sql .= " GROUP BY ym ORDER BY ym ASC";
		$res = $this->db->query($sql);
		$map = array();
		if ($res) {
			while ($obj = $this->db->fetch_object($res)) {
				$map[$obj->ym] = (float) $obj->amount;
			}
		}
		for ($i = 11; $i >= 0; $i--) {
			$ts = dol_time_plus_duree(dol_now(), -$i, 'm');
			$key = dol_print_date($ts, '%Y-%m');
			$values[11 - $i] = isset($map[$key]) ? $map[$key] : 0.0;
		}
		return array(
			'labels' => $labels,
			'datasets' => array(array('label' => $this->langs->transnoentitiesnoconv('AmountHT'), 'data' => $values)),
		);
	}

	/**
	 * @param DoliNovaObjectService $svc
	 * @param string                $extraWhere
	 * @return int
	 */
	protected function countSociete($svc, $extraWhere)
	{
		$descriptor = $svc->descriptors->load('societe');
		if ($descriptor === null || !$svc->descriptors->isExposed($descriptor)) {
			return 0;
		}
		$table = $svc->tableOf($descriptor);
		$sql = "SELECT COUNT(*) as nb FROM ".$this->db->prefix().$table." as s WHERE 1=1".$svc->visibilityWhere($descriptor, 's').$extraWhere;
		$res = $this->db->query($sql);
		if ($res && ($obj = $this->db->fetch_object($res))) {
			return (int) $obj->nb;
		}
		return 0;
	}

	/**
	 * @param DoliNovaObjectService $svc
	 * @param string                $extraWhere
	 * @return int
	 */
	protected function countContact($svc, $extraWhere)
	{
		$descriptor = $svc->descriptors->load('contact');
		if ($descriptor === null || !$svc->descriptors->isExposed($descriptor)) {
			return 0;
		}
		$table = $svc->tableOf($descriptor);
		$sql = "SELECT COUNT(*) as nb FROM ".$this->db->prefix().$table." as s WHERE 1=1".$svc->visibilityWhere($descriptor, 's').$extraWhere;
		$res = $this->db->query($sql);
		if ($res && ($obj = $this->db->fetch_object($res))) {
			return (int) $obj->nb;
		}
		return 0;
	}

	/**
	 * @param DoliNovaObjectService $svc
	 * @return array
	 */
	protected function chartTiersByType($svc)
	{
		$labels = array(
			$this->langs->transnoentitiesnoconv('NorProspectNorCustomer'),
			$this->langs->transnoentitiesnoconv('Customer'),
			$this->langs->transnoentitiesnoconv('Prospect'),
			$this->langs->transnoentitiesnoconv('ProspectCustomer'),
		);
		$values = array(0, 0, 0, 0);
		$descriptor = $svc->descriptors->load('societe');
		if ($descriptor !== null && $svc->descriptors->isExposed($descriptor)) {
			$table = $svc->tableOf($descriptor);
			$sql = "SELECT s.client, COUNT(*) as nb FROM ".$this->db->prefix().$table." as s WHERE 1=1".$svc->visibilityWhere($descriptor, 's');
			$sql .= " GROUP BY s.client";
			$res = $this->db->query($sql);
			if ($res) {
				while ($obj = $this->db->fetch_object($res)) {
					$idx = (int) $obj->client;
					if ($idx >= 0 && $idx <= 3) {
						$values[$idx] = (int) $obj->nb;
					}
				}
			}
		}
		return array(
			'labels' => $labels,
			'datasets' => array(
				array(
					'label' => $this->langs->transnoentitiesnoconv('ThirdParties'),
					'data' => $values,
					'backgroundColor' => array('#90a4ae', '#6a1b9a', '#ef6c00', '#1976d2'),
				),
			),
		);
	}

	/**
	 * Last 12 months creation counts.
	 *
	 * @param DoliNovaObjectService $svc
	 * @param string                $element
	 * @param string                $dateCol
	 * @return array
	 */
	protected function chartMonthly($svc, $element, $dateCol)
	{
		$labels = array();
		$values = array();
		$now = dol_now();
		for ($i = 11; $i >= 0; $i--) {
			$ts = dol_time_plus_duree($now, -$i, 'm');
			$labels[] = dol_print_date($ts, '%Y-%m');
			$values[] = 0;
		}
		$descriptor = $svc->descriptors->load($element);
		if ($descriptor === null || !$svc->descriptors->isExposed($descriptor)) {
			return array(
				'labels' => $labels,
				'datasets' => array(array('label' => $element, 'data' => $values, 'borderColor' => '#1976d2', 'backgroundColor' => 'rgba(25,118,210,0.15)', 'fill' => true, 'tension' => 0.25)),
			);
		}
		$table = $svc->tableOf($descriptor);
		$col = $svc->safeColumn($dateCol);
		$from = dol_print_date(dol_time_plus_duree($now, -11, 'm'), '%Y-%m-01');
		$sql = "SELECT DATE_FORMAT(s.".$col.", '%Y-%m') as ym, COUNT(*) as nb";
		$sql .= " FROM ".$this->db->prefix().$table." as s WHERE 1=1".$svc->visibilityWhere($descriptor, 's');
		$sql .= " AND s.".$col." IS NOT NULL AND s.".$col." >= '".$this->db->escape($from)."'";
		$sql .= " GROUP BY ym ORDER BY ym";
		$res = $this->db->query($sql);
		$map = array();
		if ($res) {
			while ($obj = $this->db->fetch_object($res)) {
				$map[(string) $obj->ym] = (int) $obj->nb;
			}
		}
		foreach ($labels as $i => $ym) {
			$values[$i] = isset($map[$ym]) ? $map[$ym] : 0;
		}
		$color = ($element === 'contact') ? '#00897b' : '#1976d2';
		return array(
			'labels' => $labels,
			'datasets' => array(
				array(
					'label' => $this->langs->transnoentitiesnoconv($element === 'contact' ? 'ContactsAddresses' : 'ThirdParties'),
					'data' => $values,
					'borderColor' => $color,
					'backgroundColor' => ($element === 'contact') ? 'rgba(0,137,123,0.2)' : 'rgba(25,118,210,0.15)',
					'fill' => true,
					'tension' => 0.25,
				),
			),
		);
	}
}
