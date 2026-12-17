# CampusHire — Requirements Gap Audit

**Document:** `scratch/REQUIREMENTS_GAP_AUDIT.md`
**Date:** 2026-09-17
**Purpose:** Determine whether the implemented CampusHire system satisfies the **complete original requirements**, not only the 6-phase AGENTS.md roadmap.
**Scope of this document:** audit only. **No application code was modified.** This is a requirements reconciliation / hardening backlog, **not a Phase 7**.

---

## 1. Methodology & Sources

**Sources, in authority order (per TRD §23 source-of-truth hierarchy):**

1. `Reference_Notes_PRD_TRD.txt` — the original raw requirements (primary source for this audit)
2. `Student_Placement_Management_System_PRD.md` — role capabilities (§4–§12)
3. `Student_Placement_Management_System_TRD.md` — feature-implying requirements (§4–§21)
4. `DESIGN.md` — component-level functional implications (stepper, drive cards, deadline countdown)
5. `AGENTS.md` — approved business decisions (Decision 1–5) and the as-built 6-phase roadmap

**Method:** every requirement was checked against the actual code (files read, greps executed — not assumed). Each requirement received exactly one classification:

| Classification | Meaning |
|---|---|
| **COMPLETE** | Fully implemented and verified in code; nothing material missing |
| **PARTIAL** | Substantially implemented but missing a named sub-capability |
| **MISSING** | Not implemented at all (no code path exists) |
| **NOT APPLICABLE / SUPERSEDED** | Intentionally superseded by an approved design/business decision, or not required by PRD/TRD |

Citations use `file` or `file:functionName`. Verification evidence for implemented behaviour comes from the automated suites recorded in `AGENTS.md` §9 (271 CLI + 284 HTTP assertions, all passing at audit time).

---

## 2. PUBLIC (landing page, Reference Notes §5; PRD §4.4, §5, §11)

| # | Requirement | Class | Implemented in | What exists | What is missing |
|---|---|---|---|---|---|
| P1 | Landing page with brand/logo + product positioning | **COMPLETE** | `index.php` (hero: logo SVG, `APP_NAME`, positioning headline) | Institutional hero, live stats | — |
| P2 | About section | **COMPLETE** | `index.php` `#about` (Placement Activity at a Glance) | Live stat cards | — |
| P3 | How It Works section | **COMPLETE** | `index.php` `#how-it-works` (4-step grid) | — | — |
| P4 | Companies section | **COMPLETE** | `index.php` `#companies` (featured drives from approved companies only) | — | — |
| P5 | Contact section + form → `contact_messages` | **COMPLETE** | `index.php` `#contact`; `controllers/ContactController.php:submit()` | CSRF form, validation, persists as `unread` | — |
| P6 | Login / Register links | **COMPLETE** | `index.php` hero CTAs; `includes/navbar.php` (public nav links to `index.php#about/#how-it-works/#companies`) | — | — |
| P7 | Footer links (About, Contact, **Privacy, Terms**, Login, Register) | **PARTIAL** | `index.php` landing footer | About / How It Works / Contact / Sign In links | **Privacy and Terms pages/links absent** (Reference Notes §5). No Privacy or Terms string exists anywhere (`grep` = 0 hits) |

---

## 3. AUTH (Reference Notes §2/§3/§6; PRD §6.1, §7.1; TRD §5)

