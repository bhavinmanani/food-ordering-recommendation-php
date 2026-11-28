<?php
/**
 * includes/recommender.php - recommendation engine for the food ordering site.
 *
 * No machine-learning libraries: every suggestion comes from SQL counts over past orders and can be
 * explained to the customer in one sentence (the "reason" field of each result).
 *
 * Techniques used
 *   1. Popularity            most-ordered dishes in a recent time window (falls back to all time)
 *   2. Item-item similarity  "customers who ordered X also ordered Y". Each dish is described by the set of
 *                            orders (baskets) it appears in; two dishes are similar when their baskets overlap:
 *
 *                                 cosine(A,B) = |baskets(A) AND baskets(B)| / sqrt(|baskets(A)| * |baskets(B)|)
 *
 *                            The cosine is multiplied by co / (co + REC_SHRINK) so that a pair seen together only
 *                            once or twice cannot outrank a pair seen together many times.
 *   3. Personal history      the dishes a customer already ordered act as "seeds" for (2); dishes they already
 *                            ordered are not suggested again ("order again" is a separate list).
 *   4. Rules                 vegetarian customers/carts only get vegetarian suggestions; a cart without a drink or
 *                            dessert is nudged to "complete your meal"; brand-new dishes with no orders are
 *                            surfaced in a "new" list so they are not invisible (cold start).
 *
 * Every function returns a list of dish rows (d_id, rs_id, title, slogan, description, price, img, is_veg,
 * dish_category, restaurant) with two extra keys: 'reason' (text for the customer) and 'source'
 * ('together' | 'personal' | 'meal' | 'popular' | 'new' | 'again').
 *
 * If the database migration has not been run, every function returns an empty list instead of failing,
 * so the rest of the site keeps working.
 */

if (!defined('REC_SHRINK')) {
    define('REC_SHRINK', 2.0);          // confidence shrinkage, see header comment
}
if (!defined('REC_ALL_TIME_DAYS')) {
    define('REC_ALL_TIME_DAYS', 36500);
}

/* ------------------------------------------------------------------------------------------------
 * small helpers
 * ---------------------------------------------------------------------------------------------- */

/** SQL fragment: an order line that counts (not rejected by the restaurant). $a = table alias. */
function rec_ok_sql($a)
{
    return "($a.status IS NULL OR $a.status NOT IN ('rejected','NULL'))";
}

/** Has migrations/001_schema.sql been applied? (cached per request) */
function rec_is_ready($db)
{
    static $ready = null;
    if ($ready === null) {
        $ready = false;
        $r1 = mysqli_query($db, "SHOW COLUMNS FROM users_orders LIKE 'order_ref'");
        $r2 = mysqli_query($db, "SHOW COLUMNS FROM dishes LIKE 'is_veg'");
        if ($r1 && $r2 && mysqli_num_rows($r1) > 0 && mysqli_num_rows($r2) > 0) {
            $ready = true;
        }
    }
    return $ready;
}

/** Run a prepared SELECT and return all rows. Returns [] on any error (recommendations are optional). */
function rec_query($db, $sql, $types = '', $params = array())
{
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        return array();
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    if (!$stmt->execute()) {
        $stmt->close();
        return array();
    }
    $res = $stmt->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : array();
    $stmt->close();
    return $rows;
}

/** Clean a list of ids: ints > 0, unique. */
function rec_ids($ids)
{
    $out = array();
    foreach ((array)$ids as $id) {
        $id = (int)$id;
        if ($id > 0) {
            $out[$id] = $id;
        }
    }
    return array_values($out);
}

/** "?,?,?" placeholders and an i-string for a list of ids. */
function rec_in($ids)
{
    return array(implode(',', array_fill(0, count($ids), '?')), str_repeat('i', count($ids)));
}

