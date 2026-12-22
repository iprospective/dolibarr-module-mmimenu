<?php
/* Tests unitaires MMIMenu (RM4262), sans base : php8.3 test/unit/mmimenu_test.php */

$fails = 0;
function check($label, $ok)
{
	global $fails;
	echo ($ok ? 'OK  ' : 'KO  ').$label."\n";
	if (!$ok) {
		$fails++;
	}
}

$root = dirname(__DIR__, 2);
require $root.'/lib/mmimenu.lib.php';
$arrayofparameters = array();
$arrayofparametertabs = array();
require $root.'/core/parameters.inc.php';

// --- arbre
$liste = array(
	array('titre' => 'Tiers', 'url' => '/societe/index.php', 'level' => 0, 'enabled' => 1, 'prefix' => '<span class="fa"></span>'),
	array('titre' => 'Nouveau', 'url' => '/societe/card.php', 'level' => 1, 'enabled' => 1),
	array('titre' => 'Liste', 'url' => '/societe/list.php', 'level' => 1, 'enabled' => 1),
	array('titre' => 'Prospects', 'url' => '/societe/list.php?type=p', 'level' => 2, 'enabled' => 1),
	array('titre' => 'Interdit', 'url' => '/x.php', 'level' => 1, 'enabled' => 0),
	array('titre' => 'Enfant d\'interdit', 'url' => '/y.php', 'level' => 2, 'enabled' => 1),
	array('titre' => 'Contacts', 'url' => '/contact/list.php', 'level' => 0, 'enabled' => 1),
	array('titre' => 'Saut', 'url' => '/z.php', 'level' => 2, 'enabled' => 1),
);
$t = mmimenu_build_tree($liste, 0);
check('deux sections de niveau 0', count($t) === 2 && $t[0]['t'] === 'Tiers' && $t[1]['t'] === 'Contacts');
check('picto conservé au niveau 0', $t[0]['p'] === '<span class="fa"></span>');
check('trois enfants sous Tiers (dont le grisé)', count($t[0]['c']) === 3);
check('niveau 2 sous Liste', $t[0]['c'][1]['c'][0]['t'] === 'Prospects');
check('entrée non permise grisée, sans lien', $t[0]['c'][2]['e'] === 0 && $t[0]['c'][2]['u'] === '');
check('enfants d\'une entrée non permise jamais affichés', empty($t[0]['c'][2]['c']));
check('saut de niveau caché, comme le rendu natif eldy', !isset($t[1]['c']));
check('feuille sans clé c', !isset($t[0]['c'][0]['c']));
$h = mmimenu_build_tree($liste, 1);
check('MAIN_MENU_HIDE_UNAUTHORIZED : entrée non permise cachée', count($h[0]['c']) === 2);
check('arbre vide', mmimenu_build_tree(array(), 0) === array());
$grey2 = mmimenu_build_tree(array(array('titre' => 'A', 'url' => '/a', 'level' => 0, 'enabled' => 2)), 0);
check('enabled=2 (grisé natif) traité comme non permis', $grey2[0]['e'] === 0);

// --- menu principal ajouté aux liens qui n'en portent pas
check('mainmenu ajouté (leftmenu présent)', mmimenu_with_mainmenu('/product/list.php?leftmenu=product&type=0', 'products') === '/product/list.php?leftmenu=product&type=0&mainmenu=products');
check('mainmenu ajouté (sans paramètre)', mmimenu_with_mainmenu('/societe/card.php', 'companies') === '/societe/card.php?mainmenu=companies');
check('mainmenu existant gardé', mmimenu_with_mainmenu('/x.php?mainmenu=home&a=1', 'products') === '/x.php?mainmenu=home&a=1');
check('ancre conservée après le paramètre', mmimenu_with_mainmenu('/x.php?a=1#b', 'tools') === '/x.php?a=1&mainmenu=tools#b');
check('URL externe intacte', mmimenu_with_mainmenu('https://ex.fr/a', 'tools') === 'https://ex.fr/a');
check('URL vide intacte', mmimenu_with_mainmenu('', 'tools') === '');

