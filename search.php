<!DOCTYPE html>
<html lang="en">
<?php
include("connection/connect.php");  //include connection file
error_reporting(0);  // using to hide undefine undex errors
session_start(); //start temp session until logout/browser closed
require_once __DIR__ . "/includes/rec_ui.php"; // recommendation helpers

?>

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <!-- The above 3 meta tags *must* come first in the head; any other head content must come *after* these tags -->
    <meta name="description" content="">
    <meta name="author" content="">
    <link rel="icon" href="#">
    <title>Search - Online Food</title>
    <!-- Bootstrap core CSS -->
    <link href="css/bootstrap.min.css" rel="stylesheet">
    <link href="css/font-awesome.min.css" rel="stylesheet">
    <link href="css/animsition.min.css" rel="stylesheet">
    <link href="css/animate.css" rel="stylesheet">
    <!-- Custom styles for this template -->
    <link href="css/style.css" rel="stylesheet">
    <link href="css/recommendations.css" rel="stylesheet">
</head>

<body class="home">
    <div class="site-wrapper animsition" data-animsition-in="fade-in" data-animsition-out="fade-out">
        <!--header starts-->
        <header id="header" class="header-scroll top-header headrom">
            <!-- .navbar -->
            <nav class="navbar navbar-dark">
                <div class="container">
                    <button class="navbar-toggler hidden-lg-up" type="button" data-toggle="collapse"
                        data-target="#mainNavbarCollapse">&#9776;</button>
                    <a class="navbar-brand" href="index.php"> <img class="img-rounded" src="images/food-picky-logo.png"
                            alt=""> </a>
                    <div class="collapse navbar-toggleable-md  float-lg-right" id="mainNavbarCollapse">
                        <ul class="nav navbar-nav">
                            <li class="nav-item"> <a class="nav-link active" href="index.php">Home <span
                                        class="sr-only">(current)</span></a> </li>
                            <li class="nav-item"> <a class="nav-link active" href="restaurants.php">Restaurants <span
                                        class="sr-only"></span></a> </li>


                            <?php
                            if (empty($_SESSION["user_id"])) // if user is not login
                            {
                                echo '<li class="nav-item"><a href="login.php" class="nav-link active">login</a> </li>
							  <li class="nav-item"><a href="registration.php" class="nav-link active">signup</a> </li>';
                            } else {
                                //if user is login
                            
                                echo '<li class="nav-item"><a href="your_orders.php" class="nav-link active">your orders</a> </li>';
                                echo '<li class="nav-item"><a href="logout.php" class="nav-link active">logout</a> </li>';
                            }

                            ?>

                        </ul>

                    </div>
                </div>
            </nav>
            <!-- /.navbar -->
        </header>
        <section class="popular rec-section" style="padding-top:60px">
            <div class="container">
                <div class="title text-xs-center m-b-30"><h2>Search dishes</h2></div>
                <?php
                $q = isset($_GET["q"]) ? trim((string) $_GET["q"]) : "";
                $q = mb_substr($q, 0, 60);
                ?>
                <form class="search-box m-b-30" method="get" action="search.php">
                    <input class="form-control" type="search" name="q" maxlength="60" value="<?php echo rec_h($q); ?>" placeholder="pizza, biryani, paneer...">
                    <button class="btn theme-btn" type="submit">Search</button>
                </form>
                <?php
                if ($q !== "") {
                    // % and _ typed by the visitor are escaped so they are searched literally
                    $like = "%" . addcslashes($q, "%_\\") . "%";
                    $sql = "SELECT d.*, r.title AS restaurant FROM dishes d JOIN restaurant r ON r.rs_id = d.rs_id
                            WHERE d.title LIKE ? OR d.slogan LIKE ? OR r.title LIKE ?"
                         . (rec_is_ready($db) ? " OR d.description LIKE ? OR d.dish_category LIKE ?" : "")
                         . " ORDER BY (d.title LIKE ?) DESC, d.d_id LIMIT 24";
                    $stmt = $db->prepare($sql);
                    if (rec_is_ready($db)) { $stmt->bind_param("ssssss", $like, $like, $like, $like, $like, $like); }
                    else { $stmt->bind_param("ssss", $like, $like, $like, $like); }
                    $stmt->execute();
                    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    if ($rows) {
                        echo '<p class="text-xs-center">' . count($rows) . ' result(s) for <strong>' . rec_h($q) . '</strong></p><div class="row">';
                        foreach ($rows as $r) { echo rec_card($r); }
                        echo '</div>';
                    } else {
                        echo '<p class="text-xs-center">Nothing found for <strong>' . rec_h($q) . '</strong>. People are ordering these right now:</p><div class="row">';
                        foreach (rec_popular($db, 3, 30, array(), null, false, array("Drinks", "Sides")) as $r) { echo rec_card($r); }
                        echo '</div>';
                    }
                }
                ?>
            </div>
        </section>
        <!-- start: FOOTER -->
        <footer class="footer">
            <div class="container">
                <!-- top footer statrs -->
                <div class="row top-footer">
                    <div class="col-xs-12 col-sm-3 footer-logo-block color-gray">
                        <a href="#"> <img src="images/food-picky-logo.png" alt="Footer logo"> </a> <span>Order Delivery
                            &amp; Take-Out </span>
                    </div>

                    <div class="col-xs-12 col-sm-2 how-it-works-links color-gray">
                        <h5>How it Works</h5>
                        <ul>
                            <li>Enter your location </li>
                            <li>Choose restaurant </li>
                            <li>Choose meal </li>
                            <li>Pay via credit card </li>
                            <li>Wait for delivery </li>
                        </ul>
                    </div>

                    <div class="col-xs-12 col-sm-3 popular-locations color-gray">
                        <h5>Popular locations</h5>
                        <ul>

                            <li><a href="#">Katargam</a> </li>
                            <li><a href="#">Nana Varacha</a> </li>
                            <li><a href="#">Vesu</a> </li>
                            <li><a href="#">Varacha</a> </li>
                            <li><a href="#">Pal</a> </li>
                            <li><a href="#">Adajan</a> </li>
                        </ul>
                    </div>
                </div>
                <!--top footer ends -->
                <!-- bottom footer statrs -->
                <div class="bottom-footer">
                    <div class="row">
                        <div class="col-xs-12 col-sm-3 payment-options color-gray">
                            <h5>Payment Options</h5>
                            <ul>
                                <li>
                                    <a href="#"> <img src="images/paypal.png" alt="Paypal"> </a>
                                </li>
                                <li>
                                    <a href="#"> <img src="images/mastercard.png" alt="Mastercard"> </a>
                                </li>
                                <li>
                                    <a href="#"> <img src="images/maestro.png" alt="Maestro"> </a>
                                </li>
                                <li>
                                    <a href="#"> <img src="images/stripe.png" alt="Stripe"> </a>
                                </li>
                                <li>
                                    <a href="#"> <img src="images/bitcoin.png" alt="Bitcoin"> </a>
                                </li>
                            </ul>
                        </div>
                        <div class="col-xs-12 col-sm-4 address color-gray">
                            <h5>Address</h5>
                            <p>Surat</p>
                            <h5>Phone: <a href="">xxxxxxxxxx</a></h5>
                        </div>

                    </div>
                </div>
                <!-- bottom footer ends -->
            </div>
        </footer>
        <!-- end:Footer -->
    </div>
    <!--/end:Site wrapper -->
    <!-- Bootstrap core JavaScript
    ================================================== -->
    <script src="js/jquery.min.js"></script>
    <script src="js/tether.min.js"></script>
    <script src="js/bootstrap.min.js"></script>
    <script src="js/animsition.min.js"></script>
    <script src="js/bootstrap-slider.min.js"></script>
    <script src="js/jquery.isotope.min.js"></script>
    <script src="js/headroom.js"></script>
    <script src="js/foodpicky.min.js"></script>
</body>

</html>