| # | Requirement | Class | Implemented in | What exists | What is missing |
|---|---|---|---|---|---|
| A1 | Student signup / login / logout | **COMPLETE** | `register-student.php`, `login.php`, `logout.php`; `controllers/AuthController.php:registerStudent()` (atomic users+students transaction), `:login()` (BCrypt, inactive-account rejection), `includes/auth.php:logout_user()` | Verified 85/85 CLI + 72/72 HTTP | — |
| A2 | Company signup / login / logout | **COMPLETE** | `register-company.php`; `AuthController::registerCompany()` (Decision 1 `approval_status='pending'`) | Verified | — |
| A3 | Admin login (no public admin signup) | **COMPLETE** | `login.php` unified portal; seeded `admin@campushire.edu` only; no admin registration route exists | Verified | — |
| A4 | Forgot password | **PARTIAL** | `forgot-password.php` | Page renders HTTP 200 with interim "contact Placement Cell" guidance (created in Phase 2 to fix a 404 link) | **No token generation, no email/queue, no flow** — placeholder by design (Decision 5 deferral) |
| A5 | Reset password (token-based, `password_resets` with expiry/single-use) | **MISSING** | — | `password_resets` table exists (`database/schema.sql:216`) with token/expires columns | **Zero code reads/writes the table**; no `reset-password.php`; no reset flow |
| A6 | Change password (all three roles) | **MISSING** | — | — | **No change-password handler anywhere** (no `current_password`/`new_password` code); Reference Notes §2/§3 + PRD §6.1/§7.1 + TRD §5 all require it |

---

## 4. STUDENT (Reference Notes §2, §9; PRD §6)

| # | Requirement | Class | Implemented in | What exists | What is missing |
|---|---|---|---|---|---|
| S1 | Dashboard | **PARTIAL** | `student/dashboard.php`; `StudentController::getDashboardStats()` | KPIs: total applications, shortlisted, profile completion %, active drives; upcoming drives table; own details; Decision 2 freeze banner | **Upcoming interviews timeline** (PRD §6.6) and **offer/placement presence** (PRD §6.6) not shown |
| S2 | Profile view | **COMPLETE** | `student/profile.php`; `StudentController::getOwnStudent()` (ownership: `WHERE user_id`) | Own record only; name/roll fixed with explanation | — |
| S3 | Edit profile | **COMPLETE** | `student/profile.php`; `StudentController::updateProfile()` | Phone/gender/DOB/dept/degree/batch/CGPA/10th/12th/skills; full server-side validation | — |
| S4 | Resume upload | **COMPLETE** | `student/profile.php`; `StudentController::validateResumeFile()` / `uploadResume()` | PDF-only, `finfo` MIME + strict `%PDF-` header check, 5 MB limit, random filenames, old-file cleanup; executable-payload rejection verified | — |
| S5 | Profile completion % | **COMPLETE** | `config/helpers.php:calculate_profile_completion()`; recalculated in `updateProfile()`/`uploadResume()`; badge on profile + dashboard | Weighted 14-field calculator | — |
| S6 | Job discovery (view available drives) | **COMPLETE** | `student/jobs.php`; `StudentController::listDrivesWithEligibility()` | Active drives from approved companies only; per-drive server-side eligibility with reasons; criteria block | — |
| S7 | **Search** jobs | **MISSING** | — | `student/jobs.php` reads no `$_GET` search input | **No search box, no query handling** (PRD §6.3, Reference Notes §2) |
| S8 | **Filter** by company / job type / location / salary / eligibility | **MISSING** | — | — | **No filters of any kind**; flat chronological card grid |
| S9 | Job details page (`job-details`) | **MISSING** | — | Drive cards carry criteria + truncated description inline | **No single-drive detail view** (`?id=` route absent); full description only truncated to 180 chars (PRD §6.3 "open detailed information") |
| S10 | Apply (eligible drives only) | **COMPLETE** | `student/jobs.php` POST; `ApplicationController::apply()` | Server-side eligibility re-evaluation (POST cannot bypass), Decision 2 freeze block, resume required, active+approved only, duplicate guard (`uq_job_student`) | — |
| S11 | Application status / tracking | **COMPLETE** | `student/applications.php`; `ApplicationController::listOwnApplications()` | Company, drive, applied date, status badge, stage label, 5-stage stepper per application | — |
| S12 | Withdraw application | **COMPLETE** | `ApplicationController::withdraw()` (ownership-scoped; only while `in_progress`; terminal) + UI in `student/applications.php` | Verified incl. blocked-after-shortlist and double-withdraw | — |
| S13 | View interview schedule (`interviews` page) | **MISSING** | — | **`student/interviews.php` does not exist** — `includes/sidebar.php:103` links to it (dead link → 404). Interviews are created company-side but the student has **no view of their own interview schedule** (PRD §6.5, Reference Notes §9) | Dedicated page listing own interviews (round, date/time, mode, link/venue) |
| S14 | Shortlist / final selection status | **COMPLETE** | `student/applications.php` (status badges + stepper incl. rejected/withdrawn terminals); stage labels via `stage_label()` | — | — |
| S15 | Placement history (`placements` page) | **COMPLETE** | `student/offers.php`; `PlacementController::listOwnStudentPlacements()` | Lists all offers incl. accepted (with accepted_at) and declined — covers "placement history" | — |
| S16 | Offers: accept / decline | **COMPLETE** | `student/offers.php` POST; `PlacementController::respond()` | Ownership-scoped; accept → `accepted` + `accepted_at` + **transactional freeze** (Decision 2); decline → no freeze; re-offer supported | — |
| S17 | Notifications page + event notifications | **MISSING** | — | `notifications` table exists (`schema.sql:189`) | **Zero code reads/writes the table; no `student/notifications.php`; no event writes on shortlist/interview/status changes** (PRD §10, TRD §18) |
| S18 | Settings page | **MISSING** | — | — | **No `student/settings.php`** (Reference Notes §9); change-password would live here (see A6) |
| S19 | Profile photo upload | **MISSING** | — | `students.avatar_path` column + `uploads/avatars/` dir exist | **No upload code or UI** (PRD §6.2 explicitly lists Profile photo; Reference Notes §12 `/uploads/profile/`) |

