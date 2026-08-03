<?php
include('config.php'); 
echo isset($_SESSION['cart']) ? count($_SESSION['cart']) : 0;
?>