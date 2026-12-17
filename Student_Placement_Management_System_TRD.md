# Technical Requirements Document (TRD)
## Student Placement Management System

**Product Name:** CampusHire
**Document Purpose:** Describe the technical/product architecture, responsibilities, boundaries, and quality expectations needed to realize the PRD. This document intentionally avoids prescribing line-by-line code or forcing a specific implementation technique where the coding agent can make the appropriate decision.

---

## 1. Technical Objective

Provide a maintainable web application that supports the placement lifecycle defined in the PRD while keeping the implementation understandable, modular, and appropriate for the project's intended PHP/MySQL environment.

The technical solution should preserve a clear separation between:
- Presentation and user interaction
- Application/business behavior
- Data persistence
- Authentication and authorization
- Shared UI and reusable concerns

The exact code-level implementation is intentionally left to the coding agent.

## 2. Expected Technology Context

The current project direction is based on:
- HTML5
- CSS3
- JavaScript
- jQuery
- PHP
- MySQL
- Apache / XAMPP

This stack is sufficient for the core system described by the PRD. fileciteturn1file1L670-L688

External APIs are not a requirement of the current product scope.

## 3. Architectural Intent

The application should be organized around clear domain responsibilities rather than a large collection of tightly coupled page-specific logic.

At a high level:

**User Interface → Application/Business Rules → Data → Persistent Storage**

Cross-cutting concerns such as authentication, authorization, validation, notifications, and shared UI behavior should remain clearly separated from role-specific business behavior.

The final implementation may realize this intent using the design pattern selected by the project owner/coding agent. The exact named pattern is not forced by this TRD because the referenced pattern notes were not included in the supplied files.

## 4. Role and Access Model

The system has three authenticated roles:
- Admin / Placement Cell
- Student
- Company / Recruiter

Public users have access only to public-facing experiences.

Admin signup should not be exposed publicly. Admin access is controlled separately from student/company registration. The supplied project specification explicitly defines Student and Company signup while keeping Admin on login access. fileciteturn1file1L259-L279

Access decisions must be role-aware throughout the application so that a user can only perform actions appropriate to the authenticated role.

## 5. Authentication Requirements

The system must support a credential-based authentication journey:

**Landing → Login/Register → Credentials → Authentication → Role Workspace**

Expected account capabilities:
- Registration for Student and Company
- Login
- Logout
- Session persistence while authenticated
- Password change
- Password recovery where included in the product scope

The user's role must be established from the account context and determine the destination and available operations.

## 6. Authorization Requirements

Authorization is a product-level rule, not only a page-navigation rule.

Examples:
- Students manage their own placement profile and applications.
- Companies manage their own company and drive information and their applicant workflow.
- Admin manages institution-wide placement information and approvals.
- Public users cannot access protected role workspaces.

The implementation should prevent unauthorized operations even when a user attempts to bypass normal navigation.

## 7. Domain/Data Model

The current project blueprint defines these major data structures:

### Identity and access
- roles
- users

### Student and organization data
- students
- companies

### Placement lifecycle
- jobs
- applications
- interviews
- placements

### Supporting information
- notifications
- password_resets
- contact_messages

The supplied specification documents the intended fields and relationships for these tables. fileciteturn1file1L450-L602

## 8. Core Data Relationships

The product should preserve the following conceptual relationships:

- A user has one role context.
- A student is associated with a user account.
- A company is associated with a user account.
- A company owns placement jobs/drives.
- A student creates applications against jobs/drives.
- An application progresses through placement stages and may have interviews.
- A successful application can result in a placement record.
- A user may receive notifications.

The exact relational implementation remains an implementation concern, but these domain relationships must be preserved.

## 9. Placement State Model

The system should represent placement progression as a meaningful state journey rather than disconnected records.

A representative lifecycle is:

**Applied → Assessment/Review → Shortlisted → Interview Stage(s) → Selected → Placed**

The specific stages can vary by drive. The system should support understandable status presentation and progression without making the user infer the current state from unrelated records.

The provided design reference specifically defines an application pipeline stepper with completed, active, and upcoming states. fileciteturn1file0L240-L244

## 10. Dashboard Technical Expectations

Each role requires role-specific dashboard data aggregation.

### Student dashboard
Should be able to surface:
- Profile completeness
- Application counts
- Shortlisted count
- Upcoming interviews
- Active placement opportunities
- Application/placement progress

### Company dashboard
Should be able to surface:
- Active drives
- Applicant volume
- Shortlist volume
- Interview stages
- Selected/offered candidates
- Pending recruiter actions

### Admin dashboard
Should be able to surface:
- Total students
- Total companies
- Active drives
- Applications
- Placements
- Placement percentage
- Department/branch progress
- Pending approvals/actions
- Recent placement activity

Dashboard visuals may include cards, progress indicators, pipeline views, activity feeds, and charts where visual comparison adds value.

## 11. Reporting and Visualization

Reports and dashboard charts should communicate information, not decorate the page.

Suitable visualizations include:
- Placement progress toward a target
- Branch-wise placement comparison
- Application pipeline distribution
- Recruiter/drive participation
- Status breakdowns
- Simple trend information where sufficient data exists

Avoid unnecessary charts when a metric card, table, or progress indicator communicates the information more clearly.

## 12. UI / Design System Alignment

