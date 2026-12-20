<?php
/* Copyright (C) 2026 MMI Mathieu Moulin iProspective <contact@iprospective.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    mmimenu/user.php
 * \ingroup mmimenu
 * \brief   Onglet « Menu » de la fiche utilisateur : préférences qui surchargent les réglages globaux (RM4262).
 */

require_once 'env.inc.php';
require_once 'main_load.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/usergroups.lib.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
dol_include_once('/mmimenu/lib/mmimenu.lib.php');

$langs->loadLangs(array('users', 'admin', 'mmimenu@mmimenu'));

$id = GETPOSTINT('id');
$action = GETPOST('action', 'aZ09');

if (!isModEnabled('mmimenu') || !getDolGlobalInt('MMIMENU_USER_PREFS') || $id <= 0) {
	accessforbidden();
}
// Préférence d'affichage : chacun règle la sienne ; celle d'un autre demande le droit de modifier les utilisateurs
$canedit = ($user->id == $id) || $user->admin || $user->hasRight('user', 'user', 'write');
$canread = ($user->id == $id) || $user->admin || $user->hasRight('user', 'user', 'read');
if (!$canread || $user->socid > 0) {
	accessforbidden();
}

$object = new User($db);
if ($object->fetch($id) <= 0) {
	accessforbidden();
}

$arrayofparameters = array();
require __DIR__.'/core/parameters.inc.php';
$userParams = mmimenu_user_parameters($arrayofparameters);

if ($action === 'update' && $canedit) {
	$values = array();
	foreach ($userParams as $name => $def) {
		if (isset($def['type']) && $def['type'] === 'multiarray') {
			if (GETPOST($name.'_mode', 'aZ09') === 'default') {
				$values[$name] = '';
			} else {
				$sel = GETPOST($name, 'array');
				$v = mmimenu_normalize_value($def, $sel ? implode(',', $sel) : '-');
				$values[$name] = ($v === '' || $v === null) ? '-' : $v;
			}
			continue;
		}
		$raw = trim((string) GETPOST($name, 'alphanohtml'));
		if ($raw === '') {
			$values[$name] = '';
			continue;
		}
		$v = mmimenu_normalize_value($def, $raw);
		if ($v === null) {
			setEventMessages($langs->trans('ErrorBadValueForParameter', dol_escape_htmltag($raw), $langs->transnoentities($name)), null, 'errors');
			$action = '';
			break;
		}
		$values[$name] = (string) $v;
	}
	if ($action === 'update') {
		if (mmimenu_set_user_params($db, $object->id, $conf->entity, $values) > 0) {
			setEventMessages($langs->trans('SetupSaved'), null);
			header('Location: '.$_SERVER['PHP_SELF'].'?id='.$object->id);
			exit;
		}
		setEventMessages($db->lasterror(), null, 'errors');
	}
}

// Valeurs enregistrées de l'utilisateur affiché (pas forcément l'utilisateur connecté)
$stored = array();
$sql = "SELECT param, value FROM ".MAIN_DB_PREFIX."user_param WHERE fk_user = ".((int) $object->id)." AND entity = ".((int) $conf->entity)." AND param LIKE 'MMIMENU\\_%'";
$resql = $db->query($sql);
while ($resql && ($obj = $db->fetch_object($resql))) {
	$stored[$obj->param] = $obj->value;
}
$globals = array();
foreach ($arrayofparameters as $name => $def) {
	$globals[$name] = getDolGlobalString($name, '');
}
$globalEffective = mmimenu_effective_conf($arrayofparameters, $globals, array());

llxHeader('', $langs->trans('MMIMenuUserTab').' - '.$object->getFullName($langs));

$head = user_prepare_head($object);
print dol_get_fiche_head($head, 'mmimenu', $langs->trans('User'), -1, 'user');
$linkback = $user->hasRight('user', 'user', 'read') || $user->admin ? '<a href="'.DOL_URL_ROOT.'/user/list.php?restore_lastsearch_values=1">'.$langs->trans('BackToList').'</a>' : '';
dol_banner_tab($object, 'id', $linkback, $user->hasRight('user', 'user', 'read') || $user->admin);
print '<div class="underbanner clearboth"></div>';
print dol_get_fiche_end();

print '<div class="opacitymedium">'.$langs->trans('MMIMenuUserTabHelp').'</div><br>';

