#!/usr/bin/env bash
# Builds the single submission file IM101_PRXSolid_Database.sql
# (schema + 12 objects + seed) in database/ and submission/.
set -e
cd "$(dirname "$0")"
OUT=IM101_PRXSolid_Database.sql
{
  echo "-- IM101_PRXSolid_Database.sql  -  RFID Attendance Monitoring System (HCDC)"
  echo "-- PostgreSQL / Supabase. Run in the Supabase SQL editor or with psql."
  echo
  cat schema.sql
  for f in objects/functions/fn_minutes_late.sql objects/functions/fn_is_late.sql \
           objects/functions/fn_attendance_rate.sql \
           objects/functions/fn_can_manage_session.sql \
           objects/triggers/*.sql objects/transactions/*.sql objects/procedures/*.sql; do
    echo; echo "-- ---- $f"; cat "$f"
  done
  echo; cat seed/seed.sql
} > "$OUT"
cp "$OUT" ../submission/
echo "built $OUT"