// --- réglages effectifs
$g = array();
$e = mmimenu_effective_conf($arrayofparameters, $g, array());
check('défauts : survol, 500 ms, surimpression', $e['MMIMENU_TOP_MODE'] === 'hover' && $e['MMIMENU_TOP_CLOSE_DELAY'] === 500 && $e['MMIMENU_LEFT_MODE'] === 'overlay');
check('défaut des rappels', $e['MMIMENU_LEFT_RECALL'] === 'handle_click,handle_hover');
check('défauts : maintien après un lien du menu de gauche actif, aperçu à l\'arrivée désactivé', $e['MMIMENU_LEFT_STAY'] === 1 && $e['MMIMENU_LEFT_PEEK'] === 0);
$g = array('MMIMENU_TOP_MODE' => 'click', 'MMIMENU_TOP_CLOSE_DELAY' => '300');
$e = mmimenu_effective_conf($arrayofparameters, $g, array('MMIMENU_TOP_MODE' => 'hover', 'MMIMENU_TOP_CLOSE_DELAY' => '0'));
check('préférence utilisateur prioritaire', $e['MMIMENU_TOP_MODE'] === 'hover');
check('préférence « 0 » respectée', $e['MMIMENU_TOP_CLOSE_DELAY'] === 0);
$e = mmimenu_effective_conf($arrayofparameters, $g + array('MMIMENU_USER_PREFS' => '0'), array('MMIMENU_TOP_MODE' => 'hover'));
check('préférences coupées : valeur globale', $e['MMIMENU_TOP_MODE'] === 'click');
$e = mmimenu_effective_conf($arrayofparameters, array('MMIMENU_TOP_MODE' => 'nimporte'), array('MMIMENU_TOP_CLOSE_DELAY' => 'abc'));
check('valeur globale invalide : défaut', $e['MMIMENU_TOP_MODE'] === 'hover');
check('préférence invalide ignorée', $e['MMIMENU_TOP_CLOSE_DELAY'] === 500);
$e = mmimenu_effective_conf($arrayofparameters, array(), array('MMIMENU_LEFT_RECALL' => '-'));
check('rappels : « aucun » choisi explicitement', $e['MMIMENU_LEFT_RECALL'] === '');
$e = mmimenu_effective_conf($arrayofparameters, array(), array('MMIMENU_LEFT_RECALL' => 'shortcut,bidon,edge_hover'));
check('rappels : valeurs inconnues filtrées', $e['MMIMENU_LEFT_RECALL'] === 'shortcut,edge_hover');
$e = mmimenu_effective_conf($arrayofparameters, array(), array('MMIMENU_LEFT_PINNED' => '1'));
check('épinglé mémorisé', $e['MMIMENU_LEFT_PINNED'] === 1);
$e = mmimenu_effective_conf($arrayofparameters, array('MMIMENU_LEFT_PIN' => '0'), array('MMIMENU_LEFT_PINNED' => '1'));
check('épinglage interdit : jamais épinglé', $e['MMIMENU_LEFT_PINNED'] === 0);
$up = mmimenu_user_parameters($arrayofparameters);
check('réglages globaux seuls non surchargeables', !isset($up['MMIMENU_USER_PREFS']) && !isset($up['MMIMENU_CACHE_TTL']) && isset($up['MMIMENU_TOP_MODE']));

// --- traductions et descripteur
foreach (array('fr_FR', 'en_US') as $lang) {
	$file = file_get_contents($root.'/langs/'.$lang.'/mmimenu.lang');
	$missing = array();
	foreach ($arrayofparameters as $name => $def) {
		if (strpos($file, "\n".$name.' =') === false) {
			$missing[] = $name;
		}
		foreach (isset($def['list']) ? $def['list'] : array() as $label) {
			if (strpos($file, "\n".$label.' =') === false) {
				$missing[] = $label;
			}
		}
	}
	foreach ($arrayofparametertabs as $tab) {
		if (strpos($file, "\n".$tab['label'].' =') === false) {
			$missing[] = $tab['label'];
		}
	}
	check('libellés '.$lang.($missing ? ' (manque '.implode(', ', $missing).')' : ''), !$missing);
}
$desc = file_get_contents($root.'/core/modules/modMMIMenu.class.php');
check('descripteur : aucun gestionnaire de menus remplacé', strpos($desc, "'menus' => 1") === false);
check('descripteur : hook toprightmenu (avant le menu de gauche)', strpos($desc, "array('data' => array('toprightmenu')") !== false);
$pref = file_get_contents($root.'/ajax/pref.php');
check('ajax/pref.php : POST + jeton CSRF exigés', strpos($pref, "REQUEST_METHOD'] !== 'POST'") !== false && strpos($pref, "\$_SESSION['token']") !== false);
$js = file_get_contents($root.'/js/mmimenu.js');
check('script : cache sessionStorage versionné', strpos($js, 'o.version === C.version') !== false);
check('script et style versionnés dans l\'URL', strpos($desc, 'mmimenu.js?v=\'.$this->version') !== false && strpos($desc, 'mmimenu.css?v=\'.$this->version') !== false);

exit($fails ? 1 : 0);
