<?php
/* Copyright (C) 2026 MMI Mathieu Moulin iProspective <contact@iprospective.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    mmimenu/lib/mmimenu.lib.php
 * \ingroup mmimenu
 * \brief   Réglages effectifs (global + préférences utilisateur) et arbre des menus eldy (RM4262).
 *
 * Les fonctions mmimenu_effective_conf() et mmimenu_build_tree() sont pures (testées sans base).
 */

/**
 * Paramètres que l'utilisateur peut surcharger ('user'=>1 dans core/parameters.inc.php).
 *
 * @param  array $arrayofparameters Paramètres du module
 * @return array                    nom => définition
 */
function mmimenu_user_parameters($arrayofparameters)
{
	$out = array();
	foreach ($arrayofparameters as $name => $def) {
		if (is_array($def) && !empty($def['user']) && !empty($def['enabled'])) {
			$out[$name] = $def;
		}
	}
	return $out;
}

/**
 * Normalise une valeur selon le type du paramètre ; null si invalide (on garde alors la valeur globale).
 *
 * @param  array $def   Définition du paramètre
 * @param  mixed $value Valeur brute
 * @return mixed        Valeur normalisée ou null
 */
function mmimenu_normalize_value($def, $value)
{
	if ($value === null || $value === '') {
		return null;
	}
	$type = isset($def['type']) ? $def['type'] : 'string';
	if ($type === 'int') {
		if (!preg_match('/^\d{1,5}$/', trim((string) $value))) {
			return null;
		}
		return (int) $value;
	}
	if ($type === 'yesno') {
		return ((string) $value === '1') ? 1 : 0;
	}
	if ($type === 'array') {
		return (isset($def['list']) && array_key_exists((string) $value, $def['list'])) ? (string) $value : null;
	}
	if ($type === 'multiarray') {
		$keep = array();
		foreach (explode(',', (string) $value) as $v) {
			$v = trim($v);
			if ($v !== '' && isset($def['list']) && array_key_exists($v, $def['list'])) {
				$keep[] = $v;
			}
		}
		// « aucun » est un choix : une valeur explicite vide (« - ») vaut liste vide
		if (!$keep && trim((string) $value) !== '-') {
			return null;
		}
		return implode(',', array_unique($keep));
	}
	return (string) $value;
}

/**
 * Réglages effectifs : valeur globale (ou défaut), surchargée par la préférence de l'utilisateur
 * pour les paramètres 'user'=>1 quand les préférences sont permises.
 *
 * @param  array $arrayofparameters Paramètres du module
 * @param  array $globals           nom => valeur globale (constantes)
 * @param  array $userconf          nom => valeur de l'utilisateur (llx_user_param)
 * @return array                    nom => valeur effective (hors séparateurs)
 */
function mmimenu_effective_conf($arrayofparameters, $globals, $userconf)
{
	$out = array();
	foreach ($arrayofparameters as $name => $def) {
		if (!is_array($def) || (isset($def['type']) && $def['type'] === 'separator')) {
			continue;
		}
		$v = mmimenu_normalize_value($def, isset($globals[$name]) ? $globals[$name] : null);
		if ($v === null) {
			$v = mmimenu_normalize_value($def, isset($def['default']) ? $def['default'] : null);
		}
		$out[$name] = $v;
	}
	$allowUser = !empty($out['MMIMENU_USER_PREFS']);
	if ($allowUser) {
		foreach (mmimenu_user_parameters($arrayofparameters) as $name => $def) {
			$u = mmimenu_normalize_value($def, isset($userconf[$name]) ? $userconf[$name] : null);
			if ($u !== null) {
				$out[$name] = $u;
			}
		}
	}
	// L'épinglage n'existe que s'il est permis
	$out['MMIMENU_LEFT_PINNED'] = (!empty($out['MMIMENU_LEFT_PIN']) && !empty($userconf['MMIMENU_LEFT_PINNED'])) ? 1 : 0;
	return $out;
}

