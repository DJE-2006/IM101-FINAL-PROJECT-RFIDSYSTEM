"""Builds the final ERD (crow's-foot notation) as erd.svg + erd.html.
Columns and types match database/schema.sql.  Run: python build_erd.py"""
from pathlib import Path

W = 260                     # entity width
HEAD, ROW = 30, 22          # header and row height
TABLES = {
    # name: (x, y, [(key, column, type)])
    'student': (40, 90, [('PK', 'student_id', 'INTEGER'), ('', 'student_name', 'VARCHAR(100)'),
                         ('UQ', 'rfid_uid', 'VARCHAR(50)'), ('', 'created_at', 'TIMESTAMPTZ')]),
    'student_schedule': (400, 90, [('PK, FK', 'student_id', 'INTEGER'), ('PK, FK', 'schedule_id', 'INTEGER')]),
    'schedule': (760, 90, [('PK', 'schedule_id', 'SERIAL'), ('', 'subject_name', 'VARCHAR(100)'),
                           ('', 'day', 'VARCHAR(20)'), ('', 'start_time', 'TIME'),
                           ('', 'end_time', 'TIME'), ('', 'room', 'VARCHAR(50)')]),
    'attendance': (40, 350, [('PK', 'attendance_id', 'SERIAL'), ('FK', 'student_id', 'INTEGER'),
                             ('FK', 'session_id', 'INTEGER'), ('', 'date', 'DATE'), ('', 'time_in', 'TIME'),
                             ('', 'time_out', 'TIME'), ('', 'status', 'VARCHAR(20)')]),
    'class_session': (400, 350, [('PK', 'session_id', 'SERIAL'), ('FK', 'schedule_id', 'INTEGER'),
                                 ('', 'session_date', 'DATE'), ('FK', 'instructor_id', 'INTEGER'),
                                 ('', 'status', 'VARCHAR(10)')]),
    'app_user': (760, 350, [('PK', 'user_id', 'SERIAL'), ('UQ', 'username', 'VARCHAR(50)'),
                            ('', 'password', 'VARCHAR(255)'), ('', 'role', 'VARCHAR(20)'),
                            ('', 'instructor_name', 'VARCHAR(100)'), ('', 'created_at', 'TIMESTAMPTZ')]),
    'audit_log': (760, 600, [('PK', 'log_id', 'SERIAL'), ('', 'table_name', 'VARCHAR(30)'),
                             ('', 'action', 'VARCHAR(30)'), ('', 'details', 'VARCHAR(255)'),
                             ('', 'logged_at', 'TIMESTAMPTZ')]),
}
CANVAS_W, CANVAS_H = 1060, 790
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


def many(px, py, dx, dy):
    """Optional many (o<) at point p; (dx,dy) points away from the entity."""
    nx, ny = -dy, dx
    tx, ty = px + dx * 16, py + dy * 16
    s = [f'<line x1="{tx}" y1="{ty}" x2="{px + nx * 9}" y2="{py + ny * 9}" stroke="{LINE}" stroke-width="1.6"/>',
         f'<line x1="{tx}" y1="{ty}" x2="{px}" y2="{py}" stroke="{LINE}" stroke-width="1.6"/>',
         f'<line x1="{tx}" y1="{ty}" x2="{px - nx * 9}" y2="{py - ny * 9}" stroke="{LINE}" stroke-width="1.6"/>',
         f'<circle cx="{px + dx * 23}" cy="{py + dy * 23}" r="5.5" fill="#fff" stroke="{LINE}" stroke-width="1.6"/>']
    return ''.join(s)


def rel(points, label, lpos, anchor='middle'):
    """points: polyline from the ONE side to the MANY side."""
    pts = ' '.join(f'{x},{y}' for x, y in points)
    (x0, y0), (x1, y1) = points[0], points[1]
    (xa, ya), (xb, yb) = points[-1], points[-2]
    sgn = lambda v: (v > 0) - (v < 0)
    d0 = (sgn(x1 - x0), sgn(y1 - y0))
    d1 = (sgn(xb - xa), sgn(yb - ya))
    return (f'<polyline points="{pts}" fill="none" stroke="{LINE}" stroke-width="1.6"/>' +
            one(x0, y0, *d0) + many(xa, ya, *d1) +
            f'<text x="{lpos[0]}" y="{lpos[1]}" font-size="11.5" font-style="italic" fill="#3d4a5c" text-anchor="{anchor}">{esc(label)}</text>')


