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
			$this->resprints = $this->getBarHtml($lines, $currentKey);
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
	 * Return the HTML link to a visited page
	 *
	 * @param	array	$line		Line of UserNavHistoryVisit::fetchLastObjects(), or one of its tabs
	 * @param	string	$html		HTML content of the link
	 * @param	bool	$tooltip	True to add the tooltip of the object
	 * @return	string				HTML
	 */
	private function getLink($line, $html, $tooltip = false)
	{
		global $conf;

		$url = DOL_URL_ROOT.$line['url'];
		if (!empty($line['mainmenu']) && strpos($url, 'mainmenu=') === false) {
			$url .= (strpos($url, '?') !== false ? '&' : '?').'mainmenu='.urlencode($line['mainmenu']);
		}

		$attributes = '';
		if ($tooltip) {
			if (getDolGlobalInt('MAIN_ENABLE_AJAX_TOOLTIP') && empty($conf->dol_no_mouse_hover) && UserNavHistory::isLoadableByCore($line['element_type'])) {
				$params = array('id' => (int) $line['element_id'], 'objecttype' => $line['element_type']);
				$attributes = ' class="classforajaxtooltip" title="tocomplete" data-params="'.dol_escape_htmltag(json_encode($params)).'"';
			} else {
				$attributes = ' title="'.dol_escape_htmltag($line['label']).'"';
			}
		}

		return '<a href="'.dol_escape_htmltag($url).'"'.$attributes.'>'.$html.'</a>';
	}

	/**
	 * Return the HTML of the bar and of its panel
	 *
	 * @param	array	$lines			Lines of UserNavHistoryVisit::fetchLastObjects(), in chronological order
	 * @param	string	$currentKey		Key of the line of the current page, empty if none
	 * @return	string					HTML
	 */
	private function getBarHtml($lines, $currentKey)
	{
		global $langs;

		$title = dol_escape_htmltag($langs->trans('UserNavHistoryTitle'));

		$out = '<nav class="usernavhistory" aria-label="'.$title.'">';
		$out .= '<button type="button" class="usernavhistory__toggle" aria-expanded="false" aria-controls="usernavhistory-panel"';
		$out .= ' title="'.dol_escape_htmltag($langs->trans('UserNavHistoryOpen')).'" aria-label="'.dol_escape_htmltag($langs->trans('UserNavHistoryOpen')).'">';
		$out .= '<span class="fas fa-history" aria-hidden="true"></span>';
		$out .= '<span class="usernavhistory__more" hidden></span>';
		$out .= '<span class="fas fa-caret-down" aria-hidden="true"></span>';
		$out .= '</button>';

		$menus = ''; // Out of the list: the list cuts what goes over its edges
		$out .= '<ol class="usernavhistory__list">';
		foreach ($lines as $key => $line) {
			$out .= '<li class="usernavhistory__item"'.($key === $currentKey ? ' aria-current="page"' : '').'>';
			$out .= '<span class="usernavhistory__label">'.$this->getLink($line, $this->getLabelHtml($line), true).'</span>';
			if (count($line['tabs']) > 1) {
				$menuid = 'usernavhistory-tabs-'.dol_escape_htmltag(preg_replace('/[^a-z0-9_]/i', '_', $key));
				$menulabel = dol_escape_htmltag($langs->transnoentitiesnoconv('UserNavHistoryTabsOf', $line['label']));
				$out .= '<button type="button" class="usernavhistory__tabstoggle" aria-expanded="false" aria-controls="'.$menuid.'" aria-label="'.$menulabel.'">';
				$out .= '<span class="fas fa-caret-down" aria-hidden="true"></span></button>';
				$menus .= '<div id="'.$menuid.'" class="usernavhistory__tabs" role="group" aria-label="'.$menulabel.'" hidden><ul>';
				foreach ($line['tabs'] as $tab) {
					$menus .= '<li>'.$this->getLink($tab, dol_escape_htmltag($tab['tab_label']));
					$menus .= '<span class="usernavhistory__time">'.$this->getDateHtml($tab['date']).'</span></li>';
				}
				$menus .= '</ul></div>';
			}
			$out .= '</li>';
		}
		$out .= '</ol>'.$menus;

		$out .= $this->getPanelHtml($lines, $currentKey, $title);
		$out .= '</nav>';

		// Loaded right after the bar and without defer, to hide the oldest elements before the first display
		$jsfile = '/usernavhistory/js/usernavhistory.js';
		$out .= '<script src="'.dol_escape_htmltag(dol_buildpath($jsfile, 1)).'?v='.((int) @filemtime(dol_buildpath($jsfile, 0))).'"></script>';

		return $out;
	}

	/**
	 * Return the picto and the name of an object
	 *
	 * @param	array	$line	Line of UserNavHistoryVisit::fetchLastObjects()
	 * @return	string			HTML
	 */
	private function getLabelHtml($line)
	{
		return img_picto('', $line['picto'], 'class="paddingright"').dol_escape_htmltag($line['label']);
	}

	/**
	 * Return the time of a visit, with its day if it is not today
	 *
	 * @param	int		$date	Timestamp
	 * @return	string			HTML
	 */
	private function getDateHtml($date)
	{
		$isToday = dol_print_date($date, '%Y%m%d', 'tzuserrel') === dol_print_date(dol_now(), '%Y%m%d', 'tzuserrel');

		return dol_print_date($date, $isToday ? 'hour' : 'dayhour', 'tzuserrel');
	}

	/**
	 * Return the HTML of the panel: most recent element first, grouped by day
	 *
	 * @param	array	$lines			Lines in chronological order
	 * @param	string	$currentKey		Key of the line of the current page, empty if none
	 * @param	string	$title			Title of the panel, already escaped
	 * @return	string					HTML
	 */
	private function getPanelHtml($lines, $currentKey, $title)
	{
		global $langs;

		$now = dol_now();
		$today = dol_print_date($now, '%Y%m%d', 'tzuserrel');
		$yesterday = dol_print_date($now - 86400, '%Y%m%d', 'tzuserrel');

		$out = '<div id="usernavhistory-panel" class="usernavhistory__panel" role="dialog" aria-label="'.$title.'" tabindex="-1" hidden>';
		$out .= '<div class="usernavhistory__panelhead"><strong>'.$title.'</strong>';
		$out .= '<button type="button" class="usernavhistory__close" aria-label="'.dol_escape_htmltag($langs->trans('UserNavHistoryClose')).'">';
		$out .= '<span class="fas fa-times" aria-hidden="true"></span></button></div>';

		$previousDay = '';
		foreach (array_reverse($lines, true) as $key => $line) {
			$day = dol_print_date($line['date'], '%Y%m%d', 'tzuserrel');
			if ($day !== $previousDay) {
				if ($previousDay !== '') {
					$out .= '</ul>';
				}
				if ($day === $today) {
					$label = $langs->trans('Today');
				} elseif ($day === $yesterday) {
					$label = $langs->trans('Yesterday');
				} else {
					$label = dol_print_date($line['date'], 'daytext', 'tzuserrel');
				}
				$out .= '<div class="usernavhistory__day">'.dol_escape_htmltag($label).'</div><ul>';
				$previousDay = $day;
			}
			$out .= '<li'.($key === $currentKey ? ' aria-current="page"' : '').'>';
			$out .= '<span class="usernavhistory__time">'.dol_print_date($line['date'], 'hour', 'tzuserrel').'</span>';
			$out .= '<span class="usernavhistory__name">'.$this->getLink($line, $this->getLabelHtml($line)).'</span></li>';
		}
		$out .= '</ul></div>';

		return $out;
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
