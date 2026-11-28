<?php
/**
 * rec_ui.php - HTML helpers that draw recommendation cards.
 * Needs includes/recommender.php (loaded below) and a mysqli connection in $db.
 *
 * Every dynamic value is escaped with htmlspecialchars, so a dish title such as <script>
 * entered by an admin cannot run in a customer's browser.
 */
require_once dirname(__FILE__) . '/recommender.php';

function rec_h($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** One dish card with a one-click "Add" form (posts to dishes.php, which owns the cart). */
function rec_card($d)
{
    $id    = (int) $d['d_id'];
    $rs    = (int) $d['rs_id'];
    $veg   = !empty($d['is_veg']);
    $img   = 'admin/Res_img/dishes/' . rawurlencode($d['img']);
    $html  = '<div class="col-xs-12 col-sm-6 col-md-4 food-item rec-item">';
    $html .= '<div class="food-item-wrap rec-card">';
    $html .= '<div class="figure-wrap bg-image" data-image-src="' . rec_h($img) . '">';
    $html .= '<span class="rec-diet ' . ($veg ? 'veg' : 'nonveg') . '" title="' . ($veg ? 'Vegetarian' : 'Non-vegetarian') . '"></span>';
    $html .= '</div><div class="content">';
    $html .= '<h5><a href="dishes.php?res_id=' . $rs . '#dish-' . $id . '">' . rec_h($d['title']) . '</a></h5>';
    if (!empty($d['restaurant'])) {
        $html .= '<div class="rec-rest">' . rec_h($d['restaurant']) . '</div>';
    }
    $html .= '<div class="product-name">' . rec_h($d['slogan']) . '</div>';
    if (!empty($d['reason'])) {
        $html .= '<div class="rec-reason"><i class="fa fa-lightbulb-o"></i> ' . rec_h($d['reason']) . '</div>';
    }
    $html .= '<form class="price-btn-block" method="post" action="dishes.php?res_id=' . $rs . '&amp;action=add&amp;id=' . $id . '">';
    $html .= '<span class="price">&#8377;' . rec_h($d['price']) . '</span>';
    $html .= '<input type="hidden" name="quantity" value="1">';
    $html .= '<button type="submit" class="btn theme-btn-dash pull-right">Add</button>';
    $html .= '</form></div></div></div>';
    return $html;
}

/** A titled row of cards. Returns '' when there is nothing to show (section simply disappears). */
function rec_section($title, $subtitle, $rows, $extraClass = '')
{
    if (empty($rows)) {
        return '';
    }
    $html  = '<section class="popular rec-section ' . rec_h($extraClass) . '"><div class="container">';
    $html .= '<div class="title text-xs-center m-b-30"><h2>' . rec_h($title) . '</h2>';
    if ($subtitle !== '') {
        $html .= '<p class="lead">' . rec_h($subtitle) . '</p>';
    }
    $html .= '</div><div class="row">';
    foreach ($rows as $r) {
        $html .= rec_card($r);
    }
    return $html . '</div></div></section>';
}

/** Compact list variant for the cart sidebar / checkout. */
function rec_mini_list($title, $rows)
{
    if (empty($rows)) {
        return '';
    }
    $html = '<div class="widget rec-mini"><div class="widget-heading"><h3 class="widget-title text-dark">' . rec_h($title) . '</h3><div class="clearfix"></div></div><div class="widget-body">';
    foreach ($rows as $d) {
        $id = (int) $d['d_id'];
        $rs = (int) $d['rs_id'];
        $html .= '<form class="rec-mini-row" method="post" action="dishes.php?res_id=' . $rs . '&amp;action=add&amp;id=' . $id . '">';
        $html .= '<input type="hidden" name="quantity" value="1">';
        $html .= '<span class="rec-diet ' . (!empty($d['is_veg']) ? 'veg' : 'nonveg') . '"></span>';
        $html .= '<span class="rec-mini-name">' . rec_h($d['title']) . '<small>' . rec_h($d['reason']) . '</small></span>';
        $html .= '<span class="price">&#8377;' . rec_h($d['price']) . '</span>';
        $html .= '<button type="submit" class="btn btn-xs theme-btn-dash">Add</button></form>';
    }
    return $html . '</div></div>';
}
