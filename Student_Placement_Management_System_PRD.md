# Product Requirements Document (PRD)
## Student Placement Management System

**Product Name:** CampusHire
**Product Type:** College Student Placement Management System
**Primary Users:** Students, Companies/Recruiters, Placement Cell/Admin
**Document Purpose:** Define the product problem, users, goals, workflows, capabilities, and expected behavior. This document intentionally avoids prescribing implementation code.

---

## 1. Product Overview

CampusHire is a centralized placement management platform for a college. It brings students, companies/recruiters, and the placement cell into one system to manage placement opportunities, applications, interviews, selection stages, and placement outcomes.

The product begins with a public landing page. From there, users enter the appropriate authentication flow. Students and companies can register and log in, while the admin/placement-cell account uses login access. After authentication, each role is taken to its own dashboard and role-specific workspace.

The product should make placement activity easy to understand, track, and act on rather than forcing users to depend on disconnected lists, messages, spreadsheets, or manual status tracking.

## 2. Problem Statement

College placement activity involves several parties with different responsibilities:

- Students need to discover suitable drives, understand eligibility, apply, and track their progress.
- Companies/recruiters need to publish drives, review applicants, manage shortlists, and coordinate interview stages.
- Placement officers need centralized oversight of students, companies, drives, applications, approvals, interviews, and final placements.

Without a unified workflow, placement information becomes fragmented and difficult to track. The system solves this by creating a single source of truth for the placement lifecycle.

## 3. Product Goals

1. Centralize placement information and activity.
2. Give each role a focused experience based on its responsibilities.
3. Make the placement lifecycle visible from opportunity discovery through final selection.
4. Reduce ambiguity around eligibility, application status, interview stages, and placement outcomes.
5. Provide dashboards that surface the most important information immediately.
6. Present placement data in a credible, calm, and professional institutional interface.

## 4. Primary User Roles

### 4.1 Student
A student uses CampusHire to maintain a placement profile, discover opportunities, apply to eligible drives, and track application/interview/placement progress.

### 4.2 Company / Recruiter
A company uses CampusHire to manage its company profile, create placement drives/jobs, review applicants, shortlist candidates, and coordinate interviews and outcomes.

### 4.3 Admin / Placement Cell
The admin is the central operational role responsible for overseeing students, companies, drives, applications, interviews, and placement statistics.

### 4.4 Public Visitor
A public visitor can access the landing page and public informational sections before entering authentication.

## 5. Product Entry and Authentication Flow

The required top-level flow is:

**Landing Page → Login/Register → Role → Authentication → Role Dashboard**

### Public entry
- Landing page
- About
- How it works
- Companies
- Contact
- Login
- Register

### Registration
- Student registration
- Company registration
- Admin registration is not public

### Login
- User authenticates with credentials.
- The authenticated user reaches the dashboard appropriate to the account role.

### Access expectation
- Authenticated users remain within the capabilities of their role.
- Unauthenticated users do not enter protected role workspaces.

## 6. Student Requirements

### 6.1 Student Authentication
The student can:
- Register
- Log in
- Log out
- Change password
- Use password recovery where supported

### 6.2 Student Profile
The student can manage:
- Personal information
- College information
- Course and branch
- Academic details
- Skills
- Resume
- Profile photo
- Profile completion status

### 6.3 Opportunity Discovery
The student can:
- View available placement drives/jobs
- Search opportunities
- Filter opportunities by relevant criteria such as company, job type, location, salary, and eligibility
- Open detailed information for an opportunity

### 6.4 Applications
The student can:
- Apply to an eligible opportunity
- View submitted applications
- Track application status
- View relevant application details
- Withdraw an application where the business process permits it

### 6.5 Interviews and Placement Progress
The student can:
- View interview schedules
- See shortlisted opportunities
- Follow application stages
- See final selection status
- View placement history

### 6.6 Student Dashboard
The dashboard should answer, at a glance:
- How complete is my profile?
- How many opportunities have I applied to?
- How many are shortlisted?
- What interviews are upcoming?
- What is the current state of my applications?
- Do I have an offer/placement?

The visual language may use metric cards, status indicators, progress elements, application pipeline views, and selected charts where they improve comprehension.

## 7. Company / Recruiter Requirements

### 7.1 Company Authentication
The company can:
- Register
- Log in
- Log out
- Change password

### 7.2 Company Profile
The company can manage:
- Company name
- Industry
- Description
- Website
- Location
- Contact information
- Company branding/logo

### 7.3 Job / Drive Management
The company can:
- Create a job/placement drive
- Edit a drive
- View active and previous drives
- Close a drive when appropriate
- Provide role, eligibility, location, compensation, vacancy, and application-deadline information

### 7.4 Applicant Management
The company can:
- View applicants
- Search applicants
- Filter applicants
- Open student profiles
- Review resumes
- Shortlist candidates
- Reject candidates

### 7.5 Interview Management
The company can:
- Schedule interviews
- Set date/time
- Define online or offline mode
- Provide meeting link or venue
- Update interview outcome/status

### 7.6 Recruiter Dashboard
The dashboard should answer:
- How many active drives are running?
- How many candidates have applied?
- How many are shortlisted?
- What stage is the recruitment pipeline in?
- What interviews/actions need attention?
- What offers/selections have been made?