/** Fetch full dish rows for the given ids, returned in the same order as $ids. */
function rec_fetch_dishes($db, $ids)
{
    $ids = rec_ids($ids);
    if (!$ids) {
        return array();
    }
    list($ph, $types) = rec_in($ids);
    $rows = rec_query(
        $db,
        "SELECT d.d_id, d.rs_id, d.title, d.slogan, d.description, d.price, d.img, d.is_veg, d.dish_category,
                r.title AS restaurant
           FROM dishes d JOIN restaurant r ON r.rs_id = d.rs_id
          WHERE d.d_id IN ($ph)",
        $types,
        $ids
    );
    $byId = array();
    foreach ($rows as $row) {
        $byId[(int)$row['d_id']] = $row;
    }
    $ordered = array();
    foreach ($ids as $id) {
        if (isset($byId[$id])) {
            $ordered[] = $byId[$id];
        }
    }
    return $ordered;
}

/** Attach reason/source to dish rows. $reasons: d_id => text. */
function rec_decorate($rows, $reasons, $source)
{
    foreach ($rows as $i => $row) {
        $id = (int)$row['d_id'];
        $rows[$i]['reason'] = isset($reasons[$id]) ? $reasons[$id] : '';
        $rows[$i]['source'] = $source;
    }
    return $rows;
}

/** Are all the given dishes vegetarian? (false for an empty list) */
function rec_all_veg($db, $ids)
{
    $ids = rec_ids($ids);
    if (!$ids) {
        return false;
    }
    list($ph, $types) = rec_in($ids);
    $rows = rec_query($db, "SELECT COUNT(*) AS total, SUM(is_veg) AS veg FROM dishes WHERE d_id IN ($ph)", $types, $ids);
    return $rows && (int)$rows[0]['total'] > 0 && (int)$rows[0]['total'] === (int)$rows[0]['veg'];
}

/** Merge $extra into $list without duplicates and without the excluded ids, up to $limit. */
function rec_merge($list, $extra, $limit, $exclude = array())
{
    $seen = array();
    foreach ($list as $row) {
        $seen[(int)$row['d_id']] = true;
    }
    foreach ($exclude as $id) {
        $seen[(int)$id] = true;
    }
    foreach ($extra as $row) {
        if (count($list) >= $limit) {
            break;
        }
        $id = (int)$row['d_id'];
        if (!isset($seen[$id])) {
            $seen[$id] = true;
            $list[] = $row;
        }
    }
    return $list;
}

/* ------------------------------------------------------------------------------------------------
 * 1. popularity
 * ---------------------------------------------------------------------------------------------- */

/**
 * Most-ordered dishes. Looks at the last $days days first, then widens to all time, then lists new dishes.
 * @param int[]    $exclude dish ids to leave out
 * @param int|null $resId   only dishes of this restaurant
 * @param string[] $skipCats dish categories to leave out (the home page skips 'Drinks' and 'Sides' so a cola
 *                           does not outrank real dishes)
 */