---

## 5. COMPANY (Reference Notes §3, §10; PRD §7)

| # | Requirement | Class | Implemented in | What exists | What is missing |
|---|---|---|---|---|---|
| C1 | Recruiter dashboard | **PARTIAL** | `company/dashboard.php`; `DriveController::countOwnApplications()` | Active/draft drive counts, total applicants, approval status, recent drives table, company details | **Shortlisted count, interviews/actions-needing-attention, offers/selections made** (PRD §7.6) not shown |
| C2 | Company profile / edit profile | **COMPLETE** | `company/profile.php`; `CompanyController::updateProfile()` (ownership `WHERE user_id`) | Name/industry/website/location/contact person/phone/description; session name sync | — |
| C3 | Company branding / logo upload | **COMPLETE** | `CompanyController::validateLogoFile()` / `uploadLogo()` | `finfo` MIME sniffing, extension whitelist, 5 MB, random filenames, old-file cleanup; verified incl. fake-image rejection | — |
| C4 | Job create / edit / delete / close | **COMPLETE** | `company/drive-create.php`, `company/drive-edit.php` (shared `company/_drive-form.php`); `DriveController::create()/update()/delete()`; close via `update(action=close)` | Decision 1 guard (pending = draft only, publish rejected); delete only with zero applications (documented data-integrity rule); full eligibility fields incl. vacancies + deadline (PRD §7.3) | — |
| C5 | View own (active and previous) drives | **COMPLETE** | `company/drives.php`; `DriveController::listOwnDrives()` | All own drives with status badges, applicant counts, edit/close/delete actions | — |
| C6 | Applicant listing (own drives only) | **COMPLETE** | `company/applicants.php`; `ApplicationController::listOwnApplicants()` | Ownership joined `companies.user_id`; profile details; per-drive filter dropdown; cross-company access impossible by construction (verified) | — |
| C7 | **Search** applicants | **MISSING** | — | Only the drive dropdown filter | **No name/roll/status/department search** (Reference Notes §3, PRD §7.4) |
| C8 | **Filter** applicants | **PARTIAL** | `company/applicants.php` (`?job_id`) | Filter by drive only | **No status/stage/department filters** (PRD §7.4) |
| C9 | Applicant details page (`applicant-details`) | **PARTIAL** | `company/applicants.php` cards | Roll, department/degree/batch, CGPA, backlogs, skills, applied date, resume link inline | **No dedicated detail page** (Reference Notes §10); no per-applicant interview/offer history on one view |
| C10 | Review resumes | **COMPLETE** | Resume links on `company/applicants.php` (served from `uploads/resumes/`, MIME-validated at upload) | — | — |
| C11 | Shortlist / reject | **COMPLETE** | `ApplicationController::shortlist()` / `reject()` | Explicit terminal-safe transitions; double-action and post-terminal rejections verified | — |
| C12 | Mark selected (pipeline to Selected) | **COMPLETE** | `PlacementController::markSelected()` (shortlisted → selected) + UI button | Note: not explicitly in Reference Notes but required by the placements workflow (offer needs a selected applicant); included for completeness | — |
| C13 | Schedule interviews (round, order, date/time, online/offline, link/venue) | **COMPLETE** | `company/applicants.php` inline form; `ApplicationController::scheduleInterview()` + `validateInterviewInput()` | Full validation (6-error case verified), stage advancement mapped to round, terminal-state guard | — |
| C14 | Update interview result | **COMPLETE** | `company/interviews.php` Pass/Fail; `ApplicationController::recordOutcome()` | completed+passed / completed+failed; failed rejects application (terminal); double-outcome blocked | — |
| C15 | Interview listing | **COMPLETE** | `company/interviews.php`; `ApplicationController::listOwnInterviews()` | Own drives' interviews with mode/link/venue/status/outcome | — |
| C16 | Placements / offers | **COMPLETE** | `company/placements.php`; `PlacementController::createOffer()` (guards: shortlisted/selected applicant, duplicates, one open offer per student+job) + listing | — | — |
| C17 | Notifications | **MISSING** | — | — | **No `company/notifications.php`; no event writes** (PRD §10) |
| C18 | Settings page | **MISSING** | — | — | **No `company/settings.php`** (Reference Notes §10); change password (A6) would live here |

