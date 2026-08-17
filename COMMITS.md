# Suggested commit sequence

Same principle as php-rest-api-starter: push this as a readable history, not
one dump. Read every file before committing it — you will be asked about it.

```bash
git init && git branch -M main

git add .gitignore LICENSE
git commit -m "Add license and gitignore"

git add sql/schema.sql
git commit -m "Add multi-tenant schema with composite-FK tenant wall

Children reference parents by (id, tenant_id) so cross-tenant rows
are unrepresentable at the constraint level."

git add sql/seed.sql
git commit -m "Add sample data: two clinics, doctors, patients, visits"

git add src/Database.php src/bootstrap.php config/app.example.php
git commit -m "Add PDO wrapper, session hardening and configuration"

git add src/Auth.php
git commit -m "Add tenant-aware authentication with CSRF protection

Login resolves the clinic first (emails are unique per tenant);
session id regenerated on login."

git add src/View.php
git commit -m "Add view helpers: escaping and shared page frame"

git add src/Icd10.php tests/test_icd10.php
git commit -m "Add ICD-10-CM format validation and dot normalization, with tests"

git add public/login.php public/logout.php
git commit -m "Add sign-in and sign-out"

git add public/index.php public/patients.php public/patient.php
git commit -m "Add dashboard, patient list and patient history

Cross-tenant ids return 404, indistinguishable from unknown ids."

git add public/visit_new.php bin/hash_password.php
git commit -m "Add visit form: transactional write of visit plus diagnoses"

git add docs/ README.md COMMITS.md
git commit -m "Add README and design notes"

git remote add origin git@github.com:chancemore-tech/multi-tenant-schema.git
git push -u origin main
```
