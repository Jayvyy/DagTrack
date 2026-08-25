<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require 'config.php';

// Get the request method
$method = $_SERVER['REQUEST_METHOD'];
$action = isset($_GET['action']) ? $_GET['action'] : null;

// Route requests
switch ($method) {
    case 'GET':
        getProducts();
        break;
    case 'POST':
        addProduct();
        break;
    case 'PUT':
        updateProduct();
        break;
    case 'DELETE':
        deleteProduct();
        break;
    default:
        sendResponse(false, 'Method not allowed');
}

// Get all products
function getProducts() {
    global $conn;
    
    $query = "SELECT p.id, p.name, p.category_id, c.name as category, p.price, p.stock, p.description, p.image_url, p.status, p.created_at 
              FROM products p
              LEFT JOIN categories c ON p.category_id = c.id
              ORDER BY p.created_at DESC";
    
    $result = $conn->query($query);
    
    if (!$result) {
        sendResponse(false, 'Database error: ' . $conn->error);
    }
    
    $products = [];
    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
    
    sendResponse(true, 'Products retrieved successfully', $products);
}

// Add new product
function addProduct() {
    global $conn;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Validate required fields
    $required_fields = ['name', 'category_id', 'price', 'stock'];
    foreach ($required_fields as $field) {
        if (!isset($input[$field]) || (is_string($input[$field]) && trim($input[$field]) === '')) {
            sendResponse(false, ucfirst($field) . ' is required');
        }
    }
    
    $name = trim($input['name']);
    $category_id = intval($input['category_id']);
    $price = floatval($input['price']);
    $stock = intval($input['stock']);
    $description = isset($input['description']) ? trim($input['description']) : '';
    $image_url = isset($input['image_url']) ? trim($input['image_url']) : null;
    $status = isset($input['status']) ? trim($input['status']) : 'active';
    
    // Validate price
    if ($price < 0) {
        sendResponse(false, 'Price cannot be negative');
    }
    
    // Validate stock
    if ($stock < 0) {
        sendResponse(false, 'Stock cannot be negative');
    }
    
    // Check if category exists
    $catQuery = "SELECT id FROM categories WHERE id = ?";
    $catStmt = $conn->prepare($catQuery);
    $catStmt->bind_param('i', $category_id);
    $catStmt->execute();
    if ($catStmt->get_result()->num_rows === 0) {
        sendResponse(false, 'Category does not exist');
    }
    $catStmt->close();
    
    // Check if product name already exists
    $checkQuery = "SELECT id FROM products WHERE name = ?";
    $checkStmt = $conn->prepare($checkQuery);
    $checkStmt->bind_param('s', $name);
    $checkStmt->execute();
    if ($checkStmt->get_result()->num_rows > 0) {
        sendResponse(false, 'Product with this name already exists');
    }
    $checkStmt->close();
    
    // Insert product
    $query = "INSERT INTO products (name, category_id, price, stock, description, image_url, status, created_at, updated_at) 
              VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())";
    
    $stmt = $conn->prepare($query);
    
    if (!$stmt) {
        sendResponse(false, 'Database error: ' . $conn->error);
    }
    
    $stmt->bind_param('sidiiss', $name, $category_id, $price, $stock, $description, $image_url, $status);
    
    if ($stmt->execute()) {
        $product_id = $conn->insert_id;
        sendResponse(true, 'Product added successfully', ['id' => $product_id]);
    } else {
        sendResponse(false, 'Failed to add product: ' . $conn->error);
    }
    
    $stmt->close();
}

// Update product
function updateProduct() {
    global $conn;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Validate product ID
    if (!isset($input['id']) || !intval($input['id'])) {
        sendResponse(false, 'Product ID is required');
    }
    
    $id = intval($input['id']);
    
    // Get allowed fields to update
    $updates = [];
    $params = [];
    $types = '';
    
    $allowed_fields = ['name', 'category_id', 'price', 'stock', 'description', 'image_url', 'status'];
    
    foreach ($allowed_fields as $field) {
        if (isset($input[$field])) {
            $value = $input[$field];
            
            if ($field === 'price') {
                $value = floatval($value);
                if ($value < 0) {
                    sendResponse(false, 'Price cannot be negative');
                }
                $types .= 'd';
            } elseif ($field === 'stock' || $field === 'category_id') {
                $value = intval($value);
                if ($field === 'stock' && $value < 0) {
                    sendResponse(false, 'Stock cannot be negative');
                }
                $types .= 'i';
            } else {
                $value = trim($value);
                $types .= 's';
            }
            
            $updates[] = "$field = ?";
            $params[] = $value;
        }
    }
    
    if (empty($updates)) {
        sendResponse(false, 'No fields to update');
    }
    
    // Add ID to params
    $params[] = $id;
    $types .= 'i';
    
    // Update query
    $query = "UPDATE products SET " . implode(', ', $updates) . ", updated_at = NOW() WHERE id = ?";
    
    $stmt = $conn->prepare($query);
    
    if (!$stmt) {
        sendResponse(false, 'Database error: ' . $conn->error);
    }
    
    $stmt->bind_param($types, ...$params);
    
    if ($stmt->execute()) {
        sendResponse(true, 'Product updated successfully');
    } else {
        sendResponse(false, 'Failed to update product: ' . $conn->error);
    }
    
    $stmt->close();
}

// Delete product
function deleteProduct() {
    global $conn;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Validate product ID
    if (!isset($input['id']) || !intval($input['id'])) {
        sendResponse(false, 'Product ID is required');
    }
    
    $id = intval($input['id']);
    
    // Check if product exists
    $checkQuery = "SELECT id FROM products WHERE id = ?";
    $checkStmt = $conn->prepare($checkQuery);
    $checkStmt->bind_param('i', $id);
    $checkStmt->execute();
    
    if ($checkStmt->get_result()->num_rows === 0) {
        sendResponse(false, 'Product not found');
    }
    $checkStmt->close();
    
    // Delete product
    $query = "DELETE FROM products WHERE id = ?";
    $stmt = $conn->prepare($query);
    
    if (!$stmt) {
        sendResponse(false, 'Database error: ' . $conn->error);
    }
    
    $stmt->bind_param('i', $id);
    
    if ($stmt->execute()) {
        sendResponse(true, 'Product deleted successfully');
    } else {
        sendResponse(false, 'Failed to delete product: ' . $conn->error);
    }
    
    $stmt->close();
}

$conn->close();
?>
