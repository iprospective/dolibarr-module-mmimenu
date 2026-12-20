<?php
// Usage : php8.3 test/integration/nav_setup.php <htdocs> <fichier-info> &   puis   node test/integration/nav.js <fichier-info> <dossier-captures>   puis   touch <fichier-info>.done
// Base de DÉVELOPPEMENT uniquement : tout est remis en l état à la fin (constantes, module, utilisateur).
// Banc navigateur RM4262 sur la base de DEV locale : bascule temporaire sur eldy, active mmimenu,
// utilisateur admin de test ; attend <info>.done puis remet tout en l'état.
$htdocs = $argv[1]; $info = $argv[2];
define('NOREQUIREMENU',1);define('NOLOGIN',1);define('NOREQUIREHTML',1);define('NOSESSION',1);
chdir($htdocs);
require $htdocs.'/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/translate.class.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
$langs = new Translate('', $conf); $langs->setDefaultLang('fr_FR');
$r=$db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."user WHERE admin=1 AND statut=1 ORDER BY rowid LIMIT 1"); $o=$db->fetch_object($r);
$user = new User($db); $user->fetch($o->rowid); $user->getrights();
$names = array('MAIN_MENU_STANDARD_FORCED','MAIN_MENUFRONT_STANDARD_FORCED','MAIN_MENU_SMARTPHONE_FORCED','MAIN_MENUFRONT_SMARTPHONE_FORCED','MAIN_MENU_STANDARD',
	'MAIN_HIDE_LEFT_MENU','MAIN_MODULE_DROPDOWNMENU','MAIN_MODULE_DROPDOWNMENU_MENUS','MAIN_MODULE_DROPDOWNMENU_CSS','MAIN_MODULE_DROPDOWNMENU_JS','MAIN_MODULE_DROPDOWNMENU_HOOKS','MAIN_MODULE_DROPDOWNMENU_MODULEFOREXTERNAL');
$saved = array();
foreach ($names as $n) { $q=$db->query("SELECT value FROM ".MAIN_DB_PREFIX."const WHERE name='".$n."' AND entity=1"); $x=$db->fetch_object($q); $saved[$n] = $x ? $x->value : null; }
$ddm = getDolGlobalInt('MAIN_MODULE_DROPDOWNMENU');
$uid = 0;
try {
	foreach ($names as $n) { if ($n !== 'MAIN_MENU_STANDARD') dolibarr_del_const($db, $n, 1); }
	dolibarr_set_const($db, 'MAIN_MENU_STANDARD', 'eldy_menu.php', 'chaine', 0, '', 1);
	$res = activateModule('modMMIMenu', 1, 1);
	if (!empty($res['errors'])) throw new Exception('activation: '.implode(',', $res['errors']));
	$u = new User($db); $u->login='zzrm4262nav'.getmypid(); $u->lastname='Test menu'; $u->admin=1; $u->employee=1;
	$pass = bin2hex(random_bytes(8));
	$uid = $u->create($user); if ($uid <= 0) throw new Exception('user: '.$u->error);
	$u->setPassword($user, $pass); $u->addrights(0, "allmodules");
	file_put_contents($info, json_encode(array('login'=>$u->login,'pass'=>$pass,'uid'=>$uid)));
	$t = time(); while (!file_exists($info.'.done') && time()-$t < 600) sleep(1);
} catch (Throwable $e) { file_put_contents($info, json_encode(array('error'=>$e->getMessage()))); }
// remise en l'état
if ($uid > 0) { $db->query("DELETE FROM ".MAIN_DB_PREFIX."user_param WHERE fk_user=".(int)$uid); $d=new User($db); $d->fetch($uid); $d->delete($user); }
unActivateModule('modMMIMenu');
$db->query("DELETE FROM ".MAIN_DB_PREFIX."const WHERE name LIKE 'MMIMENU\\_%' OR name LIKE 'MAIN\\_MODULE\\_MMIMENU%'");
foreach ($saved as $n=>$v) { if ($v === null) dolibarr_del_const($db, $n, 1); else dolibarr_set_const($db, $n, $v, 'chaine', 0, '', 1); }
echo "restauré: ".json_encode($saved)." dropdownmenu=".$ddm."\n";
@unlink($info.'.done');
