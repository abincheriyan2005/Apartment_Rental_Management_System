-- ==============================================================================
-- APARTMENT RENTAL MANAGEMENT SYSTEM (ARMS)
-- ADBMS Academic Project: Comprehensive SQL Query Catalog & Showcase Reference
-- ==============================================================================
-- Database: apartment_rental_db (MySQL 8.0 / InnoDB)
-- Purpose : Academic documentation of relational algebra operations, multi-table
--           joins, aggregations, nested subqueries, views, stored routines, and
--           transaction management.
-- ==============================================================================

USE apartment_rental_db;

-- ==============================================================================
-- CATEGORY 1: MULTI-TABLE JOINS (PHASE 2 & 3)
-- ==============================================================================

-- 1.1 INNER JOIN: Property with Listing and Owner
-- Combines property details with rental pricing and verified owner information
-- where matching records exist across all three tables.
SELECT 
    p.property_id,
    p.flat_number,
    p.address,
    p.bedrooms,
    l.listing_id,
    l.rent_amount,
    l.token_amount,
    u.name AS owner_name
FROM property p
INNER JOIN listing l ON p.property_id = l.property_id
INNER JOIN users u ON p.owner_id = u.user_id;

-- 1.2 LEFT JOIN: All Properties with Optional Listings
-- Returns all properties regardless of whether a rental listing has been created.
-- Unlisted properties return NULL for listing attributes.
SELECT 
    p.property_id,
    p.flat_number,
    p.address,
    p.status AS property_status,
    l.listing_id,
    l.rent_amount,
    l.token_amount
FROM property p
LEFT JOIN listing l ON p.property_id = l.property_id;

-- 1.3 FULL OUTER JOIN Simulation (LEFT JOIN + UNION + RIGHT JOIN)
-- MySQL lacks a native FULL OUTER JOIN keyword. In ADBMS relational algebra,
-- this is simulated by combining LEFT JOIN and RIGHT JOIN using UNION (which eliminates duplicates).
SELECT 
    p.property_id,
    p.flat_number,
    p.address,
    l.listing_id,
    l.rent_amount,
    l.token_amount
FROM property p
LEFT JOIN listing l ON p.property_id = l.property_id

UNION

SELECT 
    p.property_id,
    p.flat_number,
    p.address,
    l.listing_id,
    l.rent_amount,
    l.token_amount
FROM property p
RIGHT JOIN listing l ON p.property_id = l.property_id;


-- ==============================================================================
-- CATEGORY 2: AGGREGATIONS & GROUPING (PHASE 2)
-- ==============================================================================

-- 2.1 Aggregations: COUNT, AVG, MIN, MAX with GROUP BY and HAVING
-- Computes apartment rental statistics grouped by flat type, filtering groups using HAVING.
SELECT 
    p.flat_type,
    COUNT(l.listing_id) AS total_listings,
    AVG(l.rent_amount) AS avg_rent,
    MIN(l.rent_amount) AS min_rent,
    MAX(l.rent_amount) AS max_rent,
    SUM(l.token_amount) AS total_token_pool
FROM property p
INNER JOIN listing l ON p.property_id = l.property_id
GROUP BY p.flat_type
HAVING COUNT(l.listing_id) >= 1;


-- ==============================================================================
-- CATEGORY 3: NESTED QUERIES & SUBQUERIES (PHASE 2)
-- ==============================================================================

-- 3.1 Nested Subquery in WHERE: Listings Above Average Rent
-- Demonstrates a scalar subquery inside the WHERE clause to retrieve listings
-- priced higher than the platform-wide average rent.
SELECT 
    listing_id,
    property_id,
    rent_amount,
    token_amount,
    status
FROM listing
WHERE rent_amount > (
    SELECT AVG(rent_amount)
    FROM listing
);

-- 3.2 IN Subquery: Properties with Active Rental Listings
-- Uses the IN operator with an independent subquery to identify listed properties.
SELECT 
    property_id,
    flat_number,
    address,
    bedrooms,
    flat_type
FROM property
WHERE property_id IN (
    SELECT property_id
    FROM listing
);


-- ==============================================================================
-- CATEGORY 4: VIEWS (PHASE 3)
-- ==============================================================================

-- 4.1 Querying Pre-defined View: property_listing_view
-- Queries the database view created in Phase 3, demonstrating view abstraction for simplified reporting.
SELECT 
    owner_name,
    email,
    flat_number,
    address,
    bedrooms,
    flat_type,
    rent_amount,
    token_amount
FROM property_listing_view
WHERE rent_amount <= 20000;


-- ==============================================================================
-- CATEGORY 5: STORED ROUTINES (PHASE 3)
-- ==============================================================================

-- 5.1 Calling Stored Procedure: GetAllListings()
-- Executes the stored procedure defined on the database server.
CALL GetAllListings();

-- 5.2 Invoking Stored Function: GetBookingTotalPayment()
-- Invokes the user-defined function inside a SELECT statement to calculate total payments per booking.
SELECT 
    booking_id,
    status AS booking_status,
    GetBookingTotalPayment(booking_id) AS total_paid_amount
FROM booking;


-- ==============================================================================
-- CATEGORY 6: QUERY OPTIMIZATION & EXPLAIN (PHASE 3)
-- ==============================================================================

-- 6.1 Query Execution Plan: EXPLAIN Analysis
-- Analyzes the query optimizer plan, table scan types, indexes used, and row estimates.
EXPLAIN SELECT 
    u.name,
    p.flat_number,
    l.rent_amount
FROM users u
INNER JOIN property p ON u.user_id = p.owner_id
INNER JOIN listing l ON p.property_id = l.property_id;


-- ==============================================================================
-- CATEGORY 7: REFERENTIAL INTEGRITY & METADATA (PHASE 4)
-- ==============================================================================

-- 7.1 Information Schema: Primary & Foreign Keys Audit
-- Queries MySQL metadata to inspect all foreign key relationships and delete/update cascade rules.
SELECT 
    rc.CONSTRAINT_NAME,
    kcu.TABLE_NAME AS child_table,
    kcu.COLUMN_NAME AS fk_column,
    kcu.REFERENCED_TABLE_NAME AS parent_table,
    kcu.REFERENCED_COLUMN_NAME AS parent_pk,
    rc.DELETE_RULE
FROM information_schema.REFERENTIAL_CONSTRAINTS rc
JOIN information_schema.KEY_COLUMN_USAGE kcu 
    ON rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
    AND rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
WHERE rc.CONSTRAINT_SCHEMA = 'apartment_rental_db';


-- ==============================================================================
-- CATEGORY 8: TRANSACTION AUDIT (PHASE 4)
-- ==============================================================================

-- 8.1 Transaction Audit: Committed Records from Demo Table
-- Inspects the dedicated InnoDB demo table demonstrating ACID persistence from Phase 4.
SELECT 
    demo_tx_id,
    booking_reference,
    tenant_name,
    token_amount,
    booking_status,
    payment_status,
    remarks
FROM demo_booking_transaction;
