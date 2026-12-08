# ADBMS Database Architecture & SQL Documentation
**Course:** Advanced Database Management System (ADBMS) Practical  
**Project:** Apartment Rental Management System (ARMS)  
**Database:** MySQL 8.0 &bull; Storage Engine: InnoDB  
**Schema Name:** `apartment_rental_db`  

---

## 1. Database Architecture & Relational Model

The Apartment Rental Management System database is modeled to capture the real-world operational lifecycle of apartment rentals, including property onboarding, listing publication, tenant inquiries, booking confirmations, token payments, and payment proof verification.

### 1.1 Core Entities & Attributes

The schema consists of **8 normalized tables**:

| Table | Primary Key | Foreign Keys | Key Attributes & Constraints |
| :--- | :--- | :--- | :--- |
| **`users`** | `user_id` (INT AI) | None | `email` (VARCHAR 100, UNIQUE, NOT NULL), `password` (VARCHAR 255), `role` (ENUM: 'OWNER','USER','ADMIN'), `status` (ENUM: 'ACTIVE','INACTIVE') |
| **`property`** | `property_id` (INT AI) | `owner_id` $\rightarrow$ `users.user_id` | `flat_number` (VARCHAR 20, UNIQUE, NOT NULL), `address` (VARCHAR 255), `bedrooms` (INT), `flat_type` (VARCHAR 50), `status` (ENUM: 'AVAILABLE','RESERVED','RENTED') |
| **`property_image`** | `image_id` (INT AI) | `property_id` $\rightarrow$ `property.property_id` (ON DELETE CASCADE) | `image_path` (VARCHAR 255, NOT NULL), `uploaded_at` (TIMESTAMP) |
| **`listing`** | `listing_id` (INT AI) | `property_id` $\rightarrow$ `property.property_id` (UNIQUE) | `rent_amount` (DECIMAL 10,2), `token_amount` (DECIMAL 10,2), `listing_date` (DATE), `available_from` (DATE), `status` (ENUM: 'AVAILABLE','RESERVED','RENTED','CLOSED') |
| **`enquiry`** | `enquiry_id` (INT AI) | `user_id` $\rightarrow$ `users.user_id`, `listing_id` $\rightarrow$ `listing.listing_id` | `message` (VARCHAR 500, NOT NULL), `enquiry_date` (TIMESTAMP), `status` (ENUM: 'PENDING','ACCEPTED','REJECTED') |
| **`booking`** | `booking_id` (INT AI) | `enquiry_id` $\rightarrow$ `enquiry.enquiry_id` (UNIQUE) | `booking_date` (TIMESTAMP), `status` (ENUM: 'PENDING_PAYMENT','PAYMENT_SUBMITTED','CONFIRMED','CANCELLED') |
| **`payment`** | `payment_id` (INT AI) | `booking_id` $\rightarrow$ `booking.booking_id` (UNIQUE) | `amount` (DECIMAL 10,2), `payment_date` (TIMESTAMP), `status` (ENUM: 'PENDING','VERIFIED','REJECTED') |
| **`payment_proof`** | `proof_id` (INT AI) | `payment_id` $\rightarrow$ `payment.payment_id` (UNIQUE) | `file_path` (VARCHAR 255), `uploaded_at` (TIMESTAMP), `verification_status` (ENUM: 'PENDING','VERIFIED','REJECTED'), `verified_at` (TIMESTAMP) |

---

## 2. Relational Cardinalities & Constraints

1. **`users` (1) : (N) `property`** &mdash; An apartment owner can register multiple properties.
2. **`property` (1) : (N) `property_image`** &mdash; A single property can store multiple photo paths.
3. **`property` (1) : (1) `listing`** &mdash; Enforced via `UNIQUE (property_id)` in `listing`. Each property maps to at most one active listing record.
4. **`users` (1) : (N) `enquiry`** &mdash; Registered tenants can send inquiries to multiple listings.
5. **`listing` (1) : (N) `enquiry`** &mdash; A rental listing can receive inquiries from multiple tenants.
6. **`enquiry` (1) : (0..1) `booking`** &mdash; An accepted enquiry results in at most one booking (enforced via `UNIQUE (enquiry_id)` in `booking`).
7. **`booking` (1) : (0..1) `payment`** &mdash; A booking has at most one token payment record (enforced via `UNIQUE (booking_id)` in `payment`).
8. **`payment` (1) : (0..1) `payment_proof`** &mdash; A payment maps to at most one payment proof verification entry (enforced via `UNIQUE (payment_id)` in `payment_proof`).

---

## 3. Normalization Up to Third Normal Form (3NF)