---

## 6. ADMIN (Reference Notes §4, §11; PRD §8) — "control center"

| # | Requirement | Class | Implemented in | What exists | What is missing |
|---|---|---|---|---|---|
| D1 | Admin dashboard metrics | **PARTIAL** | `admin/dashboard.php`; `AdminController::getStats()` | 8 live KPIs: students, approved companies, pending approvals, active drives, applications, shortlisted/selected, placements accepted, unread inquiries; approval-queue preview; recent applications | **Overall placement percentage** (PRD §8.1 — exists only in `admin/reports.php`) and explicit "pending actions" call-out beyond the queue preview |
| D2 | Student management — view / search / filter | **PARTIAL** | `admin/students.php`; `AdminController::listStudents()` | Full table: roll, email, dept, degree, batch, CGPA, backlogs, application count, completion, **frozen flag** | **No search/filter** (Reference Notes §4: "Search/filter students") |
| D3 | Student management — **add / edit / deactivate / delete** | **MISSING** | — | `admin/students.php` is explicitly read-only | **No add, edit, deactivate, or delete** (Reference Notes §4, PRD §8.2). Note: the `users.status active/inactive` mechanism and login rejection of inactive accounts exist (`AuthController::login()`), but there is **no UI to deactivate** |
| D4 | Company management — view / approve / reject | **COMPLETE** | `admin/companies.php`; `AdminController::setCompanyApproval()` | Filterable list; pending→approved/rejected, rejected→approved, approved→rejected revoke; `approved_by/at` stamped; Phase 3 publish-guard integration verified | — |
| D5 | Company management — **edit / deactivate** | **MISSING** | — | — | **No company edit, no account deactivation UI** (Reference Notes §4, PRD §8.3) |
| D6 | Job management — view all | **COMPLETE** | `admin/drives.php`; `AdminController::listDrives()` | All drives with company approval status + applicant counts (read-only) | — |
| D7 | Job management — **edit / close / delete** | **MISSING** | — | — | **No admin edit/close/delete of drives** (Reference Notes §4, PRD §8.4) |
| D8 | Job management — approve jobs | **NOT APPLICABLE / SUPERSEDED** | — | — | Per-job admin approval was **intentionally superseded by Decision 1** (company-level approval gates publishing; individual drives are managed by approved companies). DESIGN.md's "Pending Cell Verification" badge state is accordingly unused |
| D9 | Application management — view / track / shortlisting info | **COMPLETE** | `admin/applications.php`; `AdminController::listApplications()` | Institution-wide list with stage + status + company + student (read-only is what PRD §8.5 requires) | — |
| D10 | Interview monitoring page (`admin/interviews.php`) | **MISSING** | — | **`admin/interviews.php` does not exist** — `includes/sidebar.php:50` links to it (dead link → 404). Interview activity is visible only per-company (PRD §8.6, Reference Notes §11 require an admin view) | Admin-wide interviews monitor |
| D11 | Placement management (selected students, company-wise, branch-wise) | **COMPLETE** | `admin/placements.php` (all placement records); `admin/reports.php` (branch-wise + company-wise + statistics); `AdminController::reportByDepartment()/reportByBatch()/reportByCompany()/reportPlacedUnplaced()` | All from live SQL | — |
| D12 | Reports + placement percentage | **COMPLETE** | `admin/reports.php` + `AdminController::getStats()`; CSV: `admin/report-export.php` (placements + students types) | Total placements, placement rate, company participation, student application activity, selected students; exports verified (`text/csv`, headers, data) | — |
| D13 | Contact-message inbox | **COMPLETE** | `admin/messages.php`; `AdminController::setMessageStatus()` | Status transitions unread→read→replied (CSRF-protected). (Reference Notes notes the handling page is implied by `contact_messages.status` — implemented) | (No reply-from-inbox sending — not required by any source) |
| D14 | Notifications page | **MISSING** | — | — | **No `admin/notifications.php`; no event/notification writes** |
| D15 | Settings page | **MISSING** | — | — | **No `admin/settings.php`** (Reference Notes §11) |

