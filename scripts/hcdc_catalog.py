"""Official HCDC courses and subjects for the catalog (course, subject, course_subject).

    python scripts/hcdc_catalog.py fetch   # reads the public Program Offerings and prospectus pages of
                                           # studentportal.hcdc.edu.ph -> database/catalog/hcdc_catalog.json
    python scripts/hcdc_catalog.py sql     # database/catalog/hcdc_catalog.json
                                           # -> database/migrations/002_hcdc_catalog.sql

`fetch` needs the internet and no login (only public pages are read). `sql` works offline from the
saved snapshot, so the database never depends on the portal. Short course codes (BSIT, ...) are not on
the portal: they come from COURSE_CODES below, and the admin can change them in the app.
"""
import datetime
import html
import json
import pathlib
import re
import sys
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parent.parent
SNAPSHOT = ROOT / 'database' / 'catalog' / 'hcdc_catalog.json'
OUT_SQL = ROOT / 'database' / 'migrations' / '002_hcdc_catalog.sql'
PORTAL = 'https://studentportal.hcdc.edu.ph/'

# Short code of every program on the Program Offerings page (2 to 10 capital letters: section names
# are built from it, e.g. BSIT 2A).
COURSE_CODES = {
    'Bachelor of Science in Criminology': 'BSCRIM',
    'Bachelor of Library and Information Science': 'BLIS',
    'Bachelor of Science in Computer Engineering': 'BSCPE',
    'Bachelor of Science in Computer Science': 'BSCS',
    'Bachelor of Science in Electronics Engineering': 'BSECE',
    'Bachelor of Science in Information Technology': 'BSIT',
    'Bachelor of Science in Hospitality Management': 'BSHM',
    'Bachelor of Science in Tourism Management': 'BSTM',
    'Bachelor of Arts in Political Science': 'ABPOLSCI',
    'Bachelor of Arts in Communication Specializing in New Media Studies': 'ABCOMMNMS',
    'Bachelor of Arts in Communication Specializing in Social Communications': 'ABCOMMSC',
    'Bachelor of Arts in Economics': 'ABECON',
    'Bachelor of Arts in English Language Studies': 'ABELS',
    'Bachelor of Arts in History': 'ABHIST',
    'Bachelor of Arts in Philosophy': 'ABPHILO',
    'Bachelor of Science in Psychology': 'BSPSYCH',
    'Bachelor of Science in Social Work': 'BSSW',
    'Bachelor of Science in Marine Transportation': 'BSMT',
    'Bachelor of Science in Accountancy': 'BSA',
    'Bachelor of Science in Business Administration major in Financial Management': 'BSBAFM',
    'Bachelor of Science in Business Administration major in Human Resource Management': 'BSBAHRM',
    'Bachelor of Science in Business Administration major in Marketing Management': 'BSBAMM',
    'Bachelor of Science in Customs Administration': 'BSCA',
    'Bachelor of Science in Management Accounting': 'BSMA',
    'Bachelor of Science in Real Estate Management': 'BSREM',
    'Bachelor of Early Childhood Education': 'BECED',
    'Bachelor of Elementary Education': 'BEED',
    'Bachelor of Physical Education': 'BPED',
    'Bachelor of Secondary Education major in English': 'BSEDENG',
    'Bachelor of Secondary Education major in Filipino': 'BSEDFIL',
    'Bachelor of Secondary Education major in Mathematics': 'BSEDMATH',
    'Bachelor of Secondary Education major in Science': 'BSEDSCI',
    'Bachelor of Secondary Education major in Social Studies': 'BSEDSS',
    'Bachelor of Secondary Education major in Values Education with Catechetics': 'BSEDVE',
    'Bachelor of Special Needs Education Generalist': 'BSNED',
    'Graduate Certificate Program in Adult Formation in Pastoral Ministry': 'GCPAFPM',
    'Doctor of Education major in Educational Management': 'EDDEM',
    'Doctor of Philosophy in Theology': 'PHDTHEO',
    'Doctor of Philosophy major in Educational Management': 'PHDEM',
    'Master in Management (Non-Thesis Program)': 'MM',
    'Master of Arts in Education major in Early Childhood Education': 'MAEDECE',
    'Master of Arts in Education major in Educational Management': 'MAEDEM',
    'Master of Arts in Education major in English Language Teaching': 'MAEDELT',
    'Master of Arts in Education major in SpEd Area 1 - Teaching Learners with Auditory Disabilities': 'MASPEDAD',
    'Master of Arts in Education major in SpEd Area 2 - Teaching Learners w/ Intellectual Disabilities': 'MASPEDID',
    'Master of Arts in Education major in SpEd Area 3 - Teaching Children w/ Developmental & Behavior Problems': 'MASPEDDB',
    'Master of Arts in Education major in SpEd Area 5 - Teaching Learners w/ Learning Disabilities': 'MASPEDLD',
    'Master of Arts in Education major in Teaching Filipino': 'MAEDFIL',
    'Master of Arts in Education major in Teaching General Science': 'MAEDSCI',
    'Master of Arts in Education major in Teaching Mathematics': 'MAEDMATH',
    'Master of Arts in Education major in Teaching Social Studies': 'MAEDSS',
    'Master of Arts in Education major Teaching Physical Education': 'MAEDPE',
    'Master of Arts in Guidance and Counseling': 'MAGC',
    'Master of Arts in Theology major in Religious Education': 'MATHRE',
    'Master of Arts in Theology major in Theological Studies': 'MATHTS',
    'Master of Science in Economics': 'MSECON',
}

