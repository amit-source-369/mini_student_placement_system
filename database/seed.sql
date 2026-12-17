-- ========================================================
-- CampusHire — College Student Placement Management System
-- Initial Seed Data
-- ========================================================

USE `campushire_db`;

-- 1. Seed Roles
INSERT INTO `roles` (`id`, `name`) VALUES
(1, 'admin'),
(2, 'student'),
(3, 'company')
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`);

-- Common test password for all seeded accounts: "Password@123"
-- BCrypt Hash: $2y$10$7ur7zUfbeJG6.IvMpaJP3eptYGoMBafIwR5YHN6q1rJzCODoQzwnS

-- 2. Seed Users
-- User 1: Admin
-- User 2: TechCorp Solutions (Approved Recruiter)
-- User 3: Apex Cloud Innovations (Approved Recruiter)
-- User 4: NextGen Robotics (Pending Recruiter)
-- User 5: Aarav Sharma (Student)
-- User 6: Priya Patel (Student)
-- User 7: Rohan Verma (Student)

INSERT INTO `users` (`id`, `role_id`, `email`, `password_hash`, `status`, `created_at`) VALUES
(1, 1, 'admin@campushire.edu', '$2y$10$7ur7zUfbeJG6.IvMpaJP3eptYGoMBafIwR5YHN6q1rJzCODoQzwnS', 'active', NOW()),
(2, 3, 'recruiter@techcorp.com', '$2y$10$7ur7zUfbeJG6.IvMpaJP3eptYGoMBafIwR5YHN6q1rJzCODoQzwnS', 'active', NOW()),
(3, 3, 'careers@apexcloud.io', '$2y$10$7ur7zUfbeJG6.IvMpaJP3eptYGoMBafIwR5YHN6q1rJzCODoQzwnS', 'active', NOW()),
(4, 3, 'hiring@nextgenrobotics.com', '$2y$10$7ur7zUfbeJG6.IvMpaJP3eptYGoMBafIwR5YHN6q1rJzCODoQzwnS', 'pending_approval', NOW()),
(5, 2, 'aarav.sharma@college.edu', '$2y$10$7ur7zUfbeJG6.IvMpaJP3eptYGoMBafIwR5YHN6q1rJzCODoQzwnS', 'active', NOW()),
(6, 2, 'priya.patel@college.edu', '$2y$10$7ur7zUfbeJG6.IvMpaJP3eptYGoMBafIwR5YHN6q1rJzCODoQzwnS', 'active', NOW()),
(7, 2, 'rohan.verma@college.edu', '$2y$10$7ur7zUfbeJG6.IvMpaJP3eptYGoMBafIwR5YHN6q1rJzCODoQzwnS', 'active', NOW())
ON DUPLICATE KEY UPDATE `email`=VALUES(`email`);

-- 3. Seed Companies
INSERT INTO `companies` (`id`, `user_id`, `name`, `industry`, `website`, `location`, `contact_person`, `contact_phone`, `description`, `approval_status`, `approved_by`, `approved_at`, `created_at`) VALUES
(1, 2, 'TechCorp Solutions', 'Information Technology & Software', 'https://techcorp-demo.com', 'Bengaluru, Karnataka', 'Vikram Malhotra', '+91 9876543210', 'Global enterprise software company specializing in distributed systems, fintech services, and cloud engineering solutions.', 'approved', 1, NOW(), NOW()),
(2, 3, 'Apex Cloud Innovations', 'Cloud Infrastructure & AI', 'https://apexcloud-demo.io', 'Hyderabad, Telangana', 'Sneha Kulkarni', '+91 9812345678', 'Leading cloud migration, kubernetes orchestration, and data engineering consulting firm for modern enterprises.', 'approved', 1, NOW(), NOW()),
(3, 4, 'NextGen Robotics', 'Robotics & Embedded Systems', 'https://nextgenrobotics-demo.org', 'Pune, Maharashtra', 'Anil Deshmukh', '+91 9988776655', 'Autonomous robotics and industrial IoT manufacturer developing autonomous mobile robots for warehouses.', 'pending', NULL, NULL, NOW())
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`);

-- 4. Seed Students
INSERT INTO `students` (`id`, `user_id`, `roll_number`, `first_name`, `last_name`, `phone`, `gender`, `dob`, `department`, `degree`, `batch_year`, `cgpa`, `tenth_percentage`, `twelfth_percentage`, `active_backlogs`, `skills`, `profile_complete_pct`, `is_application_frozen`, `created_at`) VALUES
(1, 5, 'CS2022001', 'Aarav', 'Sharma', '+91 9123456780', 'male', '2004-05-14', 'Computer Science & Engineering', 'B.Tech', 2026, 8.85, 92.40, 89.60, 0, 'Java, Spring Boot, MySQL, React, Docker, Git', 90, 0, NOW()),
(2, 6, 'IT2022045', 'Priya', 'Patel', '+91 9123456781', 'female', '2004-09-22', 'Information Technology', 'B.Tech', 2026, 9.15, 95.20, 93.80, 0, 'Python, Django, AWS, Machine Learning, PostgreSQL, REST APIs', 95, 0, NOW()),
(3, 7, 'EC2022018', 'Rohan', 'Verma', '+91 9123456782', 'male', '2003-12-05', 'Electronics & Communication Engineering', 'B.Tech', 2026, 7.30, 84.50, 81.20, 1, 'C, Embedded Systems, IoT, Python, MATLAB', 80, 0, NOW())
ON DUPLICATE KEY UPDATE `roll_number`=VALUES(`roll_number`);