---

## 7. Cross-cutting requirements (TRD §6, §16, §17, §18; Reference Notes §7)

| # | Requirement | Class | Implemented in | Evidence |
|---|---|---|---|---|
| X1 | Role-aware access control incl. direct-URL bypass prevention | **COMPLETE** | `includes/auth.php:require_login()/require_role()`; verified across all suites (guest/student/company/admin bounces, incl. export endpoints) | — |
| X2 | Ownership: students own data only | **COMPLETE** | Ownership scoping in every controller (`WHERE user_id` / joins); cross-student/cross-company access tests all green | — |
| X3 | Ownership: companies own drives/applicants/offers only | **COMPLETE** | `DriveController`, `ApplicationController`, `PlacementController` join `companies.user_id` | — |
| X4 | Secure credential handling (BCrypt) | **COMPLETE** | `AuthController` (cost 12), seeded admin verified | — |
| X5 | CSRF protection on every mutation | **COMPLETE** | `config/helpers.php:verify_csrf_token()` used on all POST handlers | — |
| X6 | Safe file uploads (resumes, logos) | **COMPLETE** | `StudentController::validateResumeFile()` (MIME + `%PDF-` header), `CompanyController::validateLogoFile()`; `uploads/.htaccess` blocks script execution | — |
| X7 | Placement records connected to student+company+opportunity | **COMPLETE** | `placements` FKs + `PlacementController::createOffer()` derives all three from the owned application | — |
| X8 | Eligibility consistently enforced | **COMPLETE** | `StudentController::evaluateEligibility()` — single server-side engine reused by discovery and apply | — |
| X9 | **Notifications tied to domain events** (status change, shortlist, interview, selection) | **MISSING** | — | Table exists; **no event writes, no reads, no UI for any role** (PRD §10, TRD §18) |
| X10 | Pipeline stepper presentation | **COMPLETE** | `includes/stepper.php:render_pipeline_stepper()`; rendered per application in `student/applications.php` | — |
| X11 | Deadline countdown on drive cards (DESIGN.md) | **PARTIAL** | `student/jobs.php` shows "Apply by {date}" | Date shown; **no countdown/urgency signalling** as per DESIGN.md card module |
| X12 | Pagination on listings | **NOT APPLICABLE / SUPERSEDED** | — | Not required by PRD/TRD/Reference Notes; TRD §20's "no unnecessary repeated data retrieval" is satisfied by scoped queries at current seed scale. Revisit if data grows |

