<?php
/* Copyright (C) 2026 MMI Mathieu Moulin iProspective <contact@iprospective.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    mmimenu/class/actions_mmimenu.class.php
 * \ingroup mmimenu
 * \brief   Hooks : configuration effective de l'utilisateur injectée dans l'en-tête (RM4262).
 */

/**
 * Hooks MMIMenu
 */
class ActionsMMIMenu
{
	/** @var DoliDB */
	public $db;
	/** @var string */
	public $error = '';
	/** @var array */
	public $errors = array();
	/** @var array */
	public $results = array();
	/** @var string */
	public $resprints = '';

	/**
	 * @param DoliDB $db Base
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Menu haut droit (exécuté avant la génération du menu de gauche) : la configuration lue par
	 * js/mmimenu.js (window.mmimenuConf) et la classe du body posée tout de suite, sans attendre
	 * la fin de la page. Rien hors pages internes, hors eldy, en popup, en impression ou sans
	 * utilisateur connecté.
	 *
	 * @param array  $parameters  Paramètres du hook
	 * @param object $object      Objet
	 * @param string $action      Action
	 * @param object $hookmanager HookManager
	 * @return int
	 */
	public function printTopRightMenu($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $user, $langs;

		static $done = false;
		if ($done || !isModEnabled('mmimenu') || empty($user->id) || !empty($user->socid)) {
			return 0;
		}
		if (GETPOST('dol_openinpopup', 'aZ09') || GETPOST('optioncss', 'aZ09') === 'print' || !empty($conf->dol_use_jmobile)) {
			return 0;
		}
		dol_include_once('/mmimenu/lib/mmimenu.lib.php');
		if (!mmimenu_is_eldy()) {
			return 0;
		}
		$done = true;
		$langs->load('mmimenu@mmimenu');

		$c = mmimenu_conf_for_user($user);
		$js = array(
			'version' => mmimenu_tree_version($this->db, $user, $langs),
			'treeUrl' => dol_buildpath('/mmimenu/ajax/tree.php', 1),
			'prefUrl' => dol_buildpath('/mmimenu/ajax/pref.php', 1),
			'token' => currentToken(),
			'userId' => (int) $user->id,
			'cacheTtl' => (int) $c['MMIMENU_CACHE_TTL'],
			'minWidth' => (int) $c['MMIMENU_MIN_WIDTH'],
			'top' => array(
				'mode' => $c['MMIMENU_TOP_MODE'],
				'openDelay' => (int) $c['MMIMENU_TOP_OPEN_DELAY'],
				'closeDelay' => (int) $c['MMIMENU_TOP_CLOSE_DELAY'],
				'aim' => (int) $c['MMIMENU_TOP_AIM'],
			),
			'left' => array(
				'mode' => $c['MMIMENU_LEFT_MODE'],
				'recall' => $c['MMIMENU_LEFT_RECALL'] === '' ? array() : explode(',', $c['MMIMENU_LEFT_RECALL']),
				'openDelay' => (int) $c['MMIMENU_LEFT_OPEN_DELAY'],
				'closeDelay' => (int) $c['MMIMENU_LEFT_CLOSE_DELAY'],
				'shortcut' => (string) $c['MMIMENU_LEFT_SHORTCUT'],
				'pin' => (int) $c['MMIMENU_LEFT_PIN'],
				'pinned' => (int) $c['MMIMENU_LEFT_PINNED'],
				'stay' => (int) $c['MMIMENU_LEFT_STAY'],
				'peek' => (int) $c['MMIMENU_LEFT_PEEK'],
				'peekDelay' => (int) $c['MMIMENU_LEFT_PEEK_DELAY'],
			),
			'i18n' => array(
				'dashboard' => $langs->trans('Dashboard'),
				'menu' => $langs->trans('MMIMenuLeftHandle'),
				'pin' => $langs->trans('MMIMenuPin'),
				'unpin' => $langs->trans('MMIMenuUnpin'),
				'close' => $langs->trans('Close'),
			),
		);
		$early = '';
		if ($js['left']['mode'] === 'overlay') {
			$pinned = $js['left']['pin'] && $js['left']['pinned'];
			$cls = $pinned ? array('mmimenu-left-pinned') : array('mmimenu-left-overlay');
			$early = 'if (window.innerWidth >= '.((int) $js['minWidth']).') { var mmc = '.json_encode($cls).';';
			if (!$pinned) {
				// Maintien : un lien du menu de gauche vient d'être cliqué (marque de sessionStorage, 15 s) ;
				// sinon aperçu. Classes posées avant le menu : affiché d'emblée, sans glissement.
				$early .= ' var mms = false;';
				if ($js['left']['stay']) {
					$early .= ' try { var mmt = +window.sessionStorage.getItem("mmimenu.stay"); window.sessionStorage.removeItem("mmimenu.stay");'
						.' mms = mmt > 0 && Date.now() - mmt < 15000; } catch (e) {}';
				}
				$early .= ' if (mms) { mmc.push("mmimenu-left-open", "mmimenu-left-peek", "mmimenu-left-stay"); }';
				if ($js['left']['peek'] && $js['left']['peekDelay'] > 0) {
					$early .= ' else { mmc.push("mmimenu-left-open", "mmimenu-left-peek"); }';
				}
			}
			$early .= ' mmc.forEach(function (c) { document.body.classList.add(c); }); }';
		}
		$this->resprints = '<script>window.mmimenuConf = '.json_encode($js, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP).'; '.$early.'</script>';
		return 0;
	}
}
