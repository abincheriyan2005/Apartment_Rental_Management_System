-- ==============================================================================
-- ADBMS PRACTICAL: APARTMENT RENTAL MANAGEMENT SYSTEM (ARMS)
-- PHASE 4: DATA INTEGRITY, REFERENTIAL CHECKS & TRANSACTION HANDLING
-- Database: apartment_rental_db (MySQL 8.0 / InnoDB)
-- ==============================================================================
--
-- INSTRUCTIONS FOR RUNNING IN MYSQL WORKBENCH:
-- ------------------------------------------------------------------------------
-- 1. Open MySQL Workbench and connect to your local MySQL server instance.
-- 2. Open this file: File -> Open SQL Script... -> Select 'phase4.sql'.
-- 3. In the Navigator pane on the left, ensure 'apartment_rental_db' is active.
--    (Alternatively, execute Step 1 below: USE apartment_rental_db;)
-- 4. To execute a single query: Place your cursor on the query and press:
--       [Ctrl + Enter] (Windows)
-- 5. To execute an entire highlighted block: Select the block and click the 
--    Lightning icon (Execute the selected portion), or press [Ctrl + Shift + Enter].
-- 6. Check the 'Output' / 'Action Output' pane at the bottom of MySQL Workbench 
--    to verify successful execution (green checkmarks) and view row counts.
-- 7. Take screenshots of query results as outlined in README.md for your report.
--
-- SAFETY GUARANTEE:
-- ------------------------------------------------------------------------------
-- This script DOES NOT drop, recreate, alter, or delete any of your existing
-- 8 project tables (users, property, property_image, listing, enquiry, booking,
-- payment, payment_proof) or their data.
-- All transaction demonstrations run on an isolated InnoDB demonstration table
-- created specifically for Phase 4.
-- ==============================================================================


-- ==============================================================================
-- STEP 1: SET THE ACTIVE DATABASE & VERIFY EXISTING TABLES
-- ==============================================================================
-- Beginner Note:
-- 'USE' sets the default database schema for all subsequent queries.
-- 'SHOW TABLES' lists all tables currently present in the database.

USE apartment_rental_db;

-- Display all tables in apartment_rental_db to verify all 8 Phase 1-3 tables exist
SHOW TABLES;


-- ==============================================================================
-- STEP 2: PRIMARY KEY (PK) VERIFICATION
-- ==============================================================================
-- Beginner Note:
-- A Primary Key (PK) uniquely identifies each record in a table and cannot be NULL.
-- MySQL stores metadata about keys in the system 'information_schema' database.
-- These queries inspect your actual database schema without modifying anything.

-- 2.1 View all Primary Keys defined across the 8 tables
SELECT 
    TABLE_NAME AS 'Table Name',
    COLUMN_NAME AS 'Primary Key Column',
    ORDINAL_POSITION AS 'Key Column Position',
    CONSTRAINT_NAME AS 'Constraint Identifier'
FROM 
    information_schema.KEY_COLUMN_USAGE
WHERE 
    TABLE_SCHEMA = 'apartment_rental_db'
    AND CONSTRAINT_NAME = 'PRIMARY'
    AND TABLE_NAME IN (
        'users', 
        'property', 
        'property_image', 
        'listing', 
        'enquiry', 
        'booking', 
        'payment', 
        'payment_proof'
    )
ORDER BY 
    TABLE_NAME;

-- 2.2 Detailed view: Primary Key data types, nullability, and extra attributes (Auto_Increment)
SELECT 
    TABLE_NAME AS 'Table Name',
    COLUMN_NAME AS 'PK Column',
    COLUMN_TYPE AS 'Data Type',
    IS_NULLABLE AS 'Can Be NULL?',
    COLUMN_KEY AS 'Key Type',
    EXTRA AS 'Extra Properties'
FROM 
    information_schema.COLUMNS
WHERE 
    TABLE_SCHEMA = 'apartment_rental_db'
    AND COLUMN_KEY = 'PRI'
    AND TABLE_NAME IN (
        'users', 
        'property', 
        'property_image', 
        'listing', 
        'enquiry', 
        'booking', 
        'payment', 
        'payment_proof'
    )
ORDER BY 
    TABLE_NAME;


