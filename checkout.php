<!DOCTYPE html>
<html lang="en">
<?php
include("connection/connect.php");
include_once 'product-action.php';
require_once __DIR__ . "/includes/rec_ui.php";
error_reporting(0);
session_start();
if (empty($_SESSION["user_id"])) {
    header('location:login.php');
} else {


    $item_total = 0;
    $cart = !empty($_SESSION["cart_item"]) ? $_SESSION["cart_item"] : array();
    foreach ($cart as $item) {
        $item_total += ($item["price"] * $item["quantity"]);
    }

    // Place the order: ONE order_ref for the whole basket, d_id stored per line, prepared statement.
    // (order_ref + d_id are what the recommender learns "bought together" from.)
    if (!empty($_POST['submit']) && !empty($cart)) {
        $uidInt = (int) $_SESSION["user_id"];
        $orderRef = 'W' . $uidInt . '-' . time() . '-' . bin2hex(random_bytes(2));
        $withIds = rec_is_ready($db);
        if ($withIds) {
            $ins = $db->prepare("insert into users_orders(u_id,d_id,order_ref,title,quantity,price) values(?,?,?,?,?,?)");
        } else {
            $ins = $db->prepare("insert into users_orders(u_id,title,quantity,price) values(?,?,?,?)");
        }
        $ok = true;
        foreach ($cart as $item) {
            $did = (int) $item["d_id"]; $qty = (int) $item["quantity"]; $pr = (float) $item["price"]; $ttl = (string) $item["title"];
            if ($withIds) { $ins->bind_param('iissid', $uidInt, $did, $orderRef, $ttl, $qty, $pr); }
            else          { $ins->bind_param('isid', $uidInt, $ttl, $qty, $pr); }
            $ok = $ins->execute() && $ok;
        }
        if ($ok) {
            $success = "Thankyou! Your Order Placed successfully!";
            unset($_SESSION["cart_item"]);
            $cart = array();
            $item_total = 0;
        }
    }
    ?>


    <head>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <!-- The above 3 meta tags *must* come first in the head; any other head content must come *after* these tags -->
        <meta name="description" content="">
        <meta name="author" content="">
        <link rel="icon" href="#">
        <title>Order Checkout</title>
        <!-- Bootstrap core CSS -->
        <link href="css/bootstrap.min.css" rel="stylesheet">
        <link href="css/font-awesome.min.css" rel="stylesheet">
        <link href="css/animsition.min.css" rel="stylesheet">
        <link href="css/animate.css" rel="stylesheet">
        <!-- Custom styles for this template -->
        <link href="css/style.css" rel="stylesheet">
    <link href="css/recommendations.css" rel="stylesheet">
    </head>

    <body>
        <div class="site-wrapper animsition" data-animsition-in="fade-in" data-animsition-out="fade-out">
            <div class="site-wrapper">
                <!--header starts-->
                <header id="header" class="header-scroll top-header headrom">
                    <!-- .navbar -->
                    <nav class="navbar navbar-dark">
                        <div class="container">
                            <button class="navbar-toggler hidden-lg-up" type="button" data-toggle="collapse"
                                data-target="#mainNavbarCollapse">&#9776;</button>
                            <a class="navbar-brand" href="index.php"> <img class="img-rounded"
                                    src="images/food-picky-logo.png" alt=""> </a>
                            <div class="collapse navbar-toggleable-md  float-lg-right" id="mainNavbarCollapse">
                                <ul class="nav navbar-nav">
                                    <li class="nav-item"> <a class="nav-link active" href="index.php">Home <span
                                                class="sr-only">(current)</span></a> </li>
                                    <li class="nav-item"> <a class="nav-link active" href="restaurants.php">Restaurants
                                            <span class="sr-only"></span></a> </li>

                                    <?php
                                    if (empty($_SESSION["user_id"])) {
                                        echo '<li class="nav-item"><a href="login.php" class="nav-link active">login</a> </li>
							  <li class="nav-item"><a href="registration.php" class="nav-link active">signup</a> </li>';
                                    } else {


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
                <div class="page-wrapper">
                    <div class="top-links">
                        <div class="container">
                            <ul class="row links">

                                <li class="col-xs-12 col-sm-4 link-item"><span>1</span><a href="restaurants.php">Choose
                                        Restaurant</a></li>
                                <li class="col-xs-12 col-sm-4 link-item "><span>2</span><a href="#">Pick Your favorite
                                        food</a></li>
                                <li class="col-xs-12 col-sm-4 link-item active"><span>3</span><a href="checkout.php">Order
                                        and Pay online</a></li>
                            </ul>
                        </div>
                    </div>

                    <div class="container">

                        <span style="color:green;">
                            <?php echo $success; ?>
                        </span>

                    </div>




                    <div class="container m-t-30">
                        <form action="" method="post">
                            <div class="widget clearfix">

                                <div class="widget-body">
                                    <form method="post" action="#">
                                        <div class="row">

                                            <div class="col-sm-12">
                                                <div class="cart-totals margin-b-20">
                                                    <div class="cart-totals-title">
                                                        <h4>Cart Summary</h4>
                                                    </div>
                                                    <div class="cart-totals-fields">

                                                        <table class="table">
                                                            <tbody>



                                                                <tr>
                                                                    <td>Cart Subtotal</td>
                                                                    <td> <?php echo "₹" . $item_total; ?></td>
                                                                </tr>
                                                                <tr>
                                                                    <td>Shipping &amp; Handling</td>
                                                                    <td>free shipping</td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="text-color"><strong>Total</strong></td>
                                                                    <td class="text-color"><strong>
                                                                            <?php echo "₹" . $item_total; ?></strong></td>
                                                                </tr>
                                                            </tbody>




                                                        </table>
                                                    </div>
                                                </div>
                                                <!--cart summary-->
                                                <?php if (!empty($cart)) { echo rec_mini_list("Customers also ordered", rec_for_cart($db, array_keys($cart), null, 3)); } ?>
                                                <div class="payment-option">
                                                    <ul class=" list-unstyled">
                                                        <li>
                                                            <label class="custom-control custom-radio  m-b-20">
                                                                <input name="mod" id="radioStacked1" checked value="COD"
                                                                    type="radio" class="custom-control-input"> <span
                                                                    class="custom-control-indicator"></span> <span
                                                                    class="custom-control-description">Payment on
                                                                    delivery</span>
                                                                <br> <span>Please send your cheque to Store Name, Store
                                                                    Street, Store Town, Store State / County, Store
                                                                    Postcode.</span> </label>
                                                        </li>
                                                        <li>
                                                            <label class="custom-control custom-radio  m-b-10">
                                                                <input name="mod" type="radio" value="paypal" disabled
                                                                    class="custom-control-input"> <span
                                                                    class="custom-control-indicator"></span> <span
                                                                    class="custom-control-description">Paypal <img
                                                                        src="images/paypal.jpg" alt="" width="90"></span>
                                                            </label>
                                                        </li>
                                                    </ul>
                                                    <p class="text-xs-center"> <input type="submit"
                                                            onclick="return confirm('Are you sure?');" name="submit"
                                                            class="btn btn-outline-success btn-block" value="Order now">
                                                    </p>
                                                </div>
                                    </form>
                                </div>
                            </div>

                    </div>
                </div>
                </form>
            </div>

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

    <?php
}
?>