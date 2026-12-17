# Plan: Requirements Gap Audit → `scratch/REQUIREMENTS_GAP_AUDIT.md`

Approved per your message: create the audit file now; **no implementation** until you explicitly say so.

## What I will do (no application code touched)

Write `scratch/REQUIREMENTS_GAP_AUDIT.md` — a full requirements reconciliation audit classifying every requirement from `Reference_Notes_PRD_TRD.txt` (primary source), PRD, TRD, and DESIGN.md against the actual implemented code, with file citations. Every item gets exactly one classification.

## Document structure

1. Methodology & sources
2. Audit tables per area (PUBLIC, AUTH, STUDENT, COMPANY, ADMIN) — per requirement: classification, implementation citation, what exists, what's missing
3. Intentionally superseded/deferred requirements (with the approving decision referenced)
4. Defects found (dead sidebar links) listed separately from feature gaps
5. Final tallies + recommended hardening order (backlog, not a Phase 7)

## Expected tallies (finalized in the document)

- **COMPLETE ≈ 31** · **PARTIAL ≈ 7** (footer links, forgot-password, student/company/admin dashboards, applicant search, applicant details) · **MISSING ≈ 18** (reset/change password, notifications ×3 roles, settings ×3 roles, student search/filters/job-details/interview-view, profile photo, admin student mutations, admin company edit/deactivate, admin job mutations, admin interview monitoring) · **NOT APPLICABLE/SUPERSEDED ≈ 6** (separate public pages → anchors, admin job-approval → Decision 1, Bootstrap/jQuery → Decision 4, email verification/remember-me, offer-letter upload)

## Key verified findings driving classifications

- **Dead sidebar links (defects):** sidebar links `student/interviews.php` and `admin/interviews.php` which don't exist
- **Notifications:** table exists, zero code uses it (PRD §10, TRD §18 require it)
- **Settings/change password:** absent for all roles
- **Reset password:** placeholder page; `password_resets` unused (Decision 5 deferral)
- **Student discovery:** no search/filters/job-detail page
- **Admin mutations missing:** students read-only, companies approve/reject only, jobs read-only
- **Profile photo:** schema field + dir exist, no code
- **Footer:** no Privacy/Terms
- **Applicant search:** drive filter only; no dedicated detail page

## Recommended hardening order (backlog, NOT a Phase 7)

1. Dead links + student interview view + admin interview monitoring (defects)
2. Change password + settings pages (all 3 roles)
3. Token-based password reset (Decision 5)
4. Notifications (event writes + 3 role pages)
5. Job discovery search/filters + job-details page
6. Admin mutations (students, companies, jobs)
7. Profile photo + applicant search/detail + footer Privacy/Terms

**Implementation will NOT start until you explicitly say so.**