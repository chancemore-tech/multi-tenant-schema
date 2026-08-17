# multi-tenant-schema

A small, working multi-tenant clinical SaaS in plain PHP 8.2 and MySQL/MariaDB: doctor login, patients, visits, and ICD-10-CM diagnoses — with tenant isolation enforced twice, once in every query and again at the database constraint level.

No framework, no Composer, no build step. Two clinics of sample data included; sign in and click around in under five minutes.

![Dashboard — recent visits with ICD-10-CM diagnosis tags](docs/screenshot-dashboard.png)

---

## Why this exists

Multi-tenancy is the architectural problem every small SaaS gets wrong first: one schema, many customers, and a single forgotten `WHERE tenant_id = ?` away from showing clinic A's patients to clinic B. This repository demonstrates the discipline that prevents that, in code small enough to read in one sitting:

- **Scoping in every query.** The session carries one tenant id (`Auth::tenantId()`), and every read and write filters on it — including the JOINs, so an id collision in another tenant can never leak through a join.
- **A constraint-level tenant wall.** Child tables reference parents by *composite* foreign key — `(patient_id, tenant_id)`, `(doctor_id, tenant_id)` — so a visit that pairs clinic A's tenant id with clinic B's patient is unrepresentable, even if application code slips. Try it:
  ```sql
  INSERT INTO visits (tenant_id, patient_id, doctor_id, visit_date, reason)
  VALUES (1, 5, 2, '2026-08-16', 'cross-tenant attempt');
  -- ERROR 1452: foreign key constraint fk_visits_patient fails
  ```
- **404, not 403.** Requesting another clinic's patient by id returns the same "not found" as a nonsense id — existence is not information a stranger should receive.
- **Reference data vs tenant data.** The ICD-10-CM code table is deliberately *not* tenant-scoped: a public standard is shared, and keeping that distinction explicit is part of the design.

The rest is the ordinary hygiene that should be boring: bcrypt password hashing, session regeneration on login, CSRF tokens on every form, prepared statements everywhere, output escaping everywhere, transactions around multi-row writes, and errors logged in full but returned as something safe.

## What it does

Doctors sign in with a clinic code + email + password (emails are unique *per tenant* — two clinics can each have their own `info@…`). Inside: a dashboard of the clinic's recent visits with diagnosis tags (primary highlighted), a searchable patient list, per-patient visit history, and a visit form that accepts up to ten ICD-10-CM codes with a picker, validates them against the reference table, normalizes dot-less entry (`e119` → `E11.9`), and writes the visit plus diagnoses in one transaction.

## Running it

Requirements: PHP 8.2+ with PDO MySQL; MySQL 8 or MariaDB 10.5+.

```bash
mysql -u root -p < sql/schema.sql     # tables, constraints, indexes
mysql -u root -p < sql/seed.sql       # two clinics, doctors, patients, visits

cp config/app.example.php config/app.php   # then edit credentials

php -S localhost:8000 -t public
```

Open http://localhost:8000/login.php and sign in (password for all demo accounts: `demo1234`):

| Clinic code | Email | Who |
|---|---|---|
| `SUN` | `nkomo@sunrise.example` | Dr. Blessing Nkomo, Sunrise Family Clinic |
| `SUN` | `ortiz@sunrise.example` | Dr. Daniel Ortiz, Sunrise Family Clinic |
| `HRB` | `patel@harborview.example` | Dr. Meera Patel, Harborview Medical Group |
| `HRB` | `okafor@harborview.example` | Dr. Sam Okafor, Harborview Medical Group |

Sign in to both clinics in two browsers and confirm that neither can see — or even probe — the other's data.

## Tests

```bash
php tests/test_icd10.php
```

Plain PHP, no framework; exits non-zero on failure. The ICD-10-CM format handling (validation and dot-normalization) is pure logic, so it is tested without a database; the tenant wall is exercised by the SQL demonstration above and by simply using the app.

## Layout

```
public/            login, dashboard, patients, patient detail, new visit, logout
src/bootstrap.php  autoload, session hardening, config, DB
src/Auth.php       tenant-aware login, session, CSRF
src/Database.php   PDO wrapper — every query goes through here
src/Icd10.php      ICD-10-CM format validation and normalization
src/View.php       escaping + shared page frame
sql/schema.sql     tables, composite-FK tenant wall, index reasoning
sql/seed.sql       two clinics of realistic sample data
docs/DESIGN.md     the multi-tenancy trade-off discussion and EXPLAIN analysis
bin/               password-hash utility
tests/             runnable tests
```

## Deliberate limitations

This is a reference implementation. There is no patient CRUD UI (patients arrive via seed/import in this demo), no rate limiting, no password reset, no audit-log UI, and the ICD-10-CM table carries a 15-code everyday subset rather than the full ~74,000-code set — the loader is a one-line `LOAD DATA` away, and the schema doesn't change. All sample people are fictional. A real clinical deployment adds encryption at rest, full audit trails, and HIPAA-grade operational controls that are far beyond a demo's honest scope — and it should say so, which is the point of this section.

## License

MIT — see [LICENSE](LICENSE).
