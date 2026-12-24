<?php
/* This program is free software: you can redistribute it and/or modify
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
 * \file    usernavhistory/class/usernavhistoryview.class.php
 * \ingroup usernavhistory
 * \brief   HTML of the history: bar, panel, and rows loaded by ajax/history.php
 */

require_once __DIR__.'/usernavhistoryvisit.class.php';

/**
 * HTML of the history
 */
class UserNavHistoryView
{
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
	 * Return the HTML of the bar, with its panel still empty
	 *
	 * @param	array	$lines			Lines of UserNavHistoryVisit::fetchLastObjects(), in chronological order
	 * @param	string	$currentKey		Key of the line of the current page, empty if none
	 * @return	string					HTML
	 */
	public function getBarHtml($lines, $currentKey)
	{
		global $langs;

		$title = dol_escape_htmltag($langs->trans('UserNavHistoryTitle'));

		$out = '<nav class="usernavhistory" aria-label="'.$title.'">';
		$out .= '<button type="button" class="usernavhistory__toggle" aria-expanded="false" aria-controls="usernavhistory-panel"';
		$out .= ' title="'.dol_escape_htmltag($langs->trans('UserNavHistoryOpen')).'" aria-label="'.dol_escape_htmltag($langs->trans('UserNavHistoryOpen')).'">';
		$out .= '<span class="fas fa-history" aria-hidden="true"></span>';
		$out .= '<span class="usernavhistory__more" hidden></span>';
		$out .= '<span class="fas fa-chevron-down usernavhistory__caret" aria-hidden="true"></span>';
		$out .= '</button>';

		$menus = ''; // Out of the list: the list cuts what goes over its edges
		$out .= '<ol class="usernavhistory__list">';
		foreach ($lines as $key => $line) {
			$out .= '<li class="usernavhistory__item" data-key="'.dol_escape_htmltag($key).'"'.($key === $currentKey ? ' aria-current="page"' : '').'>';
			$out .= '<span class="usernavhistory__label">'.$this->getLink($line, $this->getLabelHtml($line), true).'</span>';
			if (count($line['tabs']) > 1) {
				$menuid = 'usernavhistory-tabs-'.dol_escape_htmltag(preg_replace('/[^a-z0-9_]/i', '_', $key));
				$menulabel = dol_escape_htmltag($langs->transnoentitiesnoconv('UserNavHistoryTabsOf', $line['label']));
				$out .= '<button type="button" class="usernavhistory__tabstoggle" aria-expanded="false" aria-controls="'.$menuid.'" aria-label="'.$menulabel.'">';
				$out .= '<span class="fas fa-chevron-down usernavhistory__caret" aria-hidden="true"></span></button>';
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

		$out .= $this->getPanelHtml($title);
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
	 * Return the HTML of the panel. Its content is loaded by js/usernavhistory.js when it is opened
	 *
	 * @param	string	$title			Title of the panel, already escaped
	 * @return	string					HTML
	 */
	private function getPanelHtml($title)
	{
		global $langs;

		$texts = array(
			'emptySearch' => $langs->transnoentitiesnoconv('UserNavHistoryNoResult'),
			'empty' => $langs->transnoentitiesnoconv('UserNavHistoryEmpty'),
			'error' => $langs->transnoentitiesnoconv('UserNavHistoryLoadError'),
			'clearError' => $langs->transnoentitiesnoconv('UserNavHistoryClearError'),
			'loading' => $langs->transnoentitiesnoconv('UserNavHistoryLoading')
		);

		$out = '<div id="usernavhistory-panel" class="usernavhistory__panel" role="dialog" aria-label="'.$title.'" tabindex="-1" hidden';
		$out .= ' data-url="'.dol_escape_htmltag(dol_buildpath('/usernavhistory/ajax/history.php', 1)).'"';
		$out .= ' data-texts="'.dol_escape_htmltag(json_encode($texts)).'">';

		$out .= '<div class="usernavhistory__panelhead"><strong>'.$title.'</strong>';
		$out .= '<button type="button" class="usernavhistory__close" aria-label="'.dol_escape_htmltag($langs->trans('UserNavHistoryClose')).'">';
		$out .= '<span class="fas fa-times" aria-hidden="true"></span></button></div>';

		$search = dol_escape_htmltag($langs->trans('UserNavHistorySearch'));
		$out .= '<div class="usernavhistory__filters">';
		$out .= '<input type="search" class="usernavhistory__search" autocomplete="off" enterkeyhint="search" maxlength="100" placeholder="'.$search.'" aria-label="'.$search.'">';
		$out .= '<select class="usernavhistory__type" aria-label="'.dol_escape_htmltag($langs->trans('UserNavHistoryType')).'">';
		$out .= '<option value="">'.dol_escape_htmltag($langs->trans('UserNavHistoryAllTypes')).'</option></select>';
		$out .= '</div>';

		$out .= '<div class="usernavhistory__scroll">';
		$out .= '<div class="usernavhistory__rows"></div>';
		$out .= '<div class="usernavhistory__message" role="status" hidden><p></p>';
		$out .= '<button type="button" class="usernavhistory__retry" hidden>'.dol_escape_htmltag($langs->trans('UserNavHistoryRetry')).'</button>';
		$out .= '<button type="button" class="usernavhistory__reset" hidden>'.dol_escape_htmltag($langs->trans('UserNavHistoryResetFilters')).'</button></div>';
		$out .= '<button type="button" class="usernavhistory__loadmore" hidden>'.dol_escape_htmltag($langs->trans('UserNavHistoryLoadMore')).'</button>';
		$out .= '</div>';

		$days = UserNavHistoryVisit::getRetentionDays();
		$out .= '<div class="usernavhistory__panelfoot">';
		$out .= '<span>'.($days > 0 ? dol_escape_htmltag($langs->trans('UserNavHistoryKept', $days)) : '').'</span>';
		$out .= '<button type="button" class="usernavhistory__clear" hidden>'.dol_escape_htmltag($langs->trans('UserNavHistoryClear')).'</button></div>';

		// Confirmation: the deletion cannot be undone
		$out .= '<dialog class="usernavhistory__confirm" aria-labelledby="usernavhistory-confirm-title">';
		$out .= '<strong id="usernavhistory-confirm-title">'.dol_escape_htmltag($langs->trans('UserNavHistoryClearTitle')).'</strong>';
		$out .= '<p>'.dol_escape_htmltag($langs->trans('UserNavHistoryClearText')).'</p>';
		$out .= '<p class="usernavhistory__confirmerror" role="alert" hidden></p>';
		$out .= '<div class="usernavhistory__confirmbuttons">';
		$out .= '<button type="button" class="usernavhistory__cancel">'.dol_escape_htmltag($langs->trans('Cancel')).'</button>';
		$out .= '<button type="button" class="usernavhistory__doclear">'.dol_escape_htmltag($langs->trans('UserNavHistoryClear')).'</button>';
		$out .= '</div></dialog>';

		return $out.'</div>';
	}

	/**
	 * Return the HTML of the rows of the panel, grouped by day
	 *
	 * @param	array	$rows			Rows of UserNavHistoryVisit::fetchHistory(), the most recent first
	 * @param	string	$previousDay	Day (Ymd) of the last row already shown, its title is not repeated
	 * @return	array					array('html' => string, 'lastday' => string)
	 */
	public function getRowsHtml($rows, $previousDay = '')
	{
		global $langs;

		$now = dol_now();
		$today = dol_print_date($now, '%Y%m%d', 'tzuserrel');
		$yesterday = dol_print_date($now - 86400, '%Y%m%d', 'tzuserrel');

		$out = '';
		foreach ($rows as $row) {
			$day = dol_print_date($row['date'], '%Y%m%d', 'tzuserrel');
			if ($day !== $previousDay) {
				if ($day === $today) {
					$label = $langs->trans('Today');
				} elseif ($day === $yesterday) {
					$label = $langs->trans('Yesterday');
				} else {
					$label = dol_print_date($row['date'], 'daytext', 'tzuserrel');
				}
				$out .= '<div class="usernavhistory__day" role="heading" aria-level="3">'.dol_escape_htmltag($label).'</div>';
				$previousDay = $day;
			}

			$out .= '<div class="usernavhistory__row" data-key="'.dol_escape_htmltag($row['element_type'].'_'.$row['element_id']).'">';
			$out .= '<span class="usernavhistory__time">'.dol_print_date($row['date'], 'hour', 'tzuserrel').'</span>';
			$out .= '<span class="usernavhistory__name">'.$this->getLink($row, $this->getLabelHtml($row));
			if (count($row['tabs']) == 1) {
				// Same page and same time as the row: no second link
				$tab = reset($row['tabs']);
				$out .= ' <span class="usernavhistory__onlytab">'.dol_escape_htmltag($tab['tab_label']).'</span>';
			} elseif (count($row['tabs']) > 1) {
				$out .= '<span class="usernavhistory__rowtabs">';
				foreach ($row['tabs'] as $tab) {
					$out .= '<span class="usernavhistory__rowtab">'.$this->getLink($tab, dol_escape_htmltag($tab['tab_label']));
					$out .= ' <span class="usernavhistory__tabtime">'.dol_print_date($tab['date'], 'hour', 'tzuserrel').'</span></span>';
				}
				$out .= '</span>';
			}
			$out .= '</span></div>';
		}

		return array('html' => $out, 'lastday' => $previousDay);
	}

	/**
	 * Return the label of a type of object
	 *
	 * @param	string	$element	Property element of the object
	 * @return	string				Label, not escaped
	 */
	public static function getElementLabel($element)
	{
		global $langs;

		$keys = array(
			'propal' => 'Proposal@propal',
			'commande' => 'CustomerOrder@orders',
			'facture' => 'CustomerInvoice@bills',
			'facturerec' => 'RepeatableInvoice@bills',
			'order_supplier' => 'SupplierOrder@orders',
			'invoice_supplier' => 'SupplierInvoice@bills',
			'supplier_proposal' => 'SupplierProposal@supplier_proposal',
			'payment' => 'Payment@bills',
			'societe' => 'ThirdParty@companies',
			'contact' => 'Contact@companies',
			'product' => 'Product@products',
			'productlot' => 'Batch@productbatch',
			'stock' => 'Warehouse@stocks',
			'shipping' => 'Shipment@sendings',
			'reception' => 'Reception@receptions',
			'project' => 'Project@projects',
			'project_task' => 'Task@projects',
			'action' => 'Event@agenda',
			'ticket' => 'Ticket@ticket',
			'fichinter' => 'Intervention@interventions',
			'contrat' => 'Contract@contracts',
			'member' => 'Member@members',
			'user' => 'User@users',
			'usergroup' => 'Group@users',
			'category' => 'Category@categories',
			'holiday' => 'Holiday@holiday',
			'expensereport' => 'ExpenseReport@trips',
			'salary' => 'Salary@salaries',
			'bank_account' => 'BankAccount@banks',
			'mo' => 'ManufacturingOrder@mrp',
			'bom' => 'BOM@mrp'
		);
		if (isset($keys[$element])) {
			list($key, $file) = explode('@', $keys[$element]);
			$langs->load($file);
			$label = $langs->transnoentitiesnoconv($key);
			if ($label !== $key || strpos($langs->defaultlang, 'en') === 0) {
				return $label;
			}
		}

		// Object of an external module: no common rule for its label
		return ucfirst(str_replace('_', ' ', $element));
	}
}