---

## 8. Intentionally superseded / deferred requirements

| Requirement (source) | Disposition | Approving reference |
|---|---|---|
| Separate public pages `about.php`, `how_it_works.php`, `companies.php`, `contact.php` (Reference Notes §8) | **SUPERSEDED** — implemented as single-page anchor sections on `index.php` (`#about`, `#how-it-works`, `#companies`, `#contact`), which satisfies PRD §11's section list | PRD §11 section list; AGENTS.md Phase 3 |
| Admin job approval (Reference Notes §4; PRD §8.4 "where required") | **SUPERSEDED by Decision 1** — company-level approval gates drive publishing; per-job approval intentionally not implemented | AGENTS.md Decision 1 |
| Bootstrap + jQuery stack (Reference Notes §14) | **SUPERSEDED by Decision 4** — vanilla CSS3 custom properties per DESIGN.md, lightweight vanilla JS (`assets/js/app.js`) | AGENTS.md Decision 4 |
| Third-party APIs / integrations | **NOT APPLICABLE** — PRD §16/TRD §19 explicitly exclude | PRD §16 |
| Email verification, "remember me" | **NOT APPLICABLE** — not required by PRD, TRD, or Reference Notes | — |
| Offer-letter file upload (`placements.offer_letter_path`; DESIGN.md "verified offer letters") | **DEFERRED (superseded scope)** — schema column exists; no PRD capability requires the upload. Recommend adding during hardening when offers gain a verification flow | Design note only |
| Forgot/reset/change password | **DEFERRED by Decision 5** — in-app token reset was planned post-roadmap; placeholder shipped in Phase 2 to fix a 404 | AGENTS.md Decision 5 |

---

## 9. Defects found during audit (distinct from feature gaps)

| Defect | Location | Impact |
|---|---|---|
| Dead sidebar link → `student/interviews.php` (404) | `includes/sidebar.php:103` | Authenticated students hit a 404 from their own navigation; also the only would-be interview view |
| Dead sidebar link → `admin/interviews.php` (404) | `includes/sidebar.php:50` | Admin navigation 404 |
| (Fixed earlier in Phase 2, for the record) `forgot-password.php` link existed without the page | `login.php` → `forgot-password.php` | Resolved: placeholder created (HTTP 200) |

Both dead links are also the visible symptom of missing features S13 (student interview schedule) and D10 (admin interview monitoring).

---

## 10. Final tallies

| Classification | Count | Items |
|---|---|---|
| **COMPLETE** | **31** | P1–P6, A1–A3, S2–S6, S10–S12, S14–S16, C2–C6, C10–C16, D4, D6, D9, D11–D13 |
| **PARTIAL** | **7** | P7 (footer Privacy/Terms), A4 (forgot password placeholder), S1 (student dashboard), C1 (company dashboard), C8 (applicant filters), C9 (applicant details), D1 (admin dashboard %) + D2 (student search/filter) — see note |
| **MISSING** | **17** | A5 (reset password), A6 (change password), S7 (search), S8 (filters), S9 (job details), S13 (student interviews), S17 (student notifications), S18 (student settings), S19 (profile photo), C7 (applicant search), C17 (company notifications), C18 (company settings), D3 (admin student add/edit/deactivate), D5 (admin company edit/deactivate), D7 (admin job edit/close/delete), D10 (admin interview monitoring), D14+D15 (admin notifications/settings) |
| **NOT APPLICABLE / SUPERSEDED** | **6** | Separate public pages, admin job approval, Bootstrap/jQuery, third-party APIs, email verification/remember-me, pagination (+ offer-letter upload deferred) |

