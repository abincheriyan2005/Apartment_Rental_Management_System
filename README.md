# Apartment Rental Management System (ARMS)
## Advanced Database Management Systems (ADBMS) Practical Case Study

**Course:** MCA / Advanced Database Management Systems (ADBMS) Practical  
**Database:** MySQL 8.0 (InnoDB Storage Engine)  
**Backend:** PHP 8.2 (PDO with Prepared Statements)  
**Frontend:** HTML5, CSS3 (Vanilla CSS), JavaScript  
**Target Schema:** `apartment_rental_db`  

---

## 1. Project Overview & Architecture

The **Apartment Rental Management System (ARMS)** is a web-based database application developed as an academic practical project for Advanced Database Management Systems. It demonstrates core relational database concepts, constraints, multi-table joins, views, stored procedures, user-defined functions, query execution planning, and ACID transaction handling through a functional property rental portal.

### Preserved Database Schema (8 Normalized Tables)
The system connects directly to your existing `apartment_rental_db` database without dropping, recreating, or resetting any tables or pre-existing records:

1. **`users`** &mdash; System accounts (`user_id`, `name`, `email` [UNIQUE], `password`, `phone`, `role` [OWNER/USER/ADMIN], `status`, `created_at`).
2. **`property`** &mdash; Apartment properties (`property_id`, `owner_id` [FK $\rightarrow$ users], `flat_number` [UNIQUE], `address`, `bedrooms`, `flat_type`, `status`).
3. **`property_image`** &mdash; Image file paths (`image_id`, `property_id` [FK $\rightarrow$ property ON DELETE CASCADE], `image_path`, `uploaded_at`).
4. **`listing`** &mdash; Rental listings (`listing_id`, `property_id` [FK $\rightarrow$ property, UNIQUE for 1:1], `rent_amount`, `token_amount`, `listing_date`, `available_from`, `status`).
5. **`enquiry`** &mdash; Tenant inquiries (`enquiry_id`, `user_id` [FK $\rightarrow$ users], `listing_id` [FK $\rightarrow$ listing], `message`, `enquiry_date`, `status`).
6. **`booking`** &mdash; Confirmed reservations (`booking_id`, `enquiry_id` [FK $\rightarrow$ enquiry, UNIQUE for 1:1], `booking_date`, `status`).
7. **`payment`** &mdash; Token deposit transactions (`payment_id`, `booking_id` [FK $\rightarrow$ booking, UNIQUE for 1:1], `amount`, `payment_date`, `status`).
8. **`payment_proof`** &mdash; Uploaded receipt metadata (`proof_id`, `payment_id` [FK $\rightarrow$ payment, UNIQUE for 1:1], `file_path`, `uploaded_at`, `verification_status`, `verified_at`).

---

## 2. Project Directory Structure

```
c:\MCA projects\ADBMS\new\
│
├── index.php                      # Application entry point (auth router)
├── login.php                      # Role-aware authentication (Owner / User selection)
├── register.php                   # User registration form with Bcrypt hashing & UNIQUE email check
├── logout.php                     # Secure session termination
├── dashboard.php                  # Live SQL statistics & recent activity feeds
├── properties.php                 # Property management & photo upload
├── listings.php                   # Rental listings with search, filters & joins
├── listing_details.php            # Apartment details & photo gallery viewer
├── enquiries.php                  # Tenant enquiries & atomic booking acceptance
├── bookings.php                   # Booking records with multi-table transaction workflows
├── payments.php                   # Token payments & owner verification state machine
├── users.php                      # User management with Bcrypt hashing & UNIQUE check
├── README.md                      # Complete Project Documentation & Viva Guide
│
├── config/
│   ├── database.php               # PDO connection handler with smart XAMPP fallback
│   └── database.example.php       # Template database configuration
│
├── includes/
│   ├── auth.php                   # Session validation & role-based access control
│   ├── functions.php              # XSS sanitization, CSRF protection, badges & formatters
│   ├── header.php                 # Topbar with active user profile & navigation
│   ├── sidebar.php                # Responsive sidebar navigation
│   └── footer.php                 # Global footer component
│
├── assets/
│   ├── css/style.css              # Custom Vanilla CSS design system
│   ├── js/script.js               # Client-side helpers, modal triggers & gallery controller
│   └── images/
│       └── apartment_placeholder.svg # Fallback vector graphic for missing property photos
│
├── database/
│   ├── database_documentation.md  # Comprehensive architecture & normalization guide
│   ├── schema_inspection.sql      # Read-only schema inspection script
│   ├── phase2_queries.sql         # Aggregations, GROUP BY, HAVING, safe DML
│   ├── phase3_queries.sql         # Joins, subqueries, views, procedures & EXPLAIN
│   ├── phase4.sql                 # Primary/foreign key audit & ACID transactions
│   ├── sql_query_catalog.sql      # Complete master query reference
│   ├── migrate_restrict_roles.sql # Optional enum role restriction migration
│   └── raw_snippets/              # Raw individual SQL demonstration snippets
│       ├── phase3/                # Individual join, view, procedure, and function scripts
│       └── phase4/                # Individual transaction demonstration scripts
│
├── docs/                          # Academic reports and ER diagrams
│   ├── Apartment_Rental_ADBMS_Phase_1_Report.docx
│   ├── Rental_Apartment_Management_System.docx
│   ├── erdiagram.png              # Entity-Relationship diagram
│   └── latestER.png               # Updated Entity-Relationship diagram
│
└── uploads/                       # Verified apartment images and payment proof receipts
```