The dashboard can use cards, pipeline summaries, stage progress, prioritized applicant lists, and selected analytical charts.

## 8. Admin / Placement Cell Requirements

### 8.1 Admin Dashboard
The admin dashboard should surface:
- Total students
- Total companies
- Active jobs/drives
- Total applications
- Placements
- Overall placement percentage
- Important pending actions
- Current placement progress
- Recent activity/alerts where useful

The dashboard should function as a central operational console rather than a plain table of records.

### 8.2 Student Management
Admin can:
- Add students
- View students
- Edit student information
- Deactivate students
- Search/filter students

### 8.3 Company Management
Admin can:
- View companies
- Approve companies
- Reject companies
- Edit company information
- Deactivate companies

### 8.4 Drive / Job Management
Admin can:
- View all drives/jobs
- Approve jobs where required
- Edit jobs
- Close jobs
- Delete jobs

### 8.5 Application Management
Admin can:
- View all applications
- Track application status
- Monitor shortlisting activity

### 8.6 Interview Management
Admin can:
- Monitor scheduled interviews
- Review interview activity and outcomes

### 8.7 Placement Management
Admin can:
- View selected students
- View company-wise placements
- View branch-wise placements
- View placement statistics

### 8.8 Reports
Admin can view placement-oriented information such as:
- Total placements
- Placement percentage
- Company participation
- Student application activity
- Selected students

## 9. Core Placement Lifecycle

The product should support a clear end-to-end lifecycle:

**Company/Drive → Eligibility → Application → Shortlist → Assessment/Interview stages → Selection → Placement**

The exact stage names may vary by drive, but the user should always be able to understand the current stage and what comes next.

A pipeline/stepper presentation is appropriate for showing progress through stages such as Applied, Assessment, Technical Interview, HR, and Placed.

## 10. Notifications and Activity

The system should provide user-relevant notifications for meaningful events such as:
- Application status changes
- Shortlisting
- Interview schedules
- Interview updates
- Selection/offer updates
- Administrative or placement-cell notices

Activity feeds may be used where they help users understand recent changes without opening multiple sections.

## 11. Landing Page Requirements

The public landing page should introduce the product and establish trust before authentication.

Expected areas:
- Brand/logo
- Product positioning
- Home
- About
- How it works
- Companies
- Contact
- Login
- Register
- Footer information

The landing experience should feel institutional, credible, modern, and professional rather than like a generic student portal.

## 12. Dashboard Presentation Requirements

Dashboards are a major part of the product experience.

### Shared dashboard principles
- Show high-value metrics first.
- Use cards for key counts/statuses.
- Use visual progress for milestones and profile/application completion.
- Use charts only when a trend or comparison is easier to understand visually.
- Prioritize actions and deadlines.
- Avoid turning dashboards into dense spreadsheet screens.

### Student visual priorities
Profile completion, application counts, interview timeline, active opportunities, and placement progress.

### Recruiter visual priorities
Active drives, applicant funnel, shortlisting, interview stages, and actions requiring attention.

### Admin visual priorities
Placement milestone, cohort/branch progress, company participation, applications, approvals, placements, and institutional alerts.

## 13. Design Direction

The design reference establishes a **Modern Precision & Refined Minimalism** direction focused on institutional credibility, calm information density, and rapid decision-making. fileciteturn1file0L142-L151

The interface should use:
- Light neutral surfaces
- Deep cobalt/blue as the primary interaction anchor
- Emerald for success/placed/verified states
- Amber for review/pending states
- Crimson for destructive/error states
- Strong typographic hierarchy
- Structured cards and metadata
- Clear status chips
- Restrained motion and visual effects

The provided design system uses Hanken Grotesk for headlines and Inter for body/metadata, with a mobile-first layout and responsive reflow for larger screens. fileciteturn1file0L169-L185

The provided reference interfaces demonstrate the intended information density and hierarchy for administrative analytics, recruiter applications/pipelines, and student placement-drive views. They should be treated as inspiration and product-quality reference, not as screens to copy literally. fileciteturn1file2L808-L820 fileciteturn1file3L939-L951 fileciteturn1file4L1069-L1082

## 14. Core Business Entities

The product concept currently includes these primary entities:
- Users
- Roles
- Students
- Companies
- Jobs/Drives
- Applications
- Interviews
- Placements
- Notifications
- Password reset records
- Contact messages

The current project blueprint documents these entities and their intended information. fileciteturn1file1L450-L602

## 15. Success Criteria

The product succeeds when:
1. A visitor can understand the product from the landing page.
2. A student can register, build a profile, discover a relevant drive, apply, and track progress.
3. A company can register, publish a drive, review applicants, shortlist candidates, and manage interview stages.
4. An admin can oversee the complete placement operation from one dashboard/workspace.
5. Placement status is visible and understandable throughout the lifecycle.
6. The interface looks consistent across all three roles and remains easy to scan.

## 16. Scope Boundary

### Included
- Public landing experience
- Student, company, and admin role experiences
- Authentication and role-based access
- Profiles
- Placement drives/jobs
- Applications
- Shortlisting
- Interviews
- Placements
- Notifications/activity
- Dashboards and placement reporting

### Not required by this PRD
This PRD does not require external third-party APIs, AI capabilities, payment systems, or other unrelated platform integrations.

## 17. Product Principle

**One placement lifecycle, three focused experiences, one trusted source of truth.**