function rec_popular($db, $limit = 6, $days = 30, $exclude = array(), $resId = null, $vegOnly = false, $skipCats = array())
{
    if (!rec_is_ready($db) || $limit < 1) {
        return array();
    }
    $exclude = rec_ids($exclude);
    $result = array();

    foreach (array((int)$days, REC_ALL_TIME_DAYS) as $window) {
        if (count($result) >= $limit) {
            break;
        }
        $sql = "SELECT uo.d_id, COUNT(DISTINCT uo.order_ref) AS orders_cnt, SUM(uo.quantity) AS units
                  FROM users_orders uo JOIN dishes d ON d.d_id = uo.d_id
                 WHERE " . rec_ok_sql('uo') . " AND uo.date >= DATE_SUB(NOW(), INTERVAL ? DAY)";
        $types = 'i';
        $params = array($window);
        if ($resId !== null) {
            $sql .= " AND d.rs_id = ?";
            $types .= 'i';
            $params[] = (int)$resId;
        }
        if ($vegOnly) {
            $sql .= " AND d.is_veg = 1";
        }
        if ($skipCats) {
            $sql .= " AND d.dish_category NOT IN (" . implode(',', array_fill(0, count($skipCats), '?')) . ")";
            $types .= str_repeat('s', count($skipCats));
            $params = array_merge($params, array_values($skipCats));
        }
        $skip = $exclude;
        foreach ($result as $row) {
            $skip[] = (int)$row['d_id'];
        }
        $skip = rec_ids($skip);
        if ($skip) {
            list($ph, $t) = rec_in($skip);
            $sql .= " AND d.d_id NOT IN ($ph)";
            $types .= $t;
            $params = array_merge($params, $skip);
        }
        $sql .= " GROUP BY uo.d_id ORDER BY orders_cnt DESC, units DESC, uo.d_id ASC LIMIT ?";
        $types .= 'i';
        $params[] = (int)($limit - count($result));

        $stats = rec_query($db, $sql, $types, $params);
        $ids = array();
        $reasons = array();
        foreach ($stats as $s) {
            $id = (int)$s['d_id'];
            $ids[] = $id;
            $n = (int)$s['orders_cnt'];
            $reasons[$id] = $n . ($n === 1 ? ' order' : ' orders')
                . ($window >= REC_ALL_TIME_DAYS ? '' : ' in the last ' . $window . ' days');
        }
        $result = array_merge($result, rec_decorate(rec_fetch_dishes($db, $ids), $reasons, 'popular'));
    }

    if (count($result) < $limit) {   // cold start: nothing ordered yet, show the newest dishes
        $result = rec_merge($result, rec_new_dishes($db, $limit, $exclude, $resId, $vegOnly, $skipCats), $limit, $exclude);
    }
    return array_slice($result, 0, $limit);
}

/** Newest dishes (highest id first). Gives dishes without any orders a chance to be seen. */
function rec_new_dishes($db, $limit = 6, $exclude = array(), $resId = null, $vegOnly = false, $skipCats = array())
{
    if (!rec_is_ready($db) || $limit < 1) {
        return array();
    }
    $sql = "SELECT d.d_id FROM dishes d WHERE 1 = 1";
    $types = '';
    $params = array();
    if ($resId !== null) {
        $sql .= " AND d.rs_id = ?";
        $types .= 'i';
        $params[] = (int)$resId;
    }
    if ($vegOnly) {
        $sql .= " AND d.is_veg = 1";
    }
    if ($skipCats) {
        $sql .= " AND d.dish_category NOT IN (" . implode(',', array_fill(0, count($skipCats), '?')) . ")";
        $types .= str_repeat('s', count($skipCats));
        $params = array_merge($params, array_values($skipCats));
    }
    $exclude = rec_ids($exclude);
    if ($exclude) {
        list($ph, $t) = rec_in($exclude);
        $sql .= " AND d.d_id NOT IN ($ph)";
        $types .= $t;
        $params = array_merge($params, $exclude);
    }
    $sql .= " ORDER BY d.d_id DESC LIMIT ?";
    $types .= 'i';
    $params[] = (int)$limit;
    $ids = array();
    foreach (rec_query($db, $sql, $types, $params) as $r) {
        $ids[] = (int)$r['d_id'];
    }
    $rows = rec_fetch_dishes($db, $ids);
    $reasons = array();
    foreach ($rows as $row) {
        $reasons[(int)$row['d_id']] = 'New on the menu';
    }
    return rec_decorate($rows, $reasons, 'new');
}

/** Ids of the all-time top sellers (used for the "Bestseller" badge). */
function rec_bestseller_ids($db, $n = 8)
{
    $out = array();
    foreach (rec_popular($db, $n, REC_ALL_TIME_DAYS) as $row) {
        if ($row['source'] === 'popular') {
            $out[(int)$row['d_id']] = true;
        }
    }
    return $out;
}

/* ------------------------------------------------------------------------------------------------
 * 2. item-item similarity ("ordered together")
 * ---------------------------------------------------------------------------------------------- */

/**
 * Score candidate dishes by how often they were ordered together with the seed dishes.
 *
 * @param array $seedWeights d_id => weight (1.0 for a cart item; larger for dishes a customer re-orders often)
 * @param int[] $exclude     candidates to skip (normally the seeds themselves)
 * @return array candidate d_id => array('score' => float, 'seed' => d_id that contributed most, 'co' => int)
 *                sorted by score (highest first)
 */
