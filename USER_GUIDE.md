# Paws & Whiskers — Full-Stack Architecture & User Guide

**Course:** CSC1215 Web Computing (Methodist College Kuala Lumpur)  
**Stack:** HTML5, CSS3, Vanilla JavaScript, PHP 8+ (XAMPP), MySQL (`paws_and_whiskers`)

---

## 1. System Architecture & 3-Tier Access Flow

The portal separates access cleanly into **three user roles** backed by PHP sessions (`includes/auth.php`) and MySQL (`users.SystemRole`):

```mermaid
flowchart LR
    V["Public Visitor (Unauthenticated)"] -->|"Browses"| PUB["index.html / services.php / packages.html"]
    V -->|"Clicks Book / Package / Dashboard"| LOGIN["login.php / register.php"]
    PUB -->|"Green Top Bar: Login / Sign Up"| LOGIN
    LOGIN -->|"SystemRole = Customer"| CUST["dashboard.php (Customer Portal)"]
    LOGIN -->|"SystemRole = Admin"| ADMIN["admin.php (Admin Portal)"]
    CUST -->|"Add Pets (Weight & Coat)"| DB[("MySQL: paws_and_whiskers")]
    CUST -->|"Book Multi-Pet Session"| BOOK["booking.php"]
    BOOK -->|"Saves Pending Appointment"| DB
    ADMIN -->|"Manage Bookings / Services / Customers"| DB
```

### Role Summary
| Role | Entry Point | Allowed Pages | Restricted From |
| :--- | :--- | :--- | :--- |
| **Public Visitor** | `index.html` | `index.html`, `services.php`, `packages.html`, `groomers.html`, `contact.html`, `login.php`, `register.php` | `dashboard.php`, `booking.php`, `admin.php` (redirects to `login.php`) |
| **Customer** | `login.php` / `register.php` | All public pages + `dashboard.php`, `booking.php`, `logout.php` | `admin.php` (redirects to `dashboard.php`) |
| **Admin** | `login.php` | `admin.php` (`?tab=bookings`, `services`, `customers`), inline edit on `services.php`, `logout.php` | `dashboard.php`, `booking.php` (redirects to `admin.php`) |

---

## 2. Database Schema (`database.sql`)

| Table | Purpose | Key Columns |
| :--- | :--- | :--- |
| `users` | Account registry & roles | `UserID` (PK), `FullName`, `Email` (Unique), `HashedPassword` (`password_hash`), `PhoneNumber`, `SystemRole` (`Customer` / `Admin`) |
| `pets` | Customer pet profiles | `PetID` (PK), `UserID` (FK), `PetName`, `AnimalType` (`Dog` / `Cat` / `Rabbit`), `Breed`, `Age`, `PetWeight`, `CoatCondition` |
| `services` | Base packages & specialized treatments | `ServiceID` (PK), `ServiceName`, `ServiceTier` (`Bronze` / `Silver` / `Gold`), `FullDescription`, `BasePrice`, `ActiveStatus` |
| `appointments` | Multi-pet booking records | `AppointmentID` (PK), `PetID` (FK), `ServiceID` (FK), `ChosenGroomerName`, `BookingDate`, `BookingTime`, `TotalCalculatedPrice`, `BookingStatus` (`Pending` / `Confirmed` / `Completed` / `Cancelled`) |

---

## 3. Visual Walkthrough (Annotated)

### Step 1: Public Storefront (`index.html`)
![Public Storefront Highlighted](docs/screenshots/01-public-home.png)

1. **Green Top Bar Auth Controls (`.promo-auth-links`)**: Displays **Login** / **Sign Up** for visitors, and automatically syncs via `api/session.php` to **My Dashboard | Logout** (or **Admin Dashboard | Logout**) once signed in.
2. **Main Single-Line Navigation (`#navLinks`)**: Consistent across all public `.html` and `.php` pages.
3. **Hero & Package CTAs**: Clicking **Book a Spa Session** or any **Book Flagship Spa** card routes through `booking.php`—if not logged in, `requireCustomer()` redirects to `login.php` and preserves your destination.

---

### Step 2: Dynamic Services Directory (`services.php`)
![Services Directory Highlighted](docs/screenshots/02-services-directory.png)

