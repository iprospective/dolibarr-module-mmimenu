<?php
/* Copyright (C) 2026 MMI Mathieu Moulin iProspective <contact@iprospective.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    mmimenu/admin/setup.php
 * \ingroup mmimenu
 * \brief   Configuration de MMIMenu (RM4262) : valeurs par défaut, surchargeables par chaque utilisateur.
 */

require_once '../env.inc.php';
require_once '../main_load.inc.php';

require_once __DIR__.'/../core/parameters.inc.php';
dol_include_once('/mmimenu/lib/mmimenu.lib.php');

// Le module ne s'applique qu'au menu eldy : un autre gestionnaire (DropDownMenu forcé…) le rend inactif
if (!mmimenu_is_eldy()) {
	$menu = getDolGlobalString('MAIN_MENU_STANDARD_FORCED') ?: getDolGlobalString('MAIN_MENU_STANDARD');
	setEventMessages($langs->trans('MMIMenuNotEldy', dol_escape_htmltag($menu)), null, 'warnings');
}

// MAIN_HIDE_LEFT_MENU supprime le menu de gauche du HTML : rien à faire réapparaître
if (getDolGlobalString('MAIN_HIDE_LEFT_MENU') && getDolGlobalString('MMIMENU_LEFT_MODE', 'overlay') === 'overlay') {
	setEventMessages($langs->trans('MMIMenuHideLeftMenuSet'), null, 'warnings');
}

require_once '../../mmicommon/admin/mmisetup_1.inc.php';