YEARS = {'first': 1, 'second': 2, 'third': 3, 'fourth': 4, 'fifth': 5}


def clean(text):
    return re.sub(r'\s+', ' ', html.unescape(re.sub(r'(?s)<[^>]+>', ' ', text))).strip()


def get(url):
    req = urllib.request.Request(url, headers={'User-Agent': 'Mozilla/5.0 (catalog snapshot)'})
    with urllib.request.urlopen(req, timeout=60) as r:
        return r.read().decode('utf-8', errors='replace')


def parse_term(text):
    """'Second Year -2nd Semester' -> (2, '2nd'); 'Third Year -Summer' -> (3, 'Summer')."""
    m = re.match(r'(?i)\s*(first|second|third|fourth|fifth)\s+year\s*-\s*(1st|2nd|summer)', text or '')
    if not m:
        return None, None
    sem = m.group(2).lower()
    return YEARS[m.group(1).lower()], 'Summer' if sem == 'summer' else sem


def fetch():
    page = get(PORTAL + 'courses')
    page = re.sub(r'(?s)<!--.*?-->', ' ', re.sub(r'(?is)<(script|style)[^>]*>.*?</\1>', ' ', page))
    courses, current = {}, None
    for href, text in re.findall(r'(?is)href="(prospectus/[^"]+)"|>([^<>]{6,})<', page):
        text = clean(text or '')
        if text.startswith(('Bachelor', 'Master', 'Doctor', 'Graduate')):
            current = text
        elif href and current and current not in courses:
            courses[current] = href
    missing = [n for n in courses if n not in COURSE_CODES]
    if missing:
        sys.exit('No short code for: ' + '; '.join(missing) + ' (add them to COURSE_CODES)')
    out = []
    for name, href in courses.items():
        url = PORTAL + href.replace('{', '%7B').replace('}', '%7D')
        s = re.sub(r'(?is)<(script|style)[^>]*>.*?</\1>', ' ', get(url))
        term, subjects = None, []
        for row in re.findall(r'(?is)<tr[^>]*>(.*?)</tr>', s):
            cells = [clean(c) for c in re.findall(r'(?is)<t[dh][^>]*>(.*?)</t[dh]>', row)]
            if len(cells) == 1 and re.search(r'(?i)year|semester|summer', cells[0]):
                term = cells[0]
            elif len(cells) >= 3 and cells[0] and cells[0].upper() != 'SUBJECT CODE' and not cells[0].startswith('Total'):
                units = cells[2]
                year, sem = parse_term(term)
                subjects.append({'code': cells[0], 'title': cells[1],
                                 'units': float(units.strip('()') or 0), 'credited': not units.startswith('('),
                                 'year': year, 'semester': sem, 'prereq': cells[3] if len(cells) > 3 else ''})
        out.append({'code': COURSE_CODES[name], 'name': name, 'url': url, 'subjects': subjects})
        print(f'{len(subjects):4} {COURSE_CODES[name]:10} {name}')
    SNAPSHOT.parent.mkdir(parents=True, exist_ok=True)
    SNAPSHOT.write_text(json.dumps({'source': PORTAL + 'courses', 'fetched_on': datetime.date.today().isoformat(),
                                    'courses': out}, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
    print(f'wrote {SNAPSHOT.relative_to(ROOT)}: {len(out)} courses')


def q(value):
    if value is None:
        return 'NULL'
    if isinstance(value, bool):
        return '1' if value else '0'
    if isinstance(value, (int, float)):
        return repr(value)
    return "'" + str(value).replace('\\', '\\\\').replace("'", "''") + "'"


def rows_sql(table, rows, per=200):
    for i in range(0, len(rows), per):
        yield f'INSERT INTO {table} VALUES\n' + ',\n'.join('(' + ', '.join(q(v) for v in r) + ')' for r in rows[i:i + per]) + ';'


def sql():
    data = json.loads(SNAPSHOT.read_text(encoding='utf-8'))
    courses, subjects, links = [], {}, []
    for c in data['courses']:
        courses.append((c['code'], c['name']))
        seen = set()
        for s in c['subjects']:
            code, title = s['code'].strip(), s['title'].strip()
            key = (code.casefold(), title.casefold())   # same rule as uq_subject (case-insensitive)
            subjects.setdefault(key, (code, title, s['units'], s['credited']))
            if key not in seen:                         # a subject listed twice in one course: first term wins
                seen.add(key)
                code0, title0 = subjects[key][:2]
                links.append((c['code'], code0, title0, s['year'], s['semester']))
    subj = list(subjects.values())
    fetched = data['fetched_on']
    lines = [
        '-- 002_hcdc_catalog.sql  -  official HCDC courses and subjects (catalog data)',
        f'-- From the public Program Offerings and prospectus pages of {PORTAL} (fetched {fetched}).',
        '-- Generated by scripts/hcdc_catalog.py sql from database/catalog/hcdc_catalog.json: do not edit.',
        f'-- {len(courses)} courses, {len(subj)} subjects, {len(links)} course-subject rows.',
        '-- Loaded ONCE: skipped when audit_log already has the catalog LOADED row, so courses and subjects the',
        '-- admin adds, edits or removes later are never undone by an upgrade.',
        "SET @catalog_load = NOT EXISTS (SELECT 1 FROM audit_log WHERE table_name = 'catalog' AND action = 'LOADED');",
        'DROP TEMPORARY TABLE IF EXISTS tmp_course, tmp_subject, tmp_course_subject;',
        'CREATE TEMPORARY TABLE tmp_course (code VARCHAR(10) COLLATE utf8mb4_bin, name VARCHAR(150));',
        'CREATE TEMPORARY TABLE tmp_subject (code VARCHAR(30), title VARCHAR(150), units DECIMAL(4,1), credited TINYINT);',
        'CREATE TEMPORARY TABLE tmp_course_subject (course_code VARCHAR(10) COLLATE utf8mb4_bin, code VARCHAR(30),',
        '                                           title VARCHAR(150), year_level SMALLINT, semester VARCHAR(10));',
    ]
    lines += rows_sql('tmp_course', courses)
    lines += rows_sql('tmp_subject', subj)
    lines += rows_sql('tmp_course_subject', links)
    lines += [
        '-- a course made earlier from an existing section (see 003) takes its official name',
        'UPDATE course c JOIN tmp_course t ON t.code = c.course_code SET c.course_name = t.name',
        "  WHERE @catalog_load AND c.course_name LIKE '%(from an existing section)';",
        'INSERT INTO course (course_code, course_name)',
        '  SELECT t.code, t.name FROM tmp_course t',
        '   WHERE @catalog_load AND NOT EXISTS (SELECT 1 FROM course c WHERE c.course_code = t.code);',
        'INSERT INTO subject (subject_code, title, units, credited)',
        '  SELECT t.code, t.title, t.units, t.credited FROM tmp_subject t',
        '   WHERE @catalog_load AND NOT EXISTS (SELECT 1 FROM subject s WHERE s.subject_code = t.code AND s.title = t.title);',
        'INSERT INTO course_subject (course_id, subject_id, year_level, semester)',
        '  SELECT c.course_id, s.subject_id, t.year_level, t.semester',
        '    FROM tmp_course_subject t',
        '    JOIN course c ON c.course_code = t.course_code',
        '    JOIN subject s ON s.subject_code = t.code AND s.title = t.title',
        '   WHERE @catalog_load',
        '     AND NOT EXISTS (SELECT 1 FROM course_subject x WHERE x.course_id = c.course_id AND x.subject_id = s.subject_id);',
        "INSERT INTO audit_log (table_name, action, details)",
        f"  SELECT 'catalog', 'LOADED', '{len(courses)} HCDC courses and {len(subj)} subjects loaded (prospectus pages fetched {fetched})'",
        '    FROM DUAL WHERE @catalog_load;',
        'DROP TEMPORARY TABLE tmp_course, tmp_subject, tmp_course_subject;',
    ]
    OUT_SQL.write_text('\n'.join(lines) + '\n', encoding='utf-8')
    print(f'wrote {OUT_SQL.relative_to(ROOT)}: {len(courses)} courses, {len(subj)} subjects, {len(links)} links')


if __name__ == '__main__':
    {'fetch': fetch, 'sql': sql}.get(sys.argv[1] if len(sys.argv) > 1 else '', lambda: sys.exit(__doc__))()
