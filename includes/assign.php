<?php
// Handing subjects to instructors (admins only). Every way of assigning goes through
// here: the edit form (api/schedules/save.php), the "Handled by" dropdown in the
// list and "Assign selected" (api/schedules/assign.php). So they all run the same
// checks and write the same audit_log rows.
// Session access follows in SQL (fn_can_manage_session): the instructor who handles
// the subject now may manage its sessions, and whoever started a session keeps it.

// Failure with the HTTP status to answer with. Nothing has been saved when it is thrown.
class AssignError extends RuntimeException {}

// null = "Not assigned", always allowed; otherwise the user must be an instructor.
function assign_instructor_ok(PDO $pdo, ?int $instructorId): bool
{
    if ($instructorId === null) return true;
    $st = $pdo->prepare('SELECT role FROM app_user WHERE user_id = ?');
    $st->execute([$instructorId]);
    return $st->fetchColumn() === 'instructor';
}

// One audit_log row when the instructor of a subject changes; none when it did not.
function assign_audit(PDO $pdo, int $scheduleId, string $subject, ?int $old, ?int $new, int $by): void
{
    if ($old === $new) return;
    $who = fn(?int $u) => $u === null ? 'nobody' : "user $u";
    $pdo->prepare("INSERT INTO audit_log (table_name, action, details) VALUES ('schedule', ?, ?)")
        ->execute([$new === null ? 'UNASSIGNED' : 'ASSIGNED',
                   mb_substr("Subject $scheduleId $subject handed from {$who($old)} to {$who($new)} by user $by", 0, 255)]);
}

// Hand every subject in $ids to $instructorId (null = not assigned). All or nothing:
// one clash or unknown subject and no subject changes. The subject rows and the
// instructor's account row are locked, so two admins assigning at the same moment
// cannot together give one instructor two classes at the same time.
// Returns ['changed' => n, 'unchanged' => n].
function assign_subjects(PDO $pdo, array $ids, ?int $instructorId, int $by): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    $in = db_in($ids);
    $pdo->beginTransaction();
    try {
        if ($instructorId !== null) {
            $pdo->prepare('SELECT 1 FROM app_user WHERE user_id = ? FOR UPDATE')->execute([$instructorId]);
        }
        $st = $pdo->prepare("SELECT schedule_id, subject_name, instructor_id FROM schedule
                              WHERE schedule_id IN ($in) ORDER BY schedule_id FOR UPDATE");
        $st->execute(db_ids($ids));
        $rows = $st->fetchAll();
        if (count($rows) !== count($ids)) {
            $missing = array_diff($ids, array_map(fn($r) => (int)$r['schedule_id'], $rows));
            throw new AssignError('Schedule not found: ' . implode(', ', $missing) . '. Nothing was assigned.', 404);
        }

        if ($instructorId !== null) {
            // A picked subject overlaps one the instructor already handles (not being
            // reassigned here), or two picked subjects overlap each other.
            $st = $pdo->prepare("SELECT b.subject_name AS a, o.subject_name AS b, b.day,
                                        CONCAT(TIME_FORMAT(b.start_time,'%H:%i'), '-', TIME_FORMAT(b.end_time,'%H:%i')) AS at,
                                        CONCAT(TIME_FORMAT(o.start_time,'%H:%i'), '-', TIME_FORMAT(o.end_time,'%H:%i')) AS bt,
                                        o.schedule_id IN ($in) AS both_picked
                                   FROM schedule b
                                   JOIN schedule o ON o.day = b.day
                                                  AND o.start_time < b.end_time AND o.end_time > b.start_time
                                                  AND o.schedule_id <> b.schedule_id
                                  WHERE b.schedule_id IN ($in)
                                    AND ((o.instructor_id = ? AND o.schedule_id NOT IN ($in))
                                         OR (o.schedule_id IN ($in) AND o.schedule_id > b.schedule_id))
                                  ORDER BY b.schedule_id, o.schedule_id LIMIT 1");
            $v = db_ids($ids);
            $st->execute(array_merge($v, $v, [$instructorId], $v, $v));
            if ($c = $st->fetch()) {
                $how = in_array($c['both_picked'], [true, 't', 1, '1'], true)
                    ? 'both are picked' : 'the instructor already has the second one';
                throw new AssignError("Time clash on {$c['day']}: {$c['a']} ({$c['at']}) and {$c['b']} ({$c['bt']}); $how. Nothing was assigned.", 409);
            }
        }

        $upd = $pdo->prepare('UPDATE schedule SET instructor_id = ? WHERE schedule_id = ?');
        $changed = 0;
        foreach ($rows as $r) {
            $old = $r['instructor_id'] === null ? null : (int)$r['instructor_id'];
            if ($old === $instructorId) continue;
            $upd->execute([$instructorId, (int)$r['schedule_id']]);
            assign_audit($pdo, (int)$r['schedule_id'], $r['subject_name'], $old, $instructorId, $by);
            $changed++;
        }
        $pdo->commit();
        return ['changed' => $changed, 'unchanged' => count($rows) - $changed];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
