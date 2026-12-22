<?php

// Onglets de la page de configuration (moteur mmicommon RM4001). Chaque séparateur nomme son onglet.
$arrayofparametertabs = array(
	'top'=>array('label'=>'MMIMenuTabTop'),
	'left'=>array('label'=>'MMIMenuTabLeft'),
	'general'=>array('label'=>'MMIMenuTabGeneral'),
);

// Paramètres du module. Source unique pour le setup, l'activation et les préférences utilisateur :
// 'user'=>1 = l'utilisateur peut surcharger la valeur dans l'onglet « Menu » de sa fiche (RM4262).
$arrayofparameters = array(
	// Menu du haut : volets multi-niveaux bâtis sur l'arbre eldy
	'MMIMENU_TOP_SEP'=>array('type'=>'separator', 'enabled'=>1, 'tab'=>'top'),
	'MMIMENU_TOP_MODE'=>array('type'=>'array', 'enabled'=>1, 'default'=>'hover', 'user'=>1,
		'list'=>array('hover'=>'MMIMenuTopModeHover', 'click'=>'MMIMenuTopModeClick', 'off'=>'MMIMenuTopModeOff')),
	'MMIMENU_TOP_OPEN_DELAY'=>array('type'=>'int', 'enabled'=>1, 'default'=>80, 'user'=>1),
	'MMIMENU_TOP_CLOSE_DELAY'=>array('type'=>'int', 'enabled'=>1, 'default'=>500, 'user'=>1),
	'MMIMENU_TOP_AIM'=>array('type'=>'yesno', 'enabled'=>1, 'default'=>1, 'user'=>1),

	// Menu de gauche (contextuel) : natif, posé en surimpression et escamotable
	'MMIMENU_LEFT_SEP'=>array('type'=>'separator', 'enabled'=>1, 'tab'=>'left'),
	'MMIMENU_LEFT_MODE'=>array('type'=>'array', 'enabled'=>1, 'default'=>'overlay', 'user'=>1,
		'list'=>array('overlay'=>'MMIMenuLeftModeOverlay', 'native'=>'MMIMenuLeftModeNative')),
	'MMIMENU_LEFT_RECALL'=>array('type'=>'multiarray', 'enabled'=>1, 'default'=>'handle_click,handle_hover', 'user'=>1,
		'list'=>array('handle_click'=>'MMIMenuRecallHandleClick', 'handle_hover'=>'MMIMenuRecallHandleHover',
			'edge_hover'=>'MMIMenuRecallEdgeHover', 'shortcut'=>'MMIMenuRecallShortcut')),
	'MMIMENU_LEFT_OPEN_DELAY'=>array('type'=>'int', 'enabled'=>1, 'default'=>150, 'user'=>1),
	'MMIMENU_LEFT_CLOSE_DELAY'=>array('type'=>'int', 'enabled'=>1, 'default'=>500, 'user'=>1),
	'MMIMENU_LEFT_SHORTCUT'=>array('type'=>'string', 'enabled'=>1, 'default'=>'Alt+M', 'user'=>1),
	'MMIMENU_LEFT_PIN'=>array('type'=>'yesno', 'enabled'=>1, 'default'=>1, 'user'=>1),
	// Maintien : après un lien cliqué dans le menu de gauche, il reste affiché sur la page suivante tant
	// que la souris est dessus (indépendant de l'aperçu)
	'MMIMENU_LEFT_STAY'=>array('type'=>'yesno', 'enabled'=>1, 'default'=>1, 'user'=>1),
	// Aperçu : à l'arrivée sur une page, le menu reste affiché ce délai puis se replie (sauf souris dessus)
	'MMIMENU_LEFT_PEEK'=>array('type'=>'yesno', 'enabled'=>1, 'default'=>0, 'user'=>1),
	'MMIMENU_LEFT_PEEK_DELAY'=>array('type'=>'int', 'enabled'=>1, 'default'=>1000, 'user'=>1),

	// Général
	'MMIMENU_GENERAL_SEP'=>array('type'=>'separator', 'enabled'=>1, 'tab'=>'general'),
	'MMIMENU_USER_PREFS'=>array('type'=>'yesno', 'enabled'=>1, 'default'=>1),
	'MMIMENU_CACHE_TTL'=>array('type'=>'int', 'enabled'=>1, 'default'=>600),
	'MMIMENU_MIN_WIDTH'=>array('type'=>'int', 'enabled'=>1, 'default'=>768),
);