-- ==============================================================================
-- STEP 3: FOREIGN KEY (FK) & RELATIONSHIP VERIFICATION
-- ==============================================================================
-- Beginner Note:
-- A Foreign Key (FK) establishes a relationship between two tables, ensuring that
-- a value in a child table must match an existing primary key in the parent table.
-- 'information_schema.REFERENTIAL_CONSTRAINTS' tracks parent-child table mappings
-- along with DELETE and UPDATE cascade/restrict rules.

-- 3.1 Inspect all Foreign Key constraints linking the 8 tables
SELECT 
    rc.CONSTRAINT_NAME AS 'FK Constraint Name',
    kcu.TABLE_NAME AS 'Child Table (Stores FK)',
    kcu.COLUMN_NAME AS 'FK Column',
    kcu.REFERENCED_TABLE_NAME AS 'Parent Table (Referenced)',
    kcu.REFERENCED_COLUMN_NAME AS 'Parent PK Column',
    rc.UPDATE_RULE AS 'On Update Rule',
    rc.DELETE_RULE AS 'On Delete Rule'
FROM 
    information_schema.REFERENTIAL_CONSTRAINTS rc
JOIN 
    information_schema.KEY_COLUMN_USAGE kcu
    ON rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
    AND rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
WHERE 
    rc.CONSTRAINT_SCHEMA = 'apartment_rental_db'
    AND kcu.TABLE_NAME IN (
        'users', 
        'property', 
        'property_image', 
        'listing', 
        'enquiry', 
        'booking', 
        'payment', 
        'payment_proof'
    )
ORDER BY 
    kcu.TABLE_NAME, kcu.COLUMN_NAME;

-- 3.2 Verify all Unique Constraints (Unique keys prevent duplicate values)
-- E.g., users.email must be unique, property.flat_number is unique
SELECT 
    tc.TABLE_NAME AS 'Table Name',
    tc.CONSTRAINT_NAME AS 'Constraint Name',
    tc.CONSTRAINT_TYPE AS 'Constraint Type',
    kcu.COLUMN_NAME AS 'Protected Column'
FROM 
    information_schema.TABLE_CONSTRAINTS tc
JOIN 
    information_schema.KEY_COLUMN_USAGE kcu
    ON tc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
    AND tc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
WHERE 
    tc.TABLE_SCHEMA = 'apartment_rental_db'
    AND tc.CONSTRAINT_TYPE = 'UNIQUE'
    AND tc.TABLE_NAME IN (
        'users', 
        'property', 
        'property_image', 
        'listing', 
        'enquiry', 
        'booking', 
        'payment', 
        'payment_proof'
    )
ORDER BY 
    tc.TABLE_NAME;


-- ==============================================================================
-- STEP 4: REFERENTIAL INTEGRITY CHECKS (ORPHAN RECORD DETECTION)
-- ==============================================================================
-- Beginner Note:
-- Referential Integrity means every foreign key reference is valid.
-- An "Orphan Record" is an invalid row in a child table whose foreign key points
-- to a non-existent record in the parent table.
-- In a healthy relational database, all the following queries MUST return 0 rows.

-- 4.1 Check: Does any property reference a non-existent owner in 'users'?
-- Expected result: 0 rows (Clean)
SELECT 
    p.property_id,
    p.owner_id,
    p.flat_number,
    p.address
FROM 
    property p
LEFT JOIN 
    users u ON p.owner_id = u.user_id
WHERE 
    p.owner_id IS NOT NULL 
    AND u.user_id IS NULL;

-- 4.2 Check: Does any property_image reference a non-existent 'property'?
-- Expected result: 0 rows (Clean)
SELECT 
    pi.image_id,
    pi.property_id,
    pi.image_path
FROM 
    property_image pi
LEFT JOIN 
    property p ON pi.property_id = p.property_id
WHERE 
    pi.property_id IS NOT NULL 
    AND p.property_id IS NULL;

-- 4.3 Check: Does any listing reference a non-existent 'property'?
-- Expected result: 0 rows (Clean)
SELECT 
    l.listing_id,
    l.property_id,
    l.rent_amount,
    l.status
FROM 
    listing l
LEFT JOIN 
    property p ON l.property_id = p.property_id
WHERE 
    l.property_id IS NOT NULL 
    AND p.property_id IS NULL;

-- 4.4 Check: Does any enquiry reference a non-existent 'users' (tenant) or 'listing'?
-- Expected result: 0 rows (Clean)
SELECT 
    e.enquiry_id,
    e.user_id,
    e.listing_id,
    e.message
FROM 
    enquiry e
