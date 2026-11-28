# Project Documentation — Online Food Ordering Website

Bachelor's project · PHP + MySQL web application

---

## Contents

1. [Introduction](#1-introduction)
2. [Objectives and scope](#2-objectives-and-scope)
3. [Requirements](#3-requirements)
4. [System design](#4-system-design)
5. [Implementation](#5-implementation)
6. [User guide](#6-user-guide)
7. [Testing](#7-testing)
8. [Future work](#8-future-work)
9. [Limitations](#9-limitations)
10. [Conclusion](#10-conclusion)
11. [Glossary](#11-glossary)

---

## 1. Introduction

### 1.1 Problem

Small local restaurants often take orders by phone. This causes missed orders, no record of what was sold, and no easy way for customers to see what is on offer.

### 1.2 Solution

A website where customers can create an account, browse restaurants and menus, order food and follow the status of the order, while an administrator maintains the restaurants, dishes, users and orders from a separate admin panel.


---

## 2. Objectives and scope

### Objectives
- Let customers order food online from several restaurants
- Give the admin full control over restaurants, menus, users and orders
- Show customers the live status of their order
- Practise full-stack web development with PHP and MySQL

### In scope
- Customer registration, login, logout
- Restaurant and dish browsing, filter by category
- Session-based cart, checkout with cash on delivery
- Order tracking and cancellation
- Admin panel (CRUD for users, restaurants, categories, dishes; order status updates)

### Out of scope
- Online payment (PayPal option is displayed but disabled)
- Delivery tracking or maps
- Ratings, reviews, coupons
- Mobile app
- Machine-learning recommenders (a rule/statistics-based engine **is** included, see [RECOMMENDER.md](RECOMMENDER.md))

---

## 3. Requirements

### 3.1 Actors

| Actor | Description |
|---|---|
| Customer | Registers, browses, orders, tracks orders |
| Admin | Manages data and updates order status |

### 3.2 Functional requirements

| ID | Requirement | Actor |
|---|---|---|
| FR1 | Register an account with username, name, email, phone, password, address | Customer |
| FR2 | Log in and log out | Customer |
| FR3 | View all restaurants and filter them by category | Customer |
| FR4 | View a restaurant's menu with prices | Customer |
| FR5 | Add dishes with a quantity to a cart, remove dishes, empty the cart | Customer |
| FR6 | Place an order from the cart (cash on delivery) | Customer |
| FR7 | View own orders with their current status | Customer |
| FR8 | Cancel an order | Customer |
| FR9 | Log in to the admin panel | Admin |
| FR10 | View dashboard totals (restaurants, dishes, users, orders) | Admin |
| FR11 | Add, edit, delete users | Admin |
| FR12 | Add, edit, delete restaurants and edit/delete categories | Admin |
| FR13 | Edit and delete dishes | Admin |
| FR14 | View all orders and update an order's status with a remark | Admin |
| FR15 | Search dishes, restaurants and categories | Customer |
| FR16 | See popular, new, "order again" and personalised dish recommendations with a reason | Customer |
| FR17 | See suggestions that go with the current cart, at the menu and at checkout | Customer |
| FR18 | Add a dish with category, description, veg flag and image | Admin |

### 3.3 Non-functional requirements

| ID | Requirement | Status |
|---|---|---|
| NFR1 | Works in modern browsers, responsive layout (Bootstrap) | Met by theme |
| NFR2 | Runs on a standard XAMPP stack | Met |
| NFR3 | Passwords stored securely | **Not met** (MD5) |
| NFR4 | Protection against SQL injection | **Not met** |
| NFR5 | Only admins can reach admin functions | **Not met** (most admin pages unguarded) |

### 3.4 Use cases

```mermaid
flowchart LR
    C((Customer)) --> UC1[Register / Login]
    C --> UC2[Browse restaurants and dishes]
    C --> UC3[Manage cart]
    C --> UC4[Place order]
    C --> UC5[Track / cancel order]
    A((Admin)) --> UC6[Login to admin panel]
    A --> UC7[Manage users]
    A --> UC8[Manage restaurants and categories]
    A --> UC9[Manage dishes]
    A --> UC10[Update order status]
```

---

## 4. System design

Full diagrams are in [BLUEPRINT.md](BLUEPRINT.md) (architecture, ER diagram, module list) and [WORKFLOW.md](WORKFLOW.md) (customer, admin and order-status flows). Short summary:

- **Architecture:** two-tier, server-rendered PHP. The browser talks to Apache/PHP, which talks to MySQL.
- **Database:** 8 tables — `admin`, `admin_codes`, `dishes`, `remark`, `restaurant`, `res_category`, `users`, `users_orders`.
- **State:** login and cart are kept in the PHP session.
- **Interface:** Bootstrap 4 pages for customers; a separate admin theme under `/admin`.

---

## 5. Implementation

### 5.1 Environment

| Item | Value |
|---|---|
| Language | PHP (procedural style, `mysqli`) |
| Database | MySQL / MariaDB (newer dump exported from MariaDB 10.4) |
| Server | Apache (XAMPP) |
| Front end | HTML, CSS, Bootstrap 4.0, jQuery |
| Currency | Indian rupee (₹) |

### 5.2 How the main features work

**Registration (`registration.php`)** — checks that all fields are filled, passwords match, password has at least 6 characters, phone has at least 10 characters, email format is valid, and username/email are not already taken. Then inserts into `users` with the password stored as MD5.

**Login (`login.php`)** — looks up `username` and the MD5 of the password in `users`. On a match it stores `user_id` in the session and redirects to the home page.

**Menu (`dishes.php`)** — loads the restaurant from `restaurant` using `res_id` from the URL and lists its dishes from `dishes`.

**Cart (`product-action.php`)** — fetches the dish by id, builds an array `{d_id, title, quantity, price}` and stores it in `$_SESSION["cart_item"]`. If the dish is already there, only the quantity is increased.

**Checkout (`checkout.php`)** — calculates the total as the sum of `price × quantity`. When the form is submitted it inserts one row into `users_orders` for each cart item.

**Order tracking (`your_orders.php`)** — lists the customer's rows from `users_orders` and shows a status label based on the `status` column.

**Admin order handling (`admin/order_update.php`)** — inserts the new status and the admin's remark into `remark` and updates `users_orders.status`.

**Home page and recommendations** — computed from order history by `includes/recommender.php`: most-ordered dishes of the last 30 days, a customer's own repeat orders, and item-item collaborative filtering on shared order baskets (details, formulas and test results in [RECOMMENDER.md](RECOMMENDER.md)). The earlier fixed range `d_id BETWEEN 15 AND 25` was removed.

### 5.3 Sample data

The database dump includes categories (grill, pizza, pasta, thaifood, fish), several restaurants and dishes (for example Maggi variants and Paneer/Chicken Tikka), and test users and orders. `seed/002_demo_catalogue.sql` adds six restaurants and 69 dishes; `seed/003_demo_orders.sql` adds 70 **fictional** customers and 260 **fictional** orders so the recommender has history (removable with `seed/003_demo_orders_remove.sql`).

---

## 6. User guide

### Customer
1. Open the site and click **Sign up**; fill the form and submit.
2. Log in with your username and password.
3. Click a restaurant, choose a quantity, add dishes to the cart.
4. Open **Checkout**, check the total, confirm with *Cash on delivery*.
5. Open **Your orders** to see the status. Use the red button to cancel an order.

### Admin
1. Open `/admin/` and log in.
2. Use the left menu: **Users**, **Store**, **Menu**, **Orders**.
3. To process an order: **Orders → view → update**, choose a status (In Process, Closed, Rejected), write a remark, save.

---

## 7. Testing

> Automated: `tests/test_recommender.php` (28 checks), `tests/e2e.sh`, `tests/e2e_login.sh`, `tests/evaluate_recommender.php` — see [RECOMMENDER.md](RECOMMENDER.md). The table below is the **manual checklist** for the rest of the application (registration, login, admin) — fill the *Result* column when you run it on your own XAMPP.

| # | Test | Steps | Expected result | Result |
|---|---|---|---|---|
| T1 | Register valid user | Fill all fields correctly | Account created, redirect to login | |
| T2 | Register duplicate username | Reuse an existing username | Error message, no new row | |
| T3 | Register short password | Use 3 characters | Error message | |
| T4 | Login valid | Correct credentials | Redirect to home, session set | |
| T5 | Login invalid | Wrong password | "Invalid Username or Password!" | |
| T6 | Add dish to cart | Open restaurant, add quantity 2 | Cart shows dish × 2 | |
| T7 | Add same dish again | Add quantity 1 | Quantity becomes 3 | |
| T8 | Remove dish | Click remove | Dish disappears from cart | |
| T9 | Checkout without login | Open `checkout.php` logged out | Redirect to login | |
| T10 | Place order | Checkout with 2 dishes | 2 rows in `users_orders` with the same `order_ref` and a `d_id`; cart is emptied | |
| T11 | Order status | Admin sets "in process" | Customer sees "On a Way!" | |
| T12 | Cancel order | Click cancel on an order | Row deleted | |
| T13 | Admin login | Valid admin credentials | Dashboard opens | |
| T14 | Dashboard totals | Compare with DB counts | Numbers match | |

**Security checks to run and record** (these are known to fail today — see Limitations):

| # | Test | Expected today |
|---|---|---|
| S1 | Open `/admin/all_orders.php` while logged out | Page loads (should redirect) |
| S2 | Login with username `' OR '1'='1' -- ` | May succeed (SQL injection) |
| S3 | Open `delete_orders.php?order_del=<any id>` | Deletes that order |

Run S1–S3 only on your own local copy.

---

## 8. Future work

### 8.1 Security hardening (highest priority)
1. Prepared statements for every query that uses user input
2. `password_hash()` / `password_verify()` instead of MD5
3. One shared admin guard file included at the top of every admin page
4. POST + ownership check for delete actions
5. Move credentials out of the repository; stop using `error_reporting(0)`

### 8.2 Recommendation module — implemented, next steps

Implemented (see [RECOMMENDER.md](RECOMMENDER.md)): popular dishes, order again, personalised "recommended for you", cart-based "customers also ordered".

Still open:
1. Evaluate on **real** orders; the shipped evaluation uses synthetic data.
2. Category / cuisine preference at restaurant level.
3. Ratings and reviews as an additional signal.
4. Click and add-to-cart logging to measure whether people actually use the suggestions.

### 8.3 Other improvements
- Order header and items tables, `d_id` stored on every item
- Ratings and reviews
- Online payment
- Email or SMS order confirmation

---

## 9. Limitations

| Area | Limitation |
|---|---|
| Security | SQL injection risk, MD5 passwords, unguarded admin pages (details in README) |
| Data model | No foreign keys; no order header; dish title stored as text |
| Features | No payment, no category-creation page found, no pagination; search is a simple LIKE match |
| Testing | Automated tests cover the recommender and the main customer flow (`tests/`); the admin panel and registration/login are only covered by the manual checklist |
| Code quality | Business logic mixed into HTML pages; duplicated page layouts; `error_reporting(0)` hides errors |
| Deployment | Hard-coded local database settings |

---

## 10. Conclusion

The project delivers a working end-to-end ordering flow — register, browse, cart, order, track — together with an admin panel for managing the data. Reviewing it also showed what a production version would need: secure authentication, parameterised queries, proper access control and a better order data model. Those gaps are documented here and form the roadmap for the next iteration, including a real recommendation feature built on order history.

---

## 11. Glossary

| Term | Meaning |
|---|---|
| CRUD | Create, Read, Update, Delete |
| Session | Server-side storage tied to a visitor, used here for login and cart |
| COD | Cash on delivery |
| ER diagram | Entity-relationship diagram, a picture of tables and their links |
| SQL injection | Attack where input text changes the meaning of a database query |
| Prepared statement | Query where user input is passed separately from the SQL text |
| MD5 | Old hash function, unsuitable for storing passwords |
