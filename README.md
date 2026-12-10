# Homemade Platform

### A Web-Based Marketplace for Productive Families and Handmade Businesses

**Department of Information Systems**  
**College of Computer Science and Information Systems**  
**Najran University**

## Prepared by

| Student ID | Student Name |
|---|---|
| 443302046 | رغد صالح حمد آل قريشه |
| 443300543 | مريم علي ابوساق |
| 443302582 | حليمه عبدالله احمد شمراني |
| 443407106 | لطيفه مبارك علي ال يسر |

**Supervised by:** د. عبدالله القحطاني

---

## About

**Homemade** is an Arabic-first multi-vendor marketplace designed for productive families, home-based businesses, artisans, and handmade product sellers.

The platform allows multiple sellers to manage their own stores, products, inventory, and orders within one marketplace, while customers can discover and purchase products from different sellers.

Key features include:

- Multi-vendor marketplace and cart.
- Product customization.
- Ready Stock, Made-to-Order, and Pre-order products.
- Request a Product and seller offers.
- Preparation and requested completion dates.
- Wishlist, Follow Store, and Reorder.
- Occasion and location-based discovery.
- Seller, Customer, and Admin dashboards.
- Reports with Excel export and Print / Save as PDF.
- Arabic and English with RTL/LTR support.
- Light and Dark modes.

---

## Technology Stack

- **Laravel 12**
- **PHP**
- **MySQL**
- **Blade**
- **Tailwind CSS 4**
- **JavaScript**
- **Vite**
- **XAMPP**

---

## Setup

```bash
composer install
npm install
php artisan key:generate
php artisan storage:link
php artisan migrate --seed
npm run build
```

Configure the MySQL database connection in the `.env` file before running the migrations.

For local development:

```bash
php artisan serve
```

---

## Demo Accounts

All demo accounts use:

**Password:** `Password123!`

| Role | Email |
|---|---|
| Admin | `admin@homemade.sa` |
| Customer | `customer@homemade.sa` |
| Seller | `seller@homemade.sa` |

Additional demo accounts:

- Customers: `customer2@homemade.sa`, `customer3@homemade.sa`
- Sellers: `seller2@homemade.sa` to `seller5@homemade.sa`
- Pending Seller: `pending.seller@homemade.sa`
- Inactive Customer: `inactive.customer@homemade.sa`

> Demo credentials are for development and testing only.

