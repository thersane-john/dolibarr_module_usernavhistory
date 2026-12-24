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
 * \file    usernavhistory/ajax/history.php
 * \ingroup usernavhistory
 * \brief   Content of the history panel, always for the logged user only
 *
 * GET: page of the history (search, element, cursor, lastday). POST action=clear: delete the history.
 */

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', 1);
}
if (!defined('CSRFCHECK_WITH_TOKEN')) {
	define('CSRFCHECK_WITH_TOKEN', 1); // Always check the token of the deletion, whatever the setup is
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', 1);
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', 1);
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', 1);
}

// Load Dolibarr environment
$res = 0;
if (!$res && file_exists('../../main.inc.php')) {
	$res = @include '../../main.inc.php';
}
if (!$res && file_exists('../../../main.inc.php')) {
	$res = @include '../../../main.inc.php';
}
if (!$res) {
	http_response_code(500);
	die('Include of main fails');
}

dol_include_once('/usernavhistory/class/usernavhistoryview.class.php');

/**
 * Send the answer and stop
 *
 * @param	array	$data	Data
 * @param	int		$code	HTTP code
 * @return	void
 */
function usernavhistorySendJson($data, $code = 200)
{
	global $db;

	http_response_code($code);
	top_httphead('application/json');
	print json_encode($data);
	$db->close();
	exit;
}

if (!isModEnabled('usernavhistory') || !UserNavHistory::isAvailableOnPage() || !UserNavHistoryVisit::isReady()) {
	usernavhistorySendJson(array('error' => 'forbidden'), 403);
}

$langs->loadLangs(array('main', 'usernavhistory@usernavhistory'));

$action = GETPOST('action', 'aZ09');
$visits = new UserNavHistoryVisit($db);


/*
 * Actions
 */

if ($action == 'clear') {
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		usernavhistorySendJson(array('error' => 'method'), 405);
	}
	if ($visits->clear($user) < 0) {
		dol_syslog('usernavhistory/ajax/history.php '.$visits->error, LOG_ERR);
		usernavhistorySendJson(array('error' => 'database'), 500);
	}
	usernavhistorySendJson(array('cleared' => true));
}


/*
 * View
 */

$search = trim(dol_substr(GETPOST('search', 'alphanohtml'), 0, 100));
$element = GETPOST('element', 'aZ09');
$cursor = GETPOST('cursor', 'alphanohtml');
$lastday = GETPOST('lastday', 'aZ09');

$page = $visits->fetchHistory($user, 30, $cursor, $search, $element);
if (!is_array($page)) {
	dol_syslog('usernavhistory/ajax/history.php '.$visits->error, LOG_ERR);
	usernavhistorySendJson(array('error' => 'database'), 500);
}

$view = new UserNavHistoryView();
$answer = $view->getRowsHtml($page['rows'], $cursor === '' ? '' : $lastday);
$answer['nb'] = count($page['rows']);
$answer['cursor'] = $page['cursor'];

// List of the types, only with the first page
if ($cursor === '') {
	$answer['elements'] = array();
	foreach ($visits->fetchElements($user) as $code) {
		$answer['elements'][] = array('code' => $code, 'label' => UserNavHistoryView::getElementLabel($code));
	}
	usort($answer['elements'], function ($a, $b) {
		return strcasecmp(dol_string_unaccent($a['label']), dol_string_unaccent($b['label']));
	});
}

usernavhistorySendJson($answer);