function rec_cooccurrence($db, $seedWeights, $exclude = array(), $resId = null, $vegOnly = false)
{
    $seedIds = rec_ids(array_keys($seedWeights));
    if (!rec_is_ready($db) || !$seedIds) {
        return array();
    }
    $ok = array('a' => rec_ok_sql('a'), 'b' => rec_ok_sql('b'), 'x' => rec_ok_sql('x'), 'y' => rec_ok_sql('y'));
    list($phSeed, $tSeed) = rec_in($seedIds);

    $sql = "SELECT b.d_id AS cand, a.d_id AS seed, COUNT(DISTINCT a.order_ref) AS co,
                   (SELECT COUNT(DISTINCT x.order_ref) FROM users_orders x WHERE x.d_id = a.d_id AND {$ok['x']}) AS n_seed,
                   (SELECT COUNT(DISTINCT y.order_ref) FROM users_orders y WHERE y.d_id = b.d_id AND {$ok['y']}) AS n_cand
              FROM users_orders a
              JOIN users_orders b ON b.order_ref = a.order_ref AND b.d_id <> a.d_id
              JOIN dishes d       ON d.d_id = b.d_id
             WHERE a.d_id IN ($phSeed) AND {$ok['a']} AND {$ok['b']}";
    $types = $tSeed;
    $params = $seedIds;

    $skip = rec_ids(array_merge((array)$exclude, $seedIds));
    list($phSkip, $tSkip) = rec_in($skip);
    $sql .= " AND b.d_id NOT IN ($phSkip)";
    $types .= $tSkip;
    $params = array_merge($params, $skip);

    if ($resId !== null) {
        $sql .= " AND d.rs_id = ?";
        $types .= 'i';
        $params[] = (int)$resId;
    }
    if ($vegOnly) {
        $sql .= " AND d.is_veg = 1";
    }
    $sql .= " GROUP BY b.d_id, a.d_id";

    $scores = array();
    foreach (rec_query($db, $sql, $types, $params) as $row) {
        $co = (int)$row['co'];
        $nSeed = (int)$row['n_seed'];
        $nCand = (int)$row['n_cand'];
        if ($co < 1 || $nSeed < 1 || $nCand < 1) {
            continue;
        }
        $cosine = $co / sqrt($nSeed * $nCand);
        $sim = $cosine * ($co / ($co + REC_SHRINK));
        $contribution = (isset($seedWeights[(int)$row['seed']]) ? (float)$seedWeights[(int)$row['seed']] : 1.0) * $sim;
        $cand = (int)$row['cand'];
        if (!isset($scores[$cand])) {
            $scores[$cand] = array('score' => 0.0, 'seed' => (int)$row['seed'], 'co' => $co, 'best' => 0.0);
        }
        $scores[$cand]['score'] += $contribution;
        if ($contribution > $scores[$cand]['best']) {
            $scores[$cand]['best'] = $contribution;
            $scores[$cand]['seed'] = (int)$row['seed'];
            $scores[$cand]['co'] = $co;
        }
    }
    // highest score first; equal scores are ordered by dish id so results are deterministic
    $ids = array_keys($scores);
    usort($ids, function ($i, $j) use ($scores) {
        if ($scores[$i]['score'] == $scores[$j]['score']) {
            return $i - $j;
        }
        return ($scores[$i]['score'] < $scores[$j]['score']) ? 1 : -1;
    });
    $sorted = array();
    foreach ($ids as $id) {
        $sorted[$id] = $scores[$id];
    }
    return $sorted;
}

/** Title lookup helper: d_id => title. */
function rec_titles($db, $ids)
{
    $out = array();
    foreach (rec_fetch_dishes($db, $ids) as $row) {
        $out[(int)$row['d_id']] = $row['title'];
    }
    return $out;
}

/* ------------------------------------------------------------------------------------------------
 * 3. cart-based suggestions ("add to your order")
 * ---------------------------------------------------------------------------------------------- */