LEFT JOIN 
    users u ON e.user_id = u.user_id
LEFT JOIN 
    listing l ON e.listing_id = l.listing_id
WHERE 
    (e.user_id IS NOT NULL AND u.user_id IS NULL)
    OR (e.listing_id IS NOT NULL AND l.listing_id IS NULL);

-- 4.5 Check: Does any booking reference a non-existent 'enquiry'?
-- Expected result: 0 rows (Clean)
SELECT 
    b.booking_id,
    b.enquiry_id,
    b.booking_date,
    b.status
FROM 
    booking b
LEFT JOIN 
    enquiry e ON b.enquiry_id = e.enquiry_id
WHERE 
    b.enquiry_id IS NOT NULL 
    AND e.enquiry_id IS NULL;

-- 4.6 Check: Does any payment reference a non-existent 'booking'?
-- Expected result: 0 rows (Clean)
SELECT 
    pay.payment_id,
    pay.booking_id,
    pay.amount,
    pay.status
FROM 
    payment pay
LEFT JOIN 
    booking b ON pay.booking_id = b.booking_id
WHERE 
    pay.booking_id IS NOT NULL 
    AND b.booking_id IS NULL;

-- 4.7 Check: Does any payment_proof reference a non-existent 'payment'?
-- Expected result: 0 rows (Clean)
SELECT 
    pp.proof_id,
    pp.payment_id,
    pp.file_path,
    pp.verification_status
FROM 
    payment_proof pp
LEFT JOIN 
    payment pay ON pp.payment_id = pay.payment_id
WHERE 
    pp.payment_id IS NOT NULL 
    AND pay.payment_id IS NULL;


-- ==============================================================================
-- STEP 5: DATA CONSISTENCY & DOMAIN INTEGRITY CHECKS
-- ==============================================================================
-- Beginner Note:
-- Data consistency ensures values adhere to real-world business logic:
-- - Emails must not be duplicated.
-- - Rent and token amounts must be strictly positive (> 0).
-- - Token amount should typically not exceed monthly rent amount.
-- - Dates must make logical chronological sense (e.g. available_from >= listing_date).

-- 5.1 Check for duplicate email addresses in 'users'
-- Expected result: 0 rows (All emails unique)
SELECT 
    email, 
    COUNT(*) AS duplicate_count
FROM 
    users
GROUP BY 
    email
HAVING 
    COUNT(*) > 1;

-- 5.2 Check for duplicate flat numbers in 'property'
-- Expected result: 0 rows (All flat numbers unique)
SELECT 
    flat_number, 
    COUNT(*) AS duplicate_count
FROM 
    property
GROUP BY 
    flat_number
HAVING 
    COUNT(*) > 1;

-- 5.3 Check for invalid financial values in 'listing'
-- (Rent <= 0, Token <= 0, or Token > Rent)
-- Expected result: 0 rows (Clean pricing data)
SELECT 
    listing_id,
    property_id,
    rent_amount,
    token_amount,
    CASE 
        WHEN rent_amount <= 0 THEN 'Invalid Rent Amount (<= 0)'
        WHEN token_amount <= 0 THEN 'Invalid Token Amount (<= 0)'
        WHEN token_amount > rent_amount THEN 'Token Amount Exceeds Monthly Rent'
        ELSE 'Valid'
    END AS validation_issue
FROM 
    listing
WHERE 
    rent_amount <= 0 
    OR token_amount <= 0 
    OR token_amount > rent_amount;

-- 5.4 Check date consistency in 'listing'
-- (Available date should not be before the listing creation date)
-- Expected result: 0 rows (Valid dates)
SELECT 
    listing_id,
    property_id,
    listing_date,
    available_from
FROM 
    listing
WHERE 
    available_from < listing_date;

-- 5.5 Check payment proof verification timestamp consistency
-- (verified_at should not be earlier than uploaded_at)
-- Expected result: 0 rows
SELECT 
    proof_id,
    payment_id,
    uploaded_at,
    verified_at,
    verification_status
FROM 
    payment_proof
WHERE 
    verified_at IS NOT NULL 
    AND verified_at < uploaded_at;