---

## 3. How to Run the Application Locally

You can run the application using either the **PHP Built-in Server** or **XAMPP Apache**.

### Option A: Using the PHP Built-in Server (Recommended & Fastest)
Since PHP and MySQL are already installed on your system:

1. Open PowerShell or Command Prompt.
2. Change directory into the project folder:
   ```bash
   cd "c:\MCA projects\ADBMS\new"
   ```
3. Start the PHP server:
   ```bash
   & "C:\xampp\php\php.exe" -S 127.0.0.1:8000
   ```
   *(If PHP is in your system PATH, you can simply type `php -S 127.0.0.1:8000`)*
4. Open your web browser and navigate to:
   ```
   http://127.0.0.1:8000
   ```

### Option B: Using XAMPP
1. Copy or link this project folder to your XAMPP `htdocs` directory:
   `C:\xampp\htdocs\arms`
2. Open **XAMPP Control Panel** and start **Apache** and **MySQL**.
3. Open your browser and navigate to:
   `http://localhost/arms`

---

## 4. User Roles & Authentication

The application enforces exactly **two distinct user roles**:

1. **`OWNER`** &mdash; Apartment owners who manage their own properties, create and manage rental listings, accept or reject enquiries, and review and verify tenant token payments.
2. **`USER`** &mdash; Tenants and prospective renters who browse listings, submit enquiries to property owners, manage their bookings, and upload token deposit payment proofs.

### Test Credentials

| Role | Name | Email Address | Password | Permissions & Scope |
| :--- | :--- | :--- | :--- | :--- |
| **OWNER** | Arun Kumar | `arun@gmail.com` | `123456` | Owns properties A-101 and A-202. Can create listings for their own properties, accept/reject enquiries, and verify token payments. |
| **USER** | Rahul Raj | `rahul@gmail.com` | `123456` | Registered user/tenant. Can browse listings, send enquiries, and submit token payment proofs. |
| **USER** | Anu Thomas | `anu@gmail.com` | `123456` | Registered user/tenant. Can browse listings and submit enquiries. |

*Security & Backend Validation:*
- Registration forms strictly restrict new account creation to `OWNER` or `USER`.
- Backend enforces `in_array($role, ['OWNER', 'USER'])` on all protected routes and state-changing actions.
- Passwords are encrypted with standard Bcrypt hashes (`PASSWORD_BCRYPT`). Plaintext sample passwords (`123456`) are transparently upgraded upon first successful sign in.
- If a legacy account with an unsupported role (such as a historical `ADMIN` record) attempts to sign in, the backend safely denies access and reports an unsupported role message.
- A non-destructive SQL migration script is provided in `database/migrate_restrict_roles.sql` for DBA review to safely restrict the database column enum to `'OWNER'` and `'USER'`.

---

## 5. Implemented Modules & ADBMS Concepts

### A. Dashboard (`dashboard.php`)
- **SQL Aggregations:** Computes real-time statistics using `COUNT()`, `SUM()`, and `GROUP BY`:
  - Total registered properties
  - Total and available listings (`WHERE status = 'AVAILABLE'`)
  - Total enquiries received and pending enquiries
  - Total bookings and verified token payment revenue (`COALESCE(SUM(amount), 0)`)
