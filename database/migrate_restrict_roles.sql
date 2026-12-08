-- ==============================================================================
-- DATABASE MIGRATION SCRIPT: Restrict User Roles to OWNER and USER
-- Apartment Rental Management System (ARMS) - ADBMS Academic Project
-- Target Database: apartment_rental_db
-- ==============================================================================
-- IMPORTANT SAFETY NOTICE:
-- This script is provided for DBA/User review and manual execution.
-- In accordance with academic project safety rules, it is NOT executed
-- automatically to avoid destructive modification of existing records.
--
-- CURRENT STATE:
--   Column: users.role ENUM('OWNER','USER','ADMIN') NOT NULL
--   Existing Data: user_id = 4 currently has role = 'ADMIN'.
--
-- RISK ANALYSIS & SAFEST APPROACH:
-- If `ALTER TABLE users MODIFY COLUMN role ENUM('OWNER','USER')` is run while
-- an existing record has role = 'ADMIN', MySQL in STRICT mode (STRICT_TRANS_TABLES)
-- will reject the ALTER command with:
--   "ERROR 1265 (01000): Data truncated for column 'role' at row 4"
--
-- Therefore, the migration is split into safe, reviewable phases below:
-- ==============================================================================

USE apartment_rental_db;

-- ------------------------------------------------------------------------------
-- STEP 1: Inspect existing non-compliant records
-- ------------------------------------------------------------------------------
-- Verify how many accounts currently hold roles other than 'OWNER' or 'USER'
SELECT user_id, name, email, role, status, created_at 
FROM users 
WHERE role NOT IN ('OWNER', 'USER');

-- ------------------------------------------------------------------------------
-- STEP 2: Reassign or Archive Existing Non-Compliant Records
-- ------------------------------------------------------------------------------
-- Choose ONE of the following options based on your institutional policy:
--
-- OPTION A (Recommended): Reassign existing Admin account (user_id = 4) to 'USER'
-- UPDATE users 
-- SET role = 'USER' 
-- WHERE role = 'ADMIN';
--
-- OPTION B: Reassign existing Admin account (user_id = 4) to 'OWNER'
-- UPDATE users 
-- SET role = 'OWNER' 
-- WHERE role = 'ADMIN';
--
-- OPTION C: Mark inactive if historical audit must be preserved before role change
-- UPDATE users 
-- SET role = 'USER', status = 'INACTIVE' 
-- WHERE role = 'ADMIN';

-- ------------------------------------------------------------------------------
-- STEP 3: Safely Alter the Column Definition
-- ------------------------------------------------------------------------------
-- Once Step 2 is committed and no records have role = 'ADMIN', execute:
--
-- ALTER TABLE users 
-- MODIFY COLUMN role ENUM('OWNER', 'USER') NOT NULL DEFAULT 'USER';

-- ------------------------------------------------------------------------------
-- STEP 4: Verification Queries
-- ------------------------------------------------------------------------------
-- 1. Verify table column definition:
-- SHOW FULL COLUMNS FROM users WHERE Field = 'role';
--
-- 2. Verify all user records adhere to the two allowed roles:
-- SELECT role, COUNT(*) AS total_count 
-- FROM users 
-- GROUP BY role;
--
-- 3. Confirm that inserting an invalid role is rejected by the database:
-- (This should fail with an error when run)
-- INSERT INTO users (name, email, password, role) 
-- VALUES ('Test Invalid', 'invalid@test.com', 'dummyhash', 'ADMIN');
