<?php
// Database Connection Test
header('Content-Type: application/json');

$results = [];

// Test 1: Database Connection
$conn = new mysqli('localhost', 'root', '', 'pos_db');

if ($conn->connect_error) {
    $results['connection'] = [
        'status' => 'FAILED',
        'error' => $conn->connect_error,
        'credentials' => [
            'host' => 'localhost',
            'user' => 'root',
            'password' => '(empty)',
            'database' => 'pos_db'
        ]
    ];
} else {
    $results['connection'] = [
        'status' => 'SUCCESS',
        'message' => 'Connected to pos_db successfully',
        'server_info' => $conn->server_info
    ];

    // Test 2: Check existing tables
    $tables_query = "SHOW TABLES";
    $tables_result = $conn->query($tables_query);
    
    $existing_tables = [];
    if ($tables_result && $tables_result->num_rows > 0) {
        while ($row = $tables_result->fetch_row()) {
            $existing_tables[] = $row[0];
        }
    }
    
    $results['existing_tables'] = $existing_tables;

    // Test 3: Check required tables
    $required_tables = [
        'users' => false,
        'products' => false,
        'categories' => false,
        'orders' => false,
        'order_items' => false,
        'transactions' => false,
        'settings' => false,
        'inventory_log' => false
    ];

    foreach ($existing_tables as $table) {
        if (isset($required_tables[$table])) {
            $required_tables[$table] = true;
        }
    }

    $results['required_tables'] = $required_tables;
    $all_tables_exist = count(array_filter($required_tables)) === count($required_tables);
    $results['all_tables_exist'] = $all_tables_exist;

    // Test 4: If products table exists, check product count
    if ($required_tables['products']) {
        $product_count_query = "SELECT COUNT(*) as count FROM products";
        $product_result = $conn->query($product_count_query);
        if ($product_result) {
            $product_row = $product_result->fetch_assoc();
            $results['product_count'] = $product_row['count'];
        }
    }

    // Test 5: If users table exists, check user count
    if ($required_tables['users']) {
        $user_count_query = "SELECT COUNT(*) as count FROM users";
        $user_result = $conn->query($user_count_query);
        if ($user_result) {
            $user_row = $user_result->fetch_assoc();
            $results['user_count'] = $user_row['count'];
        }

        // Check for admin user
        $admin_query = "SELECT id, fullname, email, role FROM users WHERE role = 'admin' LIMIT 1";
        $admin_result = $conn->query($admin_query);
        if ($admin_result && $admin_result->num_rows > 0) {
            $admin = $admin_result->fetch_assoc();
            $results['admin_user'] = $admin;
        } else {
            $results['admin_user'] = 'No admin user found';
        }
    }

    // Test 6: Check config.php values
    $config_values = [
        'DB_HOST' => 'localhost',
        'DB_USER' => 'root',
        'DB_PASS' => '(empty)',
        'DB_NAME' => 'pos_db'
    ];
    $results['config'] = $config_values;

    $conn->close();
}

// Pretty print results
echo json_encode($results, JSON_PRETTY_PRINT);
?>
