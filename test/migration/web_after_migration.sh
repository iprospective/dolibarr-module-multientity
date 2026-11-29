#!/bin/bash
# CA-L8-2 : connexion et bascule d'un utilisateur transverse après migration. $1 vhost, $2 fichier mot de passe agentb, $3 dossier des cookies
H="Host: $1"; B=http://127.0.0.1; D=$3; mkdir -p $D
login() { J=$D/c_$1; rm -f $J
  T=$(curl -s -c $J -b $J -H "$H" "$B/index.php" | grep -oE 'name="token" value="[^"]+"' | head -1 | sed 's/.*value="//;s/"//')
  curl -s -o /dev/null -c $J -b $J -H "$H" --data-urlencode "token=$T" --data-urlencode "username=$1" --data-urlencode "password=$(cat $2)" ${3:+-d entity=$3} -d "actionlogin=login&loginfunction=loginfunction" "$B/index.php"; }
page() { curl -s -L -c $D/c_$1 -b $D/c_$1 -H "$H" "$B$2"; }
title() { page $1 /societe/list.php | grep -oE '<title>[^<]*' | sed 's/<title>//'; }
ck() { if [ "$2" = "$3" ]; then echo "  ok  $1"; else echo "  KO  $1 (attendu [$3], obtenu [$2])"; fi; }
switch() { TOK=$(page $1 /societe/list.php | grep -oE 'token=[a-f0-9]+' | head -1 | sed 's/token=//'); page $1 "/societe/list.php?action=switchentity&entity=$2&token=$TOK" >/dev/null; }
login agentb $2 1
ck "agentb connecté sur l'entité 1" "$(title agentb | grep -o 'ge MC')" "ge MC"
ck "icône de bascule présente (transverse)" "$(page agentb /societe/list.php | grep -c 'multientity-switch')" "1"
switch agentb 2
ck "bascule vers l'entité 2" "$(title agentb | grep -o 'Filiale MC B')" "Filiale MC B"
switch agentb 3
ck "bascule vers l'entité 3 désactivée refusée (reste sur 2)" "$(title agentb | grep -o 'Filiale MC B')" "Filiale MC B"
switch agentb 5
ck "bascule vers l'entité 5 hors groupe refusée (reste sur 2)" "$(title agentb | grep -o 'Filiale MC B')" "Filiale MC B"
login agentb $2 5
ck "connexion sur 5 refusée" "$(page agentb /index.php | grep -c 'name=\"username\"')" "1"
for p in /societe/list.php /product/list.php /custom/multientity/admin/setup.php; do
  out=$(page agentb $p); echo "  page $p erreurs PHP=$(echo "$out" | grep -ciE 'Fatal error|Warning:|Notice:|Deprecated:|Uncaught')"; done
