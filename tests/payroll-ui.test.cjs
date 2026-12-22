const { test } = require('node:test');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { existsSync } = require('node:fs');
const vm = require('node:vm');

const xampp = 'C:\\xampp\\php\\php.exe';
const php = process.env.PHP_BINARY || (existsSync(xampp) ? xampp : 'php');

function render(template, role = 'accounts', uri) {
    const path = uri || ({
        'payroll/index': '/payroll',
        'payroll/employees': '/payroll/employees',
        'payroll/employee-detail': '/payroll/employees/4',
        'payroll/attendance': '/payroll/attendance',
        'payroll/runs': '/payroll/runs',
        'payroll/run-detail': '/payroll/runs/3',
        'payroll/payslip': '/payroll/runs/3/payslips/4',
        'payroll/establishments': '/payroll/establishments',
        'admin/payroll-rules': '/admin/payroll-rules',
    })[template];
    const html = execFileSync(php, ['-n', '-r', `
        $user = ['role' => $argv[2], 'id' => 9];
        $csrf_token = 'test-only';
        $employee_id = 4;
        $run_id = 3;
        $_SERVER['REQUEST_URI'] = $argv[3];
        include $argv[1];
    `, require.resolve('../templates/' + template + '.php'), role, path], { encoding: 'utf8' });
    assert.equal(html.match(/^(?:Fatal error|Warning|Notice):.*$/m)?.[0], undefined);
    for (const [, script] of html.matchAll(/<script>([\s\S]*?)<\/script>/g)) {
        new vm.Script(script, { filename: template });
    }
    return html;
}

test('payroll pages share local tabs and keep run and employee destinations current', () => {
    const overview = render('payroll/index');
    assert.match(overview, /aria-label="Payroll pages"/);
    assert.match(overview, /href="\/payroll" aria-current="page"/);
    assert.match(overview, /id="statHeadcount"/);
    assert.match(overview, /Save employee salaries, enter this month’s attendance/);

    const attendance = render('payroll/attendance');
    assert.match(attendance, /href="\/payroll\/attendance" aria-current="page"/);
    assert.match(attendance, /id="attendanceTable"/);

    const employee = render('payroll/employee-detail');
    assert.match(employee, /href="\/payroll\/employees" aria-current="page"/);
    assert.match(employee, /id="employeeForm"/);

    const run = render('payroll/run-detail', 'admin');
    assert.match(run, /href="\/payroll\/runs" aria-current="page"/);
    assert.match(run, /id="btnProcess"/);
    assert.match(run, /id="btnLock"/);

    const payslip = render('payroll/payslip');
    assert.match(payslip, /href="\/payroll\/runs" aria-current="page"/);
    assert.match(payslip, /id="payslipRoot"/);

    const accountsOverview = render('payroll/index', 'accounts');
    assert.doesNotMatch(accountsOverview, /Statutory rules/);
    assert.doesNotMatch(accountsOverview, /\/payroll\/rules/);

    const adminRules = render('admin/payroll-rules', 'admin');
    assert.match(adminRules, /href="\/admin\/payroll-rules" aria-current="page"/);
    assert.match(adminRules, /id="payrollRulesAdmin"/);
    assert.doesNotMatch(adminRules, /rule-payload/);
});