/**
 * Arbre imbriqué depuis la liste à plat d'un Menu eldy (entrées 'level', 'enabled', 'url' résolue…),
 * avec les règles du rendu natif : entrée non permise cachée si MAIN_MENU_HIDE_UNAUTHORIZED, sinon
 * grisée ; enfants d'un parent non permis jamais affichés.
 *
 * @param  array $liste            Entrées : titre, url (déjà résolue, '' = titre sans lien), level, enabled, target, prefix
 * @param  int   $hideUnauthorized MAIN_MENU_HIDE_UNAUTHORIZED
 * @return array                   Nœuds : t (titre html), u (url), e (1 permis / 0 grisé), g (target), p (picto html), c (enfants)
 */
function mmimenu_build_tree($liste, $hideUnauthorized)
{
	$visible = array();
	$state = array();		// niveau => true si l'entrée affichée à ce niveau est permise
	foreach ($liste as $entry) {
		$level = max(0, (int) (isset($entry['level']) ? $entry['level'] : 0));
		$enabled = !empty($entry['enabled']) && (int) $entry['enabled'] !== 2;
		$show = !($hideUnauthorized && !$enabled);
		for ($l = $level - 1; $l >= 0; $l--) {
			if (empty($state[$l])) {
				$show = false;
			}
		}
		foreach (array_keys($state) as $l) {
			if ($l >= $level) {
				unset($state[$l]);
			}
		}
		$state[$level] = $show && $enabled;
		if (!$show) {
			continue;
		}
		$node = array(
			't' => (string) (isset($entry['titre']) ? $entry['titre'] : ''),
			'u' => $enabled ? (string) (isset($entry['url']) ? $entry['url'] : '') : '',
			'e' => $enabled ? 1 : 0,
		);
		if (!empty($entry['target'])) {
			$node['g'] = (string) $entry['target'];
		}
		if ($level === 0 && !empty($entry['prefix'])) {
			$node['p'] = (string) $entry['prefix'];
		}
		$visible[] = array('level' => $level, 'node' => $node);
	}
	$i = 0;
	return mmimenu_nest($visible, $i, 0);
}

/**
 * Imbrication par niveau ; un saut de niveau rattache l'entrée au parent le plus proche.
 *
 * @param  array $visible Entrées visibles : level, node
 * @param  int   $i       Curseur (avancé)
 * @param  int   $level   Niveau minimal du groupe
 * @return array          Nœuds (clé 'c' = enfants, absente si aucun)
 */
function mmimenu_nest($visible, &$i, $level)
{
	$out = array();
	$n = count($visible);
	while ($i < $n) {
		$lv = $visible[$i]['level'];
		if ($lv < $level) {
			break;
		}
		$node = $visible[$i]['node'];
		$i++;
		if ($i < $n && $visible[$i]['level'] > $lv) {
			$node['c'] = mmimenu_nest($visible, $i, $lv + 1);
		}
		$out[] = $node;
	}
	return $out;
}

/**
 * Ajoute mainmenu=<menu du haut> à une URL interne qui n'en porte pas. Les liens du menu de gauche eldy
 * l'omettent dès qu'ils ont un leftmenu (on y est déjà dans le bon menu) ; ouverts depuis un volet d'un
 * autre menu, Dolibarr garderait le menu principal précédent (menu de gauche et onglet du haut faux).
 *
 * @param  string $url      URL relative à la racine Dolibarr (avant dol_buildpath)
 * @param  string $mainmenu Code du menu du haut
 * @return string
 */
function mmimenu_with_mainmenu($url, $mainmenu)
{
	$url = (string) $url;
	if ($url === '' || $mainmenu === '' || preg_match('/^(https?:)?\/\//i', $url) || preg_match('/^(javascript|mailto|tel):/i', $url)) {
		return $url;
	}
	$hash = '';
	if (($p = strpos($url, '#')) !== false) {
		$hash = substr($url, $p);
		$url = substr($url, 0, $p);
	}
	$parts = explode('?', $url, 2);
	$query = isset($parts[1]) ? $parts[1] : '';
	if (preg_match('/(^|&)mainmenu=/i', $query)) {
		return $url.$hash;
	}
	return $parts[0].'?'.($query !== '' ? $query.'&' : '').'mainmenu='.rawurlencode($mainmenu).$hash;
}

