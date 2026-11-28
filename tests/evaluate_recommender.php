<?php
/**
 * Leave-one-out evaluation of the "customers also ordered" recommender.
 *
 *   php tests/evaluate_recommender.php
 *
 * For every order with >= 2 different dishes and every dish h in it:
 *   - take the order OUT of the database (inside a transaction that is rolled back at the end),
 *   - show the recommender the other dishes as a cart,
 *   - HIT if h appears in the top K.
 * Baseline = the K most popular dishes (not already in the cart).
 *
 * CAVEAT: the shipped orders are SYNTHETIC with planted habits (tools/build_seed.py), so this
 * measures "can the algorithm recover patterns that exist in the data", not real-world quality.
 */
require_once dirname(__FILE__) . '/../connection/connect.php';
require_once dirname(__FILE__) . '/../includes/recommender.php';
mysqli_report(MYSQLI_REPORT_OFF);

$Ks = array(3, 5);
$res = mysqli_query($db, "SELECT order_ref, d_id FROM users_orders WHERE d_id IS NOT NULL AND status IS NOT NULL AND status <> 'rejected' AND order_ref IS NOT NULL ORDER BY order_ref, d_id");
$orders = array();
while ($r = mysqli_fetch_assoc($res)) { $orders[$r['order_ref']][(int) $r['d_id']] = true; }
$orders = array_filter($orders, function ($o) { return count($o) >= 2; });

$hits = array(); $base = array(); $n = 0;
foreach ($Ks as $k) { $hits[$k] = 0; $base[$k] = 0; }

mysqli_begin_transaction($db);
foreach ($orders as $ref => $set) {
    $ids = array_keys($set);
    mysqli_query($db, "DELETE FROM users_orders WHERE order_ref = '" . mysqli_real_escape_string($db, $ref) . "'");
    foreach ($ids as $held) {
        $cart = array_values(array_diff($ids, array($held)));
        $n++;
        foreach ($Ks as $k) {
            $recs = array();
            foreach (rec_for_cart($db, $cart, null, $k) as $d) { $recs[] = (int) $d['d_id']; }
            if (in_array($held, $recs, true)) { $hits[$k]++; }
            $pop = array();
            foreach (rec_popular($db, $k, 3650, $cart) as $d) { $pop[] = (int) $d['d_id']; }
            if (in_array($held, $pop, true)) { $base[$k]++; }
        }
    }
    mysqli_query($db, "ROLLBACK"); mysqli_begin_transaction($db); // put the order back for the next round
}
mysqli_rollback($db);

printf("orders with >=2 dishes: %d | test cases (order, held-out dish): %d\n", count($orders), $n);
foreach ($Ks as $k) {
    printf("HitRate@%d   recommender %5.1f%%   popularity baseline %5.1f%%\n", $k, 100 * $hits[$k] / $n, 100 * $base[$k] / $n);
}
$after = mysqli_fetch_row(mysqli_query($db, "SELECT COUNT(*) FROM users_orders"));
echo "order lines after run (must equal before): " . $after[0] . "\n";
