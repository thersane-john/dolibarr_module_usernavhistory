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
 * \file    usernavhistory/class/usernavhistoryvisit.class.php
 * \ingroup usernavhistory
 * \brief   Visits of the users: one line per user, object, tab and day
 */

require_once __DIR__.'/usernavhistory.class.php';

/**
 * Store and read the visits.
 *
 * Label, URL and picto are saved with the visit, so the bar is shown without loading the objects.
 */
class UserNavHistoryVisit
{
	/** Name of the table, without prefix */
	const TABLE = 'user_navhistory_visit';

	/** Version of the table expected by the code, compared to the constant USERNAVHISTORY_DB_VERSION set by the activation */
	const DB_VERSION = 1;

	/** Default number of days the visits are kept */
	const DEFAULT_RETENTION_DAYS = 90;

	/** Elements whose access depends on more fields than their id (owner, validator...): they are loaded for the check */
	const ELEMENTS_TO_LOAD = array('holiday', 'expensereport', 'evaluation', 'payment_sc', 'bookmark');

	/**
	 * @var DoliDB Database handler
	 */
	public $db;

	/**
	 * @var string Last error
	 */
	public $error = '';

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Say if the table exists: false when the files were updated but the module not activated again yet
	 *
	 * @return bool
	 */
	public static function isReady()
	{
		return (int) getDolGlobalString('USERNAVHISTORY_DB_VERSION') >= self::DB_VERSION;
	}

