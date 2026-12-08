PostgreSQL (Supabase). `schema.sql` = tables/constraints/indexes, `objects/` = the 12 objects, `seed/seed.sql` = sample data.
Run `bash build.sh` to produce `IM101_PRXSolid_Database.sql` (also copied to `submission/`).
Note: call txn_ procedures as a single statement (they COMMIT/ROLLBACK themselves), e.g. `CALL txn_close_session(12, 1, NULL);`
