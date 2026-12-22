<?php
/* Copyright (C) 2026 MMI Mathieu Moulin iProspective <contact@iprospective.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \defgroup   mmimenu     Module MMIMenu
 * \brief      Volets multi-niveaux du menu du haut et menu de gauche escamotable, sur le menu eldy.
 * \file       mmimenu/core/modules/modMMIMenu.class.php
 * \ingroup    mmimenu
 */

include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Descripteur du module MMIMenu (RM4262).
 *
 * Le gestionnaire de menus reste eldy : le module n'en remplace aucun, il ajoute un script et une
 * feuille de style, l'arbre des sous-menus (ajax) et la configuration injectée en pied de page.
 */
class modMMIMenu extends DolibarrModules
{
	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $langs, $conf;

		$this->db = $db;
		$this->numero = 437833;
		$this->rights_class = 'mmimenu';
		$this->family = 'interface';
		$this->module_position = '90';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = 'MMIMenuDescription';
		$this->descriptionlong = 'MMIMenuDescriptionLong';
		$this->editor_name = 'iProspective';
		$this->editor_url = 'https://www.iprospective.fr';
		$this->version = '0.3.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'fa-bars';

		$this->module_parts = array(
			'triggers' => 0,
			// Version dans l'URL : chaque mise à jour du module est servie sans Ctrl+F5 (réactivation au déploiement)
			'css' => array('/mmimenu/css/mmimenu.css?v='.$this->version),
			'js' => array('/mmimenu/js/mmimenu.js?v='.$this->version),
			// printTopRightMenu (contexte « toprightmenu », toutes les pages à menu) : configuration effective
			// de l'utilisateur, posée AVANT le menu de gauche pour qu'il ne s'affiche pas puis disparaisse
			'hooks' => array('data' => array('toprightmenu'), 'entity' => '0'),
			'moduleforexternal' => 0,
		);

		$this->dirs = array();
		$this->config_page_url = array('setup.php@mmimenu');
		$this->hidden = false;
		$this->depends = array('modMMICommon');
		$this->requiredby = array();
		$this->conflictwith = array();
		$this->langfiles = array('mmimenu@mmimenu');
		$this->phpmin = array(7, 4);
		$this->need_dolibarr_version = array(19, -3);

		$this->const = array();

		// Préférences de l'utilisateur : onglet de sa fiche (lui-même, ou qui peut modifier les utilisateurs)
		$this->tabs = array(
			array('data' => 'user:+mmimenu:MMIMenuUserTab:mmimenu@mmimenu:getDolGlobalInt("MMIMENU_USER_PREFS"):/mmimenu/user.php?id=__ID__'),
		);

		$this->dictionaries = array();
		$this->boxes = array();
		$this->cronjobs = array();
		$this->rights = array();
		$this->menu = array();
	}

	/**
	 * Activation : constantes par défaut (réglages du module).
	 *
	 * @param  string $options Options
	 * @return int             1 si OK, <=0 sinon
	 */
	public function init($options = '')
	{
		$arrayofparameters = array();
		require __DIR__.'/../parameters.inc.php';
		$lib = __DIR__.'/../../../mmicommon/lib/mmi_parameters.lib.php';
		if (is_file($lib)) {
			require_once $lib;
			$this->const = mmi_parameters_merge_const($this->const, $arrayofparameters);
		} else {
			foreach ($arrayofparameters as $name => $param) {
				if (isset($param['default']) && (!isset($param['type']) || $param['type'] !== 'separator')) {
					$this->const[] = array($name, 'chaine', (string) $param['default'], '', 0, 'current', 0);
				}
			}
		}

		$this->remove($options);

		return $this->_init(array(), $options);
	}

	/**
	 * Désactivation : les réglages et les préférences des utilisateurs restent.
	 *
	 * @param  string $options Options
	 * @return int             1 si OK
	 */
	public function remove($options = '')
	{
		return $this->_remove(array(), $options);
	}
}