-- 5.6 Executive Table Summary: Row count in every table
SELECT 'users' AS 'Table Name', COUNT(*) AS 'Total Records' FROM users
UNION ALL
SELECT 'property', COUNT(*) FROM property
UNION ALL
SELECT 'property_image', COUNT(*) FROM property_image
UNION ALL
SELECT 'listing', COUNT(*) FROM listing
UNION ALL
SELECT 'enquiry', COUNT(*) FROM enquiry
UNION ALL
SELECT 'booking', COUNT(*) FROM booking
UNION ALL
SELECT 'payment', COUNT(*) FROM payment
UNION ALL
SELECT 'payment_proof', COUNT(*) FROM payment_proof;


-- ==============================================================================
-- STEP 6: TRANSACTION HANDLING DEMONSTRATION (ACID PROPERTIES)
-- ==============================================================================
-- Beginner Note:
-- A Database Transaction is a sequence of one or more SQL operations treated
-- as a single logical unit of work.
-- ACID Properties:
--   - A (Atomicity): All operations succeed, or none take effect ("All or Nothing").
--   - C (Consistency): Transactions transition the DB from one valid state to another.
--   - I (Isolation): Concurrent transactions do not interfere with each other.
--   - D (Durability): Once committed, changes survive server crashes or restarts.
--
-- Why InnoDB?
-- Transactions, row locks, and savepoints require MySQL's InnoDB storage engine.
-- To protect your project data in 'users', 'property', 'listing', etc., we conduct
-- all transaction experiments on a separate dedicated demonstration table.
-- ------------------------------------------------------------------------------

-- 6.1 Create the dedicated InnoDB Demonstration Table
-- Note: 'ENGINE = InnoDB' guarantees transaction support.
DROP TABLE IF EXISTS demo_booking_transaction;