/**
 * Libellé lisible d'une valeur
 *
 * @param array     $def   Définition
 * @param mixed     $value Valeur
 * @param Translate $langs Langue
 * @return string
 */
function mmimenu_value_label($def, $value, $langs)
{
	$type = isset($def['type']) ? $def['type'] : 'string';
	if ($type === 'yesno') {
		return $langs->trans($value ? 'Yes' : 'No');
	}
	if ($type === 'array') {
		return isset($def['list'][$value]) ? $langs->trans($def['list'][$value]) : (string) $value;
	}
	if ($type === 'multiarray') {
		if ((string) $value === '') {
			return $langs->trans('None');
		}
		$out = array();
		foreach (explode(',', (string) $value) as $v) {
			$out[] = isset($def['list'][$v]) ? $langs->trans($def['list'][$v]) : $v;
		}
		return implode(', ', $out);
	}
	return (string) $value;
}

$form = new Form($db);
print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'?id='.$object->id.'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="update">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('Parameter').'</td><td>'.$langs->trans('MMIMenuGlobalValue').'</td><td>'.$langs->trans('MMIMenuUserValue').'</td></tr>';

$lastSep = '';
foreach ($arrayofparameters as $name => $def) {
	if (isset($def['type']) && $def['type'] === 'separator') {
		$lastSep = $name;
		continue;
	}
	if (!isset($userParams[$name])) {
		continue;
	}
	if ($lastSep !== '') {
		print '<tr class="liste_titre"><td colspan="3">'.$langs->trans($lastSep).'</td></tr>';
		$lastSep = '';
	}
	$type = $def['type'];
	$cur = isset($stored[$name]) ? $stored[$name] : '';
	$disabled = $canedit ? '' : ' disabled';
	print '<tr class="oddeven"><td>'.$form->textwithpicto($langs->trans($name), $langs->trans($name.'Tooltip') !== $name.'Tooltip' ? $langs->trans($name.'Tooltip') : '').'</td>';
	print '<td class="opacitymedium">'.dol_escape_htmltag(mmimenu_value_label($def, $globalEffective[$name], $langs)).'</td><td>';
	if ($type === 'yesno' || $type === 'array') {
		$options = $type === 'yesno' ? array('1' => 'Yes', '0' => 'No') : $def['list'];
		print '<select name="'.$name.'" class="flat minwidth200"'.$disabled.'>';
		print '<option value="">'.$langs->trans('MMIMenuUseGlobal').'</option>';
		$curNorm = mmimenu_normalize_value($def, $cur);
		foreach ($options as $k => $label) {
			$sel = ($curNorm !== null && (string) $curNorm === (string) $k) ? ' selected' : '';
			print '<option value="'.dol_escape_htmltag($k).'"'.$sel.'>'.$langs->trans($label).'</option>';
		}
		print '</select>';
	} elseif ($type === 'multiarray') {
		$isDefault = ($cur === '');
		$selected = (!$isDefault && $cur !== '-') ? explode(',', $cur) : array();
		print '<select name="'.$name.'_mode" class="flat"'.$disabled.' onchange="jQuery(\'#'.$name.'_wrap\').toggle(this.value !== \'default\');">';
		print '<option value="default"'.($isDefault ? ' selected' : '').'>'.$langs->trans('MMIMenuUseGlobal').'</option>';
		print '<option value="custom"'.(!$isDefault ? ' selected' : '').'>'.$langs->trans('MMIMenuCustom').'</option>';
		print '</select> ';
		$list = array();
		foreach ($def['list'] as $k => $label) {
			$list[$k] = $langs->trans($label);
		}
		print '<span id="'.$name.'_wrap"'.($isDefault ? ' style="display:none"' : '').'>';
		print $form->multiselectarray($name, $list, $selected, 0, 0, 'minwidth300', 0, 0, $disabled);
		print '</span>';
	} else {
		print '<input type="text" name="'.$name.'" class="flat '.($type === 'int' ? 'width75' : 'minwidth150').'" value="'.dol_escape_htmltag($cur).'" placeholder="'.dol_escape_htmltag((string) $globalEffective[$name]).'"'.$disabled.'>';
		if ($type === 'int') {
			print ' <span class="opacitymedium">ms</span>';
		}
	}
	print '</td></tr>';
}
print '</table>';

if ($canedit) {
	print '<div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div>';
}
print '</form>';

llxFooter();
$db->close();