/**
 * Suggestions for what is currently in the cart.
 *   - dishes often ordered together with the cart items
 *   - "complete your meal": a popular drink / dessert / side of the same restaurant if the cart has none
 *   - otherwise popular dishes of the restaurant
 * @param int[]    $cartIds dish ids in the cart (may be empty)
 * @param int|null $resId   restrict suggestions to one restaurant (the menu page being viewed)
 */
function rec_for_cart($db, $cartIds, $resId = null, $limit = 4)
{
    if (!rec_is_ready($db) || $limit < 1) {
        return array();
    }
    $cartIds = rec_ids($cartIds);
    $vegOnly = rec_all_veg($db, $cartIds);
    $result = array();

    // (a) ordered together
    if ($cartIds) {
        $seeds = array();
        foreach ($cartIds as $id) {
            $seeds[$id] = 1.0;
        }
        $cf = rec_cooccurrence($db, $seeds, $cartIds, $resId, $vegOnly);
        $cf = array_slice($cf, 0, $limit, true);
        if ($cf) {
            $titles = rec_titles($db, array_column($cf, 'seed'));
            $reasons = array();
            foreach ($cf as $id => $info) {
                $seedTitle = isset($titles[$info['seed']]) ? $titles[$info['seed']] : 'your selection';
                $reasons[$id] = 'Often ordered with ' . $seedTitle;
            }
            $result = rec_decorate(rec_fetch_dishes($db, array_keys($cf)), $reasons, 'together');
        }
    }

    // (b) complete your meal: fill gaps in drinks / desserts / sides
    if ($cartIds && count($result) < $limit) {
        $have = array();
        foreach (rec_fetch_dishes($db, $cartIds) as $row) {
            $have[$row['dish_category']] = true;
        }
        $chosen = array_merge($cartIds, array_column($result, 'd_id'));
        $pool = rec_popular($db, 40, REC_ALL_TIME_DAYS, $chosen, $resId, $vegOnly);
        $label = array('Drinks' => 'a drink', 'Desserts' => 'a dessert', 'Sides' => 'a side');
        foreach (array('Drinks', 'Desserts', 'Sides') as $cat) {
            if (isset($have[$cat]) || count($result) >= $limit) {
                continue;
            }
            foreach ($pool as $row) {
                if ($row['dish_category'] === $cat) {
                    $row['reason'] = 'Complete your meal: add ' . $label[$cat];
                    $row['source'] = 'meal';
                    $result = rec_merge($result, array($row), $limit);
                    break;
                }
            }
        }
    }

    // (c) popular at this restaurant / overall
    if (count($result) < $limit) {
        $chosen = array_merge($cartIds, array_column($result, 'd_id'));
        $pop = rec_popular($db, $limit, 30, $chosen, $resId, $vegOnly);
        foreach ($pop as $i => $row) {
            if ($row['source'] === 'popular') {
                $pop[$i]['reason'] = $resId !== null ? 'Popular at this restaurant' : 'Popular right now';
            }
        }
        $result = rec_merge($result, $pop, $limit, $chosen);
    }
    return array_slice($result, 0, $limit);
}

/* ------------------------------------------------------------------------------------------------
 * 4. personal suggestions
 * ---------------------------------------------------------------------------------------------- */

/** The customer's past dishes: rows with d_id, times (number of orders), last (latest order date). */
function rec_user_history($db, $uid)
{
    if (!rec_is_ready($db)) {
        return array();
    }
    return rec_query(
        $db,
        "SELECT uo.d_id, COUNT(DISTINCT uo.order_ref) AS times, MAX(uo.date) AS last
           FROM users_orders uo JOIN dishes d ON d.d_id = uo.d_id
          WHERE uo.u_id = ? AND uo.d_id IS NOT NULL AND " . rec_ok_sql('uo') . "
          GROUP BY uo.d_id ORDER BY times DESC, last DESC, uo.d_id ASC",
        'i',
        array((int)$uid)
    );
}

