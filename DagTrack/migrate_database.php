<?php
// Database Migration Script - Fix orders table user_id constraint
// Run this in phpMyAdmin or execute via PHP

header('Content-Type: application/json');

$host = 'localhost';
$user = 'root';
$pass = '';
$db = 'pos_db';

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die(json_encode([
        'success' => false,
        'message' => 'Connection failed: ' . $conn->connect_error
    ]));
}

// Step 1: Drop the foreign key constraint
echo json_encode(['step' => 'Dropping foreign key constraint...'], JSON_PRETTY_PRINT) . "\n";

$drop_fk = "ALTER TABLE orders DROP FOREIGN KEY orders_ibfk_1";
if ($conn->query($drop_fk) === TRUE) {
    echo json_encode(['step' => 'Foreign key dropped successfully'], JSON_PRETTY_PRINT) . "\n";
} else {
    echo json_encode(['error' => 'Error dropping FK: ' . $conn->error], JSON_PRETTY_PRINT) . "\n";
}

// Step 2: Modify user_id to allow NULL
echo json_encode(['step' => 'Making user_id nullable...'], JSON_PRETTY_PRINT) . "\n";

$alter_column = "ALTER TABLE orders MODIFY COLUMN user_id INT NULL";
if ($conn->query($alter_column) === TRUE) {
    echo json_encode(['step' => 'user_id column modified successfully'], JSON_PRETTY_PRINT) . "\n";
} else {
    echo json_encode(['error' => 'Error modifying column: ' . $conn->error], JSON_PRETTY_PRINT) . "\n";
}

// Step 3: Re-add the foreign key constraint (now allowing NULL)
echo json_encode(['step' => 'Re-adding foreign key constraint...'], JSON_PRETTY_PRINT) . "\n";

$add_fk = "ALTER TABLE orders ADD CONSTRAINT orders_ibfk_1 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL";
if ($conn->query($add_fk) === TRUE) {
    echo json_encode(['step' => 'Foreign key re-added successfully'], JSON_PRETTY_PRINT) . "\n";
} else {
    echo json_encode(['error' => 'Error re-adding FK: ' . $conn->error], JSON_PRETTY_PRINT) . "\n";
}

// Verify the structure
echo json_encode(['step' => 'Verifying table structure...'], JSON_PRETTY_PRINT) . "\n";

$check_query = "DESCRIBE orders";
$result = $conn->query($check_query);

if ($result) {
    $columns = [];
    while ($row = $result->fetch_assoc()) {
        $columns[] = $row;
    }
    echo json_encode(['success' => true, 'message' => 'Migration completed successfully', 'columns' => $columns], JSON_PRETTY_PRINT) . "\n";
} else {
    echo json_encode(['error' => 'Verification failed: ' . $conn->error], JSON_PRETTY_PRINT) . "\n";
}

$conn->close();
?>
