-- Monthly attendance fed into payroll. Salary stays on the employee structure.
-- Days present and overtime hours are the only monthly inputs besides salary.
CREATE TABLE IF NOT EXISTS payroll_attendance (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  employee_id INT NOT NULL,
  period_year SMALLINT NOT NULL,
  period_month TINYINT NOT NULL,
  days_present DECIMAL(8, 2) NOT NULL DEFAULT 0,
  overtime_hours DECIMAL(8, 2) NOT NULL DEFAULT 0,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_payroll_att_emp_period (employee_id, period_year, period_month),
  INDEX idx_payroll_att_company_period (company_id, period_year, period_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