CREATE TABLE demo_booking_transaction (
    demo_tx_id INT AUTO_INCREMENT PRIMARY KEY,
    booking_reference VARCHAR(30) NOT NULL UNIQUE,
    listing_id INT NOT NULL,
    tenant_name VARCHAR(60) NOT NULL,
    token_amount DECIMAL(10,2) NOT NULL,
    booking_status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
    payment_status VARCHAR(20) NOT NULL DEFAULT 'UNPAID',
    remarks VARCHAR(150),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE = InnoDB;

-- Verify table creation and storage engine
SHOW TABLE STATUS LIKE 'demo_booking_transaction';


-- ------------------------------------------------------------------------------
-- DEMONSTRATION 1: SUCCESSFUL TRANSACTION USING 'COMMIT'
-- ------------------------------------------------------------------------------
-- Scenario:
-- A tenant (Aarav Sharma) books listing #1 with a token amount of Rs 5000.
-- Both booking insertion and payment status update complete without error.
-- We issue 'COMMIT' to permanently write changes to the database.

-- Start the transaction block
START TRANSACTION;

-- Step 1: Insert the tenant's new booking record
INSERT INTO demo_booking_transaction (
    booking_reference,
    listing_id,
    tenant_name,
    token_amount,
    booking_status,
    payment_status,
    remarks
) VALUES (
    'TX-2026-001',
    1,
    'Aarav Sharma',
    5000.00,
    'CONFIRMED',
    'PAID',
    'Initial token payment received via UPI'
);

-- Step 2: Query within the active transaction session to inspect the new record
SELECT * 
FROM demo_booking_transaction 
WHERE booking_reference = 'TX-2026-001';

-- Step 3: Permanently save the transaction changes to disk
COMMIT;

-- Verification: Query after COMMIT to prove durability
SELECT 
    demo_tx_id,
    booking_reference,
    tenant_name,
    token_amount,
    booking_status,
    payment_status,
    remarks
FROM 
    demo_booking_transaction
WHERE 
    booking_reference = 'TX-2026-001';


-- ------------------------------------------------------------------------------
-- DEMONSTRATION 2: FAILED / ABORTED TRANSACTION USING 'ROLLBACK'
-- ------------------------------------------------------------------------------
-- Scenario (Demonstrating ATOMICITY):
-- A second tenant (Neha Verma) attempts to book listing #2 with token Rs 7000.
-- During the transaction, a simulated payment failure or cancellation occurs.
-- We execute 'ROLLBACK' to discard all changes made since START TRANSACTION.

-- Start the transaction block
START TRANSACTION;

-- Step 1: Insert the provisional booking
INSERT INTO demo_booking_transaction (
    booking_reference,
    listing_id,
    tenant_name,
    token_amount,
    booking_status,
    payment_status,
    remarks
) VALUES (
    'TX-2026-002',
    2,
    'Neha Verma',
    7000.00,
    'PENDING',
    'UNPAID',
    'Provisional booking awaiting netbanking gateway'
);

-- Step 2: View the row inside the active uncommitted transaction
SELECT * 
FROM demo_booking_transaction 
WHERE booking_reference = 'TX-2026-002';

-- Step 3: Payment gateway fails or user cancels -> Abort transaction
ROLLBACK;

-- Verification: Query after ROLLBACK proves the aborted row does NOT exist
SELECT 
    COUNT(*) AS 'Aborted Record Count (Must be 0)'
FROM 
    demo_booking_transaction 
WHERE 
    booking_reference = 'TX-2026-002';


-- ------------------------------------------------------------------------------
-- DEMONSTRATION 3: PARTIAL ROLLBACK USING 'SAVEPOINT'
-- ------------------------------------------------------------------------------
-- Scenario:
-- A tenant (Rahul Nair) confirms a base booking of Rs 6000 for listing #1.
-- The tenant then attempts to add an optional security deposit addon of Rs 15000.
-- The addon fails or the tenant changes their mind.
-- Using 'SAVEPOINT sp_base_booking', we can rollback ONLY the unwanted addon
-- while keeping the base booking fully intact, then COMMIT the base booking.

-- Start the transaction block
START TRANSACTION;

-- Step 1: Insert base booking
INSERT INTO demo_booking_transaction (
    booking_reference,
    listing_id,
    tenant_name,
    token_amount,
    booking_status,
    payment_status,
    remarks
) VALUES (
    'TX-2026-003',
    1,
    'Rahul Nair',
    6000.00,
    'CONFIRMED',
    'PAID',
    'Standard token payment'
);

-- Step 2: Establish a checkpoint (SAVEPOINT) after the successful base booking
SAVEPOINT sp_base_booking;

-- Step 3: Tenant attempts an addon / provisional charge
INSERT INTO demo_booking_transaction (
    booking_reference,
    listing_id,
    tenant_name,
    token_amount,
    booking_status,
    payment_status,
    remarks
) VALUES (
    'TX-2026-003-ADDON',
    1,
    'Rahul Nair',
    15000.00,
    'PENDING',
    'FAILED',
    'Optional security deposit addon - gateway rejected'
);

-- Step 4: Verify both records exist temporarily inside the session
SELECT 
    booking_reference,
    tenant_name,
    token_amount,
    booking_status,
    payment_status,
    remarks
FROM 
    demo_booking_transaction
WHERE 
    booking_reference IN ('TX-2026-003', 'TX-2026-003-ADDON');

-- Step 5: Rollback ONLY to the savepoint (discards addon, keeps base booking)
ROLLBACK TO SAVEPOINT sp_base_booking;

-- Step 6: Commit the remaining valid transaction operations
COMMIT;

-- Verification: Prove base booking TX-2026-003 was saved, but TX-2026-003-ADDON was undone
SELECT 
    demo_tx_id,
    booking_reference,
    tenant_name,
    token_amount,
    booking_status,
    payment_status,
    remarks
FROM 
    demo_booking_transaction
WHERE 
    booking_reference LIKE 'TX-2026-003%';


-- ==============================================================================
-- STEP 7: FINAL TRANSACTION AUDIT & DEMO TABLE STATUS
-- ==============================================================================
-- Display all permanently committed rows in demo_booking_transaction.
-- Expected output: Exactly 2 committed records (TX-2026-001 and TX-2026-003).
-- Notice that TX-2026-002 (rolled back) and TX-2026-003-ADDON (savepoint rolled back)
-- are completely absent, proving ACID Atomicity and Savepoint control!

SELECT 
    demo_tx_id AS 'Tx ID',
    booking_reference AS 'Reference No',
    listing_id AS 'Listing ID',
    tenant_name AS 'Tenant Name',
    token_amount AS 'Token Amount (Rs)',
    booking_status AS 'Booking Status',
    payment_status AS 'Payment Status',
    remarks AS 'Audit Remarks',
    created_at AS 'Timestamp'
FROM 
    demo_booking_transaction
ORDER BY 
    demo_tx_id ASC;


-- ==============================================================================
-- OPTIONAL CLEANUP STATEMENT:
-- ==============================================================================
-- When you have completed Phase 4 screenshots for your project report and no 
-- longer need the demo table, you can uncomment and run the line below:
--
-- DROP TABLE IF EXISTS demo_booking_transaction;
-- ==============================================================================