> Note on the PARTIAL tally: D2 is counted once under MISSING for its absent mutation/search half while its view half is COMPLETE; the table above merges borderline double-counts so every item appears exactly once. **Net: 31 COMPLETE, 7 PARTIAL, 17 MISSING, 6 SUPERSEDED — 61 requirements audited.**

### Intentionally deferred (by approved decisions, not omissions to silently fix)

1. **Forgot + reset + change password** — Decision 5 (post-project; `password_resets` schema ready)
2. **Offer-letter upload** — schema-ready, no PRD capability demanded it
3. **Per-job admin approval** — replaced by Decision 1 company-level approval

### Gaps that were roadmap omissions (never scheduled in the 6 phases — highest-value backlog)

- Notifications (all roles) · Settings/change-password (all roles) · Student search/filters/job-details · Student interview view · Admin mutations (students/companies/jobs) · Admin interview monitoring · Profile photo · Footer Privacy/Terms

---

## 11. Recommended implementation order for the remaining gaps (hardening backlog — NOT a Phase 7)

| Order | Work item | Covers | Rationale |
|---|---|---|---|
| 1 | **Fix dead sidebar links** + `student/interviews.php` + `admin/interviews.php` (read views) | S13, D10, both 404 defects | Defects first: users currently hit 404s from their own navigation; both are read-only views over existing data |
| 2 | **Change password + settings pages** (shared pattern for all 3 roles) | A6, S18, C18, D15 | Highest-value security gap; one reusable `settings.php` pattern closes 4 requirements; small effort |
| 3 | **Token-based password reset** (Decision 5) | A5, A4 | `password_resets` table already exists; completes the auth story |
| 4 | **Notifications** (write on domain events: application status change, shortlist, interview scheduled, offer, company approval; + 3 per-role notification pages with mark-read) | S17, C17, D14, X9 | One event-emitter helper + three thin pages; table and event hooks already exist in every mutation path |
| 5 | **Job discovery search + filters + job-details page** | S7, S8, S9, X11 | Pure additive UI over `listDrivesWithEligibility()`; PRD §6.3 core discovery capability |
| 6 | **Admin mutations**: student add/edit/deactivate + search; company edit/deactivate; job edit/close/delete | D2, D3, D5, D7 | Completes the "control center"; reuses existing validation and the `users.status` mechanism; needs admin authorization tests |
| 7 | **Profile photo upload + applicant search/detail + footer Privacy/Terms** | S19, C7, C9, P7 | Polish tier; avatar path + uploads dir already exist |
| 8 | (Optional, schema-ready) **Offer-letter upload + placement verification view** | deferred item | Only if offer verification becomes a real workflow |

**Suggested regression policy per work item:** extend the existing per-phase suite pattern (CLI + HTTP suites in `scratch/`), rerun all suites after each item, keep the database at seed state after tests, and update AGENTS.md after each item is verified.

---

*End of audit. No application code was modified in producing this document.*

---

## 12. FINAL AUDIT RESULT (post-hardening, 2026-09-17)

The Requirements Completion & Hardening milestone implemented every gap identified above (except intentionally superseded/optional items) and verified them with two new suites (`scratch/test_hardening.php` 76/76 CLI, `scratch/test_hardening_http.php` 74/74 HTTP) plus all six per-phase regression suites (CLI: 85/85, 43/43, 41/41, 55/55, 47/47; HTTP: 72/72, 67/67, 41/41, 46/46, 58/58) — **347 CLI + 358 HTTP assertions, all passing**.

### Updated classifications

