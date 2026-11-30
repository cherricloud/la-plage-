# La Plage PMS

Front desk (PMS), website booking engine and channel manager for the La Plage properties, built on Laravel and MySQL.

This is the new backend for laplage.in. It is developed here and on a test copy, never on the live cPanel site.

## What is in this first version

- **One login, many properties.** Owners see every property. Other staff get a role per property: `manager`, `front_desk`, `housekeeping` or `accountant` (see `User::ROLE_ABILITIES`). API tokens via Sanctum.
- **Rooms and rates.** Room types, physical rooms, rate plans (room only, breakfast, non-refundable), derived plans (parent ± amount or %), nightly prices, min/max stay, closed to arrival/departure, stop sell.
- **No double bookings.** `inventory` has one row per room type per night. Every booking from any source locks those rows inside a transaction (`InventoryService::reserve`).
- **Reservations.** Website holds (15 minutes, released by `bookings:expire-holds`), front-desk and phone bookings, OTA bookings (saved once per OTA booking id), cancel and no-show, check-in with room assignment and ID capture (encrypted; passport details required for foreign guests for Form C), check-out with balance check, extra charges, payments.
- **GST.** Slabs live in `tax_rules` (seeded: up to ₹7,500 a night 5%, above 18%, from 22 Sep 2025; confirm with your CA). Tax is worked out per night. Invoices use one series per GSTIN per financial year, `LPAZ/26-27/00042` (16 characters at most, never reused); cancellations become credit notes. Monthly GST register endpoint for the CA.
- **Channel manager link.** `ChannelProvider` interface with a Channex adapter. Every change goes to `channel_outbox` and `channel:push` sends it with retries; `channel:pull` imports OTA bookings and acknowledges them. An Aiosell adapter can be added without touching the rest.
- **Calendar.** One grid for availability, prices and restrictions, with bulk update by date range and weekdays.
- **Housekeeping board** and an **audit log** of who changed what.

## Run it locally

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed   # local seed adds sample listings and owner@example.test / change-me-now
php artisan serve
php artisan test
```

## Scheduled jobs

Add one cron entry (cPanel → Cron Jobs, every minute):

```
* * * * * /usr/local/bin/php /home/USER/laplage_pms/artisan schedule:run >> /dev/null 2>&1
```

## API (all under /api/v2)

| Who | Method and path |
|---|---|
| Public | `GET public/search?arrival&departure&adults&children&property` |
| Public | `POST public/properties/{slug}/hold` |
| Staff | `POST auth/login`, `GET auth/me`, `POST auth/logout` |
| Staff | `GET properties/{id}/today`, `GET/POST properties/{id}/reservations`, `GET properties/{id}/reservations/{r}` |
| Staff | `POST .../reservations/{r}/cancel`, `check-in`, `check-out`, `charges`, `payments`, `invoices` |
| Staff | `GET/PUT properties/{id}/calendar` |
| Staff | `GET properties/{id}/housekeeping`, `PATCH properties/{id}/rooms/{room}` |
| Staff | `GET properties/{id}/invoices/{inv}`, `POST .../credit-note`, `GET properties/{id}/invoices/register?month=2026-12` |

## Next

1. Run `php artisan legacy:import` (listings, weekend and date prices, blocked dates from the public API; add `--bookings-from-db` with LEGACY_DB_* set to copy future confirmed bookings). The old `/backend/api` keeps serving the current site until the new pages replace it.
2. Style the booking pages (`/book`, `/stays/{slug}`) to match laplage.in and add photos from the current listings.
3. Channex sandbox, mapping screen and certification.
4. Rebuilt React front end with prerendered pages, `/stays/{slug}` addresses and redirects from `/roomdetails?id=`.
