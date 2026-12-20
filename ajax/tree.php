<?php
/* Copyright (C) 2026 MMI Mathieu Moulin iProspective <contact@iprospective.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    mmimenu/ajax/tree.php
 * \ingroup mmimenu
 * \brief   Arbre des menus eldy de l'utilisateur connecté, en JSON (lecture seule, RM4262).
 */

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}

require_once '../env.inc.php';
require_once '../main_load.inc.php';
dol_include_once('/mmimenu/lib/mmimenu.lib.php');

top_httphead('application/json');

if (!isModEnabled('mmimenu') || empty($user->id) || !empty($user->socid) || !mmimenu_is_eldy()) {
	http_response_code(403);
	echo json_encode(array('error' => 'forbidden'));
	exit;
}

// Propre à l'utilisateur : jamais en cache partagé
header('Cache-Control: private, no-store');

echo json_encode(array(
	'version' => mmimenu_tree_version($db, $user, $langs),
	'menus' => mmimenu_tree($db, $user),
), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
