<?php
/* Copyright (C) 2022 SuperAdmin <maxime@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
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
 * \file    usernavhistory/class/actions_usernavhistory.class.php
 * \ingroup usernavhistory
 * \brief   Example hook overload.
 *
 * Put detailed description here.
 */

require_once __DIR__ . '/../backport/v19/core/class/commonhookactions.class.php';

/**
 * Class ActionsUserNavHistory
 */
class ActionsUserNavHistory  extends \userNavHistory\RetroCompatCommonHookActions
{
	/**
	 * @var DoliDB Database handler.
	 */
	public $db;

	/**
	 * @var string Error code (or message)
	 */
	public $error = '';

	/**
	 * @var array Errors
	 */
	public $errors = array();


	/**
	 * @var array Hook results. Propagated to $this->results for later reuse
	 */
	public $results = array();

	/**
	 * @var string String displayed by executeHook() immediately after return
	 */
	public $resprints;

	/**
	 * @var CommonObject|null Object of the current page, given by the hook doActions
	 */
	private static $pageObject = null;

	/**
	 * @var array|null Last tabs prepared by the page: array('object' => CommonObject, 'head' => array)
	 */
	private static $tabs = null;

	/**
	 * @var bool True once the visit of the current page is recorded
	 */
	private static $recorded = false;

	/**
	 * @var bool True once the bar is printed. A page refused after its header prints a second header (accessforbidden)
	 */
	private static $printed = false;


	/**
	 * Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}


	/**
	 * Execute action
	 *
	 * @param	array			$parameters		Array of parameters
	 * @param	CommonObject    $object         The object to process (an invoice if you are in invoice module, a propale in propale's module, etc...)
	 * @param	string			$action      	'add', 'update', 'view'
	 * @return	int         					<0 if KO,
	 *                           				=0 if OK but we want to process standard actions too,
	 *                            				>0 if OK and we want to replace standard actions.
	 */
	public function getNomUrl($parameters, &$object, &$action)
	{
		global $db, $langs, $conf, $user;

		$this->resprints = '';
		return 0;
	}



	/**
	 * Print the history bar on top of the main area
	 *
	 * @param	array			$parameters		Array of parameters
	 * @param	CommonObject	$object			The object to process
	 * @param	string			$action			Current action
	 * @param	HookManager		$hookmanager	Hook manager
	 * @return	int								Always 0: the bar is added, it never replaces the output of other modules
	 */
	public function printMainArea($parameters, &$object, &$action, $hookmanager)
	{
		global $user, $langs;

		$this->resprints = '';

		if (self::$printed) {
			return 0;
		}
		self::$printed = true;

		dol_include_once('/usernavhistory/class/usernavhistoryvisit.class.php');

		if (!UserNavHistory::isAvailableOnPage()) {
			return 0;
		}

		$langs->loadLangs(array('main', 'usernavhistory@usernavhistory'));

		if (!UserNavHistoryVisit::isReady()) {
			// Files updated but module not activated again: the table is missing. Only an administrator can do something
			if (!empty($user->admin)) {
				$this->resprints = info_admin($langs->trans('UserNavHistoryActivateAgain'));
			}
			return 0;
		}

		$maxElements = (int) getDolGlobalString('USERNAVHISTORY_MAX_ELEMENT_NUMBER');
		if ($maxElements <= 0) {
			return 0;
		}

		$visits = new UserNavHistoryVisit($this->db);
		$lines = $visits->fetchLastObjects($user, $maxElements);
		if (!is_array($lines)) {
			dol_syslog(__METHOD__.' '.$visits->error, LOG_WARNING);
			return 0;
		}

		// The most recent is on the right of the bar
		$lines = array_reverse($lines, true);

		// The visit of the current page is recorded later, once its tab is known: put its object last now
		$currentKey = '';
		$pageObject = $this->getPageObject();
		if ($pageObject !== null) {
			$key = UserNavHistory::getObjectElementType($pageObject).'_'.((int) $pageObject->id);
			$tabs = isset($lines[$key]) ? $lines[$key]['tabs'] : array();
			$data = isset($lines[$key]) || self::$pageObject !== null ? UserNavHistoryVisit::getObjectData($pageObject) : null;
			if ($data !== null) {
				$currentKey = $key;
				$mainmenu = isset($lines[$key]) ? $lines[$key]['mainmenu'] : '';
				unset($lines[$key]);
				$lines[$key] = $data + array('mainmenu' => $mainmenu, 'date' => dol_now(), 'tabs' => $tabs);
				$lines = array_slice($lines, -$maxElements, null, true);
			}
		}

		// Nothing to show: no empty bar
		if (!empty($lines)) {
			dol_include_once('/usernavhistory/class/usernavhistoryview.class.php');
			$view = new UserNavHistoryView();
			$this->resprints = $view->getBarHtml($lines, $currentKey);
		}

		return 0;
	}

