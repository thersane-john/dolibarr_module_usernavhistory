# CHANGELOG USERNAVHISTORY FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## [Unreleased]



## 1.4
- NEW : panel with the whole history loaded on demand: search, type of object, visited tabs with their times, and "Clear my history" - *24/12/2026* - 1.4.0
- NEW : history bar as chips with the colors of the theme (light and dark), on one line, the oldest elements are hidden first when space is missing, long names shortened, panel with the visit times, phone layout - *24/12/2026* - 1.4.0
- NEW : visited tabs of each object in a menu of the bar, the name opens the last visited tab. Notes, documents and other tabs are now recorded - *24/12/2026* - 1.4.0
- NEW : visits kept 90 days (setup), one line per object, tab and day. New table: the module must be disabled then enabled again - *24/12/2026* - 1.4.0
- NEW : far fewer queries on each page, objects are no longer loaded to show the bar - *24/12/2026* - 1.4.0
- FIX : public forms (conference and booth suggestions) blocked by the recording of the history for anonymous visitors - *24/12/2026* - 1.4.0
- FIX : nothing shown nor recorded on public pages, customer portals, popups, print pages and for external users - *24/12/2026* - 1.4.0
- FIX : elements the user can no longer read, and deleted elements, are no longer shown - *24/12/2026* - 1.4.0

## 1.3
- FIX : DA026830 : (regression) link not displayed for some objects (like users) because of failure to load the class - *28/08/2025* - 1.3.4
- FIX : DA026531 view last visited link - *11/08/2025* - 1.3.3  
- FIX : COMPAT V22 - *02/07/2025* - 1.3.2
- FIX : FATAL PHP compatibility 7.0  - *24/07/2024* - 1.3.1
- FIX : Compat v20 
  Changed Dolibarr compatibility range to 16 min - 20 max
  Changed PHP compatibility range to 7.0 min - *24/07/2024* - 1.3.0

## 1.2

- FIX : Les produits étaient manquants dans la barre de navigation - *18/07/2024* - 1.2.1
- NEW : ajout des mainmenu dans les liens générés par le module - *17/05/2024* - 1.2.0

## 1.1

- FIX : Compat V19 et php8.2 *24/11/2023* - 1.1.0

## 1.0

- FIX : Removed display of usernavhistory in popin *25/08/2023* - 1.0.10
- FIX : ProductLot elements not supported *08/02/2023* - 1.0.9
- FIX : Element type compatibility for module created in V16  *05/08/2022* - 1.0.8
- FIX : Ajout hook pour compat agefodd - *02/08/2022* - 1.0.7
- FIX : Compatibility V16 - Family - *24/06/2022* - 1.0.6
- FIX : object category was not compatible *17/07/2022* - 1.0.5
- FIX : object facturerec was not compatible *23/06/2022* - 1.0.4
- FIX : do not display usernavhistory in print mode *23/06/2022* - 1.0.3
- FIX : object picto max size *14/06/2022* - 1.0.2
- FIX : Do not display deleted elements *05/05/2022* - 1.0.1
Initial version
