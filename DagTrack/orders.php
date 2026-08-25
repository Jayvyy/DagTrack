<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require 'config.php';

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        getOrders();
        break;
    case 'POST':
        createOrder();
        break;
    case 'PUT':
        updateOrder();
        break;
    default:
        sendResponse(false, 'Method not allowed');
}

// Get all orders or today's orders based on filter
function getOrders() {
    global $conn;
    
    $filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
    
    if ($filter === 'today') {
        // Get orders from today only
        $query = "SELECT o.id, o.order_number, o.customer_name, o.total_amount, o.tax_amount, 
                         o.discount_amount, o.payment_method, o.status, o.created_at,
                         oi.product_id, oi.quantity, oi.unit_price, oi.subtotal,
                         p.name as product_name,
                         COALESCE(SUM(oi.quantity), 0) as item_count
                  FROM orders o
                  LEFT JOIN order_items oi ON o.id = oi.order_id
                  LEFT JOIN products p ON oi.product_id = p.id
                  WHERE DATE(o.created_at) = CURDATE()
                  ORDER BY o.created_at DESC, oi.id
                  LIMIT 500";
    } else {
        // Get all orders
        $query = "SELECT o.id, o.order_number, o.customer_name, o.total_amount, o.tax_amount, 
                         o.discount_amount, o.payment_method, o.status, o.created_at,
                         oi.product_id, oi.quantity, oi.unit_price, oi.subtotal,
                         p.name as product_name
                  FROM orders o
                  LEFT JOIN order_items oi ON o.id = oi.order_id
                  LEFT JOIN products p ON oi.product_id = p.id
                  ORDER BY o.created_at DESC, oi.id
                  LIMIT 500";
    }
    $result = $conn->query($query);
    
    if (!$result) {
        sendResponse(false, 'Database error: ' . $conn->error);
    }
    
    $orders = [];
    $processedOrders = [];
    
    while ($row = $result->fetch_assoc()) {
        $order_id = $row['id'];
        
        // Create order entry if it doesn't exist yet
        if (!isset($processedOrders[$order_id])) {
            $processedOrders[$order_id] = [
                'id' => $row['id'],
                'order_number' => $row['order_number'],
                'customer_name' => $row['customer_name'],
                'total_amount' => $row['total_amount'],
                'tax_amount' => $row['tax_amount'],
                'discount_amount' => $row['discount_amount'],
                'payment_method' => $row['payment_method'],
                'status' => $row['status'],
                'created_at' => $row['created_at'],
                'time' => date('g:i A', strtotime($row['created_at'])),
                'items' => []
            ];
        }
        
        // Add order item if it exists
        if ($row['product_id']) {
            $processedOrders[$order_id]['items'][] = [
                'product_id' => $row['product_id'],
                'product_name' => $row['product_name'],
                'quantity' => $row['quantity'],
                'unit_price' => $row['unit_price'],
                'subtotal' => $row['subtotal']
            ];
        }
    }
    
    // Convert to array and add item count
    foreach ($processedOrders as $order) {
        $order['item_count'] = count($order['items']);
        $orders[] = $order;
    }
    
    sendResponse(true, 'Orders retrieved successfully', $orders);
}

