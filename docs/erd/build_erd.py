"""Builds the final ERD (crow's-foot notation) as erd.svg + erd.html.
Columns and types match database/schema.sql.  Run: python build_erd.py"""
from pathlib import Path

W = 260                     # entity width
HEAD, ROW = 30, 22          # header and row height
DX = 340                    # the SECTION column on the left shifts the other tables right
TABLES = {
    # name: (x, y, [(key, column, type)])
    'section': (40, 90, [('PK', 'section_id', 'INT AI'), ('UQ', 'section_name', 'VARCHAR(30)'),
                         ('', 'program', 'VARCHAR(10)'), ('', 'year_level', 'SMALLINT'),
                         ('', 'created_at', 'DATETIME')]),
    'course': (40, 330, [('PK', 'course_id', 'INT AI'), ('UQ', 'course_code', 'VARCHAR(10)'),
                         ('UQ', 'course_name', 'VARCHAR(150)'), ('', 'created_at', 'DATETIME')]),
    'course_subject': (40, 560, [('PK, FK', 'course_id', 'INT'), ('PK, FK', 'subject_id', 'INT'),
                                 ('', 'year_level', 'SMALLINT'), ('', 'semester', 'VARCHAR(10)')]),
    'subject': (DX + 40, 630, [('PK', 'subject_id', 'INT AI'), ('UQ', 'subject_code', 'VARCHAR(30)'),
                               ('UQ', 'title', 'VARCHAR(150)'), ('', 'units', 'DECIMAL(4,1)'),
                               ('', 'credited', 'TINYINT(1)')]),
    'student': (DX + 40, 90, [('PK', 'student_id', 'INT'), ('', 'student_name', 'VARCHAR(100)'),
                              ('UQ', 'rfid_uid', 'VARCHAR(50)'), ('FK', 'section_id', 'INT'),
                              ('', 'created_at', 'DATETIME')]),
    'student_schedule': (DX + 400, 90, [('PK, FK', 'student_id', 'INT'), ('PK, FK', 'schedule_id', 'INT')]),
    'schedule': (DX + 760, 90, [('PK', 'schedule_id', 'INT AI'), ('FK', 'subject_id', 'INT'),
                           ('', 'subject_name', 'VARCHAR(200)'),
                           ('', 'day', 'VARCHAR(20)'), ('', 'start_time', 'TIME'),
                           ('', 'end_time', 'TIME'), ('', 'room', 'VARCHAR(50)'),
                           ('FK', 'instructor_id', 'INT')]),
    'attendance': (DX + 40, 350, [('PK', 'attendance_id', 'INT AI'), ('FK', 'student_id', 'INT'),
                             ('FK', 'session_id', 'INT'), ('', 'date', 'DATE'), ('', 'time_in', 'TIME'),
                             ('', 'time_out', 'TIME'), ('', 'status', 'VARCHAR(20)'),
                             ('', 'time_in_method', 'VARCHAR(10)'), ('', 'remarks', 'VARCHAR(255)')]),
    'class_session': (DX + 400, 350, [('PK', 'session_id', 'INT AI'), ('FK', 'schedule_id', 'INT'),
                                 ('', 'session_date', 'DATE'), ('FK', 'instructor_id', 'INT'),
                                 ('', 'status', 'VARCHAR(10)'), ('', 'session_type', 'VARCHAR(10)'),
                                 ('', 'exam_label', 'VARCHAR(50)'), ('', 'exam_start', 'TIME'),
                                 ('', 'exam_end', 'TIME'), ('', 'exam_room', 'VARCHAR(50)'),
                                 ('', 'cancel_reason', 'VARCHAR(100)')]),
    'app_user': (DX + 760, 350, [('PK', 'user_id', 'INT AI'), ('UQ', 'username', 'VARCHAR(50)'),
                            ('', 'password', 'VARCHAR(255)'), ('', 'role', 'VARCHAR(20)'),
                            ('', 'instructor_name', 'VARCHAR(100)'), ('', 'failed_logins', 'SMALLINT'),
                            ('', 'locked_until', 'DATETIME'), ('', 'created_at', 'DATETIME')]),
    'audit_log': (DX + 760, 680, [('PK', 'log_id', 'INT AI'), ('', 'table_name', 'VARCHAR(30)'),
                             ('', 'action', 'VARCHAR(30)'), ('', 'details', 'VARCHAR(255)'),
                             ('', 'logged_at', 'DATETIME')]),
}
CANVAS_W, CANVAS_H = DX + 1090, 1050
INK, LINE, HEAD_BG = '#1d2430', '#3d4a5c', '#1f3a5f'