	/**
	 * Return the object of the current page
	 *
	 * @return CommonObject|null
	 */
	private function getPageObject()
	{
		global $object;

		if (self::$pageObject !== null) {
			return self::$pageObject;
		}
		// Many tabs (notes, statistics...) do not have the hook context of the cards
		if ($object instanceof CommonObject && !empty($object->element) && (int) $object->id > 0 && !preg_match('/(list|index)\.php$/', $_SERVER['PHP_SELF'])) {
			return $object;
		}

		return null;
	}

	/**
	 * Keep the object of the page. The visit is recorded when the page is shown, not when an action redirects to another page.
	 *
	 * @param	array			$parameters		Array of parameters
	 * @param	CommonObject	$object			The object to process
	 * @param	string			$action			Current action
	 * @param	HookManager		$hookmanager	Hook manager
	 * @return	int								Always 0: an error of the history must never block the action of the page
	 */
	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		$contexts = explode(':', $parameters['context']);
		if (in_array('globalcard', $contexts) && $object instanceof CommonObject && !empty($object->element) && (int) $object->id > 0) {
			self::$pageObject = $object;
		}

		return 0;
	}

	/**
	 * Keep the tabs prepared by the page. Called several times by the page, the last call has all the tabs.
	 *
	 * @param	array			$parameters		Array of parameters: 'object', 'head'
	 * @param	CommonObject	$object			The object to process
	 * @param	string			$action			Current action
	 * @param	HookManager		$hookmanager	Hook manager
	 * @return	int								Always 0
	 */
	public function completeTabsHead(&$parameters, &$object, &$action, $hookmanager)
	{
		if (isset($parameters['object']) && $parameters['object'] instanceof CommonObject && is_array($parameters['head'])) {
			self::$tabs = array('object' => $parameters['object'], 'head' => $parameters['head']);
		}

		return 0;
	}

	/**
	 * Record the visit when the tabs are shown: the active tab is known
	 *
	 * @param	array			$parameters		Array of parameters: 'tabname'
	 * @param	CommonObject	$object			The object to process
	 * @param	string			$action			Current action
	 * @param	HookManager		$hookmanager	Hook manager
	 * @return	int								Always 0
	 */
	public function printTabsHead($parameters, &$object, &$action, $hookmanager)
	{
		if (self::$recorded || self::$tabs === null || empty($parameters['tabname'])) {
			return 0;
		}

		// A page may show the tabs of a parent first (project of a task): wait for the ones of its own object
		$tabsObject = self::$tabs['object'];
		dol_include_once('/usernavhistory/class/usernavhistoryvisit.class.php');
		$pageObject = $this->getPageObject();
		if ($pageObject !== null && ($pageObject->element != $tabsObject->element || $pageObject->id != $tabsObject->id)) {
			return 0;
		}

		foreach (self::$tabs['head'] as $tab) {
			if (isset($tab[0], $tab[1], $tab[2]) && (string) $tab[2] === (string) $parameters['tabname']) {
				// Label without its counter
				$label = preg_replace('#<span[^>]*class="[^"]*badge[^"]*"[^>]*>.*?</span>#s', '', $tab[1]);
				$label = trim(html_entity_decode(strip_tags($label), ENT_QUOTES, 'UTF-8'));
				$url = UserNavHistoryVisit::shortenUrl(html_entity_decode($tab[0], ENT_QUOTES, 'UTF-8'));
				if ($label !== '' && $url !== '') {
					$this->recordVisit($tabsObject, (string) $tab[2], $label, $url);
				}
				break;
			}
		}

		return 0;
	}

	/**
	 * Record the visit at the end of the page if it was not done with the tabs
	 *
	 * @param	array			$parameters		Array of parameters
	 * @param	CommonObject	$object			The object to process
	 * @param	string			$action			Current action
	 * @param	HookManager		$hookmanager	Hook manager
	 * @return	int								Always 0
	 */
	public function printCommonFooter($parameters, &$object, &$action, $hookmanager)
	{
		if (!self::$recorded && self::$pageObject !== null) {
			$this->recordVisit(self::$pageObject);
		}

		return 0;
	}

	/**
	 * Record the visit of the current page
	 *
	 * @param	CommonObject	$object		Object of the page
	 * @param	string			$tab		Code of the tab
	 * @param	string			$tabLabel	Label of the tab
	 * @param	string			$tabUrl		URL of the tab
	 * @return	void
	 */
	private function recordVisit($object, $tab = '', $tabLabel = '', $tabUrl = '')
	{
		global $user;

		self::$recorded = true;

		dol_include_once('/usernavhistory/class/usernavhistoryvisit.class.php');
		if (!UserNavHistory::isAvailableOnPage() || !UserNavHistoryVisit::isReady()) {
			return;
		}

		$data = UserNavHistoryVisit::getObjectData($object);
		if ($data === null) {
			return;
		}

		$visits = new UserNavHistoryVisit($this->db);
		if ($visits->record((int) $user->id, $data, $tab, $tabLabel, $tabUrl) < 0) {
			dol_syslog(__METHOD__.' '.$visits->error, LOG_WARNING);
			return;
		}
		$visits->purgeOncePerDay();
	}
}
