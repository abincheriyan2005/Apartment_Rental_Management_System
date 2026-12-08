-- ==============================================================================
-- ADBMS PRACTICAL: APARTMENT RENTAL MANAGEMENT SYSTEM (ARMS)
-- SCRIPT: database/schema_inspection.sql
-- Database: apartment_rental_db (MySQL 8.0 / InnoDB)
-- ==============================================================================
-- PURPOSE:
-- Safely inspects the live schema structure, table definitions, column types,
-- primary keys, foreign keys, unique constraints, views, and stored routines.
-- DO NOT MODIFY OR RECREATE TABLES - This script is 100% read-only.
-- ==============================================================================

USE apartment_rental_db;

-- 1. Verify Active Database and Show All Tables & Views
SELECT DATABASE() AS 'Current Active Database';
SHOW FULL TABLES;

-- 2. Describe Table Structure for All 8 Core Tables
DESCRIBE users;
DESCRIBE property;
DESCRIBE property_image;
DESCRIBE listing;
DESCRIBE enquiry;
DESCRIBE booking;
DESCRIBE payment;
DESCRIBE payment_proof;

-- 3. Detailed Table Creation Syntax (DDL Metadata)
SHOW CREATE TABLE users;
SHOW CREATE TABLE property;
SHOW CREATE TABLE property_image;
SHOW CREATE TABLE listing;
SHOW CREATE TABLE enquiry;
SHOW CREATE TABLE booking;
SHOW CREATE TABLE payment;
SHOW CREATE TABLE payment_proof;

-- 4. Inspect Database Views
SHOW CREATE VIEW property_listing_view;

-- 5. Primary Key Inspection (information_schema)
SELECT 
    TABLE_NAME,
    COLUMN_NAME,
    ORDINAL_POSITION,
    CONSTRAINT_NAME
FROM 
    information_schema.KEY_COLUMN_USAGE
WHERE 
    TABLE_SCHEMA = 'apartment_rental_db'
    AND CONSTRAINT_NAME = 'PRIMARY'
ORDER BY 
    TABLE_NAME;

-- 6. Foreign Key Relationships & Cascade Rules
SELECT 
    rc.CONSTRAINT_NAME,
    kcu.TABLE_NAME AS child_table,
    kcu.COLUMN_NAME AS fk_column,
    kcu.REFERENCED_TABLE_NAME AS parent_table,
    kcu.REFERENCED_COLUMN_NAME AS parent_pk,
    rc.UPDATE_RULE,
    rc.DELETE_RULE
FROM 
    information_schema.REFERENTIAL_CONSTRAINTS rc
JOIN 
    information_schema.KEY_COLUMN_USAGE kcu 
    ON rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
    AND rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
WHERE 
    rc.CONSTRAINT_SCHEMA = 'apartment_rental_db'
ORDER BY 
    kcu.TABLE_NAME;

-- 7. Unique Keys & Index Inspection
SELECT 
    TABLE_NAME,
    NON_UNIQUE,
    INDEX_NAME,
    SEQ_IN_INDEX,
    COLUMN_NAME,
    COLLATION,
    INDEX_TYPE
FROM 
    information_schema.STATISTICS
WHERE 
    TABLE_SCHEMA = 'apartment_rental_db'
ORDER BY 
    TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

-- 8. Stored Procedures & Functions Metadata
SELECT 
    ROUTINE_TYPE,
    ROUTINE_NAME,
    DATA_TYPE AS return_type,
    IS_DETERMINISTIC,
    SECURITY_TYPE,
    ROUTINE_DEFINITION
FROM 
    information_schema.ROUTINES
WHERE 
    ROUTINE_SCHEMA = 'apartment_rental_db'
ORDER BY 
    ROUTINE_TYPE, ROUTINE_NAME;
