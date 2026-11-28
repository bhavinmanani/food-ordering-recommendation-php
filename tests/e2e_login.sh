#!/bin/bash
# Logged-in flow: temp user -> add to cart -> checkout -> order rows -> personalised home. Cleans up after itself.
B=http://127.0.0.1:8080; J=$(mktemp); pass=0; fail=0; DB="mysql online_rest -N -e"
ok(){ if [ "$2" = "1" ]; then echo "PASS $1"; pass=$((pass+1)); else echo "FAIL $1"; fail=$((fail+1)); fi; }
has(){ grep -q -- "$1" <<<"$2" && echo 1 || echo 0; }
$DB "DELETE FROM users WHERE username='e2e_tmp'; INSERT INTO users(username,f_name,l_name,email,phone,password,address) VALUES('e2e_tmp','E','T','e2e@example.com','1234567890',MD5('secret1'),'x');"
UID_=$($DB "SELECT u_id FROM users WHERE username='e2e_tmp'")
before=$($DB "SELECT COUNT(*) FROM users_orders")
curl -s -c $J -b $J -o /dev/null -d 'username=e2e_tmp&password=secret1&submit=login' $B/login.php
curl -s -c $J -b $J -o /dev/null -d 'quantity=2' "$B/dishes.php?res_id=100&action=add&id=102"
curl -s -c $J -b $J -o /dev/null -d 'quantity=1' "$B/dishes.php?res_id=100&action=add&id=107"
ck=$(curl -s -c $J -b $J $B/checkout.php); ok "checkout page opens when logged in" $(has 'Cart Summary' "$ck")
ok "checkout shows cart-based suggestions" $(has 'Customers also ordered' "$ck")
ok_page=$(curl -s -c $J -b $J -d 'submit=Order now&mod=COD' $B/checkout.php); ok "order success message" $(has 'Order Placed successfully' "$ok_page")
rows=$($DB "SELECT COUNT(*) FROM users_orders WHERE u_id=$UID_"); ok "2 order lines saved (got $rows)" $([ "$rows" = 2 ] && echo 1 || echo 0)
refs=$($DB "SELECT COUNT(DISTINCT order_ref) FROM users_orders WHERE u_id=$UID_"); ok "both lines share ONE order_ref" $([ "$refs" = 1 ] && echo 1 || echo 0)
nid=$($DB "SELECT COUNT(*) FROM users_orders WHERE u_id=$UID_ AND d_id IN (102,107)"); ok "d_id stored on lines" $([ "$nid" = 2 ] && echo 1 || echo 0)
again=$(curl -s -c $J -b $J $B/checkout.php); ok "cart emptied after order (total is 0)" $(has '₹0<' "$again")
h=$(curl -s -b $J -c $J $B/index.php); ok "home shows 'Order again'" $(has 'Order again' "$h"); ok "home shows 'Recommended for you'" $(has 'Recommended for you' "$h")
sec=$(python3 -c "import sys,re;h=sys.stdin.read();i=h.find('Recommended for you');s=h[i:h.find('</section>',i)];print(s)" <<<"$h")
titles=$(grep -o '<h5><a [^>]*>[^<]*</a></h5>' <<<"$sec")
ok "Recommended section is non-empty" $(has 'rec-card' "$sec")
ok "Recommended section excludes the dishes just ordered" $([ "$(has 'Paneer Tikka Pizza' "$titles")$(has 'Choco Lava Cake' "$titles")" = 00 ] && echo 1 || echo 0)
$DB "DELETE FROM users_orders WHERE u_id=$UID_; DELETE FROM users WHERE u_id=$UID_;"
after=$($DB "SELECT COUNT(*) FROM users_orders"); ok "cleanup restored order count ($before)" $([ "$before" = "$after" ] && echo 1 || echo 0)
rm -f $J; echo "e2e_login: $pass passed, $fail failed"; [ $fail = 0 ]
