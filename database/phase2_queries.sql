-- ==============================================================================
-- ADBMS PRACTICAL: APARTMENT RENTAL MANAGEMENT SYSTEM (ARMS)
-- SCRIPT: database/phase2_queries.sql
-- Database: apartment_rental_db (MySQL 8.0 / InnoDB)
-- ==============================================================================
-- PURPOSE:
-- Demonstrates Phase 2 Data Manipulation & Basic Query Operations:
-- - SELECT, WHERE, ORDER BY, DISTINCT
-- - Aggregates: COUNT, SUM, AVG, MIN, MAX
-- - GROUP BY and HAVING
-- - Safe DML (INSERT, UPDATE, DELETE with safeguards)
-- - NULL and missing-value handling (IS NULL, IS NOT NULL, COALESCE)
-- ==============================================================================

USE apartment_rental_db;

-- ------------------------------------------------------------------------------
-- 1. BASIC DATA RETRIEVAL (SELECT, WHERE, ORDER BY, DISTINCT)
-- ------------------------------------------------------------------------------

-- 1.1 Retrieve all active properties ordered by flat number
SELECT 
    property_id,
    flat_number,
    address,
    bedrooms,
    flat_type,
    status
FROM 
    property
WHERE 
    status = 'AVAILABLE'
ORDER BY 
    flat_number ASC;

-- 1.2 Distinct property flat types available in the system
SELECT DISTINCT 
    flat_type
FROM 
    property
ORDER BY 
    flat_type;

-- 1.3 Available listings sorted by monthly rent from highest to lowest
SELECT 
    listing_id,
    property_id,
    rent_amount,
    token_amount,
    available_from
FROM 
    listing
WHERE 
    status = 'AVAILABLE'
ORDER BY 
    rent_amount DESC;

-- ------------------------------------------------------------------------------
-- 2. AGGREGATE FUNCTIONS (COUNT, SUM, AVG, MIN, MAX)
-- ------------------------------------------------------------------------------

-- 2.1 Calculate platform-wide financial summary across all rental listings
SELECT 
    COUNT(listing_id) AS total_listings_count,
    AVG(rent_amount) AS average_monthly_rent,
    MIN(rent_amount) AS lowest_monthly_rent,
    MAX(rent_amount) AS highest_monthly_rent,
    SUM(token_amount) AS total_token_pool
FROM 
    listing;

-- 2.2 Calculate total verified token revenue collected
SELECT 
    COUNT(payment_id) AS verified_payments_count,
    COALESCE(SUM(amount), 0.00) AS total_verified_revenue
FROM 
    payment
WHERE 
    status = 'VERIFIED';

-- ------------------------------------------------------------------------------
-- 3. GROUP BY AND HAVING CLAUSES
-- ------------------------------------------------------------------------------

-- 3.1 Rental statistics grouped by apartment flat type with HAVING filter
SELECT 
    p.flat_type,
    COUNT(l.listing_id) AS total_listed,
    AVG(l.rent_amount) AS avg_rent,
    MIN(l.rent_amount) AS min_rent,
    MAX(l.rent_amount) AS max_rent
FROM 
    property p
INNER JOIN 
    listing l ON p.property_id = l.property_id
GROUP BY 
    p.flat_type
HAVING 
    COUNT(l.listing_id) >= 1;

-- 3.2 Total enquiries received grouped by rental listing
SELECT 
    listing_id,
    COUNT(enquiry_id) AS total_enquiries_received
FROM 
    enquiry
GROUP BY 
    listing_id
HAVING 
    COUNT(enquiry_id) > 0;

-- ------------------------------------------------------------------------------
-- 4. NULL AND MISSING VALUE HANDLING (IS NULL, IS NOT NULL, COALESCE)
-- ------------------------------------------------------------------------------

-- 4.1 Find listings where available_from date is specified vs unspecified
SELECT 
    listing_id,
    property_id,
    rent_amount,
    COALESCE(available_from, 'Immediate Move-In') AS availability_display
FROM 
    listing
WHERE 
    available_from IS NOT NULL;

-- 4.2 Identify payments pending proof upload (IS NULL check)
SELECT 
    p.payment_id,
    p.booking_id,
    p.amount,
    p.status
FROM 
    payment p
LEFT JOIN 
    payment_proof pp ON p.payment_id = pp.payment_id
WHERE 
    pp.proof_id IS NULL;

-- ------------------------------------------------------------------------------
-- 5. SAFE DML OPERATIONS (Safeguarded with WHERE Clauses)
-- ------------------------------------------------------------------------------

-- 5.1 Safe INSERT: Register a user only if the email does not exist
INSERT INTO users (name, email, password, phone, role, status)
SELECT 'Sample User', 'sample.user@gmail.com', '123456', '9876543299', 'USER', 'ACTIVE'
WHERE NOT EXISTS (
    SELECT 1 FROM users WHERE email = 'sample.user@gmail.com'
);

-- 5.2 Safe UPDATE: Update listing status with primary key constraint
UPDATE listing
SET status = 'AVAILABLE'
WHERE listing_id = 1 AND status = 'AVAILABLE';

-- 5.3 Safeguarded DELETE: Delete only temporary/sample record using PK
DELETE FROM users
WHERE email = 'sample.user@gmail.com' AND user_id > 4;