### First Normal Form (1NF)
- All attribute values are atomic (indivisible). Multi-valued property images are stored in a dedicated `property_image` table rather than comma-separated strings.
- Each record possesses a distinct Primary Key.

### Second Normal Form (2NF)
- The schema is in 1NF and contains no partial dependencies. All tables utilize single-column surrogate Primary Keys (`*_id`), guaranteeing that every non-key column is fully functionally dependent on the complete primary key.

### Third Normal Form (3NF)
- The schema is in 2NF and exhibits no transitive dependencies ($X \rightarrow Y \rightarrow Z$).
- Owner information is stored exclusively in `users`, with `property` storing only the foreign key `owner_id`. Listing data is separated from physical property data, avoiding update anomalies if rental terms change.

---

## 4. Phase-by-Phase ADBMS Concepts & Queries

### Phase 2: DML, Aggregations & Grouping
- **Aggregates:** `COUNT()`, `SUM()`, `AVG()`, `MIN()`, `MAX()`.
- **Grouping:** `GROUP BY p.flat_type HAVING COUNT(l.listing_id) >= 1` calculates rent averages by room specification while discarding empty categories.
- **Nullability Safeguards:** `COALESCE(available_from, 'Immediate Move-In')` ensures UI safety when optional date fields are null.

### Phase 3: Analytical Operations, Views & Stored Routines
- **Relational Joins:**
  - `INNER JOIN`: Combines records with exact matches in all joined relations (`listing` $\bowtie$ `property` $\bowtie$ `users`).
  - `LEFT JOIN`: Preserves unlisted properties, outputting `NULL` for missing listing attributes.
  - `RIGHT JOIN`: Preserves listings mapped back to property details.
  - `FULL OUTER JOIN Simulation`: Implemented via `LEFT JOIN UNION RIGHT JOIN` because MySQL does not feature native `FULL OUTER JOIN`.
- **Nested Subqueries:**
  - Scalar subquery: `WHERE rent_amount > (SELECT AVG(rent_amount) FROM listing)`.
  - Set membership: `WHERE property_id IN (SELECT property_id FROM listing)`.
  - Correlated subquery: `WHERE EXISTS (SELECT 1 FROM property p WHERE p.owner_id = u.user_id)`.
- **Views:** `property_listing_view` flattens the multi-table join for reporting and simplified user queries.
- **Stored Routines:**
  - Stored Procedure `GetAllListings()` encapsulates listing retrieval on the database server.
  - Stored Procedure `GetListingsBelowRent(IN max_rent DECIMAL)` accepts dynamic budget thresholds.
  - Stored Function `GetBookingTotalPayment(b_id INT)` aggregates payment records for a given booking ID.
- **Query Optimization (`EXPLAIN`):** Evaluates query execution plans, inspecting index lookups versus full table scans (`ALL`).

### Phase 4: Data Integrity & ACID Transactions
- **Referential Integrity Checks:** Seven orphan-detection queries execute `LEFT JOIN ... WHERE parent.id IS NULL` to verify zero dangling foreign keys.
- **Data Consistency Checks:** Validates unique email addresses, unique flat numbers, and positive rent amounts ($> 0$).
- **ACID Transaction Implementation:**
  - **Atomicity:** `START TRANSACTION` with `ROLLBACK` guarantees all-or-nothing execution if any step fails.
  - **Consistency:** Transactions ensure the database moves from one valid state to another without violating integrity constraints.
  - **Isolation:** InnoDB row-level locking ensures concurrent bookings do not conflict.
  - **Durability:** `COMMIT` writes changes permanently to transaction logs and storage disk.
- **Savepoints:** `SAVEPOINT sp_base_booking` with `ROLLBACK TO SAVEPOINT` allows partial rollbacks of optional add-on operations without aborting the primary transaction.

---

## 5. Concurrency Control & Double-Booking Prevention

In an Apartment Rental Management System, multiple tenants may attempt to book the same apartment simultaneously. To prevent race conditions:

```sql
START TRANSACTION;

-- 1. Read listing availability with an exclusive row lock
SELECT listing_id, status 
FROM listing 
WHERE listing_id = 1 AND status = 'AVAILABLE'
FOR UPDATE;

-- 2. If available, proceed with booking creation and status reservation
INSERT INTO booking (enquiry_id, status) VALUES (1, 'PENDING_PAYMENT');
UPDATE listing SET status = 'RESERVED' WHERE listing_id = 1;

COMMIT;
```

`FOR UPDATE` acquires an exclusive row-level lock on the listing row, forcing any concurrent transactions to wait until the active transaction commits or rolls back, preventing double bookings.
