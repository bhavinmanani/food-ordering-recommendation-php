<?php
// admin/add_menu.php - add a dish (the sidebar linked to this file, but it did not exist).
// Uses a prepared statement and checks the admin session, unlike most older admin pages.
include("../connection/connect.php");
session_start();
if (empty($_SESSION["adm_id"])) {
    header("location:index.php");
    exit;
}
function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

$cats = array('Starters', 'Main Course', 'Sides', 'Desserts', 'Drinks');
$msg = '';
if (isset($_POST['submit'])) {
    $rs    = (int) ($_POST['res_name'] ?? 0);
    $title = trim($_POST['d_name'] ?? '');
    $slog  = trim($_POST['about'] ?? '');
    $desc  = trim($_POST['description'] ?? '');
    $price = (float) ($_POST['price'] ?? 0);
    $cat   = in_array($_POST['dish_category'] ?? '', $cats, true) ? $_POST['dish_category'] : 'Main Course';
    $veg   = isset($_POST['is_veg']) ? 1 : 0;
    $file  = $_FILES['file'] ?? null;

    $ext = $file ? strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) : '';
    $okImg = $file && $file['error'] === UPLOAD_ERR_OK && $file['size'] < 1000000
          && in_array($ext, array('jpg', 'jpeg', 'png', 'gif'), true)
          && @getimagesize($file['tmp_name']) !== false;   // really an image, not just renamed

    if ($rs <= 0 || $title === '' || $slog === '' || $price <= 0) {
        $msg = '<div class="alert alert-danger">Restaurant, name, short text and a price above 0 are required.</div>';
    } elseif (!$okImg) {
        $msg = '<div class="alert alert-danger">Upload a real jpg/png/gif image under 1 MB.</div>';
    } else {
        $name = uniqid() . '.' . $ext;
        move_uploaded_file($file['tmp_name'], "Res_img/dishes/" . $name);
        $st = $db->prepare("INSERT INTO dishes (rs_id,title,slogan,description,dish_category,is_veg,price,img) VALUES (?,?,?,?,?,?,?,?)");
        $st->bind_param('issssids', $rs, $title, $slog, $desc, $cat, $veg, $price, $name);
        $msg = $st->execute()
            ? '<div class="alert alert-success">Dish added. It shows on the restaurant menu and is available to the recommender immediately.</div>'
            : '<div class="alert alert-danger">Could not save the dish (did you run migrations/001_schema.sql?).</div>';
    }
}
$rests = mysqli_query($db, "SELECT rs_id, title FROM restaurant ORDER BY title");
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Add dish - Admin</title><link href="../css/bootstrap.min.css" rel="stylesheet"></head>
<body><div class="container" style="max-width:640px;margin-top:30px">
<p><a href="all_menu.php">&larr; All dishes</a></p>
<h3>Add a dish</h3><?php echo $msg; ?>
<form method="post" enctype="multipart/form-data">
  <div class="form-group"><label>Restaurant</label><select name="res_name" class="form-control" required>
    <?php while ($r = mysqli_fetch_assoc($rests)) { echo '<option value="' . (int) $r['rs_id'] . '">' . h($r['title']) . '</option>'; } ?></select></div>
  <div class="form-group"><label>Dish name</label><input name="d_name" class="form-control" maxlength="100" required></div>
  <div class="form-group"><label>Short text</label><input name="about" class="form-control" maxlength="150" required></div>
  <div class="form-group"><label>Description</label><textarea name="description" class="form-control" rows="2"></textarea></div>
  <div class="form-group"><label>Category</label><select name="dish_category" class="form-control">
    <?php foreach ($cats as $c) { echo '<option>' . h($c) . '</option>'; } ?></select></div>
  <div class="form-group"><label>Price (&#8377;)</label><input name="price" type="number" step="0.01" min="1" class="form-control" required></div>
  <div class="form-group"><label><input type="checkbox" name="is_veg" checked> Vegetarian</label></div>
  <div class="form-group"><label>Image (jpg/png/gif, max 1 MB)</label><input type="file" name="file" class="form-control" required></div>
  <button name="submit" class="btn btn-success">Save dish</button>
</form></div></body></html>
