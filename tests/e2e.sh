#!/bin/bash
# End-to-end HTTP checks. Needs: php -S 127.0.0.1:8080 running in the project folder, DB seeded.
# Creates one throw-away order for demo user and removes it again.  usage: bash tests/e2e.sh [mysql-args]
B=http://127.0.0.1:8080; J=$(mktemp); pass=0; fail=0
ok(){ if [ "$2" = "1" ]; then echo "PASS $1"; pass=$((pass+1)); else echo "FAIL $1"; fail=$((fail+1)); fi; }
has(){ grep -q -- "$1" <<<"$2" && echo 1 || echo 0; }
home=$(curl -s $B/index.php);                      ok "home shows Popular section" $(has 'Popular Dishes of the Month' "$home")
ok "home has no fake '198 reviews'" $([ "$(has '198 reviews' "$home")" = 0 ] && echo 1 || echo 0)
ok "home has cards with Add button" $(has 'class="food-item-wrap rec-card"' "$home")
ok "cold-start: no 'Recommended for you' when logged out" $([ "$(has 'Recommended for you' "$home")" = 0 ] && echo 1 || echo 0)
d=$(curl -s "$B/dishes.php?res_id=100");           ok "menu shows category headings" $(has 'menu-cat-title' "$d")
ok "menu has per-dish anchors" $(has 'id="dish-' "$d")
inj=$(curl -s -o /dev/null -w '%{http_code}' "$B/dishes.php?res_id=1'%20OR%20'1'='1"); ok "res_id injection string does not crash (HTTP 200)" $([ "$inj" = 200 ] && echo 1 || echo 0)
# add to cart (anonymous session) then check suggestions
curl -s -c $J -b $J -o /dev/null -d 'quantity=2' "$B/dishes.php?res_id=100&action=add&id=102"
c=$(curl -s -b $J -c $J "$B/dishes.php?res_id=100"); ok "cart sidebar lists Paneer Tikka Pizza" $(has 'Paneer Tikka Pizza' "$c")
ok "cart-aware suggestions appear" $(has 'Goes well with your cart' "$c")
curl -s -c $J -b $J -o /dev/null -d 'quantity=-5' "$B/dishes.php?res_id=100&action=add&id=104"
curl -s -c $J -b $J -o /dev/null -d 'quantity=abc' "$B/dishes.php?res_id=100&action=add&id=9999999"
c2=$(curl -s -b $J -c $J "$B/dishes.php?res_id=100"); ok "bad quantity/unknown dish do not break the page" $(has 'Your Shopping Cart' "$c2")
s=$(curl -s "$B/search.php?q=biryani");            ok "search finds biryani" $(has 'Biryani' "$s")
s2=$(curl -s "$B/search.php?q=%25");               ok "search treats % literally (no match-all)" $([ "$(has 'result(s) for' "$s2")" = 0 ] && echo 1 || echo 0)
s3=$(curl -s "$B/search.php?q=%3Cscript%3Ealert(1)%3C/script%3E"); ok "search output is escaped (XSS)" $([ "$(has '<script>alert' "$s3")" = 0 ] && echo 1 || echo 0)
co=$(curl -s -b $J -c $J -o /dev/null -w '%{http_code} %{redirect_url}' "$B/checkout.php"); ok "checkout redirects anonymous user to login" $(has 'login.php' "$co")
rm -f $J; echo "e2e: $pass passed, $fail failed"; [ $fail = 0 ]