def esc(s):
    return s.replace('&', '&amp;').replace('<', '&lt;').replace('>', '&gt;')


def entity(name, x, y, cols):
    h = HEAD + ROW * len(cols) + 6
    out = [f'<g class="entity">',
           f'<rect x="{x}" y="{y}" width="{W}" height="{h}" fill="#fff" stroke="{INK}" stroke-width="1.4"/>',
           f'<rect x="{x}" y="{y}" width="{W}" height="{HEAD}" fill="{HEAD_BG}" stroke="{INK}" stroke-width="1.4"/>',
           f'<text x="{x + W / 2}" y="{y + 20}" text-anchor="middle" fill="#fff" font-weight="bold" font-size="14">{esc(name.upper())}</text>']
    for i, (key, col, typ) in enumerate(cols):
        ry = y + HEAD + ROW * i + 16
        bold = ' font-weight="bold"' if 'PK' in key else ''
        under = ' text-decoration="underline"' if 'PK' in key else ''
        out.append(f'<text x="{x + 8}" y="{ry}" font-size="10.5" fill="#5a6472">{esc(key)}</text>')
        out.append(f'<text x="{x + 58}" y="{ry}" font-size="12.5" fill="{INK}"{bold}{under}>{esc(col)}</text>')
        out.append(f'<text x="{x + W - 8}" y="{ry}" font-size="11.5" fill="#5a6472" text-anchor="end" font-family="Consolas, Courier New, monospace">{esc(typ)}</text>')
    out.append(f'<line x1="{x + 52}" y1="{y + HEAD}" x2="{x + 52}" y2="{y + h}" stroke="#d0d4da"/>')
    out.append('</g>')
    return '\n'.join(out), h


def one(px, py, dx, dy):
    """Mandatory one (||) at point p; (dx,dy) points away from the entity."""
    nx, ny = -dy, dx
    s = []
    for d in (9, 15):
        cx, cy = px + dx * d, py + dy * d
        s.append(f'<line x1="{cx + nx * 8}" y1="{cy + ny * 8}" x2="{cx - nx * 8}" y2="{cy - ny * 8}" stroke="{LINE}" stroke-width="1.6"/>')
    return ''.join(s)


def zero_one(px, py, dx, dy):
    """Optional one (|o) at point p: bar next to the entity, circle outside."""
    nx, ny = -dy, dx
    cx, cy = px + dx * 9, py + dy * 9
    return (f'<line x1="{cx + nx * 8}" y1="{cy + ny * 8}" x2="{cx - nx * 8}" y2="{cy - ny * 8}" stroke="{LINE}" stroke-width="1.6"/>'
            f'<circle cx="{px + dx * 20}" cy="{py + dy * 20}" r="5.5" fill="#fff" stroke="{LINE}" stroke-width="1.6"/>')


def many(px, py, dx, dy):
    """Optional many (o<) at point p; (dx,dy) points away from the entity."""
    nx, ny = -dy, dx
    tx, ty = px + dx * 16, py + dy * 16
    s = [f'<line x1="{tx}" y1="{ty}" x2="{px + nx * 9}" y2="{py + ny * 9}" stroke="{LINE}" stroke-width="1.6"/>',
         f'<line x1="{tx}" y1="{ty}" x2="{px}" y2="{py}" stroke="{LINE}" stroke-width="1.6"/>',
         f'<line x1="{tx}" y1="{ty}" x2="{px - nx * 9}" y2="{py - ny * 9}" stroke="{LINE}" stroke-width="1.6"/>',
         f'<circle cx="{px + dx * 23}" cy="{py + dy * 23}" r="5.5" fill="#fff" stroke="{LINE}" stroke-width="1.6"/>']
    return ''.join(s)


