<?php
// Contrôle après migration : visibilité par entité (getEntity) et droits de agentb par entité.
// Usage : php check_after_migration.php <htdocs>, depuis un dossier qui contient le conf/conf.php de la copie de base.
define('NOSESSION', 1); define('NOREQUIREMENU', 1); define('NOREQUIREHTML', 1);
require_once $argv[1].'/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
global $mc;
echo "mc=".(is_object($mc) ? get_class($mc) : 'none')." isMultiEntity=".(int) isMultiEntity()."\n";
foreach (array(1, 2, 3, 5) as $e) {
	$conf->entity = $e;
	$mc->setValues($conf);
	echo "entity $e: societe=".getEntity('societe')." product=".getEntity('product')." stock=".getEntity('stock')." bank_account=".getEntity('bank_account')." invoicenumber=".getEntity('invoicenumber')."\n";
	$u = new User($db);
	$u->fetch(0, 'agentb');
	if (method_exists($u, 'loadRights')) { $u->loadRights('', 1); } else { $u->getrights('', 1); }
	$r = isset($u->rights->multientity) ? $u->rights->multientity : null;
	echo "  agentb: entity.read=".(int) !empty($r->entity->read)." entity.write=".(int) !empty($r->entity->write)." thirdparty.read=".(int) !empty($r->thirdparty->read)." checkRight=".$mc->checkRight($u->id, $e)."\n";
}
