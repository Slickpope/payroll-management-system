"""Automated HTTP tests for the Payroll Management System (Python standard library only).

Usage: import a fresh database.sql, start the app, then run
    python3 test_app.py http://localhost:8000
"""
import http.cookiejar, re, struct, sys, urllib.error, urllib.parse, urllib.request, uuid, zlib

BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8000').rstrip('/')
passed = failed = 0

def check(name, cond):
    global passed, failed
    if cond: passed += 1; print('PASS', name)
    else: failed += 1; print('FAIL', name)

class NoRedirect(urllib.request.HTTPRedirectHandler):
    pass

class Client:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
    def req(self, path, data=None, headers=None):
        r = urllib.request.Request(BASE + path, data=data, headers=headers or {})
        try:
            with self.op.open(r) as resp: return resp.status, resp.read(), resp.headers
        except urllib.error.HTTPError as e: return e.code, e.read(), e.headers
    def get(self, path): s, b, h = self.req(path); return s, b.decode('utf-8', 'replace'), h
    def token(self, path):
        s, html, _ = self.get(path)
        m = re.search(r'name="csrf" value="([0-9a-f]+)"', html)
        return m.group(1) if m else '', html
    def post(self, path, fields, form_page=None):
        tok, _ = self.token(form_page or path)
        fields = dict(fields, csrf=tok)
        s, b, h = self.req(path, urllib.parse.urlencode(fields).encode())
        return s, b.decode('utf-8', 'replace')
    def post_files(self, path, fields, files, form_page=None):
        tok, _ = self.token(form_page or path)
        fields = dict(fields, csrf=tok)
        bnd = uuid.uuid4().hex
        body = b''
        for k, v in fields.items():
            body += f'--{bnd}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode()
        for k, (fname, content, ctype) in files.items():
            body += f'--{bnd}\r\nContent-Disposition: form-data; name="{k}"; filename="{fname}"\r\nContent-Type: {ctype}\r\n\r\n'.encode() + content + b'\r\n'
        body += f'--{bnd}--\r\n'.encode()
        s, b, h = self.req(path, body, {'Content-Type': 'multipart/form-data; boundary=' + bnd})
        return s, b.decode('utf-8', 'replace')
    def login(self, user, pw):
        return self.post('/login.php', {'username': user, 'password': pw})


def find_entry_id(html, name):
    # each row: <strong>Last, First</strong> ... name="entries[ID][days]"
    m = re.search(re.escape(name) + r'</strong>.*?name="entries\[(\d+)\]\[days\]"', html, re.S)
    return m.group(1) if m else None

anon = Client()
for page in ['/index.php', '/employees.php', '/departments.php', '/deductions.php', '/payroll.php', '/payslip.php?id=1', '/export.php?id=1']:
    s, html, _ = anon.get(page)
    check(f'guest redirected to login from {page}', 'name="password"' in html)

c = Client()
s, html = c.login('admin', 'wrong')
check('wrong password rejected', 'Invalid username or password' in html)
s, html = c.login('admin', 'admin123')
check('admin can log in', 'Dashboard' in html and 'Active Employees' in html)
check('dashboard shows 5 active employees', re.search(r'Active Employees</span><strong>5<', html) is not None)

s, b, _ = c.req('/departments.php', urllib.parse.urlencode({'name': 'No Token'}).encode())
check('POST without CSRF token is refused (400)', s == 400)

# --- departments
s, html = c.post('/departments.php', {'name': 'Sales and Marketing'})
check('department added', 'Department added' in html and 'Sales and Marketing' in html)
s, html = c.post('/departments.php', {'name': 'Accounting'})
check('duplicate department rejected', 'already exists' in html)

# --- employees
new_emp = {'employee_no': 'EMP-0007', 'first_name': 'Liza', 'last_name': 'Mendoza', 'department_id': '5',
           'position': 'Sales Associate', 'daily_rate': '680', 'allowance': '400', 'date_hired': '2026-08-01', 'status': 'Active'}
s, html = c.post('/employee_form.php', new_emp)
check('employee added', 'Employee added' in html and 'Mendoza, Liza' in html)
s, html = c.post('/employee_form.php', dict(new_emp, first_name='Dup'))
check('duplicate employee number rejected', 'Employee number already exists' in html)
s, html = c.post('/employee_form.php', dict(new_emp, employee_no='EMP-0099', daily_rate='abc'))
check('invalid daily rate rejected', 'Daily rate must be a number' in html)
xss = dict(new_emp, employee_no='EMP-0008', first_name='<script>alert(1)</script>', last_name='=HYPERLINK("http://x")', status='Active')
s, html = c.post('/employee_form.php', xss)
check('HTML in names is escaped', '<script>alert(1)</script>' not in html and '&lt;script&gt;alert(1)&lt;/script&gt;' in html)
s, html = c.post('/employee_form.php', dict(new_emp, employee_no='EMP-0010', email='not-an-email'))
check('invalid employee email rejected', 'valid email address' in html)
s, html, _ = c.get('/employees.php?q=Sales')
check('search by department/position works', 'Mendoza, Liza' in html and 'Santos, Maria' not in html)

# --- deductions
s, html = c.post('/deductions.php', {'id': '2', 'name': 'PhilHealth', 'type': 'percent', 'amount': '150', 'active': 'on'})
check('percent over 100 rejected', 'percent must be 0-100' in html)
s, html = c.post('/deductions.php', {'name': 'PAYE', 'type': 'fixed', 'amount': '100', 'active': 'on'})
check('statutory Ghana deductions cannot be added manually', 'calculated automatically' in html)