-- 5. Seed Placement Jobs / Drives
INSERT INTO `jobs` (`id`, `company_id`, `title`, `job_type`, `description`, `location`, `salary_package`, `vacancies`, `min_cgpa`, `max_backlogs`, `allowed_departments`, `eligible_batch_years`, `deadline`, `drive_date`, `status`, `created_at`) VALUES
(1, 1, 'Associate Software Development Engineer (SDE-1)', 'full_time', 'We are looking for enthusiastic software engineering graduates to build resilient microservices, design database architectures, and deliver clean, scalable backend code.', 'Bengaluru / Hybrid', 'INR 12.0 LPA', 8, 7.50, 0, 'Computer Science & Engineering,Information Technology', '2026', DATE_ADD(NOW(), INTERVAL 25 DAY), DATE_ADD(NOW(), INTERVAL 30 DAY), 'active', NOW()),
(2, 2, 'Cloud Operations & DevOps Intern', 'internship_plus_fte', 'Opportunity for final-year students interested in cloud infrastructure, CI/CD pipelines, Docker containers, and automated deployment architectures.', 'Hyderabad / On-site', 'INR 35,000 / month (FTE: INR 9.5 LPA)', 5, 7.00, 0, 'Computer Science & Engineering,Information Technology,Electronics & Communication Engineering', '2026', DATE_ADD(NOW(), INTERVAL 18 DAY), DATE_ADD(NOW(), INTERVAL 22 DAY), 'active', NOW()),
(3, 1, 'Quality Assurance & Automation Engineer', 'full_time', 'Seeking candidates with strong coding foundations in Java/Python and experience with test automation frameworks such as Selenium and Postman.', 'Pune / Bengaluru', 'INR 7.5 LPA', 4, 6.50, 1, 'Computer Science & Engineering,Information Technology,Electronics & Communication Engineering', '2026', DATE_ADD(NOW(), INTERVAL 14 DAY), DATE_ADD(NOW(), INTERVAL 20 DAY), 'active', NOW())
ON DUPLICATE KEY UPDATE `title`=VALUES(`title`), `salary_package`=VALUES(`salary_package`), `description`=VALUES(`description`);

-- 6. Seed Sample Applications
INSERT INTO `applications` (`id`, `job_id`, `student_id`, `resume_path`, `current_stage`, `status`, `notes`, `applied_at`) VALUES
(1, 1, 1, 'uploads/resumes/sample_aarav_sharma_resume.pdf', 'technical_interview', 'in_progress', 'Qualified online coding round with top percentile score.', DATE_SUB(NOW(), INTERVAL 5 DAY)),
(2, 2, 2, 'uploads/resumes/sample_priya_patel_resume.pdf', 'assessment', 'in_progress', 'Application reviewed and shortlisted for Online Technical Assessment.', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(3, 3, 3, 'uploads/resumes/sample_rohan_verma_resume.pdf', 'applied', 'in_progress', 'Submitted application awaiting recruiter initial review.', DATE_SUB(NOW(), INTERVAL 1 DAY))
ON DUPLICATE KEY UPDATE `current_stage`=VALUES(`current_stage`);

-- 7. Seed Sample Interview Schedule
INSERT INTO `interviews` (`id`, `application_id`, `round_name`, `round_order`, `scheduled_at`, `duration_minutes`, `mode`, `venue_or_link`, `instructions`, `status`, `outcome`, `feedback`, `created_at`) VALUES
(1, 1, 'Technical Round 1 (Data Structures & Backend Architecture)', 2, DATE_ADD(NOW(), INTERVAL 2 DAY), 60, 'online', 'https://meet.google.com/xyz-tech-round', 'Please ensure camera is turned on. Keep your coding IDE and microphone ready.', 'scheduled', 'pending', NULL, NOW())
ON DUPLICATE KEY UPDATE `round_name`=VALUES(`round_name`);

-- 8. Seed Notifications
INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `link`, `is_read`, `created_at`) VALUES
(1, 5, 'Interview Scheduled: TechCorp Solutions', 'Your Technical Round 1 for Associate Software Development Engineer is scheduled for 2 days from now.', 'info', 'student/interviews.php', 0, NOW()),
(2, 1, 'New Company Registration Pending Approval', 'NextGen Robotics has registered and requires verification by the Placement Cell.', 'warning', 'admin/companies.php', 0, NOW()),
(3, 6, 'Application Status Updated: Apex Cloud', 'Your application for Cloud Operations Intern has moved to the Online Assessment stage.', 'info', 'student/applications.php', 0, NOW())
ON DUPLICATE KEY UPDATE `title`=VALUES(`title`), `message`=VALUES(`message`);

-- 9. Seed Contact Inquiries
INSERT INTO `contact_messages` (`id`, `name`, `email`, `subject`, `message`, `status`, `created_at`) VALUES
(1, 'Dr. Ramesh Nair', 'r.nair@techuniversity.org', 'Campus Placement Drive Query 2026', 'Inquiring regarding slot allocation dates for upcoming on-campus recruitment cycle.', 'unread', NOW())
ON DUPLICATE KEY UPDATE `subject`=VALUES(`subject`);