1. **Instant JS Category Filter (`.filter-bar`)**: Filters MySQL-loaded services by **All Pets**, **Dog Services**, **Cat Services**, or **Rabbit Services** without reloading the page.
2. **Database-Driven Service Cards (`#phpServicesGrid`)**: Renders active services from MySQL with species badges, RM pricing, and **Select Service** links (`booking.php?service_id=...`). When logged in as **Admin**, each card displays inline **Edit** and **Delete** controls plus an **+ Add New Service** bar.

---

### Step 3: Packages & Combo Calculator (`packages.html`)
![Packages Calculator Highlighted](docs/screenshots/03-packages-calculator.png)

1. **Base Package Tier (`#calcPackage`)**: Choose `Bronze Essential` (`RM 75`), `Silver Deluxe` (`RM 125`), or `Gold Royal` (`RM 175`).
2. **Customized Spa & Medical Add-Ons**: Aligned with the Comparison Table categories (`Wash Treatments`, `Dental Care`, `Nail Clippings`, `Hair Trims`). Selecting **Gold Royal** automatically disables add-ons since it is all-inclusive.
3. **Live Cost Breakdown & Lock-In CTA (`#bookCalculatedBtn`)**: Clicking **Lock In This Combo & Book** sends your selections to `booking.php`. If you aren't logged in yet, `includes/auth.php` saves `$_SESSION['redirect_after_login']` so after logging in or signing up, you return directly to `booking.php` with your calculated items pre-filled.

---

### Step 4: Customer Dashboard (`dashboard.php`)
![Customer Dashboard Highlighted](docs/screenshots/04-customer-dashboard.png)

1. **Add New Pet Form**: Registers each pet with its own **Pet Weight / Size** (`Small`, `Medium`, `Large`, `Giant`) and **Coat Health Condition** (`Healthy`, `Mild Tangling`, `Severe Matting`, `Sensitive Skin`).
2. **My Registered Pets Table**: Displays all saved pets with their Weight, Condition, and a **Remove** action.
3. **Appointment Booking History**: Chronological table showing Appointment ID, Pet Name, Service Package, Groomer, Date/Time, Price, and real-time `BookingStatus` (`Pending`, `Confirmed`, `Completed`, `Cancelled`).

---

### Step 5: Multi-Pet & Species-Locked Booking (`booking.php`)
![Booking Flow Highlighted](docs/screenshots/05-booking-flow.png)

1. **Multi-Pet Selection**: Check one or more registered pets—each pet automatically carries its saved Weight & Coat surcharge, and selecting 2+ pets applies an automatic **10% Multi-Pet Discount**.
2. **Base Grooming Package**: Pick `Bronze Essential`, `Silver Deluxe`, `Gold Royal`, or `-- None (Specialized Services Only) --`.
3. **Species-Locked Specialized Services**: Automatically locks to the species of your checked pet(s) (e.g., checking only Dogs shows only Dog services; checking Dogs + Cats requires at least one service per species when no base package is chosen).
4. **Customized Spa & Medical Add-Ons**: Optional per-pet add-ons (automatically hidden/included when **Gold Royal** is selected).

---

### Step 6: Admin Control Panel (`admin.php`)
![Admin Portal Highlighted](docs/screenshots/06-admin-portal.png)

1. **Fixed Admin Sidebar (`.sidebar-nav`)**: Switches cleanly between **Bookings Overview** (`?tab=bookings`), **Services Directory** (`?tab=services`), **Customers & Pets** (`?tab=customers`), and **Public Website** (`index.html`).
2. **Live KPI Summary Cards (`.stats-grid`)**: Real-time counts for Total Bookings, Pending Approval, Confirmed, Completed, and Active Revenue (RM).
3. **Status Filter Tabs (`.filter-tabs`)**: Instant client-side filtering by booking status.
4. **Inline Status Update (`.action-form`)**: Updates any appointment's `BookingStatus` in MySQL (`Pending` → `Confirmed` / `Completed` / `Cancelled`).

---

## 4. Quick Setup & Test Credentials

1. Start **Apache** and **MySQL** in XAMPP.
2. Import `database.sql` into `http://localhost/phpmyadmin`.
3. Open `http://localhost/paws-and-whiskers/index.html`.
4. **Default Admin Login**: `admin@pawsandwhiskers.com` / `Admin123!`