/**
 * Réglages effectifs de l'utilisateur courant.
 *
 * @param  User $user Utilisateur
 * @return array
 */
function mmimenu_conf_for_user($user)
{
	global $conf;
	$arrayofparameters = array();
	require dirname(__DIR__).'/core/parameters.inc.php';
	$globals = array();
	foreach ($arrayofparameters as $name => $def) {
		$globals[$name] = getDolGlobalString($name, '');
	}
	$userconf = array();
	if (is_object($user) && isset($user->conf) && is_object($user->conf)) {
		foreach (array_merge(array_keys($arrayofparameters), array('MMIMENU_LEFT_PINNED')) as $name) {
			if (isset($user->conf->$name)) {
				$userconf[$name] = $user->conf->$name;
			}
		}
	}
	return mmimenu_effective_conf($arrayofparameters, $globals, $userconf);
}

/**
 * Le gestionnaire de menus actif est-il eldy ? (le module ne s'applique qu'à lui)
 *
 * @return bool
 */
function mmimenu_is_eldy()
{
	global $conf;
	$menu = !empty($conf->standard_menu) ? $conf->standard_menu : (getDolGlobalString('MAIN_MENU_STANDARD_FORCED') ?: getDolGlobalString('MAIN_MENU_STANDARD', 'eldy_menu.php'));
	return $menu === 'eldy_menu.php';
}

/**
 * Version de l'arbre pour le cache navigateur : change avec l'utilisateur, ses droits, la langue,
 * l'entité, les modules actifs et les entrées de menu en base.
 *
 * @param  DoliDB    $db    Base
 * @param  User      $user  Utilisateur
 * @param  Translate $langs Langue
 * @return string
 */
function mmimenu_tree_version($db, $user, $langs)
{
	global $conf;
	$menus = '';
	$resql = $db->query("SELECT COUNT(*) AS nb, MAX(tms) AS tms FROM ".MAIN_DB_PREFIX."menu WHERE entity IN (0, ".((int) $conf->entity).")");
	if ($resql && ($obj = $db->fetch_object($resql))) {
		$menus = $obj->nb.'-'.$obj->tms;
	}
	$modules = isset($conf->modules) && is_array($conf->modules) ? implode(',', array_keys($conf->modules)) : '';
	return substr(md5(implode('|', array(
		(int) $user->id, (int) $conf->entity, $langs->defaultlang, $menus, $modules,
		md5(json_encode(isset($user->rights) ? $user->rights : null)),
		getDolGlobalString('MAIN_MENU_HIDE_UNAUTHORIZED'), DOL_VERSION,
		@filemtime(__FILE__),		// code du module mis à jour : arbre recalculé (liens corrigés…)
	))), 0, 16);
}

/**
 * Arbre complet des menus eldy de l'utilisateur courant, par entrée du haut (même source que le
 * menu mobile natif : print_left_eldy_menu avec leftmenu « all »).
 *
 * @param  DoliDB $db   Base
 * @param  User   $user Utilisateur
 * @return array        idsel => array('t' => titre, 'u' => url, 'items' => nœuds)
 */
