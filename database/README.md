PostgreSQL (Supabase). `schema.sql` = tables/constraints/indexes, `objects/` = the 12 objects, `seed/seed.sql` = sample data.
Run `bash build.sh` to produce `IM101_PRXSolid_Database.sql` (also copied to `submission/`) and `upgrade.sql`.
- New database: run `IM101_PRXSolid_Database.sql` (drops every table, then loads the sample data).
- Existing database: run `upgrade.sql` instead. It applies `migrations/*.sql` (001: optional RFID card, ID barcode check-in; 002: instructors handle subjects, exam-day sessions; 003: typed ID check-in; 004: sections of at most 45 students) and re-creates the 12 objects, keeping all data. Safe to run more than once.
- IT demo instructor on an existing database: run `demo/it_instructor.sql` once. It adds `itinstructor` / `instructor123` and gives it all 11 subjects (fresh installs get this from the seed).
Note: call txn_ procedures as a single statement (they COMMIT/ROLLBACK themselves), e.g. `CALL txn_close_session(12, 1, NULL);`