	/**
	 * Return the data of an object to save with its visit
	 *
	 * @param CommonObject $object Object, loaded
	 * @return array|null          Array with the names of the columns as keys, null if the object cannot be shown in the history
	 */
	public static function getObjectData($object)
	{
		if (!is_object($object) || empty($object->element) || empty($object->id) || (int) $object->id <= 0 || !method_exists($object, 'getNomUrl')) {
			return null;
		}

		try {
			$link = (string) $object->getNomUrl(0);
		} catch (Throwable $e) {
			// getNomUrl() runs hooks of other modules: their errors must not break the page for the history
			dol_syslog(__METHOD__.' '.$e->getMessage(), LOG_WARNING);
			return null;
		}
		$label = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($link), ENT_QUOTES, 'UTF-8')));
		if ($label === '' && !empty($object->ref)) {
			$label = trim((string) $object->ref); // Some classes return no text without the picto (payments)
		}
		$regs = array();
		$url = preg_match('/<a\s[^>]*href="([^"]+)"/', $link, $regs) ? self::shortenUrl(html_entity_decode($regs[1], ENT_QUOTES, 'UTF-8')) : '';
		if ($label === '' || $url === '') {
			return null;
		}

		$type = UserNavHistory::getObjectElementType($object);
		$module = empty($object->module) ? '' : $object->module;
		if ($module === '' && function_exists('getElementProperties')) {
			$properties = getElementProperties($type);
			$module = empty($properties['module']) ? '' : $properties['module'];
		}
		$picto = empty($object->picto) ? 'generic' : $object->picto;
		if ($object->element == 'product' && !empty($object->type)) {
			$module = 'service';
			$picto = 'service';
		}

		return array(
			'element_type' => $type,
			'element_id' => (int) $object->id,
			'label' => dol_substr($label, 0, 255),
			'url' => $url,
			'picto' => $picto,
			'object_module' => $module,
			'object_element' => $object->element,
			'object_table' => empty($object->table_element) ? '' : $object->table_element
		);
	}

	/**
	 * Remove the root of Dolibarr from a URL, to keep the history valid if Dolibarr moves
	 *
	 * @param string $url URL
	 * @return string     URL from the root of Dolibarr, empty string if it is not a page of Dolibarr
	 */
	public static function shortenUrl($url)
	{
		if (DOL_URL_ROOT !== '' && strpos($url, DOL_URL_ROOT.'/') === 0) {
			$url = substr($url, strlen(DOL_URL_ROOT));
		}
		// Reject other sites (http://, //) and javascript: links, and URL too long to be saved whole
		if (!preg_match('#^/[^/]#', $url) || strlen($url) > 512) {
			return '';
		}
		// Parameter added by getNomUrl() on lists, it is about the page the link was on
		return preg_replace('/([?&])save_lastsearch_values=1(&|$)/', '$1', $url);
	}

	/**
	 * Record a visit. The visits of the same tab on the same day share one line.
	 *
	 * @param int	$userid		Id of the user
	 * @param array	$data		Data of the object, see getObjectData()
	 * @param string $tab		Code of the tab, empty if unknown
	 * @param string $tabLabel	Label of the tab
	 * @param string $tabUrl	URL of the tab, as returned by shortenUrl(). Empty to use the URL of the object
	 * @param int	$date		Date of the visit, 0 for now
	 * @return int				1 if OK, -1 if KO
	 */
	public function record($userid, $data, $tab = '', $tabLabel = '', $tabUrl = '', $date = 0)
	{
		global $conf;

		$date = $date > 0 ? $date : dol_now();
		$url = $tabUrl !== '' ? $tabUrl : $data['url'];
		$tab = dol_substr($tab, 0, 64);
		$day = dol_print_date($date, '%Y-%m-%d', 'tzserver');

		$values = array(
			'date_last_view' => $this->db->idate($date),
			'label' => $data['label'],
			'tab_label' => dol_substr($tabLabel, 0, 128),
			'url' => $url,
			'picto' => $data['picto'],
			'object_module' => $data['object_module'],
			'object_element' => $data['object_element'],
			'object_table' => $data['object_table']
		);

		$set = array();
		foreach ($values as $column => $value) {
			$set[] = $column." = '".$this->db->escape($value)."'";
		}
		$sql = "UPDATE ".MAIN_DB_PREFIX.self::TABLE." SET nb_visits = nb_visits + 1, ".implode(', ', $set);
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND fk_user = ".((int) $userid);
		$sql .= " AND element_type = '".$this->db->escape($data['element_type'])."' AND element_id = ".((int) $data['element_id']);
		$sql .= " AND tab = '".$this->db->escape($tab)."' AND visit_day = '".$this->db->escape($day)."'";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		if ($this->db->affected_rows($resql) > 0) {
			return 1;
		}

		$values['entity'] = (int) $conf->entity;
		$values['fk_user'] = (int) $userid;
		$values['element_type'] = $data['element_type'];
		$values['element_id'] = (int) $data['element_id'];
		$values['tab'] = $tab;
		$values['visit_day'] = $day;
		$values['mainmenu'] = (string) UserNavHistory::getMainMenuFromElement(DOL_URL_ROOT.$url);

		$escaped = array();
		foreach ($values as $value) {
			$escaped[] = "'".$this->db->escape((string) $value)."'";
		}
		$sql = "INSERT INTO ".MAIN_DB_PREFIX.self::TABLE." (".implode(', ', array_keys($values)).") VALUES (".implode(', ', $escaped).")";
		// Two pages opened at the same time may insert the same line: the unique key refuses the second one, nothing is lost
		if (!$this->db->query($sql, 1) && $this->db->lasterrno() != 'DB_ERROR_RECORD_ALREADY_EXISTS') {
			$this->error = $this->db->lasterror();
			return -1;
		}

		return 1;
	}

	/**
	 * Return the last objects visited by a user, that still exist and that he can still read
	 *
	 * @param User	$user	User
	 * @param int	$limit	Maximum number of objects
	 * @return array|int	Array of lines, the most recent first, with key type_id. Each line has the columns of the last visit,
	 *						plus 'date' (timestamp) and 'tabs' (last visit of each tab, the most recent first). -1 if KO
	 */
	public function fetchLastObjects($user, $limit)
	{
		global $conf;

		$where = " WHERE entity = ".((int) $conf->entity)." AND fk_user = ".((int) $user->id);

		// Read a few more objects than needed, to replace the ones deleted or forbidden
		$sql = "SELECT element_type, element_id, MAX(date_last_view) as last_view";
		$sql .= " FROM ".MAIN_DB_PREFIX.self::TABLE.$where;
		$sql .= " GROUP BY element_type, element_id";
		$sql .= " ORDER BY last_view DESC";
		$sql .= $this->db->plimit($limit + 10);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$ids = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$ids[$obj->element_type][] = (int) $obj->element_id;
		}
		$this->db->free($resql);
		if (empty($ids)) {
			return array();
		}

		$conditions = array();
		foreach ($ids as $type => $list) {
			$conditions[] = "(element_type = '".$this->db->escape($type)."' AND element_id IN (".$this->db->sanitize(implode(',', $list))."))";
		}
		$sql = "SELECT element_type, element_id, tab, tab_label, label, url, picto, mainmenu, object_module, object_element, object_table, date_last_view";
		$sql .= " FROM ".MAIN_DB_PREFIX.self::TABLE.$where;
		$sql .= " AND (".implode(' OR ', $conditions).")";
		$sql .= " ORDER BY date_last_view DESC, rowid DESC";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$lines = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$line = (array) $obj;
			$line['date'] = $this->db->jdate($obj->date_last_view);
			$key = $obj->element_type.'_'.$obj->element_id;
			if (!isset($lines[$key])) {
				$lines[$key] = $line;
				$lines[$key]['tabs'] = array();
			}
			// Visits whose tab is unknown have no label: they are not a choice of the menu
			if ((string) $obj->tab_label !== '' && !isset($lines[$key]['tabs'][$obj->tab])) {
				$lines[$key]['tabs'][$obj->tab] = $line;
			}
		}
		$this->db->free($resql);

		$lines = $this->removeDeleted($lines);

		$result = array();
		foreach ($lines as $key => $line) {
			if (count($result) >= $limit) {
				break;
			}
			if ($this->canUserRead($user, $line)) {
				$result[$key] = $line;
			}
		}

		return $result;
	}

	/**
	 * Return a page of the whole history of a user: one row per object and day, the most recent first
	 *
	 * @param User		$user		User
	 * @param int		$limit		Maximum number of rows
	 * @param string	$cursor		Position returned by the previous page, empty for the first page
	 * @param string	$search		Text to search in the names
	 * @param string	$element	Type of object (property element), empty for all
	 * @return array|int			array('rows' => array, 'cursor' => string), cursor is empty after the last page. -1 if KO
	 */
	public function fetchHistory($user, $limit, $cursor = '', $search = '', $element = '')
	{
		global $conf;

		$where = " WHERE entity = ".((int) $conf->entity)." AND fk_user = ".((int) $user->id);
		$filters = '';
		if ($search !== '') {
			$filters .= " AND LOWER(label) LIKE '%".$this->db->escape($this->db->escapeforlike(dol_strtolower($search)))."%'";
		}
		if ($element !== '') {
			$filters .= " AND object_element = '".$this->db->escape($element)."'";
		}

		$rows = array();
		$readable = array(); // Result of the checks by object: the same one is often there on several days
		$batch = $limit + 1;
		$loops = 0;
		$position = self::parseCursor($cursor);
		do {
			// Position by values and not by offset: a visit recorded in the meantime does not shift the next page
			$sql = "SELECT visit_day, element_type, element_id, MAX(date_last_view) as last_view";
			$sql .= " FROM ".MAIN_DB_PREFIX.self::TABLE.$where.$filters;
			$sql .= " GROUP BY visit_day, element_type, element_id";
			if ($position !== null) {
				$date = "'".$this->db->escape($position['date'])."'";
				$type = "'".$this->db->escape($position['type'])."'";
				$sql .= " HAVING MAX(date_last_view) < ".$date." OR (MAX(date_last_view) = ".$date." AND (element_type < ".$type;
				$sql .= " OR (element_type = ".$type." AND element_id < ".((int) $position['id'])."))) ";
			}
			$sql .= " ORDER BY last_view DESC, element_type DESC, element_id DESC";
			$sql .= $this->db->plimit($batch);
			$resql = $this->db->query($sql);
			if (!$resql) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			$groups = array();
			while ($obj = $this->db->fetch_object($resql)) {
				$groups[] = $obj;
			}
			$this->db->free($resql);
			if (empty($groups)) {
				return array('rows' => $rows, 'cursor' => '');
			}

			$details = $this->fetchDetails($where, $groups);
			if (!is_array($details)) {
				return -1;
			}

			// Objects not checked yet
			$tocheck = array();
			foreach ($details as $detail) {
				$key = $detail['element_type'].'_'.$detail['element_id'];
				if (!isset($readable[$key])) {
					$tocheck[$key] = $detail;
					$readable[$key] = false;
				}
			}
			foreach ($this->removeDeleted($tocheck) as $key => $detail) {
				$readable[$key] = $this->canUserRead($user, $detail);
			}

			foreach ($groups as $group) {
				if (count($rows) >= $limit) {
					// At least one more row to look at
					return array('rows' => $rows, 'cursor' => self::buildCursor($position));
				}
				$position = array('date' => $group->last_view, 'type' => $group->element_type, 'id' => (int) $group->element_id);
				$key = $group->element_type.'_'.$group->element_id;
				if (!empty($readable[$key]) && isset($details[$group->visit_day.'_'.$key])) {
					$rows[] = $details[$group->visit_day.'_'.$key];
				}
			}
			if (count($groups) < $batch) {
				return array('rows' => $rows, 'cursor' => '');
			}
			$loops++;
		} while ($loops < 10); // Many hidden rows in a row: let the user ask for the rest

		return array('rows' => $rows, 'cursor' => self::buildCursor($position));
	}

	/**
	 * Read the visits of some objects on some days
	 *
	 * @param string	$where		SQL condition on the user and the entity
	 * @param array		$groups		Lines with visit_day, element_type and element_id
	 * @return array|int			Lines with key day_type_id, see fetchLastObjects(). -1 if KO
	 */
	private function fetchDetails($where, $groups)
	{
		$ids = array();
		$days = array();
		foreach ($groups as $group) {
			$ids[$group->element_type][(int) $group->element_id] = (int) $group->element_id;
			$days[$group->visit_day] = "'".$this->db->escape($group->visit_day)."'";
		}
		$conditions = array();
		foreach ($ids as $type => $list) {
			$conditions[] = "(element_type = '".$this->db->escape($type)."' AND element_id IN (".$this->db->sanitize(implode(',', $list))."))";
		}

		$sql = "SELECT visit_day, element_type, element_id, tab, tab_label, label, url, picto, mainmenu, object_module, object_element, object_table, date_last_view";
		$sql .= " FROM ".MAIN_DB_PREFIX.self::TABLE.$where;
		$sql .= " AND visit_day IN (".implode(',', $days).") AND (".implode(' OR ', $conditions).")";
		$sql .= " ORDER BY date_last_view DESC, rowid DESC";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$details = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$line = (array) $obj;
			$line['date'] = $this->db->jdate($obj->date_last_view);
			$key = $obj->visit_day.'_'.$obj->element_type.'_'.$obj->element_id;
			if (!isset($details[$key])) {
				$details[$key] = $line;
				$details[$key]['tabs'] = array();
			}
			if ((string) $obj->tab_label !== '') {
				$details[$key]['tabs'][$obj->tab] = $line;
			}
		}
		$this->db->free($resql);

		return $details;
	}

	/**
	 * Build the text that keeps a position in the history
	 *
	 * @param array $position array('date' => string, 'type' => string, 'id' => int)
	 * @return string
	 */
	private static function buildCursor($position)
	{
		return $position['date'].'|'.$position['type'].'|'.$position['id'];
	}

	/**
	 * Read a text made by buildCursor()
	 *
	 * @param string $cursor Text
	 * @return array|null    Null if the text is empty or not valid
	 */
	private static function parseCursor($cursor)
	{
		$regs = array();
		if (!preg_match('/^(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\|([^|]{1,64})\|(\d+)$/', $cursor, $regs)) {
			return null;
		}

		return array('date' => $regs[1], 'type' => $regs[2], 'id' => (int) $regs[3]);
	}

	/**
	 * Return the types of objects in the history of a user
	 *
	 * @param User $user User
	 * @return string[]  Properties element of the objects
	 */
	public function fetchElements($user)
	{
		global $conf;

		$sql = "SELECT DISTINCT object_element FROM ".MAIN_DB_PREFIX.self::TABLE;
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND fk_user = ".((int) $user->id);
		$elements = array();
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$elements[] = $obj->object_element;
			}
			$this->db->free($resql);
		}

		return $elements;
	}

	/**
	 * Delete the whole history of a user, on all entities
	 *
	 * @param User $user User
	 * @return int       1 if OK, -1 if KO
	 */
	public function clear($user)
	{
		// Also the table of the previous versions, or its entries could come back with a new activation of the module
		foreach (array(self::TABLE, 'user_navhistory') as $table) {
			if (!$this->db->query("DELETE FROM ".MAIN_DB_PREFIX.$table." WHERE fk_user = ".((int) $user->id))) {
				$this->error = $this->db->lasterror();
				return -1;
			}
		}

		return 1;
	}

	/**
	 * Remove the lines of deleted objects, with one query per table
	 *
	 * @param array $lines Lines, with key type_id
	 * @return array       Lines of the objects that still exist
	 */
	private function removeDeleted($lines)
	{
		$byTable = array();
		foreach ($lines as $key => $line) {
			if (preg_match('/^[a-z0-9_]+$/i', (string) $line['object_table'])) {
				$byTable[$line['object_table']][$key] = (int) $line['element_id'];
			}
		}
		foreach ($byTable as $table => $ids) {
			$idfield = $table == 'actioncomm' ? 'id' : 'rowid';
			$sql = "SELECT ".$idfield." as id FROM ".MAIN_DB_PREFIX.$table." WHERE ".$idfield." IN (".$this->db->sanitize(implode(',', $ids)).")";
			$resql = $this->db->query($sql, 1);
			if (!$resql) {
				continue; // Table of an external module we cannot check
			}
			$found = array();
			while ($obj = $this->db->fetch_object($resql)) {
				$found[(int) $obj->id] = true;
			}
			$this->db->free($resql);
			foreach ($ids as $key => $id) {
				if (!isset($found[$id])) {
					unset($lines[$key]);
				}
			}
		}

		return $lines;
	}

	/**
	 * Say if the user can still read the object of a line
	 *
	 * @param User	$user	User
	 * @param array	$line	Line, see fetchLastObjects()
	 * @return bool
	 */
	private function canUserRead($user, $line)
	{
		if (in_array($line['object_element'], self::ELEMENTS_TO_LOAD)) {
			$history = new UserNavHistory($this->db);
			$object = $history->getObjectByElement($line['element_type'], (int) $line['element_id']);
			if (!is_object($object) || empty($object->id)) {
				return false;
			}
		} else {
			// The id, the module and the table are enough for the core to check the access
			$object = new stdClass();
			$object->id = (int) $line['element_id'];
			$object->element = $line['object_element'];
			$object->module = $line['object_module'];
			$object->table_element = $line['object_table'];
			$object->type = $line['object_module'] == 'service' ? 1 : 0;
		}

		return UserNavHistory::canUserReadObject($user, $object);
	}

	/**
	 * Delete the visits older than the retention time, once a day per session
	 *
	 * @return void
	 */
	public function purgeOncePerDay()
	{
		$today = dol_print_date(dol_now(), '%Y%m%d', 'tzserver');
		if (isset($_SESSION['usernavhistory_purge']) && $_SESSION['usernavhistory_purge'] === $today) {
			return;
		}
		$_SESSION['usernavhistory_purge'] = $today;
		$this->purge();
	}

	/**
	 * Delete the visits older than the retention time, for all users
	 *
	 * @return int 1 if OK, 0 if nothing to do, -1 if KO
	 */
	public function purge()
	{
		$days = self::getRetentionDays();
		if ($days <= 0) {
			return 0;
		}
		$limit = dol_print_date(dol_now() - $days * 86400, '%Y-%m-%d', 'tzserver');
		if (!$this->db->query("DELETE FROM ".MAIN_DB_PREFIX.self::TABLE." WHERE visit_day < '".$this->db->escape($limit)."'")) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		return 1;
	}

	/**
	 * Number of days the visits are kept
	 *
	 * @return int 0 to keep them forever
	 */
	public static function getRetentionDays()
	{
		$value = getDolGlobalString('USERNAVHISTORY_RETENTION_DAYS');

		return $value === '' ? self::DEFAULT_RETENTION_DAYS : max(0, (int) $value);
	}

	/**
	 * Copy the entries of the previous table (llx_user_navhistory), only if the new one is empty. The previous table is kept.
	 *
	 * @return int Number of entries copied, -1 if KO
	 */
	public function importPreviousHistory()
	{
		global $conf;

		$resql = $this->db->query("SELECT COUNT(rowid) as nb FROM ".MAIN_DB_PREFIX.self::TABLE);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		if ($obj->nb > 0) {
			return 0;
		}

		$sql = "SELECT fk_user, element_type, element_id, date_last_view FROM ".MAIN_DB_PREFIX."user_navhistory";
		$sql .= " WHERE entity = ".((int) $conf->entity);
		$days = self::getRetentionDays();
		if ($days > 0) {
			$sql .= " AND date_last_view >= '".$this->db->idate(dol_now() - $days * 86400)."'";
		}
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		$nb = 0;
		$history = new UserNavHistory($this->db);
		while ($obj = $this->db->fetch_object($resql)) {
			try {
				$data = self::getObjectData($history->getObjectByElement($obj->element_type, (int) $obj->element_id));
			} catch (Throwable $e) {
				$data = null; // Class of an external module that cannot be loaded any more
			}
			if ($data !== null) {
				$data['element_type'] = $obj->element_type; // Type given by the page. The loaded object may give another one
			}
			if ($data !== null && $this->record((int) $obj->fk_user, $data, '', '', '', $this->db->jdate($obj->date_last_view)) > 0) {
				$nb++;
			}
		}

		return $nb;
	}
}
