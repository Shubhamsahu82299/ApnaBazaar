<?php
include('includes/config.php');

// Ensure stock management functions are globally loaded for this script
if (file_exists('includes/stock-management.php')) {
    include_once('includes/stock-management.php');
}

// Fallback helper functions if stock-management.php is missing
if (!function_exists('checkVariantStock')) {
    function checkVariantStock($con, $variant_id, $qty) {
        $stmt = $con->prepare("SELECT stock FROM product_variants WHERE id = ?");
        $stmt->bind_param("i", $variant_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return ($res && $res['stock'] >= $qty);
    }
}

if (!function_exists('checkProductStock')) {
    function checkProductStock($con, $product_id, $qty) {
        $stmt = $con->prepare("SELECT productAvailability FROM products WHERE id = ?");
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return ($res && $res['productAvailability'] === 'In Stock');
    }
}

header('Content-Type: application/json');

// Validate input
$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
$action = isset($_POST['action']) ? $_POST['action'] : '';
$qty = isset($_POST['quantity']) ? intval($_POST['quantity']) : 1;
$variant_id = isset($_POST['variant_id']) ? intval($_POST['variant_id']) : 0;

if ($id <= 0) {
    echo json_encode(['error' => 'Invalid product ID']);
    exit;
}

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

try {
    switch ($action) {
        case 'add':
            if (isset($_SESSION['cart'][$id])) {
                $current_qty = $_SESSION['cart'][$id]['quantity'];
                $new_qty = $current_qty + 1;
                $v_id = isset($_SESSION['cart'][$id]['variant_id']) ? $_SESSION['cart'][$id]['variant_id'] : null;
                
                if ($v_id) {
                    if (!checkVariantStock($con, $v_id, $new_qty)) {
                        echo json_encode(['error' => 'Cannot add more items - insufficient stock']);
                        exit;
                    }
                } else {
                    if (!checkProductStock($con, $id, $new_qty)) {
                        echo json_encode(['error' => 'Cannot add more items - insufficient stock']);
                        exit;
                    }
                }
                
                $_SESSION['cart'][$id]['quantity'] = $new_qty;
            } else {
                if ($variant_id > 0) {
                    $stmt = $con->prepare("SELECT id, price, variant_label FROM product_variants WHERE id = ? AND product_id = ? LIMIT 1");
                    $stmt->bind_param("ii", $variant_id, $id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($v = $result->fetch_assoc()) {
                        $_SESSION['cart'][$id] = [
                            'quantity' => 1,
                            'variant_id' => $variant_id,
                            'variant_label' => $v['variant_label'],
                            'price' => $v['price'],
                            'name' => $v['variant_label']
                        ];
                    } else {
                        echo json_encode(['error' => 'Variant not found or invalid']);
                        exit;
                    }
                    $stmt->close();
                } else {
                    $variant_stmt = $con->prepare("SELECT id, price, variant_label, stock FROM product_variants WHERE product_id = ? AND stock > 0 ORDER BY stock DESC LIMIT 1");
                    $variant_stmt->bind_param("i", $id);
                    $variant_stmt->execute();
                    $variant_result = $variant_stmt->get_result();
                    
                    if ($variant_result->num_rows > 0) {
                        $variant_row = $variant_result->fetch_assoc();
                        if (checkVariantStock($con, $variant_row['id'], 1)) {
                            $_SESSION['cart'][$id] = [
                                'quantity' => 1, 
                                'price' => $variant_row['price'],
                                'name' => $variant_row['variant_label'],
                                'variant_id' => $variant_row['id']
                            ];
                        } else {
                            echo json_encode(['error' => 'Selected variant is out of stock']);
                            exit;
                        }
                    } else {
                        if (!checkProductStock($con, $id, 1)) {
                            echo json_encode(['error' => 'Product is out of stock']);
                            exit;
                        }
                        
                        $stmt = $con->prepare("SELECT id, productPrice, productName FROM products WHERE id = ? AND productAvailability = 'In Stock' LIMIT 1");
                        $stmt->bind_param("i", $id);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        if ($row = $result->fetch_assoc()) {
                            $_SESSION['cart'][$id] = [
                                'quantity' => 1, 
                                'price' => $row['productPrice'],
                                'name' => $row['productName']
                            ];
                        } else {
                            echo json_encode(['error' => 'Product not found or out of stock']);
                            exit;
                        }
                        $stmt->close();
                    }
                    $variant_stmt->close();
                }
            }
            break;

        case 'update':
            if (isset($_SESSION['cart'][$id])) {
                if ($qty > 0) {
                    $v_id = isset($_SESSION['cart'][$id]['variant_id']) ? $_SESSION['cart'][$id]['variant_id'] : null;
                    
                    if ($v_id) {
                        if (!checkVariantStock($con, $v_id, $qty)) {
                            echo json_encode(['error' => 'Insufficient stock for requested quantity']);
                            exit;
                        }
                    } else {
                        if (!checkProductStock($con, $id, $qty)) {
                            echo json_encode(['error' => 'Insufficient stock for requested quantity']);
                            exit;
                        }
                    }
                    $_SESSION['cart'][$id]['quantity'] = $qty;
                } else {
                    unset($_SESSION['cart'][$id]);
                }
            }
            break;

        case 'remove':
            unset($_SESSION['cart'][$id]);
            break;

        default:
            echo json_encode(['error' => 'Invalid action']);
            exit;
    }

    $totalItems = 0;
    $totalPrice = 0;
    foreach ($_SESSION['cart'] as $c_id => $item) {
        $totalItems += $item['quantity'];
        $totalPrice += ($item['quantity'] * $item['price']);
    }

    $itemQty = isset($_SESSION['cart'][$id]) ? $_SESSION['cart'][$id]['quantity'] : 0;

    echo json_encode([
        'success' => true,
        'itemQty' => $itemQty,
        'newQty' => $itemQty,
        'cartCount' => $totalItems,
        'cartTotal' => $totalPrice,
        'message' => 'Item Added To Cart Successfully'
    ]);

} catch (Exception $e) {
    error_log("Cart error: " . $e->getMessage());
    echo json_encode([
        'error' => 'An error occurred while updating cart',
        'cartCount' => 0
    ]);
}
?>