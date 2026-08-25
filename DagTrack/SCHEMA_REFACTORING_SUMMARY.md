# Database Schema Refactoring Summary

## Key Changes: 3NF Normalization & Data Integrity

### 1. **Normalization (3NF) - New Tables**
- **`payment_methods`** table: Extracted from redundant `orders.payment_method` and `transactions.payment_method` VARCHAR columns. Now a lookup table with FK references preventing data inconsistency.

### 2. **Removed Redundancy**
| Issue | Resolution |
|-------|-----------|
| `products.category` (VARCHAR) stored duplicate text | Changed to `category_id` (FK to categories) |
| `orders.payment_method` + `transactions.payment_method` | Removed; now uses FK to `payment_methods` table |
| `orders.customer_name` (redundant/unused) | Removed (staff identity tracked via user_id) |

### 3. **Relationship Fixes (3NF Compliance)**
| Table | Change |
|-------|--------|
| `products` | Added FK: `category_id` → `categories.id` with `ON DELETE RESTRICT` |
| `orders` | Added FK: `payment_method_id` → `payment_methods.id`; Made `user_id` NOT NULL with `ON DELETE RESTRICT` |
| `order_items` | Added `ON DELETE RESTRICT` to `product_id` (prevent deleting items in orders) |
| `transactions` | Added `UNIQUE` constraint on `order_id` (one transaction per order) |
| `inventory_log` | Added index on `user_id` for audit trail queries |

### 4. **Data Integrity - Check Constraints**
- `price > 0` in products
- `stock >= 0` in products  
- `total_amount, tax_amount, discount_amount >= 0` in orders
- `quantity > 0`, `unit_price > 0`, `subtotal > 0` in order_items
- `amount > 0` in transactions
- `previous_quantity >= 0`, `new_quantity >= 0` in inventory_log

### 5. **Column Standardization**
- Maintained `status ENUM('active', 'inactive')` for users, products, payment_methods (compatible with PHP code)
- Maintained `stock` column name (no rename needed)
- Orders status: `ENUM('completed', 'pending', 'cancelled')`
- Transactions: `transaction_status ENUM('success', 'failed', 'pending')`

### 6. **Index Optimization**
| Table | Indexes |
|-------|---------|
| `products` | idx_category_id (FK performance) |
| `orders` | idx_user_id (staff queries); idx_payment_method_id (implicit on FK) |
| `order_items` | idx_product_id (sales reporting) |
| `inventory_log` | idx_user_id (audit trails) |

### 7. **Foreign Key Constraints with Cascading Rules**
- **ON DELETE RESTRICT**: `products.category_id`, `orders.user_id`, `orders.payment_method_id`, `order_items.product_id`, `inventory_log.product_id`, `inventory_log.user_id` → Prevent accidental deletions
- **ON DELETE CASCADE**: `order_items.order_id`, `transactions.order_id` → Clean deletion of related order data

### 8. **Sample Data Updates**
- Products now reference `category_id` (1-5) instead of category name text
- Payment methods inserted as lookup table with 4 standard payment types
- All FK relationships properly seeded

## Compliance Checklist
✅ **3NF Compliant**: All non-key attributes depend only on primary key  
✅ **No Anomalies**: Insert, update, delete anomalies eliminated  
✅ **Referential Integrity**: FK constraints with proper cascade rules  
✅ **Data Validation**: CHECK constraints prevent invalid states  
✅ **Performance**: Indexes on all FK and filter columns  
✅ **No Redundancy**: Elimination of denormalized data (categories, payment methods)