def build():
    parts, H = [], {}
    for name, (x, y, cols) in TABLES.items():
        svg, h = entity(name, x, y, cols)
        parts.append(svg)
        H[name] = (x, y, h)
    sx, sy, sh = H['student']; ssx, ssy, _ = H['student_schedule']; scx, scy, sch = H['schedule']
    ax, ay, _ = H['attendance']; cx, cy, _ = H['class_session']; ux, uy, _ = H['app_user']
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
    ]
    parts.extend(rels)
    title = ('<text x="40" y="38" font-size="20" font-weight="bold" fill="#1d2430">RFID Attendance Monitoring System - Final ERD</text>'
             '<text x="40" y="60" font-size="12.5" fill="#5a6472">PostgreSQL (Supabase) | Holy Cross of Davao College | PRX Solid, BSIT 2A | Crow\'s-foot notation, 3NF</text>')
    lx, ly = 40, 600
    legend = [f'<rect x="{lx}" y="{ly}" width="660" height="150" fill="#f7f8fa" stroke="#c5c9cf"/>',
              f'<text x="{lx + 14}" y="{ly + 24}" font-size="13" font-weight="bold" fill="{INK}">Legend</text>']
    legend.append(f'<line x1="{lx + 20}" y1="{ly + 50}" x2="{lx + 90}" y2="{ly + 50}" stroke="{LINE}" stroke-width="1.6"/>' + one(lx + 20, ly + 50, 1, 0))
    legend.append(f'<text x="{lx + 104}" y="{ly + 54}" font-size="12" fill="{INK}">exactly one (mandatory)</text>')
    legend.append(f'<line x1="{lx + 20}" y1="{ly + 80}" x2="{lx + 90}" y2="{ly + 80}" stroke="{LINE}" stroke-width="1.6"/>' + many(lx + 90, ly + 80, -1, 0))
    legend.append(f'<text x="{lx + 104}" y="{ly + 84}" font-size="12" fill="{INK}">zero or many</text>')
    notes = ['PK primary key   FK foreign key   UQ unique',
             'ON DELETE CASCADE: student -> attendance, student_schedule;',
             '   schedule -> student_schedule',
             'ON DELETE RESTRICT: schedule / app_user -> class_session;',
             '   class_session -> attendance',
             'audit_log has no foreign keys: log rows survive deletes.']
    for i, n in enumerate(notes):
        legend.append(f'<text x="{lx + 300}" y="{ly + 30 + i * 19}" font-size="11.5" fill="{INK}">{esc(n)}</text>')
    legend.append(f'<text x="{lx + 20}" y="{ly + 118}" font-size="11.5" fill="{INK}">A student enrolls in many schedules; a schedule has many</text>')
    legend.append(f'<text x="{lx + 20}" y="{ly + 136}" font-size="11.5" fill="{INK}">students (M:N resolved by STUDENT_SCHEDULE).</text>')
    parts.extend(legend)
    svg = (f'<svg xmlns="http://www.w3.org/2000/svg" width="{CANVAS_W}" height="{CANVAS_H}" viewBox="0 0 {CANVAS_W} {CANVAS_H}" '
           f'font-family="Arial, Helvetica, sans-serif"><rect width="100%" height="100%" fill="#fff"/>' + title + '\n'.join(parts) + '</svg>')
    here = Path(__file__).parent
    (here / 'erd.svg').write_text(svg, encoding='utf-8')
    (here / 'erd.html').write_text('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Final ERD</title>'
                                   '<style>html,body{margin:0;background:#fff}</style></head><body>' + svg + '</body></html>',
                                   encoding='utf-8')
    print('wrote erd.svg, erd.html')


if __name__ == '__main__':
    build()
