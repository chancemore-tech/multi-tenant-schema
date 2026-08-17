-- multi-tenant-schema — sample data
--
-- Two clinics, five users, eight patients, ten visits with ICD-10-CM
-- diagnoses. Every demo login uses the password:  demo1234
--
-- All names are fictional.

USE clinic_saas;

-- ---------------------------------------------------------------------------
-- ICD-10-CM reference subset (public code set; small everyday selection)
-- ---------------------------------------------------------------------------
INSERT INTO icd10_codes (code, description) VALUES
('E11.9',   'Type 2 diabetes mellitus without complications'),
('I10',     'Essential (primary) hypertension'),
('E78.5',   'Hyperlipidemia, unspecified'),
('J06.9',   'Acute upper respiratory infection, unspecified'),
('J45.909', 'Unspecified asthma, uncomplicated'),
('M54.50',  'Low back pain, unspecified'),
('N39.0',   'Urinary tract infection, site not specified'),
('K21.9',   'Gastro-esophageal reflux disease without esophagitis'),
('R51.9',   'Headache, unspecified'),
('R05.9',   'Cough, unspecified'),
('L23.9',   'Allergic contact dermatitis, unspecified cause'),
('E66.9',   'Obesity, unspecified'),
('Z00.00',  'Encounter for general adult medical examination without abnormal findings'),
('Z23',     'Encounter for immunization'),
('S93.401A','Sprain of unspecified ligament of right ankle, initial encounter');

-- ---------------------------------------------------------------------------
-- Tenants
-- ---------------------------------------------------------------------------
INSERT INTO tenants (id, name, code) VALUES
(1, 'Sunrise Family Clinic',    'SUN'),
(2, 'Harborview Medical Group', 'HRB');

-- ---------------------------------------------------------------------------
-- Users — password for every demo account is: demo1234
-- (bcrypt hash generated with PHP password_hash())
-- ---------------------------------------------------------------------------
SET @pw = '$2y$12$KATJbuH3lfE.fIwLuw7BWerO4/UmeiPQFLRx3CIZlLVa2XztxLkAO';

INSERT INTO users (id, tenant_id, email, password_hash, full_name, role) VALUES
(1, 1, 'admin@sunrise.example',  @pw, 'Amara Chen',        'admin'),
(2, 1, 'nkomo@sunrise.example',  @pw, 'Dr. Blessing Nkomo','doctor'),
(3, 1, 'ortiz@sunrise.example',  @pw, 'Dr. Daniel Ortiz',  'doctor'),
(4, 2, 'patel@harborview.example', @pw, 'Dr. Meera Patel', 'doctor'),
(5, 2, 'okafor@harborview.example',@pw, 'Dr. Sam Okafor',  'doctor');

-- ---------------------------------------------------------------------------
-- Patients
-- ---------------------------------------------------------------------------
INSERT INTO patients (id, tenant_id, record_number, first_name, last_name, date_of_birth, sex, phone) VALUES
(1, 1, 'SUN-0001', 'Rose',    'Moyo',      '1961-03-14', 'female', '310-555-0101'),
(2, 1, 'SUN-0002', 'Thomas',  'Reyes',     '1985-11-02', 'male',   '310-555-0102'),
(3, 1, 'SUN-0003', 'Grace',   'Lindqvist', '1978-06-27', 'female', '310-555-0103'),
(4, 1, 'SUN-0004', 'Kevin',   'Osei',      '2001-01-19', 'male',   NULL),
(5, 2, 'HRB-0001', 'Linda',   'Tran',      '1955-09-08', 'female', '213-555-0201'),
(6, 2, 'HRB-0002', 'Marcus',  'Dube',      '1990-04-30', 'male',   '213-555-0202'),
(7, 2, 'HRB-0003', 'Sofia',   'Almeida',   '1972-12-11', 'female', '213-555-0203'),
(8, 2, 'HRB-0004', 'James',   'Whitfield', '1948-07-22', 'male',   '213-555-0204');

-- ---------------------------------------------------------------------------
-- Visits and diagnoses
-- ---------------------------------------------------------------------------
INSERT INTO visits (id, tenant_id, patient_id, doctor_id, visit_date, reason, notes) VALUES
(1,  1, 1, 2, '2026-08-03', 'Diabetes follow-up',        'A1c reviewed; medication continued; diet discussed.'),
(2,  1, 1, 2, '2026-08-14', 'Blood pressure check',      'Home readings elevated; monitoring plan agreed.'),
(3,  1, 2, 3, '2026-08-05', 'Sore throat and congestion','Symptomatic care; no antibiotics indicated.'),
(4,  1, 3, 2, '2026-08-10', 'Lower back pain',           'Occupational strain; stretching program provided.'),
(5,  1, 4, 3, '2026-08-12', 'Annual physical',           'Healthy; routine labs ordered.'),
(6,  2, 5, 4, '2026-08-04', 'Hypertension review',       'Dose adjusted; follow-up in four weeks.'),
(7,  2, 5, 4, '2026-08-15', 'Follow-up, blood pressure', 'Improved on adjusted dose.'),
(8,  2, 6, 5, '2026-08-06', 'Ankle injury after soccer', 'Sprain; RICE protocol; support brace fitted.'),
(9,  2, 7, 4, '2026-08-09', 'Reflux symptoms',           'Lifestyle measures; trial of acid suppression.'),
(10, 2, 8, 5, '2026-08-11', 'Cough and wheeze',          'Asthma flare; inhaler technique reviewed.');

INSERT INTO visit_diagnoses (tenant_id, visit_id, icd10_code, is_primary) VALUES
(1, 1,  'E11.9',    1),
(1, 1,  'E78.5',    0),
(1, 2,  'I10',      1),
(1, 3,  'J06.9',    1),
(1, 3,  'R05.9',    0),
(1, 4,  'M54.50',   1),
(1, 5,  'Z00.00',   1),
(2, 6,  'I10',      1),
(2, 6,  'E66.9',    0),
(2, 7,  'I10',      1),
(2, 8,  'S93.401A', 1),
(2, 9,  'K21.9',    1),
(2, 10, 'J45.909',  1),
(2, 10, 'R05.9',    0);
