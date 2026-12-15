# Campus Equipment Loan System (`equipment-db`)

Normalized 3NF MySQL schema, row-locked checkout transactions, 55k-row `EXPLAIN` index benchmarks, overdue SQL views/procedures, CSV validation import, and Dockerized backup/restore scripts.

![Campus Equipment 3NF ER Diagram](docs/erd.svg)

> Editable diagram source: [docs/erd.drawio](docs/erd.drawio) (open in [draw.io](https://app.diagrams.net/)).

## Setup in 3 Commands

```bash
cp .env.example .env
docker compose up --build -d
docker compose exec app php artisan equipment:benchmark-indexes --seed-if-empty
```

To run the automated Pest suite locally without Docker:

```bash
php artisan test
```

## 55,000-Row `EXPLAIN` & Index Benchmarks

Seeded `55,013` normalized rows (`8` departments, `5` categories, `5,000` students, `10,000` equipment items, `40,000` loans) via `php artisan equipment:seed-benchmark`, then ran `php artisan equipment:benchmark-indexes --iterations=15`:

| Query | Before Avg | Before Plan (`EXPLAIN`) | After Avg | After Plan (`EXPLAIN`) | Speedup |
| --- | --- | --- | --- | --- | --- |
| Q1: Overdue loans joined with students & items | `0.629 ms` | `SCAN l USING INDEX uq_loans_active_item \| USE TEMP B-TREE FOR ORDER BY` | `0.469 ms` | `SEARCH l USING INDEX loans_returned_due_student_idx (returned_at=? AND due_at<?)` | `1.34x` |
| Q2: Student recent loan history (`student_id = 420`) | `9.271 ms` | `SCAN l \| USE TEMP B-TREE FOR ORDER BY` | `0.196 ms` | `SEARCH l USING INDEX loans_student_checked_out_idx (student_id=? AND checked_out_at>?)` | `47.38x` |
| Q3: Available Dell items by category | `0.196 ms` | `SCAN e` | `0.168 ms` | `SEARCH e USING INDEX equipment_items_category_status_brand_idx (category_id=? AND status=? AND brand=?)` | `1.16x` |

*Benchmarked on local SQLite (`55,013` rows, 15 iterations after warm-up). Running the same command inside Docker (`docker compose exec app php artisan equipment:benchmark-indexes --seed-if-empty`) captures MySQL 8.4 `EXPLAIN` plans and timings.*

## Core Database Features

- **3NF Schema & Integrity**: Separated `departments`, `students`, `equipment_categories`, `equipment_items`, `loans`, and `import_logs` with `restrictOnDelete()` foreign keys, unique `asset_tag` / `serial_number` / `student_code` / `email`, and MySQL `CHECK` constraints (`academic_year BETWEEN 1 AND 6`, `purchase_price >= 0`, `due_at > checked_out_at`).
- **Concurrency & Row Locking**: `LoanService::checkout()` wraps checkout inside `DB::transaction()` with `lockForUpdate()` (`SELECT ... FOR UPDATE`) on the target `equipment_items` row, backed by an engine-level unique constraint (`uq_loans_active_item` virtual generated column in MySQL / partial unique index in SQLite) so two borrowers can never hold an open loan on the same item simultaneously.
- **Overdue Items Report**: `overdue_equipment_loans_view` (plus MySQL stored procedure `sp_overdue_items_report(IN p_department_code)`) exposed via `GET /api/reports/overdue` and `php artisan equipment:overdue-report`.
- **CSV Import with Error Reporting**: `EquipmentCsvImporter` (`POST /api/equipment/import` and `php artisan equipment:import-csv storage/samples/equipment_sample.csv`) validates headers, enums, dates, prices, and duplicates (both in-file and against existing DB rows), persisting valid rows in batches while recording exact row-level validation errors in `import_logs`.
- **Backup & Restore**:
  - `./scripts/backup.sh` creates a timestamped `.sql.gz` dump with routines/triggers and SHA-256 checksum.
  - `./scripts/restore.sh backups/equipment_db_<timestamp>.sql.gz` verifies the checksum and restores into the MySQL container.

## Design Decisions

1. **Dual-layer double-borrow protection**: Pessimistic row locking (`lockForUpdate()`) serializes concurrent checkouts cleanly in InnoDB, while `uq_loans_active_item` guarantees the invariant even if another process writes outside `LoanService`.
2. **Composite index column order**: `loans_student_checked_out_idx (student_id, checked_out_at)` places the equality predicate (`student_id`) first and the range/sort column (`checked_out_at`) second, eliminating both the table scan and `TEMP B-TREE` sort (`9.271 ms` -> `0.196 ms`).
3. **Audit-friendly CSV imports**: Partial failure handling imports valid equipment rows while logging exact row numbers and field errors to `import_logs` instead of discarding an entire batch over one typo.
