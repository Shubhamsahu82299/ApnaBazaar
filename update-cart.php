<?php
// Session & DB Connection Initialize
include('includes/config.php');

header('Content-Type: application/json');

// Check required parameters
if (!isset($_POST['id']) || !isset($_POST['change'])) {
  echo json_encode(['success' => false, 'message' => 'Invalid request parameters']);
  exit;
}

$id = intval($_POST['id']);
$change = intval($_POST['change']);

if ($id <= 0 || $change === 0) {
  echo json_encode(['success' => false, 'message' => 'Invalid product ID or quantity change']);
  exit;
}

if (!isset($_SESSION['cart'])) {
  $_SESSION['cart'] = [];
}

if (isset($_SESSION['cart'][$id])) {
  $newQty = $_SESSION['cart'][$id]['quantity'] + $change;

  if ($newQty <= 0) {
    unset($_SESSION['cart'][$id]);
    $newQty = 0;
  } else {
    // Check stock if variant or product stock exists
    $v_id = isset($_SESSION['cart'][$id]['variant_id']) ? $_SESSION['cart'][$id]['variant_id'] : null;

    if ($v_id && function_exists('checkVariantStock')) {
      if (!checkVariantStock($con, $v_id, $newQty)) {
        echo json_encode(['success' => false, 'message' => 'Requested quantity exceeds available stock']);
        exit;
      }
    } elseif (function_exists('checkProductStock')) {
      if (!checkProductStock($con, $id, $newQty)) {
        echo json_encode(['success' => false, 'message' => 'Requested quantity exceeds available stock']);
        exit;
      }
    }

    $_SESSION['cart'][$id]['quantity'] = $newQty;
  }

  // Calculate updated total cart items & total price
  $totalItems = 0;
  $totalPrice = 0;
  foreach ($_SESSION['cart'] as $c_id => $item) {
    $totalItems += $item['quantity'];
    $totalPrice += ($item['quantity'] * $item['price']);
  }

  echo json_encode([
    'success' => true,
    'newQty' => $newQty,
    'cartCount' => $totalItems,
    'cartTotal' => $totalPrice,
    'message' => 'Cart quantity updated successfully'
  ]);
  exit;
} else {
  echo json_encode(['success' => false, 'message' => 'Product not found in cart']);
  exit;
}
?>