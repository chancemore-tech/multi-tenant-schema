# Design notes

## Choosing a multi-tenancy model

Three standard options, with the trade-off as it actually plays out:

| Model | Isolation | Migrations & backups | Cost per tenant | Fits |
|---|---|---|---|---|
| **Shared schema, tenant column** (this repo) | Application + constraints | One schema to migrate, one backup | Near zero | Many small tenants (SaaS of clinics) |
| Schema per tenant | Strong | × number of tenants | Low-moderate | Dozens of mid-size tenants |
| Database per tenant | Strongest | × number of tenants, plus provisioning | Highest | Few large or regulated tenants |

For hundreds of small clinics, shared-schema wins on operational grounds: one migration, one backup policy, one connection pool, and capacity shared across tenants whose individual load is tiny. Its known weakness — "one missing WHERE clause" — is treated as an engineering problem with two layers of defence rather than a reason to multiply operational cost by the tenant count.

**Layer 1 — scoping discipline.** The session resolves to exactly one `tenant_id` (`Auth::tenantId()`), and every query filters on it. JOINs repeat the tenant condition (`ON u.id = v.doctor_id AND u.tenant_id = v.tenant_id`) so a row can never be reached through a join that skips the filter.

**Layer 2 — the constraint wall.** Parents expose a redundant unique key `(id, tenant_id)`, and children reference it with composite foreign keys:

```sql
CONSTRAINT fk_visits_patient
    FOREIGN KEY (patient_id, tenant_id) REFERENCES patients (id, tenant_id)
```

A visit whose `tenant_id` says clinic A cannot point at clinic B's patient — the constraint fails before the application's correctness is even consulted. This converts the worst class of multi-tenant bug (silent cross-tenant write) into a loud, immediate error.

A third layer exists for higher-stakes deployments — per-tenant database users with row-level security, or MySQL views per tenant — and is deliberately out of scope here; the two layers above are the highest-value 90%.

## Why emails are unique per tenant, not globally

`UNIQUE (tenant_id, email)` rather than `UNIQUE (email)`. Two clinics may each employ someone using `info@` addresses or the same personal address; a global constraint would make tenant #2's onboarding fail because of a stranger's account. The consequence is that login must identify the tenant first — hence the clinic-code field. (The common alternative, subdomain-per-tenant, resolves the tenant from the hostname instead; the schema is identical.)

## Index design, with the queries that justify it

Every index answers a real access path. Nothing is indexed "just in case" — each secondary index is paid for on every write.

**`visits(tenant_id, visit_date DESC, id DESC)`** — the dashboard. The query orders by `visit_date DESC, id DESC`; for the index to serve the sort, the tiebreaker must be in the index in the same direction. This was verified, not assumed — the first draft of this index omitted `id DESC`, and `EXPLAIN` reported `Using filesort`. With the corrected index:

```sql
EXPLAIN SELECT v.id FROM visits v FORCE INDEX (idx_visits_tenant_date)
WHERE v.tenant_id = 1
ORDER BY v.visit_date DESC, v.id DESC LIMIT 20;
-- key: idx_visits_tenant_date, Extra: Using where; Using index   (no filesort)
```

The newest 20 rows come straight off the index regardless of table size. (`FORCE INDEX` is shown because on the 10-row demo table the cost-based optimizer may pick any covering index — the plans converge on the right one as the table grows. The habit worth copying is the method: state what an index is for, then make `EXPLAIN` prove it.)

**`visits(tenant_id, patient_id, visit_date DESC)`** — the patient page. Leading with the tenant keeps every lookup inside one tenant's slice of the index; `patient_id` narrows it; the date column serves the sort.

**`patients(tenant_id, last_name, first_name)`** — the alphabetical patient list per clinic, again filter and sort from one index.

**`visit_diagnoses(tenant_id, icd10_code)`** — reporting: "how often does this clinic record E11.9?" without touching other tenants' rows.

The pattern generalizes: in a shared-schema system, **almost every index should lead with `tenant_id`**, because almost every query does. The exception is the reference table (`icd10_codes`), which has no tenant and is keyed on the code itself.

## ICD-10-CM handling

Codes live in a reference table keyed by the code string; visits store only codes, so descriptions update in one place. The application validates *format* (regex: letter, two alphanumerics, optional dot and up to four more) and *existence* (lookup), and normalizes dot-less entry (`e119` → `E11.9`) because that is how billing staff type. What it deliberately does not do is judge clinical appropriateness — the software's job ends where the clinician's begins, and building that boundary into the design is itself a healthcare-software lesson.

The seed ships 15 everyday codes to keep the repo light. The real code set (~74,000 rows, published free by CMS) loads into the same table with `LOAD DATA INFILE` and changes nothing else — the design point is that reference-data volume is a loading concern, not a schema concern.

## What a production deployment adds

Named so their absence reads as scope, not ignorance: encryption at rest and field-level protection for PHI, a write-ahead audit trail of every read and change, password reset and MFA, per-tenant rate limiting, structured logging with tenant context, automated backups with tested restores, and the HIPAA administrative controls that live outside code entirely.