def rel(points, label, lpos, anchor='middle', optional=False):
    """points: polyline from the ONE side to the MANY side.
    optional=True draws zero-or-one on the ONE side (nullable foreign key)."""
    pts = ' '.join(f'{x},{y}' for x, y in points)
    (x0, y0), (x1, y1) = points[0], points[1]
    (xa, ya), (xb, yb) = points[-1], points[-2]
    sgn = lambda v: (v > 0) - (v < 0)
    d0 = (sgn(x1 - x0), sgn(y1 - y0))
    d1 = (sgn(xb - xa), sgn(yb - ya))
    return (f'<polyline points="{pts}" fill="none" stroke="{LINE}" stroke-width="1.6"/>' +
            (zero_one if optional else one)(x0, y0, *d0) + many(xa, ya, *d1) +
            f'<text x="{lpos[0]}" y="{lpos[1]}" font-size="11.5" font-style="italic" fill="#3d4a5c" text-anchor="{anchor}">{esc(label)}</text>')


def build():
    parts, H = [], {}
    for name, (x, y, cols) in TABLES.items():
        svg, h = entity(name, x, y, cols)
        parts.append(svg)
        H[name] = (x, y, h)
    sx, sy, sh = H['student']; ssx, ssy, _ = H['student_schedule']; scx, scy, sch = H['schedule']
    ax, ay, _ = H['attendance']; cx, cy, _ = H['class_session']; ux, uy, _ = H['app_user']
    sex, sey, seh = H['section']
    cox, coy, coh = H['course']; csx, csy, csh = H['course_subject']; sux, suy, suh = H['subject']
    yr1 = sy + 60
    yr2 = ay + 60
    rels = [
        rel([(sx + W, yr1), (ssx, yr1)], 'enrolls in', ((sx + W + ssx) / 2, yr1 - 10)),
        rel([(scx, yr1), (ssx + W, yr1)], 'has', ((scx + ssx + W) / 2, yr1 - 10)),
        rel([(sx + 130, sy + sh), (sx + 130, ay)], 'records', (sx + 140, (sy + sh + ay) / 2 + 4), 'start'),
        rel([(cx, yr2), (ax + W, yr2)], 'contains', ((cx + ax + W) / 2, yr2 - 10)),
        rel([(ux, yr2), (cx + W, yr2)], 'conducts', ((ux + cx + W) / 2, yr2 - 10)),
        rel([(scx + 130, scy + sch), (scx + 130, cy - 40), (cx + 130, cy - 40), (cx + 130, cy)],
            'is held as', ((scx + cx + 260) / 2, cy - 48)),
        rel([(ux + 200, uy), (scx + 200, scy + sch)], 'handles', (ux + 210, (uy + scy + sch) / 2 + 4), 'start',
            optional=True),
        rel([(sex + W, sy + 107), (sx, sy + 107)], 'groups', ((sex + W + sx) / 2, sy + 97), optional=True),
        # the official HCDC catalog: section.program = course.course_code, M:N course-subject
        rel([(cox + 130, coy), (cox + 130, sey + seh)], 'is the program of', (cox + 140, (coy + sey + seh) / 2 + 4), 'start'),
        rel([(cox + 130, coy + coh), (cox + 130, csy)], 'offers', (cox + 140, (coy + coh + csy) / 2 + 4), 'start'),
        rel([(sux, suy + 50), (csx + W, suy + 50)], 'is in', ((sux + csx + W) / 2, suy + 42)),
        rel([(sux + W, suy + 30), (CANVAS_W - 30, suy + 30), (CANVAS_W - 30, scy + 60), (scx + W, scy + 60)],
            'is scheduled as', (cx + W + 14, suy + 24), 'start', optional=True),
    ]
    rels.append(f'<text x="{csx + 8}" y="{csy + csh + 22}" font-size="11.5" fill="{INK}">A section (e.g. BSIT 2A) holds at most</text>'
                f'<text x="{csx + 8}" y="{csy + csh + 39}" font-size="11.5" fill="{INK}">45 students (section-limit triggers).</text>'
                f'<text x="{csx + 8}" y="{csy + csh + 56}" font-size="11.5" fill="{INK}">A student may have no section yet.</text>')
    parts.extend(rels)
    title = ('<text x="40" y="38" font-size="20" font-weight="bold" fill="#1d2430">RFID Attendance Monitoring System - Final ERD</text>'
             '<text x="40" y="60" font-size="12.5" fill="#5a6472">MySQL (MariaDB on XAMPP) | Holy Cross of Davao College | PRX Solid, BSIT 2A | Crow\'s-foot notation, 3NF</text>')
    lx, ly = 40, 800
    legend = [f'<rect x="{lx}" y="{ly}" width="700" height="235" fill="#f7f8fa" stroke="#c5c9cf"/>',
              f'<text x="{lx + 14}" y="{ly + 24}" font-size="13" font-weight="bold" fill="{INK}">Legend</text>']
    legend.append(f'<line x1="{lx + 20}" y1="{ly + 50}" x2="{lx + 90}" y2="{ly + 50}" stroke="{LINE}" stroke-width="1.6"/>' + one(lx + 20, ly + 50, 1, 0))
    legend.append(f'<text x="{lx + 104}" y="{ly + 54}" font-size="12" fill="{INK}">exactly one (mandatory)</text>')
    legend.append(f'<line x1="{lx + 20}" y1="{ly + 80}" x2="{lx + 90}" y2="{ly + 80}" stroke="{LINE}" stroke-width="1.6"/>' + many(lx + 90, ly + 80, -1, 0))
    legend.append(f'<text x="{lx + 104}" y="{ly + 84}" font-size="12" fill="{INK}">zero or many</text>')
    legend.append(f'<line x1="{lx + 20}" y1="{ly + 110}" x2="{lx + 90}" y2="{ly + 110}" stroke="{LINE}" stroke-width="1.6"/>' + zero_one(lx + 20, ly + 110, 1, 0))
    legend.append(f'<text x="{lx + 104}" y="{ly + 114}" font-size="12" fill="{INK}">zero or one (optional)</text>')
    notes = ['PK primary key   FK foreign key   UQ unique   AI auto-increment',
             'ON DELETE CASCADE: student -> attendance, student_schedule;',
             '   schedule -> student_schedule; course / subject -> course_subject',
             'ON DELETE RESTRICT: schedule / app_user -> class_session;',
             '   class_session -> attendance; course -> section; subject -> schedule',
             'ON DELETE SET NULL: app_user -> schedule, section -> student',
             '   (the subject or student stays, without one)',
             'audit_log has no foreign keys: log rows survive deletes.']
    for i, n in enumerate(notes):
        legend.append(f'<text x="{lx + 300}" y="{ly + 30 + i * 19}" font-size="11.5" fill="{INK}">{esc(n)}</text>')
    for i, n in enumerate(('A student enrolls in many schedules;', 'a schedule has many students',
                           '(M:N resolved by STUDENT_SCHEDULE).',
                           'A course offers many subjects; a subject', '(e.g. a GE) is in many courses',
                           '(M:N resolved by COURSE_SUBJECT).')):
        legend.append(f'<text x="{lx + 20}" y="{ly + 145 + i * 17}" font-size="11.5" fill="{INK}">{n}</text>')
    parts.extend(legend)
    svg = (f'<svg xmlns="http://www.w3.org/2000/svg" width="{CANVAS_W}" height="{CANVAS_H}" viewBox="0 0 {CANVAS_W} {CANVAS_H}" '
           f'font-family="Arial, Helvetica, sans-serif"><rect width="100%" height="100%" fill="#fff"/>' + title + '\n'.join(parts) + '</svg>')
    here = Path(__file__).parent
    (here / 'erd.svg').write_text(svg, encoding='utf-8')
    (here / 'erd.html').write_text('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Final ERD</title>'
                                   f'<style>@page{{size:{CANVAS_W}px {CANVAS_H}px;margin:0}}html,body{{margin:0;background:#fff}}svg{{display:block}}</style></head><body>' + svg + '</body></html>',
                                   encoding='utf-8')
    print('wrote erd.svg, erd.html')


if __name__ == '__main__':
    build()