# --- payroll
s, html = c.post('/payroll.php', {'title': 'November 1-15, 2026', 'date_from': '2026-11-01', 'date_to': '2026-11-15'})
check('payroll created for 7 active employees with 10 working days', 'Payroll created for 7 active employees with 10 working days' in html)
pid = re.search(r'export\.php\?id=(\d+)', html).group(1)
s, html2 = c.post('/payroll.php', {'title': 'Overlap', 'date_from': '2026-11-10', 'date_to': '2026-11-20'})
check('overlapping period rejected', 'overlaps an existing payroll period' in html2)
s, html2 = c.post('/payroll.php', {'title': 'Bad', 'date_from': '2026-12-20', 'date_to': '2026-12-01'})
check('reversed date range rejected', 'valid date range' in html2)

maria = find_entry_id(html, 'Santos, Maria')
jose = find_entry_id(html, 'Reyes, Jose')
check('entries found on payroll page', bool(maria and jose))
check('inactive employee not included', 'Garcia, Paolo' not in html)
form = {f'entries[{maria}][days]': '10', f'entries[{maria}][ot]': '4', f'entries[{maria}][allowance]': '500', f'entries[{maria}][other]': '200',
        f'entries[{jose}][days]': '9.5', f'entries[{jose}][ot]': '0', f'entries[{jose}][allowance]': '1000', f'entries[{jose}][other]': '0'}
s, html = c.post(f'/payroll_view.php?id={pid}', form)
check('payroll saved and recomputed', 'Payroll saved and recomputed' in html)
# Maria: basic 7500 + OT 4*(750/8)*1.25=468.75 + 500 = 8468.75 gross
# SSNIT is 5.5% of basic (412.50); PAYE on chargeable income 8,056.25 is 1,618.56.
# Add the 200 other deduction for a total of 2,231.06 and net pay of 6,237.69.
check('Maria gross pay 8,468.75', '8,468.75' in html)
check('Maria Ghana statutory deductions and net pay', '6,237.69' in html)
# Jose: basic 9,025; gross 10,025; SSNIT 496.38; PAYE 1,986.66; net 7,541.96.
check('Jose net pay 7,541.96 (half day)', '7,541.96' in html)

s, html = c.post(f'/payroll_view.php?id={pid}', {f'entries[{maria}][days]': '40', f'entries[{maria}][ot]': '0', f'entries[{maria}][allowance]': '0', f'entries[{maria}][other]': '0'})
check('invalid days (40) rejected', 'invalid numbers' in html and '6,237.69' in html)

s, slip, _ = c.get(f'/payslip.php?id={maria}')
check('payslip shows Ghana SSNIT, PAYE and net pay',
      'SSNIT Contribution (Employee 5.5%)' in slip and '1,618.56' in slip
      and 'NET PAY: GH&#8373;6,237.69' in slip and 'DRAFT' in slip)

s, b, h = c.req(f'/export.php?id={pid}')
csv_text = b.decode()
check('CSV export downloads', 'text/csv' in h.get('Content-Type', '') and 'attachment' in h.get('Content-Disposition', ''))
lines = csv_text.strip().splitlines()
check('CSV has header + 7 rows', len(lines) == 8)
check('CSV formula injection neutralized', '"\'=HYPERLINK(""http://x"")"' in csv_text)
check('CSV contains Maria net pay', any('Santos' in l and l.endswith('6237.69') for l in lines))

s, html = c.post(f'/payroll_view.php?id={pid}', dict(form, finalize='1'))
check('payroll finalized', 'Payroll finalized' in html and 'Finalized' in html and 'name="entries[' not in html)
s, html = c.post(f'/payroll_view.php?id={pid}', form)
check('finalized payroll cannot be edited', 'can no longer be changed' in html)
s, html = c.post('/payroll.php', {'delete_id': pid})
check('finalized payroll cannot be deleted', 'Only draft payrolls can be deleted' in html)

s, html = c.post(f'/payroll_view.php?id={pid}', {'mark_paid': '1'})
check('marking payroll paid skips missing employee emails', 'Payroll marked as paid' in html and '7 skipped' in html)
s, html, _ = c.get(f'/payroll_view.php?id={pid}')
check('paid payroll exposes email delivery state', 'Paid' in html and 'Payslip Email Delivery' in html)
s, html = c.post(f'/payroll_view.php?id={pid}', form)
check('paid payroll cannot be edited', 'can no longer be changed' in html)

s, html = c.post('/deductions.php', {'id': '1', 'name': 'SSNIT Contribution', 'type': 'fixed', 'amount': '999', 'active': 'on'})
check('statutory deduction cannot be overridden manually', 'calculated automatically' in html)

s, html = c.post('/employees.php', {'delete_id': '1'})
check('employee with payroll is deactivated, not deleted', 'set to Inactive' in html)
s, html, _ = c.get('/index.php')
check('dashboard shows released net pay', 'Net Pay Released' in html and 'November 1-15, 2026' in html)

s, html, _ = c.get('/logout.php')
s, html, _ = c.get('/index.php')
check('logout ends the session', 'name="password"' in html)

print(f'\n{passed} passed, {failed} failed')
sys.exit(1 if failed else 0)
