<?php
/* Copyright (C) 2026 MMI Mathieu Moulin iProspective <contact@iprospective.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    mmimenu/ajax/pref.php
 * \ingroup mmimenu
 * \brief   Épinglage du menu de gauche, mémorisé pour l'utilisateur connecté (POST + jeton, RM4262).
 */

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['token']) || GETPOST('token', 'alphanohtml') !== $_SESSION['token']) {
	http_response_code(403);
	echo json_encode(array('error' => 'Bad CSRF token'));
	exit;
}
if (!isModEnabled('mmimenu') || empty($user->id) || !empty($user->socid)) {
	http_response_code(403);
	echo json_encode(array('error' => 'forbidden'));
	exit;
}

$c = mmimenu_conf_for_user($user);
if (empty($c['MMIMENU_LEFT_PIN'])) {
	http_response_code(400);
	echo json_encode(array('error' => 'pin disabled'));
	exit;
}

$pinned = GETPOSTINT('pinned') ? '1' : '';
$res = mmimenu_set_user_params($db, $user->id, $conf->entity, array('MMIMENU_LEFT_PINNED' => $pinned));

echo json_encode(array('ok' => $res > 0, 'pinned' => $pinned ? 1 : 0));