/** "Order again": the customer's most re-ordered dishes. */
function rec_order_again($db, $uid, $limit = 4, $resId = null)
{
    $hist = rec_user_history($db, $uid);
    $ids = array();
    $reasons = array();
    foreach ($hist as $h) {
        $ids[] = (int)$h['d_id'];
        $n = (int)$h['times'];
        $reasons[(int)$h['d_id']] = 'You ordered this ' . $n . ($n === 1 ? ' time' : ' times');
    }
    $rows = rec_fetch_dishes($db, $ids);
    if ($resId !== null) {
        $rows = array_values(array_filter($rows, function ($r) use ($resId) {
            return (int)$r['rs_id'] === (int)$resId;
        }));
    }
    return array_slice(rec_decorate($rows, $reasons, 'again'), 0, $limit);
}

/**
 * "Recommended for you". Seeds = the customer's past dishes (re-ordered dishes weigh more).
 * Falls back to popularity for customers without history (cold start).
 */
function rec_for_user($db, $uid, $limit = 6, $resId = null)
{
    if (!rec_is_ready($db) || $limit < 1) {
        return array();
    }
    $hist = rec_user_history($db, $uid);
    if (!$hist) {
        $pop = rec_popular($db, $limit, 30, array(), $resId);
        foreach ($pop as $i => $row) {
            if ($row['source'] === 'popular') {
                $pop[$i]['reason'] = 'Popular right now';
            }
        }
        return $pop;
    }

    $seen = array();
    $seeds = array();
    foreach ($hist as $h) {
        $id = (int)$h['d_id'];
        $seen[] = $id;
        $seeds[$id] = 1.0 + log((int)$h['times']);   // 1 order -> 1.0, 3 orders -> 2.1, ...
    }
    $vegOnly = rec_all_veg($db, $seen);

    $result = array();
    $cf = array_slice(rec_cooccurrence($db, $seeds, $seen, $resId, $vegOnly), 0, $limit, true);
    if ($cf) {
        $titles = rec_titles($db, array_column($cf, 'seed'));
        $reasons = array();
        foreach ($cf as $id => $info) {
            $reasons[$id] = 'Because you ordered ' . (isset($titles[$info['seed']]) ? $titles[$info['seed']] : 'this before');
        }
        $result = rec_decorate(rec_fetch_dishes($db, array_keys($cf)), $reasons, 'personal');
    }

    // fill: popular dishes at the restaurant(s) the customer orders from most
    if (count($result) < $limit) {
        $favRes = rec_query(
            $db,
            "SELECT d.rs_id, r.title, COUNT(DISTINCT uo.order_ref) AS n
               FROM users_orders uo JOIN dishes d ON d.d_id = uo.d_id JOIN restaurant r ON r.rs_id = d.rs_id
              WHERE uo.u_id = ? AND " . rec_ok_sql('uo') . "
              GROUP BY d.rs_id, r.title ORDER BY n DESC, d.rs_id ASC LIMIT 2",
            'i',
            array((int)$uid)
        );
        foreach ($favRes as $fr) {
            if ($resId !== null && (int)$fr['rs_id'] !== (int)$resId) {
                continue;
            }
            $chosen = array_merge($seen, array_column($result, 'd_id'));
            $pop = rec_popular($db, $limit, REC_ALL_TIME_DAYS, $chosen, (int)$fr['rs_id'], $vegOnly);
            foreach ($pop as $i => $row) {
                $pop[$i]['reason'] = 'Popular at ' . $fr['title'] . ', which you order from';
                $pop[$i]['source'] = 'personal';
            }
            $result = rec_merge($result, $pop, $limit, $chosen);
        }
    }
    if (count($result) < $limit) {
        $chosen = array_merge($seen, array_column($result, 'd_id'));
        $pop = rec_popular($db, $limit, 30, $chosen, $resId, $vegOnly);
        foreach ($pop as $i => $row) {
            if ($row['source'] === 'popular') {
                $pop[$i]['reason'] = 'Popular right now';
            }
        }
        $result = rec_merge($result, $pop, $limit, $chosen);
    }
    return array_slice($result, 0, $limit);
}
