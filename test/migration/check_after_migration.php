<?php
// Check after the migration: visibility per entity (getEntity) and rights of agentb per entity.
// Usage: php check_after_migration.php <htdocs>, run from a folder holding the conf/conf.php of the copy of the database.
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
	$u->loadRights('', 1);
	$r = isset($u->rights->multientity) ? $u->rights->multientity : null;
	echo "  agentb: entity.read=".(int) !empty($r->entity->read)." entity.write=".(int) !empty($r->entity->write)." thirdparty.read=".(int) !empty($r->thirdparty->read)." checkRight=".$mc->checkRight($u->id, $e)."\n";
}
