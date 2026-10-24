-- Customer Technical Support & Raw Materials Intake (Excel workbook in CRM).
-- One intake per customer site. Marketing and technical share the same workbook.
-- Rollback: database/rollback/058_crm_tech_intake.down.sql

CREATE TABLE IF NOT EXISTS crm_tech_intakes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  party_id INT NOT NULL,
  site_label VARCHAR(255) NOT NULL DEFAULT 'Main plant',
  status VARCHAR(20) NOT NULL DEFAULT 'open',
  review_date DATE NULL,
  next_review_date DATE NULL,
  contacts_json JSON NULL,
  created_by_user_id INT NULL,
  updated_by_user_id INT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_tech_intake_party (party_id, updated_at),
  INDEX idx_tech_intake_status (status, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS crm_tech_intake_fields (
  id INT AUTO_INCREMENT PRIMARY KEY,
  intake_id INT NOT NULL,
  sheet_key VARCHAR(32) NOT NULL,
  field_key VARCHAR(64) NOT NULL,
  value_text TEXT NULL,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_tech_intake_field (intake_id, sheet_key, field_key),
  INDEX idx_tech_intake_fields_sheet (intake_id, sheet_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS crm_tech_intake_raw_materials (
  id INT AUTO_INCREMENT PRIMARY KEY,
  intake_id INT NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  material_code VARCHAR(32) NULL,
  raw_material VARCHAR(255) NULL,
  grade_spec VARCHAR(255) NULL,
  function_application VARCHAR(255) NULL,
  supplier VARCHAR(255) NULL,
  origin_country VARCHAR(120) NULL,
  qty_month DECIMAL(14,3) NULL,
  qty_unit VARCHAR(64) NULL,
  currency VARCHAR(16) NULL,
  cfr_price DECIMAL(14,4) NULL,
  destination_port VARCHAR(255) NULL,
  moq DECIMAL(14,3) NULL,
  lead_time_days INT NULL,
  payment_terms VARCHAR(255) NULL,
  quote_date DATE NULL,
  valid_until DATE NULL,
  packaging VARCHAR(255) NULL,
  current_stock DECIMAL(14,3) NULL,
  supply_quality_concerns TEXT NULL,
  target_cfr_price DECIMAL(14,4) NULL,
  spec_links TEXT NULL,
  demand_remarks TEXT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_tech_intake_rm (intake_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS crm_tech_intake_production (
  id INT AUTO_INCREMENT PRIMARY KEY,
  intake_id INT NOT NULL,
  param_key VARCHAR(64) NOT NULL,
  actual_value TEXT NULL,
  target_value TEXT NULL,
  notes TEXT NULL,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_tech_intake_prod (intake_id, param_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS crm_tech_intake_physical (
  id INT AUTO_INCREMENT PRIMARY KEY,
  intake_id INT NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  material_body VARCHAR(255) NULL,
  material_id_grade VARCHAR(255) NULL,
  supplier_lot VARCHAR(255) NULL,
  test_date DATE NULL,
  moisture_pct DECIMAL(10,4) NULL,
  density DECIMAL(10,4) NULL,
  viscosity_value DECIMAL(12,4) NULL,
  viscosity_unit VARCHAR(80) NULL,
  residue_pct DECIMAL(10,4) NULL,
  sieve_size_um DECIMAL(10,3) NULL,
  plasticity_method VARCHAR(255) NULL,
  dry_mor_mpa DECIMAL(10,4) NULL,
  drying_shrinkage_pct DECIMAL(10,4) NULL,
  firing_shrinkage_pct DECIMAL(10,4) NULL,
  loi_pct DECIMAL(10,4) NULL,
  fired_mor_mpa DECIMAL(10,4) NULL,
  water_absorption_pct DECIMAL(10,4) NULL,
  lab_l DECIMAL(10,4) NULL,
  lab_a DECIMAL(10,4) NULL,
  lab_b DECIMAL(10,4) NULL,
  test_conditions TEXT NULL,
  report_link TEXT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_tech_intake_phys (intake_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS crm_tech_intake_chemical (
  id INT AUTO_INCREMENT PRIMARY KEY,
  intake_id INT NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  material_body VARCHAR(255) NULL,
  material_id_grade VARCHAR(255) NULL,
  supplier_lot VARCHAR(255) NULL,
  test_date DATE NULL,
  sio2 DECIMAL(10,4) NULL,
  al2o3 DECIMAL(10,4) NULL,
  k2o DECIMAL(10,4) NULL,
  na2o DECIMAL(10,4) NULL,
  cao DECIMAL(10,4) NULL,
  fe2o3 DECIMAL(10,4) NULL,
  tio2 DECIMAL(10,4) NULL,
  mgo DECIMAL(10,4) NULL,
  loi_pct DECIMAL(10,4) NULL,
  reported_total DECIMAL(10,4) NULL,
  te_value DECIMAL(10,4) NULL,
  te_definition VARCHAR(255) NULL,
  material_type VARCHAR(120) NULL,
  moisture_pct DECIMAL(10,4) NULL,
  test_method_basis VARCHAR(255) NULL,
  coa_link TEXT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_tech_intake_chem (intake_id, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS crm_tech_intake_actions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  intake_id INT NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  action_code VARCHAR(32) NULL,
  material_line_id VARCHAR(64) NULL,
  issue TEXT NULL,
  priority VARCHAR(20) NULL,
  next_action TEXT NULL,
  owner_name VARCHAR(255) NULL,
  opened_date DATE NULL,
  due_date DATE NULL,
  status VARCHAR(40) NOT NULL DEFAULT 'Open',
  result_evidence TEXT NULL,
  customer_acceptance TEXT NULL,
  closed_date DATE NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_tech_intake_actions (intake_id, status, due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