The technical implementation must support the supplied design system rather than invent a conflicting visual language.

The reference design uses a Modern Precision & Refined Minimalism direction with institutional credibility, high information clarity, and controlled visual hierarchy. fileciteturn1file0L142-L151

Key system expectations include:
- Deep cobalt/blue for primary interaction anchors
- Bright blue for active/focused states
- Emerald for success and placed states
- Amber for review/pending states
- Crimson for errors/rejections
- White cards over a light neutral canvas
- Clear borders and restrained elevation
- Consistent rounded cards and pill-shaped status badges
- Hanken Grotesk for headlines and Inter for body/metadata
- Responsive layouts from mobile through desktop

The detailed values are defined in the supplied `Design.md` and should be treated as the visual source of truth. fileciteturn1file0L153-L205

## 13. Responsive Experience

The supplied design direction is mobile-first and describes responsive reflow for wider screens, including larger content grids and navigation structures for administrative/recruiter experiences. fileciteturn1file0L178-L185

Therefore the implementation should preserve:
- Mobile usability
- Clear touch targets
- Responsive cards and data sections
- Appropriate desktop information density
- Usable navigation at each supported viewport

The exact responsive implementation is left to the coding agent.

## 14. Component and Interaction Expectations

The system should support reusable interface concepts such as:
- Buttons
- Form fields
- Status badges
- Cards
- Placement drive modules
- Lists and activity feeds
- Pipeline steppers
- Dashboard metric cards
- Tables/data lists
- Notifications
- Dialogs/modals where needed

The supplied design specification defines these component behaviors and visual expectations. fileciteturn1file0L207-L244

## 15. File and Module Organization Intent

The final codebase should keep the major product areas understandable:
- Public/landing experience
- Authentication
- Student workspace
- Company/recruiter workspace
- Admin/placement-cell workspace
- Shared UI and shared application concerns
- Data configuration/persistence concerns
- Asset management

The exact folder names and final structure are intentionally not fixed in this TRD. The project owner will provide the preferred folder structure, and the coding agent should align the implementation to it rather than generating an unnecessarily large architecture.

## 16. Validation and Data Integrity

The system should maintain trustworthy placement information.

At the product level this means:
- Required data should be validated.
- Invalid or incomplete actions should not create misleading placement records.
- Eligibility-related information should be treated consistently.
- Application status should remain coherent with the placement lifecycle.
- Interview records should remain connected to the corresponding application.
- Placement records should remain connected to the selected student, company, and opportunity.

## 17. Security Expectations

The system should protect user accounts and role boundaries.

Expected security concerns include:
- Secure credential handling
- Protected authenticated sessions
- Role-based authorization
- Validation of user input
- Safe handling of uploaded resumes/profile assets
- Prevention of unauthorized modification of another user's placement information

The exact security mechanisms are implementation details and should follow appropriate practices for the chosen stack.

## 18. Notifications and Activity

Notifications should be connected to meaningful domain events such as:
- Application status changes
- Shortlisting
- Interview scheduling
- Selection/placement updates
- Administrative notices

Activity feeds should help a role understand what changed without replacing the core record/history views.

## 19. External Integrations

No external API integration is required for the core release.

The architecture should not introduce API complexity merely for the sake of having APIs. External integrations can be considered later if a real product requirement appears.

## 20. Non-Functional Expectations

### Usability
The system should be easy to scan and understand for users who are managing placement activity under time pressure.

### Maintainability
The implementation should be organized so that changes to one role or domain area do not unnecessarily destabilize unrelated areas.

### Consistency
The same concepts should behave and appear consistently across the three role experiences.

### Performance
Common dashboard and listing experiences should feel responsive and should avoid unnecessary work or repeated data retrieval.

### Reliability
Placement, application, interview, and selection information should remain internally consistent.

## 21. Technical Acceptance Criteria

A technical implementation is acceptable when:
1. The PRD workflows can be completed end-to-end.
2. Role boundaries are enforced.
3. Core placement entities remain relationally consistent.
4. Dashboards show meaningful data for each role.
5. The UI follows the supplied design direction rather than diverging into a generic template.
6. The application works across the intended responsive layouts.
7. The codebase remains understandable and aligned with the owner-supplied folder structure.
8. No unnecessary external API dependency is introduced.

## 22. Implementation Freedom

This TRD intentionally leaves implementation decisions to the coding agent wherever the product requirements do not require a specific approach.

The agent may decide:
- Exact class/function boundaries
- Exact PHP organization
- Exact query strategy
- Exact JavaScript/jQuery structure
- Exact charting approach
- Exact form-handling approach
- Exact reusable-component mechanism

Those choices must satisfy the PRD, preserve the domain model, respect the design system, and avoid unnecessary architectural complexity.

## 23. Source-of-Truth Hierarchy

When implementing the project, use the documents in this order:

1. **PRD** — product behavior, goals, scope, roles, workflows, and expected outcomes.
2. **TRD** — technical/product architecture, constraints, quality expectations, and domain model.
3. **Design.md** — visual system, interaction presentation, typography, colors, spacing, responsive direction, and component guidance.
4. **Reference HTML/screens** — visual and interaction inspiration; do not copy them literally.

## 24. Final Technical Principle

**Build only as much architecture as the product needs, but keep the product's responsibilities clearly separated.**