- **Multi-Table Activity Feeds:** Recent listings and enquiries queried via 3-table `INNER JOIN`s.

### B. User Management (`users.php`)
- Lists all registered users with role badges.
- **Unique Constraint Enforcement:** Application checks `SELECT COUNT(*) FROM users WHERE email = ?` before insertion to prevent duplicate account registration and respect the database constraint.
- **Password Security:** Hashes passwords with `PASSWORD_BCRYPT`; stored passwords are never rendered in HTML.

### C. Property Management (`properties.php`)
- Displays apartment details with bedroom count, flat type, address, and owner information.
- Supports adding new properties (restricted to `OWNER` role; owners manage only their own properties).
- Validates that `flat_number` is unique in the database.
- Handles image file uploads into `uploads/` and links paths into `property_image`.
- Graceful image fallback: Displays an SVG vector graphic if no image file exists.

### D. Listing Management (`listings.php`)
- **Relational Joins:** Uses `INNER JOIN property` and `INNER JOIN users` to display owner details with rental terms, and `LEFT JOIN property_image` for photos.
- **Search & Filtering:** Search by flat number or address; filter by availability status and maximum rent budget; sort by rent (ascending/descending) or date.
- **Academic Rule Enforcement:** Only apartment owners can create rental listings. Enforces 1:1 relationship with `property`.

### E. Enquiry Management (`enquiries.php`)
- Registered tenants can submit enquiries on active listings.
- Owners view inquiries submitted for their properties.
- **Atomic Acceptance Transaction:** When an owner clicks **Accept & Book**, a multi-table database transaction executes:
  1. `UPDATE enquiry SET status = 'ACCEPTED' WHERE enquiry_id = ?;`
  2. `INSERT INTO booking (enquiry_id, status) VALUES (?, 'PENDING_PAYMENT');`
  3. `UPDATE listing SET status = 'RESERVED' WHERE listing_id = ?;`
  4. `COMMIT;`

### F. Booking Management (`bookings.php`)
- Displays bookings with related enquiry, tenant, and property information.
- Tenants with `PENDING_PAYMENT` bookings can click **Pay Token Deposit** to record payment.
- Cancellation transaction: Canceling a booking automatically releases the listing back to `AVAILABLE`.

### G. Payment Management (`payments.php`)
- **Decoupled Verification State:** Uploading a payment screenshot sets `verification_status = 'PENDING'`. A payment is never treated as confirmed merely because a file was uploaded.
- **Owner Verification Transaction:**
  1. `UPDATE payment SET status = 'VERIFIED' WHERE payment_id = ?;`
  2. `UPDATE payment_proof SET verification_status = 'VERIFIED', verified_at = NOW() WHERE payment_id = ?;`
  3. `UPDATE booking SET status = 'CONFIRMED' WHERE booking_id = ?;`
  4. `COMMIT;`
- **Stored Function Integration:** Displays the result of MySQL Stored Function `GetBookingTotalPayment(booking_id)` in the payment table.

### H. ADBMS SQL Query Catalog & Demonstrations
Comprehensive, annotated SQL scripts are maintained under `database/`:
- **`database/sql_query_catalog.sql`** &mdash; Master script containing all practical query demonstrations.
- **`database/phase2_queries.sql`** &mdash; Aggregations (`COUNT`, `AVG`, `MIN`, `MAX`), `GROUP BY`, `HAVING`, and safe DML operations.
- **`database/phase3_queries.sql`** &mdash; Relational joins (`INNER`, `LEFT`, `RIGHT`, `FULL OUTER` simulation), subqueries, views, stored procedures, functions, and `EXPLAIN` execution plans.
- **`database/phase4.sql`** &mdash; Constraint audits (`information_schema`) and isolated transaction demonstrations (`COMMIT`, `ROLLBACK`, `SAVEPOINT`).
- **`database/raw_snippets/`** &mdash; Individual demonstration snippet files for viva and lab submission.

---

## 6. Automated Testing Checklist & Verification Results

The test suite verified the application against the live database:

