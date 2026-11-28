<?php
/**
 * tests/test_recommender.php - checks the recommendation engine against the database.
 *
 *   php tests/test_recommender.php
 *
 * Needs the database from README step "Getting started" (schema migration + both seeds applied).
 * The test never leaves data behind: everything it inserts is rolled back.
 *
 * Idea: the engine computes similarities with SQL joins. Here the same numbers are recomputed a second,
 * completely different way (plain PHP loops over the raw order rows). If both agree, the SQL is correct.
 */
chdir(dirname(__DIR__));
require 'connection/connect.php';
require 'includes/recommender.php';

$pass = 0;
$fail = 0;
function check($ok, $label, $detail = '')
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  PASS  $label\n";
    } else {
        $fail++;
        echo "  FAIL  $label" . ($detail !== '' ? "  -> $detail" : '') . "\n";
    }
}

/** Independent re-implementation: returns cand => score for the given seeds (weights default 1). */
function oracle_scores($db, $seedWeights, $exclude = array(), $resId = null, $vegOnly = false)
{
    $baskets = array();   // order_ref => set of d_id
    $res = mysqli_query($db, "SELECT uo.order_ref, uo.d_id FROM users_orders uo
                               WHERE uo.d_id IS NOT NULL AND (uo.status IS NULL OR uo.status NOT IN ('rejected','NULL'))");
    while ($r = mysqli_fetch_assoc($res)) {
        $baskets[$r['order_ref']][(int)$r['d_id']] = true;
    }
    $dish = array();
    $res = mysqli_query($db, "SELECT d_id, rs_id, is_veg FROM dishes");
    while ($r = mysqli_fetch_assoc($res)) {
        $dish[(int)$r['d_id']] = $r;
    }
    $n = array();         // d_id => number of baskets containing it
    foreach ($baskets as $set) {
        foreach ($set as $d => $_) {
            $n[$d] = isset($n[$d]) ? $n[$d] + 1 : 1;
        }
    }
    $skip = array_flip(array_merge($exclude, array_keys($seedWeights)));
    $scores = array();
    foreach ($seedWeights as $seed => $w) {
        $co = array();
        foreach ($baskets as $set) {
            if (!isset($set[$seed])) {
                continue;
            }
            foreach ($set as $d => $_) {
                if ($d !== $seed) {
                    $co[$d] = isset($co[$d]) ? $co[$d] + 1 : 1;
                }
            }
        }
        foreach ($co as $cand => $c) {
            if (isset($skip[$cand]) || !isset($dish[$cand])) {
                continue;
            }
            if ($resId !== null && (int)$dish[$cand]['rs_id'] !== (int)$resId) {
                continue;
            }
            if ($vegOnly && !(int)$dish[$cand]['is_veg']) {
                continue;
            }
            $sim = ($c / sqrt($n[$seed] * $n[$cand])) * ($c / ($c + REC_SHRINK));
            $scores[$cand] = (isset($scores[$cand]) ? $scores[$cand] : 0) + $w * $sim;
        }
    }
    return $scores;
}

echo "== 0. database is ready\n";
check(rec_is_ready($db), 'migration applied (order_ref, is_veg present)');
$cnt = mysqli_fetch_row(mysqli_query($db, "SELECT COUNT(DISTINCT order_ref) FROM users_orders WHERE d_id IS NOT NULL"));
check((int)$cnt[0] >= 50, 'at least 50 orders with dish ids exist (found ' . $cnt[0] . ')');

echo "== 1. item-item similarity matches the independent brute-force computation\n";
$dishIds = array();
$res = mysqli_query($db, "SELECT DISTINCT d_id FROM users_orders WHERE d_id IS NOT NULL ORDER BY d_id");
while ($r = mysqli_fetch_row($res)) {
    $dishIds[] = (int)$r[0];
}
$mismatch = 0;
$checked = 0;
foreach ($dishIds as $seed) {
    $engine = rec_cooccurrence($db, array($seed => 1.0));
    $oracle = oracle_scores($db, array($seed => 1.0));
    $checked++;
    if (count($engine) !== count($oracle)) {
        $mismatch++;
        continue;
    }
    foreach ($engine as $cand => $info) {
        if (!isset($oracle[$cand]) || abs($oracle[$cand] - $info['score']) > 1e-9) {
            $mismatch++;
            break;
        }
    }
}
check($mismatch === 0, "single-seed scores identical for all $checked dishes", "$mismatch dishes differ");

// multi-seed carts with weights, restaurant filter, veg filter
$cases = array(
    array(array(100 => 1.0, 108 => 1.0), null, false),
    array(array(119 => 1.0, 125 => 1.0, 131 => 2.0), 102, false),
    array(array(102 => 1.0), 100, true),
    array(array(18 => 1.0 + log(2), 20 => 1.0), null, true),
);
foreach ($cases as $i => $c) {
    list($seeds, $resId, $veg) = $c;
    $engine = rec_cooccurrence($db, $seeds, array(), $resId, $veg);
    $oracle = oracle_scores($db, $seeds, array(), $resId, $veg);
    $same = count($engine) === count($oracle);
    foreach ($engine as $cand => $info) {
        if (!isset($oracle[$cand]) || abs($oracle[$cand] - $info['score']) > 1e-9) {
            $same = false;
        }
    }
    check($same, 'multi-seed case ' . ($i + 1) . ' (weights/restaurant/veg filters) matches', count($engine) . ' vs ' . count($oracle) . ' candidates');
}
$sortedOk = true;
$prev = INF;
foreach (rec_cooccurrence($db, array(100 => 1.0)) as $info) {
    if ($info['score'] > $prev + 1e-12) {
        $sortedOk = false;
    }
    $prev = $info['score'];
}
check($sortedOk, 'results are sorted by score, highest first');

echo "== 2. popularity matches independent count\n";
$expected = array();
$res = mysqli_query($db, "SELECT d_id, COUNT(DISTINCT order_ref) c FROM users_orders
                           WHERE d_id IS NOT NULL AND (status IS NULL OR status NOT IN ('rejected','NULL'))
                             AND date >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY d_id");
while ($r = mysqli_fetch_assoc($res)) {
    $expected[(int)$r['d_id']] = (int)$r['c'];
}
arsort($expected);
$topCount = reset($expected);
$pop = rec_popular($db, 5, 30);
check($pop && preg_match('/^(\d+) orders? in the last 30 days$/', $pop[0]['reason'], $m) && (int)$m[1] === $topCount,
    'most popular dish count equals independent count (' . $topCount . ')');
$counts = array();
foreach ($pop as $row) {
    preg_match('/^(\d+)/', $row['reason'], $m);
    $counts[] = (int)$m[1];
}
$desc = $counts;
rsort($desc);
check($counts === $desc, 'popular list is sorted by order count');
$noDrinks = rec_popular($db, 10, 30, array(), null, false, array('Drinks', 'Sides'));
$bad = array_filter($noDrinks, function ($r) {
    return in_array($r['dish_category'], array('Drinks', 'Sides'), true);
});
check(count($noDrinks) > 0 && !$bad, 'category filter removes Drinks and Sides');

echo "== 3. rules and invariants\n";
$cart = array(100);   // Margherita Pizza (vegetarian)
$rec = rec_for_cart($db, $cart, 100, 4);
check(count($rec) > 0 && count($rec) <= 4, 'cart suggestions returned, at most the limit (' . count($rec) . ')');
$ids = array_column($rec, 'd_id');
check(count($ids) === count(array_unique($ids)), 'no duplicate suggestions');
check(!in_array(100, array_map('intval', $ids), true), 'cart items are never suggested');
$otherRest = array_filter($rec, function ($r) {
    return (int)$r['rs_id'] !== 100;
});
check(!$otherRest, 'restaurant filter respected (all from restaurant 100)');
$nonVeg = array_filter($rec, function ($r) {
    return !(int)$r['is_veg'];
});
check(!$nonVeg, 'vegetarian cart gets only vegetarian suggestions');
check(isset($rec[0]['reason']) && $rec[0]['reason'] !== '', 'every suggestion carries a reason: "' . $rec[0]['reason'] . '"');

$mealCart = rec_for_cart($db, array(101, 106), 100, 6);   // Farmhouse + Cheesy Garlic Bread: no drink, no dessert
$hasMeal = array_filter($mealCart, function ($r) {
    return $r['source'] === 'meal' || $r['dish_category'] === 'Drinks' || $r['dish_category'] === 'Desserts';
});
check((bool)$hasMeal, 'cart without drink/dessert is nudged to complete the meal');

$empty = rec_for_cart($db, array(), 101, 3);
check(count($empty) === 3, 'empty cart still gets popular dishes of the restaurant');

$userRec = rec_for_user($db, 1001, 6);
$hist = array_column(rec_user_history($db, 1001), 'd_id');
$overlap = array_filter($userRec, function ($r) use ($hist) {
    return in_array($r['d_id'], $hist);
});
check(count($userRec) > 0 && !$overlap, 'personal list does not repeat dishes the customer already ordered');
$cold = rec_for_user($db, 987654, 5);
check(count($cold) === 5 && $cold[0]['source'] === 'popular', 'customer with no history gets popular dishes (cold start)');

// vegetarian customers: find a demo customer whose whole history is vegetarian
$vegUser = null;
$res = mysqli_query($db, "SELECT uo.u_id FROM users_orders uo JOIN dishes d ON d.d_id = uo.d_id
                           WHERE uo.order_ref LIKE 'DEMO-%' GROUP BY uo.u_id HAVING SUM(d.is_veg = 0) = 0 AND COUNT(*) >= 4 LIMIT 1");
if ($res && ($r = mysqli_fetch_row($res))) {
    $vegUser = (int)$r[0];
}
if ($vegUser) {
    $vr = rec_for_user($db, $vegUser, 8);
    $nv = array_filter($vr, function ($r) {
        return !(int)$r['is_veg'];
    });
    check(count($vr) > 0 && !$nv, "all-vegetarian customer #$vegUser gets only vegetarian suggestions");
} else {
    check(false, 'a vegetarian demo customer exists for the rule test (run seed/003_demo_orders.sql)');
}

echo "== 4. orders the restaurant rejected are ignored (transaction, rolled back)\n";
mysqli_begin_transaction($db);
// two dishes that have never been ordered together: Margherita(100) and an Idli Sambar-style dish -> look them up
$a = 100;
$b = (int)mysqli_fetch_row(mysqli_query($db, "SELECT d_id FROM dishes WHERE title = 'Rasmalai (2 pcs)'"))[0];
$before = rec_cooccurrence($db, array($a => 1.0));
$sc0 = isset($before[$b]) ? $before[$b]['score'] : 0.0;
$stmt = $db->prepare("INSERT INTO users_orders (u_id, d_id, order_ref, title, quantity, price, status) VALUES (1001, ?, 'TEST-REJ', 'x', 1, 1, 'rejected')");
foreach (array($a, $b) as $d) {
    $stmt->bind_param('i', $d);
    $stmt->execute();
}
$after = rec_cooccurrence($db, array($a => 1.0));
$sc1 = isset($after[$b]) ? $after[$b]['score'] : 0.0;
check(abs($sc0 - $sc1) < 1e-12, 'a rejected order does not change similarity scores');
$db->query("UPDATE users_orders SET status = 'closed' WHERE order_ref = 'TEST-REJ'");
$after2 = rec_cooccurrence($db, array($a => 1.0));
$sc2 = isset($after2[$b]) ? $after2[$b]['score'] : 0.0;
check($sc2 > $sc1, 'the same order counts once it is accepted (score ' . round($sc1, 4) . ' -> ' . round($sc2, 4) . ')');
mysqli_rollback($db);
$left = mysqli_fetch_row(mysqli_query($db, "SELECT COUNT(*) FROM users_orders WHERE order_ref = 'TEST-REJ'"));
check((int)$left[0] === 0, 'test data rolled back');

echo "== 5. robustness\n";
check(rec_cooccurrence($db, array()) === array(), 'no seeds -> empty result, no error');
check(rec_for_cart($db, array(0, -5, 'abc'), null, 3) !== null, 'garbage ids are ignored safely');
$evil = rec_for_cart($db, array("1 OR 1=1; DROP TABLE dishes; --"), null, 3);
$still = mysqli_fetch_row(mysqli_query($db, "SELECT COUNT(*) FROM dishes"));
check((int)$still[0] > 0, 'SQL in an id value cannot hurt the database');

echo "\nResult: $pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