function mmimenu_tree($db, $user)
{
	global $conf, $langs;

	require_once DOL_DOCUMENT_ROOT.'/core/class/menu.class.php';
	require_once DOL_DOCUMENT_ROOT.'/core/menus/standard/eldy_menu.php';
	require_once DOL_DOCUMENT_ROOT.'/core/menus/standard/eldy.lib.php';

	// loadMenu et print_*_eldy_menu lisent et écrivent la session (menu courant) : on la restaure
	$saved = array();
	foreach (array('mainmenu', 'leftmenu', 'leftmenuopened', 'idmenu') as $k) {
		$saved[$k] = array_key_exists($k, $_SESSION) ? $_SESSION[$k] : null;
	}

	$typeUser = empty($user->socid) ? 0 : 1;
	$manager = new MenuManager($db, $typeUser);
	$manager->loadMenu();

	$top = new Menu();
	ob_start();
	print_eldy_menu($db, $manager->atarget, $typeUser, $manager->tabMenu, $top, 1, 'jmobile');
	ob_end_clean();

	$hide = getDolGlobalInt('MAIN_MENU_HIDE_UNAUTHORIZED');
	$substit = array('__LOGIN__' => $user->login, '__USER_ID__' => $user->id, '__USERID__' => $user->id, '__USER_SUPERVISOR_ID__' => $user->fk_user);

	$out = array();
	foreach ($top->liste as $val) {
		if ((int) $val['enabled'] !== 1 || empty($val['mainmenu'])) {
			continue;
		}
		$sub = new Menu();
		ob_start();
		print_left_eldy_menu($db, $manager->menu_array, $manager->menu_array_after, $manager->tabMenu, $sub, 1, $val['mainmenu'], 'all', null, $typeUser);
		ob_end_clean();

		$liste = array();
		foreach ($sub->liste as $e) {
			// Les URL eldy sont prêtes pour du HTML (&amp;) : le script les pose en attribut via le DOM
			$url = html_entity_decode(make_substitutions((string) $e['url'], $substit), ENT_QUOTES | ENT_HTML5, 'UTF-8');
			$canon = preg_replace('/\?.*$/', '', $url);
			if (in_array($canon, array('/admin/index.php', '/admin/tools/index.php', '/core/tools.php'))) {
				$url = '';		// titres de section natifs sans lien (comme le rendu mobile)
			} elseif ($url !== '' && !preg_match('/^(https?:)?\/\//i', $url)) {
				$url = dol_buildpath(mmimenu_with_mainmenu($url, $val['mainmenu']), 1);
			}
			$e['url'] = $url;
			$liste[] = $e;
		}

		$topurl = html_entity_decode(make_substitutions((string) $val['url'], $substit), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		if (!preg_match('/^(https?:)?\/\//i', $topurl)) {
			$topurl = dol_buildpath(mmimenu_with_mainmenu($topurl, $val['mainmenu']), 1);
		}
		$idsel = !empty($val['idsel']) ? $val['idsel'] : $val['mainmenu'];
		$out[$idsel] = array(
			't' => (string) $val['titre'],
			'u' => $topurl,
			'items' => mmimenu_build_tree($liste, $hide),
		);
	}

	foreach ($saved as $k => $v) {
		if ($v === null) {
			unset($_SESSION[$k]);
		} else {
			$_SESSION[$k] = $v;
		}
	}

	return $out;
}

/**
 * Écrit des préférences de l'utilisateur dans llx_user_param ('' = retour à la valeur globale).
 * dol_set_user_param() n'enregistre pas « 0 » : on écrit donc nous-mêmes.
 *
 * @param  DoliDB $db     Base
 * @param  int    $userid Utilisateur
 * @param  int    $entity Entité
 * @param  array  $values nom => valeur
 * @return int            1 si OK, -1 sinon
 */
function mmimenu_set_user_params($db, $userid, $entity, $values)
{
	$db->begin();
	foreach ($values as $name => $value) {
		if (!preg_match('/^MMIMENU_[A-Z_]+$/', $name)) {
			continue;
		}
		$sql = "DELETE FROM ".MAIN_DB_PREFIX."user_param WHERE fk_user = ".((int) $userid)." AND entity = ".((int) $entity)." AND param = '".$db->escape($name)."'";
		if (!$db->query($sql)) {
			$db->rollback();
			return -1;
		}
		if ((string) $value !== '') {
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."user_param (fk_user, entity, param, value) VALUES (".((int) $userid).", ".((int) $entity).", '".$db->escape($name)."', '".$db->escape((string) $value)."')";
			if (!$db->query($sql)) {
				$db->rollback();
				return -1;
			}
		}
	}
	$db->commit();
	return 1;
}

