-- ==============================================================================
-- ADBMS PRACTICAL: APARTMENT RENTAL MANAGEMENT SYSTEM (ARMS)
-- SCRIPT: database/phase3_queries.sql
-- Database: apartment_rental_db (MySQL 8.0 / InnoDB)
-- ==============================================================================
-- PURPOSE:
-- Demonstrates Phase 3 Advanced Querying & Analytical Operations:
-- - Relational Joins: INNER JOIN, LEFT JOIN, RIGHT JOIN, FULL OUTER JOIN Simulation
-- - Nested Queries & Subqueries (Scalar, IN, Correlated)
-- - Database Views (Creation & Querying)
-- - Stored Procedures & User Defined Functions
-- - Query Execution Plan Analysis using EXPLAIN
-- ==============================================================================

USE apartment_rental_db;

-- ------------------------------------------------------------------------------
-- 1. RELATIONAL JOINS
-- ------------------------------------------------------------------------------

-- 1.1 INNER JOIN: Combine property, listing, and owner details
-- Returns only properties that have an active listing and valid owner
SELECT 
    p.property_id,
    p.flat_number,
    p.address,
    p.bedrooms,
    p.flat_type,
    l.listing_id,
    l.rent_amount,
    l.token_amount,
    u.name AS owner_name,
    u.email AS owner_email
FROM property p
INNER JOIN listing l ON p.property_id = l.property_id
INNER JOIN users u ON p.owner_id = u.user_id;

-- 1.2 LEFT JOIN: All properties with optional listing details
-- Properties without rental listings return NULL for listing columns
SELECT 
    p.property_id,
    p.flat_number,
    p.address,
    p.bedrooms,
    l.listing_id,
    l.rent_amount,
    l.token_amount
FROM property p
LEFT JOIN listing l ON p.property_id = l.property_id;

-- 1.3 RIGHT JOIN: All listings matched against properties
SELECT 
    p.property_id,
    p.flat_number,
    p.address,
    l.listing_id,
    l.rent_amount,
    l.token_amount
FROM property p
RIGHT JOIN listing l ON p.property_id = l.property_id;

-- 1.4 FULL OUTER JOIN SIMULATION: LEFT JOIN UNION RIGHT JOIN
-- Since MySQL does not support FULL OUTER JOIN directly, UNION combines both outer sets
SELECT 
    p.property_id,
    p.address,
    l.listing_id,
    l.rent_amount,
    l.token_amount
FROM property p
LEFT JOIN listing l ON p.property_id = l.property_id

UNION

SELECT 
    p.property_id,
    p.address,
    l.listing_id,
    l.rent_amount,
    l.token_amount
FROM property p
RIGHT JOIN listing l ON p.property_id = l.property_id;

-- ------------------------------------------------------------------------------
-- 2. NESTED QUERIES & SUBQUERIES
-- ------------------------------------------------------------------------------

-- 2.1 Scalar Subquery: Find listings priced above the average rent
SELECT 
    listing_id,
    property_id,
    rent_amount,
    token_amount
FROM listing
WHERE rent_amount > (
    SELECT AVG(rent_amount)
    FROM listing
);

-- 2.2 IN Subquery: Select all properties that have been listed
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

-- 2.3 Correlated Subquery: Find owners whose properties have received enquiries
SELECT 
    u.user_id,
    u.name AS owner_name,
    u.email
FROM users u
WHERE u.role = 'OWNER' 
AND EXISTS (
    SELECT 1 
    FROM property p
    JOIN listing l ON p.property_id = l.property_id
    JOIN enquiry e ON l.listing_id = e.listing_id
    WHERE p.owner_id = u.user_id
);

-- ------------------------------------------------------------------------------
-- 3. DATABASE VIEWS
-- ------------------------------------------------------------------------------

-- 3.1 Create or Replace View: property_listing_view
CREATE OR REPLACE VIEW property_listing_view AS
SELECT
    u.user_id,
    u.name AS owner_name,
    u.email,
    p.property_id,
    p.flat_number,
    p.address,
    p.bedrooms,
    p.flat_type,
    l.listing_id,
    l.rent_amount,
    l.token_amount,
    l.listing_date,
    l.available_from
FROM users u
INNER JOIN property p ON u.user_id = p.owner_id
INNER JOIN listing l ON p.property_id = l.property_id;

-- 3.2 Query the Database View
SELECT *
FROM property_listing_view
WHERE rent_amount < 17000;

-- ------------------------------------------------------------------------------
-- 4. STORED PROCEDURES & FUNCTIONS
-- ------------------------------------------------------------------------------

-- 4.1 Procedure 1: GetAllListings()
DELIMITER //
CREATE PROCEDURE IF NOT EXISTS GetAllListings()
BEGIN
    SELECT 
        l.listing_id,
        l.property_id,
        l.rent_amount,
        l.token_amount,
        l.status
    FROM listing l;
END //
DELIMITER ;

-- Test procedure execution
CALL GetAllListings();

-- 4.2 Procedure 2: GetListingsBelowRent(IN max_rent DECIMAL)
DELIMITER //
CREATE PROCEDURE IF NOT EXISTS GetListingsBelowRent(IN max_rent DECIMAL(10,2))
BEGIN
    SELECT
        listing_id,
        property_id,
        rent_amount,
        token_amount,
        listing_date,
        available_from,
        status
    FROM listing
    WHERE rent_amount < max_rent;
END //
DELIMITER ;

-- Test parameterized procedure
CALL GetListingsBelowRent(18000.00);

-- 4.3 Stored Function: GetBookingTotalPayment(booking_id)
DELIMITER //
CREATE FUNCTION IF NOT EXISTS GetBookingTotalPayment(b_id INT)
RETURNS DECIMAL(10,2)
DETERMINISTIC
BEGIN
    DECLARE total_amount DECIMAL(10,2);

    SELECT COALESCE(SUM(amount), 0.00)
    INTO total_amount
    FROM payment
    WHERE booking_id = b_id;

    RETURN total_amount;
END //
DELIMITER ;

-- Test function in SELECT query
SELECT 
    booking_id,
    GetBookingTotalPayment(booking_id) AS total_payment
FROM booking;

-- ------------------------------------------------------------------------------
-- 5. QUERY EXECUTION ANALYSIS (EXPLAIN)
-- ------------------------------------------------------------------------------

-- Analyze execution plan, index usage, and join algorithms
EXPLAIN
SELECT 
    u.name,
    p.flat_number,
    l.rent_amount
FROM users u
INNER JOIN property p ON u.user_id = p.owner_id
INNER JOIN listing l ON p.property_id = l.property_id;
