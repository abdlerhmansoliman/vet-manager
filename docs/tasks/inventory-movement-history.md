# Inventory Movement History & Frontend Conventions

- **Backend Branch:** `feat/inventory-movement-history`

## Immutable Ledger History
- `App\Actions\Inventory\ListInventoryMovementsAction`: shared query/filter/formatting for `inventory_movement_ledger` (`product_id`, `movement_type`, `search`, `date_from`, `date_to`).
- **Portal:** `GET /portal/inventory/movements` (`InventoryController@movements` -> `Inventory/Movements.vue`) + `recentMovements` on `Inventory/Index.vue`.
- **API v1:** `GET /api/v1/inventory/movements` (`InventoryMovementsController`).

## Frontend Conventions Applied
- Extracted Portal sidebar into `resources/js/config/sidebar.json` (used by `ClinicLayout.vue` with `excludePrefixes` active-route matching).
- Standardized all `.vue` files in `resources/js/` so `<template>` is at the top and `<script>` is below.