| # | Test Scenario | Module / Action | Expected Result | Actual Result | Status |
| :---: | :--- | :--- | :--- | :--- | :--- |
| 1 | **Database Connectivity** | `config/database.php` | Connects via PDO without leaking credentials | Connected to `apartment_rental_db` | **PASSED** |
| 2 | **Authentication & Role Control** | `login.php` | Validates Owner & User credentials | Verified via PDO and Bcrypt | **PASSED** |
| 3 | **Dashboard Aggregations** | `dashboard.php` | Displays live `COUNT` and `SUM` stats | Shows live stats & recent feeds | **PASSED** |
| 4 | **Enquiry Submission** | `enquiries.php` | Creates `enquiry` record for listing | Record created with status `PENDING` | **PASSED** |
| 5 | **Atomic Booking Acceptance** | `enquiries.php` | Executes transaction: updates enquiry, creates booking, reserves listing | Booking created, flat set to `RESERVED` | **PASSED** |
| 6 | **Bcrypt User Registration** | `users.php` | Hashes password and inserts user | User created with secure Bcrypt hash | **PASSED** |
| 7 | **Duplicate Email Prevention** | `users.php` | Blocks second registration with duplicate email | Prevented with UNIQUE violation error | **PASSED** |
| 8 | **Apartment Photo Gallery** | `listing_details.php` | Displays apartment photos & gallery carousel | Photos rendered with responsive slider | **PASSED** |

---

## 7. Report & Viva Presentation Guide

### Key Questions to Expect from Your Examiner & How to Answer

1. **"How does your application prevent double-booking of an apartment?"**
   - *Answer:* "We use database transactions and exclusive row-level locking (`FOR UPDATE`). When an enquiry is accepted, a transaction updates the enquiry to `ACCEPTED`, inserts the `booking`, and immediately updates `listing.status = 'RESERVED'`. Any concurrent transaction attempting to book the same apartment will see that the status is no longer `AVAILABLE` and will be rejected."

2. **"Why does MySQL require simulating a FULL OUTER JOIN?"**
   - *Answer:* "MySQL does not natively support the `FULL OUTER JOIN` keyword. In ADBMS, the standard relational algebra equivalence is to perform a `LEFT JOIN` to retrieve all left records, a `RIGHT JOIN` to retrieve all right records, and combine them using `UNION` (which eliminates duplicates)."

3. **"Why did you use InnoDB instead of MyISAM?"**
   - *Answer:* "InnoDB supports ACID transactions, foreign key constraints with referential integrity enforcement (`ON DELETE CASCADE` / `RESTRICT`), row-level locking, and `SAVEPOINT`s. MyISAM only supports table-level locking and does not support transactions or foreign key constraints."

4. **"How is the token payment workflow separated from verification?"**
   - *Answer:* "Per ADBMS security principles, uploading a proof screenshot only transitions `payment_proof.verification_status` to `PENDING`. The booking remains in `PAYMENT_SUBMITTED` until the apartment owner reviews the receipt and explicitly verifies it, which executes a transaction to mark the payment `VERIFIED` and the booking `CONFIRMED`."

---

## 8. Report Screenshot Checklist

Capture the following screens for your project report:

1. **Dashboard Overview:** `http://127.0.0.1:8000/dashboard.php` &mdash; Shows summary cards (`COUNT`, `SUM`), recent listings, and recent enquiries.
2. **Rental Listings with Filters:** `http://127.0.0.1:8000/listings.php` &mdash; Shows apartment cards, monthly rent, token deposit, and search/budget filters.
3. **Apartment Details & Photo Gallery:** `http://127.0.0.1:8000/listing_details.php?id=1` &mdash; Shows photo carousel, apartment specs, token terms, and inquiry form.
4. **Properties Management:** `http://127.0.0.1:8000/properties.php` &mdash; Shows property records with flat numbers, bedroom specifications, and owners.
5. **Enquiry & Booking Acceptance:** `http://127.0.0.1:8000/enquiries.php` &mdash; Shows tenant enquiries and the owner **Accept & Book** button.
6. **Bookings & Payment Submission:** `http://127.0.0.1:8000/bookings.php` &mdash; Shows bookings and the token payment submission modal.
7. **Token Payment Verification:** `http://127.0.0.1:8000/payments.php` &mdash; Shows payment receipts and the owner verification approval actions.
8. **User Management:** `http://127.0.0.1:8000/users.php` &mdash; Shows registered users with role badges and password hashing protection.
