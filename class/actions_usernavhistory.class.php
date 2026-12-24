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
	 * @var string Key (type_id) of the element shown by the current page, to mark it in the bar
	 */
	private static $currentElementKey = '';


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

		dol_include_once('/usernavhistory/class/usernavhistory.class.php');

		if (!UserNavHistory::isAvailableOnPage()) {
			return 0;
		}

		$maxElements = (int) getDolGlobalString('USERNAVHISTORY_MAX_ELEMENT_NUMBER');
		if ($maxElements <= 0) {
			return 0;
		}

		$langs->loadLangs(array('main', 'usernavhistory@usernavhistory'));

		// Read the most recent elements, then put them back in chronological order: the most recent is on the right of the bar
		$unh = new UserNavHistory($this->db);
		$records = $unh->fetchAll('DESC', 'date_last_view', $maxElements, 0, array('fk_user' => $user->id));
		if (!is_array($records)) {
			return 0;
		}

		$items = array();
		foreach (array_reverse($records) as $record) {
			// Deleted elements are already excluded by fetchAll(). The rights may have changed since the visit
			if (!UserNavHistory::canUserReadObject($user, $record->object)) {
				continue;
			}
			$link = $this->getElementLink($record);
			if ($link === '') {
				continue;
			}
			$items[] = array(
				'link' => $link,
				'date' => $record->date_last_view,
				'current' => ($record->element_type.'_'.$record->element_id === self::$currentElementKey)
			);
		}

		// Nothing to show: no empty bar
		if (empty($items)) {
			return 0;
		}

		$this->resprints = $this->getBarHtml($items);

		return 0;
	}

	/**
	 * Return the HTML link to an element of the history
	 *
	 * @param	UserNavHistory	$record		History record, with its object loaded
	 * @return	string						HTML link, empty string if there is nothing to show
	 */
	private function getElementLink($record)
	{
		if (!method_exists($record->object, 'getNomUrl')) {
			return dol_escape_htmltag($record->element_type.' : '.$record->element_id);
		}

		if ($record->element_type == 'category') {
			$record->object->color = '#FFFFFF'; // Hack for categories because link color is calculated regarding category color
		}

		$link = (string) $record->object->getNomUrl(1);
		if (trim(strip_tags($link)) === '') {
			return '';
		}

		// Add the main menu to the link, to open the page with the right menu selected
		$regs = array();
		if (preg_match('/<a\s+href="([^"]+)"/', $link, $regs)) {
			$url = $regs[1];
			// Property set on the fly by UserNavHistory::getObjectByElement(), empty for an external module
			$mainmenu = empty($record->object->mainmodule) ? UserNavHistory::getMainMenuFromElement($url) : $record->object->mainmodule;
			if (!empty($mainmenu)) {
				$newurl = $url.(strpos($url, '?') !== false ? '&' : '?').'mainmenu='.urlencode($mainmenu);
				$link = str_replace($regs[0], '<a href="'.$newurl.'"', $link);
			}
		}

		return $link;
	}

	/**
	 * Return the HTML of the bar and of its panel
	 *
	 * @param	array	$items	Elements in chronological order: array of array('link' => string, 'date' => int, 'current' => bool)
	 * @return	string			HTML
	 */
	private function getBarHtml($items)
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

		$out .= '<ol class="usernavhistory__list">';
		foreach ($items as $item) {
			$out .= '<li class="usernavhistory__item"'.($item['current'] ? ' aria-current="page"' : '').'>';
			$out .= '<span class="usernavhistory__label">'.$item['link'].'</span></li>';
		}
		$out .= '</ol>';

		$out .= $this->getPanelHtml($items, $title);
		$out .= '</nav>';

		// Loaded right after the bar and without defer, to hide the oldest elements before the first display
		$jsfile = '/usernavhistory/js/usernavhistory.js';
		$out .= '<script src="'.dol_escape_htmltag(dol_buildpath($jsfile, 1)).'?v='.((int) @filemtime(dol_buildpath($jsfile, 0))).'"></script>';

		return $out;
	}

	/**
	 * Return the HTML of the panel: most recent element first, grouped by day
	 *
	 * @param	array	$items	Elements in chronological order
	 * @param	string	$title	Title of the panel, already escaped
	 * @return	string			HTML
	 */
	private function getPanelHtml($items, $title)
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
		foreach (array_reverse($items) as $item) {
			$day = dol_print_date($item['date'], '%Y%m%d', 'tzuserrel');
			if ($day !== $previousDay) {
				if ($previousDay !== '') {
					$out .= '</ul>';
				}
				if ($day === $today) {
					$label = $langs->trans('Today');
				} elseif ($day === $yesterday) {
					$label = $langs->trans('Yesterday');
				} else {
					$label = dol_print_date($item['date'], 'daytext', 'tzuserrel');
				}
				$out .= '<div class="usernavhistory__day">'.dol_escape_htmltag($label).'</div><ul>';
				$previousDay = $day;
			}
			$out .= '<li'.($item['current'] ? ' aria-current="page"' : '').'>';
			$out .= '<span class="usernavhistory__time">'.dol_print_date($item['date'], 'hour', 'tzuserrel').'</span>';
			$out .= '<span class="usernavhistory__name">'.$item['link'].'</span></li>';
		}
		$out .= '</ul></div>';

		return $out;
	}

	/**
	 * Record the visit of an element
	 *
	 * @param	array			$parameters		Array of parameters
	 * @param	CommonObject	$object			The object to process
	 * @param	string			$action			Current action
	 * @param	HookManager		$hookmanager	Hook manager
	 * @return	int								Always 0: an error of the history must never block the action of the page
	 */
	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		global $user;

		$contexts = explode(':', $parameters['context']);
		if (!in_array('globalcard', $contexts) || empty($object->element) || empty($object->id)) {
			return 0;
		}

		dol_include_once('/usernavhistory/class/usernavhistory.class.php');

		if (!UserNavHistory::isAvailableOnPage()) {
			return 0;
		}

		$unh = new UserNavHistory($this->db);
		$elementType = UserNavHistory::getObjectElementType($object);
		if ($unh->addElementInUserHistory((int) $user->id, (int) $object->id, $elementType) < 0) {
			dol_syslog(__METHOD__.' '.$unh->error.' '.implode(',', $unh->errors), LOG_WARNING);
		} else {
			self::$currentElementKey = $elementType.'_'.((int) $object->id);
		}

		return 0;
	}
}