// Create a new order
function createOrder() {
    global $conn;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Validate required fields
    if (!isset($input['items']) || empty($input['items'])) {
        sendResponse(false, 'Order must contain at least one item');
    }
    
    $items = $input['items'];
    $customer_name = isset($input['customer_name']) ? trim($input['customer_name']) : 'Walk-in Customer';
    $payment_method = isset($input['payment_method']) ? trim($input['payment_method']) : 'cash';
    $discount_amount = isset($input['discount_amount']) ? floatval($input['discount_amount']) : 0;
    
    // Generate order number
    $order_number = 'ORD-' . date('YmdHis') . '-' . rand(1000, 9999);
    
    // Calculate totals
    $subtotal = 0;
    
    // Get product prices and validate items
    foreach ($items as $item) {
        if (!isset($item['product_id']) || !isset($item['quantity'])) {
            sendResponse(false, 'Invalid item format');
        }
        
        $product_query = "SELECT price FROM products WHERE id = ?";
        $stmt = $conn->prepare($product_query);
        $stmt->bind_param('i', $item['product_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            sendResponse(false, 'Product ID ' . $item['product_id'] . ' not found');
        }
        
        $product = $result->fetch_assoc();
        $item_subtotal = $product['price'] * $item['quantity'];
        $subtotal += $item_subtotal;
        $stmt->close();
    }
    
    $tax_amount = 0; // No tax
    $total_amount = $subtotal - $discount_amount;
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Insert order
        $order_query = "INSERT INTO orders (order_number, customer_name, total_amount, tax_amount, discount_amount, payment_method, status, created_at, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?, 'completed', NOW(), NOW())";
        
        $stmt = $conn->prepare($order_query);
        $stmt->bind_param('ssddds', $order_number, $customer_name, $total_amount, $tax_amount, $discount_amount, $payment_method);
        
        if (!$stmt->execute()) {
            throw new Exception('Failed to create order: ' . $stmt->error);
        }
        
        $order_id = $conn->insert_id;
        $stmt->close();
        
        // Insert order items and update stock
        foreach ($items as $item) {
            $product_id = intval($item['product_id']);
            $quantity = intval($item['quantity']);
            
            // Get product price
            $price_query = "SELECT price FROM products WHERE id = ?";
            $stmt = $conn->prepare($price_query);
            $stmt->bind_param('i', $product_id);
            $stmt->execute();
            $price_result = $stmt->get_result()->fetch_assoc();
            $price = $price_result['price'];
            $stmt->close();
            
            $item_subtotal = $price * $quantity;
            
            // Insert order item
            $item_query = "INSERT INTO order_items (order_id, product_id, quantity, unit_price, subtotal, created_at)
                          VALUES (?, ?, ?, ?, ?, NOW())";
            
            $stmt = $conn->prepare($item_query);
            $stmt->bind_param('iiidd', $order_id, $product_id, $quantity, $price, $item_subtotal);
            
            if (!$stmt->execute()) {
                throw new Exception('Failed to add order item: ' . $stmt->error);
            }
            $stmt->close();
            
            // Update product stock
            $stock_query = "UPDATE products SET stock = stock - ? WHERE id = ?";
            $stmt = $conn->prepare($stock_query);
            $stmt->bind_param('ii', $quantity, $product_id);
            
            if (!$stmt->execute()) {
                throw new Exception('Failed to update stock: ' . $stmt->error);
            }
            $stmt->close();
        }
        
        // Insert transaction record
        $trans_query = "INSERT INTO transactions (order_id, amount, payment_method, transaction_status, created_at)
                       VALUES (?, ?, ?, 'success', NOW())";
        
        $stmt = $conn->prepare($trans_query);
        $stmt->bind_param('ids', $order_id, $total_amount, $payment_method);
        $stmt->execute();
        $stmt->close();
        
        // Commit transaction
        $conn->commit();
        
        sendResponse(true, 'Order placed successfully', [
            'order_id' => $order_id,
            'order_number' => $order_number,
            'total_amount' => $total_amount
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        sendResponse(false, $e->getMessage());
    }
}

// Update order status
function updateOrder() {
    global $conn;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['id']) || !isset($input['status'])) {
        sendResponse(false, 'Order ID and status are required');
    }
    
    $id = intval($input['id']);
    $status = trim($input['status']);
    
    $allowed_statuses = ['pending', 'preparing', 'ready', 'completed', 'cancelled'];
    if (!in_array($status, $allowed_statuses)) {
        sendResponse(false, 'Invalid status');
    }
    
    $query = "UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('si', $status, $id);
    
    if ($stmt->execute()) {
        sendResponse(true, 'Order updated successfully');
    } else {
        sendResponse(false, 'Failed to update order: ' . $conn->error);
    }
    
    $stmt->close();
}

$conn->close();
?>