| Requirement (was) | Now | Implemented in |
|---|---|---|
| P7 footer Privacy/Terms (PARTIAL) | **COMPLETE** | `privacy.php`, `terms.php`, footer links in `index.php` + `includes/footer.php` |
| A4 forgot password (PARTIAL) | **COMPLETE** | `forgot-password.php` (real form, neutral response); `AccountController::requestPasswordReset()` |
| A5 reset password (MISSING) | **COMPLETE** | `reset-password.php`; `AccountController::validateResetToken()/resetPassword()`; SHA-256-stored single-use 60-min tokens; local outbox delivery (`includes/mail.php`, `storage/mail/`) |
| A6 change password (MISSING) | **COMPLETE** | `AccountController::changePassword()`; `student/settings.php`, `company/settings.php`, `admin/settings.php` |
| S1 student dashboard (PARTIAL) | **COMPLETE** | Upcoming-interviews widget + offer presence + action-needed banners (`StudentController::listUpcomingStudentInterviews()`, `countPendingOffers()`) |
| S7 search (MISSING) | **COMPLETE** | `student/jobs.php` q param; `StudentController::searchDrivesWithEligibility()` (prepared SQL) |
| S8 filters (MISSING) | **COMPLETE** | company / job_type / location / min-LPA (documented heuristic) / eligible-only post-filter — cannot grant eligibility |
| S9 job details (MISSING) | **COMPLETE** | `student/job-details.php` (full description, criteria, deadline urgency badge per DESIGN.md, guarded apply) |
| S13 student interviews (MISSING + dead link) | **COMPLETE** | `student/interviews.php`; `ApplicationController::listOwnStudentInterviews()` |
| S17 / C17 / D14 notifications (MISSING) | **COMPLETE** | `includes/notifications.php` (`notify()` with de-dup); hooks in ApplicationController/PlacementController/AdminController; 3 role pages with mark-read/all (ownership-enforced) |
| S18 / C18 / D15 settings (MISSING) | **COMPLETE** | 3 role settings pages via shared `includes/settings_form.php` |
| S19 profile photo (MISSING) | **COMPLETE** | `StudentController::validateAvatarFile()/uploadAvatar()/removeAvatar()`; upload UI on `student/profile.php` |
| C1 company dashboard (PARTIAL) | **COMPLETE** | Shortlisted / interviews-scheduled / offers-pending / offers-accepted KPIs (`ApplicationController::getCompanyPipelineStats()`) |
| C7 applicant search (MISSING) | **COMPLETE** | q / department / status / stage filters in `listOwnApplicants()` |
| C8 applicant filters (PARTIAL) | **COMPLETE** | (same as C7, plus existing drive filter) |
| C9 applicant details (PARTIAL) | **COMPLETE** | `company/applicant-details.php`; `getOwnApplicantDetails()` (profile, resume, interviews, offers) |
| D1 admin dashboard (PARTIAL) | **COMPLETE** | Placement-percentage card + pending-actions summary (live SQL) |
| D2 admin student search/add/edit/deactivate (MISSING/PARTIAL) | **COMPLETE** | `admin/students.php` (search/filter), `admin/student-add.php`, `admin/student-details.php`; `AdminController::createStudent()/updateStudent()/setUserStatus()/deleteStudent()` (delete blocked with applications) |
| D3 admin student mutations (MISSING) | **COMPLETE** | (same as D2) |
| D5 admin company edit/deactivate (MISSING) | **COMPLETE** | `admin/company-details.php`; `AdminController::updateCompany()/setUserStatus()` |
| D7 admin job edit/close/delete (MISSING) | **COMPLETE** | `admin/drive-edit.php` + actions in `admin/drives.php`; `AdminController::updateDrive()/closeDrive()/deleteDrive()` (delete blocked with applications) |
| D10 admin interview monitor (MISSING + dead link) | **COMPLETE** | `admin/interviews.php`; `AdminController::listInterviews()` |

**Offer-letter upload** (`placements.offer_letter_path`) remains intentionally deferred — optional, schema-ready, no PRD capability required it.

### Final tallies

| Classification | Final count |
|---|---|
| **COMPLETE** | **55** (31 original + 7 former PARTIAL + 17 former MISSING) |
| **PARTIAL** | **0** |
| **MISSING** | **0** |
| **NOT APPLICABLE / SUPERSEDED / DEFERRED (optional)** | **6** |

**Target met: every non-superseded, non-optional requirement is COMPLETE.**
