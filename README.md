# Flash Sale API - Laravel Coding Challenge

A high-concurrency, idempotent API for flash-sale checkout built with Laravel 12, MySQL, and native concurrency controls.

## Overview

This API handles limited-stock product sales during flash events with:

- **No overselling** under heavy parallel requests
- **Idempotent webhook processing** for payment confirmations
- **Automatic hold expiration** via background scheduler
- **Cache-optimized stock queries** with automatic invalidation
- **Structured logging** for debugging and metrics

***

## Core Features

### API Endpoints

| Method | Endpoint | Description |
| :-- | :-- | :-- |
| GET | `/api/products/{id}` | View product with real-time available stock |
| POST | `/api/holds` | Create temporary stock reservation (2 min) |
| POST | `/api/orders` | Convert hold to pending order |
| POST | `/api/payments/webhook` | Process payment confirmation (idempotent) |

### Concurrency Protection

- **Pessimistic locking:** `lockForUpdate()` prevents race conditions on stock
- **Database transactions:** Atomic read-check-write operations
- **Cache invalidation:** Stock cache cleared on every hold/order change


### Idempotency

- **Webhook deduplication:** `event_id` tracked in `webhook_logs` table
- **Single-use holds:** Each hold converts to order exactly once
- **At-least-once delivery:** Safe to retry webhooks without side effects

***

## Setup Instructions

### Prerequisites

- PHP 8.2+
- Composer
- MySQL 8.0+ (or MariaDB)
- Laragon/XAMPP (or similar local environment)


### Installation

```bash
# Clone repository
git clone <your-repo-url>
cd flash-sale-api

# Install dependencies
composer install

# Configure environment
cp .env.example .env
# Edit .env and set:
# DB_DATABASE=flash_sale
# DB_USERNAME=root
# DB_PASSWORD=

# Generate app key
php artisan key:generate

# Run migrations
php artisan migrate

# (Optional) Seed test data
php artisan db:seed
```


### Running the Application

```bash
# Start Laravel development server
php artisan serve

# In a separate terminal, start the scheduler for hold expiry
php artisan schedule:work
```

API will be available at `http://localhost:8000/api`

***

## Running Tests

```bash
# Run all tests
php artisan test

# Run specific test suites
php artisan test --filter=HoldTest
php artisan test --filter=WebhookTest

# Run with coverage
php artisan test --coverage
```


### Test Coverage

✅ **Parallel holds at stock boundary** - Verifies no overselling
✅ **Hold expiry returns availability** - Time-travel simulation
✅ **Webhook idempotency** - Duplicate event_id handling
✅ **Webhook before order creation** - Out-of-order delivery

***

## Assumptions \& Invariants

### Enforced Invariants

1. **No overselling:** `available_stock = product.stock - SUM(active_holds.quantity)`
2. **Single conversion:** Each hold converts to order at most once (status tracking)
3. **Hold expiration:** Holds expire after 2 minutes; stock auto-released
4. **Idempotent webhooks:** Same `event_id` processes once, subsequent calls no-op
5. **Price snapshot:** Orders record `price_at_sale` (not live product price)

### Assumptions

- Payment webhook arrives within 10 minutes of order creation
- Hold duration (2 minutes) sufficient for checkout flow
- Products have finite positive stock at creation
- Database supports InnoDB/transactions (MySQL default)

***

## Logs \& Metrics

### Log Location

All structured logs written to: **`storage/logs/laravel.log`**

### Key Metrics Logged

**Hold Operations:**

```json
{
  "message": "Hold attempt",
  "product_id": 1,
  "requested_qty": 2,
  "available_stock": 5,
  "contention": false
}
```

**Webhook Deduplication:**

```json
{
  "message": "Webhook deduplicated - Already processed",
  "event_id": "payment_12345",
  "dedupe": true
}
```

**Order Updates:**

```json
{
  "message": "Order status updated via webhook",
  "order_id": 42,
  "previous_status": "pending",
  "new_status": "paid"
}
```


### Viewing Logs

```bash
# Tail logs in real-time
tail -f storage/logs/laravel.log

# Filter specific events
grep "contention" storage/logs/laravel.log
grep "dedupe" storage/logs/laravel.log
grep "Hold expired" storage/logs/laravel.log
```


***

## Architecture Highlights

### Database Schema

**products:** `id, name, price, stock`
**holds:** `id, product_id, quantity, expires_at, status, reference`
**orders:** `id, hold_id, product_id, quantity, price_at_sale, status, payment_id`
**webhook_logs:** `id, event_id, event_type, payload`

### Caching Strategy

- **Cache key:** `product_{id}_available_stock`
- **TTL:** 60 seconds
- **Invalidation:** On hold creation, order creation, hold expiry
- **Driver:** Any Laravel cache driver (file/database/redis)


### Background Processing

- **Command:** `php artisan holds:expire`
- **Schedule:** Every minute via `withoutOverlapping()`
- **Locking:** Row-level locks prevent concurrent execution
- **Metrics:** Logs each expiration event

***

## Troubleshooting

**Tests failing with 404:**

- Ensure routes registered in `bootstrap/app.php` (`withRouting` section)
- Clear route cache: `php artisan route:clear`

**"Expired 0 holds" message:**

- Expected when no active holds past `expires_at` timestamp
- Create test hold: see `tests/Feature/ExpireHoldsCommandTest.php`

**Foreign key errors in tinker:**

- Create product first before creating holds
- See Setup section for seeding

***

## License

This project is proprietary and created for interview assessment purposes.
