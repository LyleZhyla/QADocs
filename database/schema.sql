SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS document_status_history;
DROP TABLE IF EXISTS approvals;
DROP TABLE IF EXISTS qa_events;
DROP TABLE IF EXISTS template_requests;
DROP TABLE IF EXISTS document_comments;
DROP TABLE IF EXISTS document_versions;
DROP TABLE IF EXISTS documents;
DROP TABLE IF EXISTS quality_manual_sections;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(160) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'qa_director', 'dco', 'dcc', 'office') NOT NULL DEFAULT 'office',
    office VARCHAR(160) NOT NULL,
    avatar_color VARCHAR(16) NOT NULL DEFAULT '#146B45',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_role (role),
    INDEX idx_users_office (office)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE documents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL UNIQUE,
    title VARCHAR(220) NOT NULL,
    category ENUM('quality_manual', 'procedure', 'form', 'policy', 'accreditation', 'report', 'other') NOT NULL,
    office VARCHAR(160) NOT NULL,
    description TEXT NULL,
    current_version VARCHAR(30) NOT NULL DEFAULT '1.0',
    status ENUM('draft', 'for_dcc_review', 'returned_by_dcc', 'for_dco_review', 'under_dco_review', 'for_revision', 'resubmitted', 'endorsed_to_qa_director', 'under_final_review', 'returned_by_qa_director', 'rejected', 'approved_for_printing', 'released', 'archived') NOT NULL DEFAULT 'draft',
    confidentiality ENUM('public', 'internal', 'restricted') NOT NULL DEFAULT 'internal',
    owner_id BIGINT UNSIGNED NOT NULL,
    reviewer_id BIGINT UNSIGNED NULL,
    effective_date DATE NULL,
    review_date DATE NULL,
    approved_at DATETIME NULL,
    released_at DATETIME NULL,
    archived_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_document_owner FOREIGN KEY (owner_id) REFERENCES users(id),
    CONSTRAINT fk_document_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_documents_status (status),
    INDEX idx_documents_category (category),
    FULLTEXT INDEX ft_documents_search (code, title, description)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE document_versions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    version VARCHAR(30) NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    stored_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
    change_summary TEXT NULL,
    is_locked TINYINT(1) NOT NULL DEFAULT 0,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_version_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_version_user FOREIGN KEY (uploaded_by) REFERENCES users(id),
    UNIQUE KEY uq_document_version (document_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE approvals (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    document_version_id BIGINT UNSIGNED NOT NULL,
    submission_id BIGINT UNSIGNED NULL,
    approver_id BIGINT UNSIGNED NOT NULL,
    approval_level ENUM('FINAL_APPROVAL') NOT NULL DEFAULT 'FINAL_APPROVAL',
    decision ENUM('APPROVED', 'RETURNED', 'REJECTED') NOT NULL,
    remarks TEXT NULL,
    decided_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_approval_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_approval_version FOREIGN KEY (document_version_id) REFERENCES document_versions(id),
    CONSTRAINT fk_approval_user FOREIGN KEY (approver_id) REFERENCES users(id),
    INDEX idx_approval_document (document_id, decided_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE document_status_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    document_version_id BIGINT UNSIGNED NULL,
    from_status VARCHAR(40) NULL,
    to_status VARCHAR(40) NOT NULL,
    changed_by BIGINT UNSIGNED NOT NULL,
    remarks TEXT NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_history_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_history_version FOREIGN KEY (document_version_id) REFERENCES document_versions(id) ON DELETE SET NULL,
    CONSTRAINT fk_history_user FOREIGN KEY (changed_by) REFERENCES users(id),
    INDEX idx_history_document (document_id, changed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE document_comments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    comment TEXT NOT NULL,
    comment_type ENUM('comment', 'revision', 'approval') NOT NULL DEFAULT 'comment',
    is_resolved TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_comment_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_comment_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE template_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_number VARCHAR(40) NOT NULL UNIQUE,
    document_id BIGINT UNSIGNED NOT NULL,
    requester_id BIGINT UNSIGNED NOT NULL,
    purpose TEXT NOT NULL,
    needed_by DATE NULL,
    status ENUM('pending', 'approved', 'released', 'rejected', 'completed') NOT NULL DEFAULT 'pending',
    processed_by BIGINT UNSIGNED NULL,
    processed_at DATETIME NULL,
    response_note TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_request_document FOREIGN KEY (document_id) REFERENCES documents(id),
    CONSTRAINT fk_requester FOREIGN KEY (requester_id) REFERENCES users(id),
    CONSTRAINT fk_request_processor FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_request_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quality_manual_sections (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    section_code VARCHAR(30) NOT NULL UNIQUE,
    title VARCHAR(180) NOT NULL,
    owner_office VARCHAR(160) NOT NULL,
    progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('draft', 'in_review', 'approved', 'active') NOT NULL DEFAULT 'draft',
    due_date DATE NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE qa_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(180) NOT NULL,
    event_type ENUM('audit', 'review', 'training', 'deadline', 'meeting') NOT NULL,
    start_at DATETIME NOT NULL,
    end_at DATETIME NULL,
    location VARCHAR(160) NULL,
    description TEXT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_event_creator FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_event_start (start_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    action VARCHAR(80) NOT NULL,
    subject_type VARCHAR(50) NOT NULL,
    subject_id BIGINT UNSIGNED NULL,
    description VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_activity_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    document_id BIGINT UNSIGNED NULL,
    message VARCHAR(255) NOT NULL,
    read_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_notification_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    INDEX idx_notification_user (user_id, read_at, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO users (name, email, password, role, office, avatar_color) VALUES
('QA System Administrator', 'qa.admin@tau.edu.ph', '$2y$10$mmPNyLF/Bani4Y69GzBzIOBu5LiwS98OBzwnbkFA2LR2us3/DS0Fm', 'admin', 'Quality Assurance Office', '#0B5D42'),
('QA Document Control Officer', 'qa.dco@tau.edu.ph', '$2y$10$mmPNyLF/Bani4Y69GzBzIOBu5LiwS98OBzwnbkFA2LR2us3/DS0Fm', 'dco', 'Quality Assurance Office', '#1D4ED8'),
('QA Director', 'qa.director@tau.edu.ph', '$2y$10$mmPNyLF/Bani4Y69GzBzIOBu5LiwS98OBzwnbkFA2LR2us3/DS0Fm', 'qa_director', 'Quality Assurance Office', '#9D174D'),
('Academic Affairs Coordinator', 'academicaffairs.dcc@tau.edu.ph', '$2y$10$mmPNyLF/Bani4Y69GzBzIOBu5LiwS98OBzwnbkFA2LR2us3/DS0Fm', 'dcc', 'Office of Academic Affairs', '#7C3AED'),
('CAF Office Representative', 'caf.qadocs@tau.edu.ph', '$2y$10$mmPNyLF/Bani4Y69GzBzIOBu5LiwS98OBzwnbkFA2LR2us3/DS0Fm', 'office', 'College of Agriculture and Forestry', '#C2410C');

INSERT INTO documents (code, title, category, office, description, current_version, status, confidentiality, owner_id, reviewer_id, effective_date, review_date, approved_at) VALUES
('TAU-QM-001', 'University Quality Manual', 'quality_manual', 'Quality Assurance Office', 'The primary controlled reference for the university quality management system.', '4.2', 'released', 'internal', 1, 2, '2026-08-01', '2027-08-01', '2026-07-25 10:30:00'),
('TAU-QP-014', 'Control of Documented Information', 'procedure', 'Quality Assurance Office', 'Procedure for creating, reviewing, approving, distributing, and retiring controlled documents.', '3.1', 'approved_for_printing', 'internal', 2, 1, '2026-09-15', '2027-09-15', '2026-09-10 14:00:00'),
('TAU-FM-032', 'Document Change Request Form', 'form', 'Quality Assurance Office', 'Standard editable form used to propose amendments to controlled documents.', '2.0', 'released', 'internal', 2, 1, '2026-06-12', '2027-06-12', '2026-06-08 09:00:00'),
('TAU-AC-008', 'Program Accreditation Monitoring Matrix', 'accreditation', 'Office of Academic Affairs', 'Monitoring matrix for accreditation level, validity, and required follow-up actions.', '1.4', 'for_dco_review', 'restricted', 4, 2, NULL, '2026-12-18', NULL),
('TAU-PL-021', 'Internal Quality Audit Policy', 'policy', 'Quality Assurance Office', 'University policy governing the internal quality audit program.', '2.3', 'for_revision', 'internal', 1, 2, NULL, '2026-12-12', NULL),
('TAU-RP-017', 'Management Review Report', 'report', 'Office of the President', 'Consolidated decisions and actions from the annual management review.', '1.0', 'draft', 'restricted', 4, 2, NULL, '2026-12-20', NULL);

INSERT INTO document_versions (document_id, version, file_name, stored_name, mime_type, file_size, change_summary, uploaded_by, created_at) VALUES
(1, '4.2', 'TAU_Quality_Manual_v4.2.pdf', 'demo-quality-manual.pdf', 'application/pdf', 2840000, 'Updated organization context and quality objectives.', 1, '2026-07-20 09:12:00'),
(1, '4.1', 'TAU_Quality_Manual_v4.1.pdf', 'demo-quality-manual-4.1.pdf', 'application/pdf', 2710000, 'Annual review and minor editorial updates.', 1, '2025-08-04 11:20:00'),
(2, '3.1', 'Documented_Information_Procedure_v3.1.pdf', 'demo-procedure.pdf', 'application/pdf', 932000, 'Aligned approval responsibilities with the current structure.', 2, '2026-09-08 13:45:00'),
(3, '2.0', 'Document_Change_Request_v2.0.docx', 'demo-change-request.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 124000, 'Added risk and implementation date fields.', 2, '2026-06-05 10:10:00'),
(4, '1.4', 'Accreditation_Monitoring_Matrix_v1.4.xlsx', 'demo-monitoring.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 98000, 'Updated undergraduate program accreditation data.', 4, '2026-11-29 15:22:00');

INSERT INTO document_comments (document_id, user_id, comment, comment_type, is_resolved, created_at) VALUES
(4, 2, 'Please verify the validity dates for the two Level III programs before final approval.', 'revision', 0, '2026-12-01 14:25:00'),
(4, 4, 'The supporting certificates have been requested from the colleges.', 'comment', 0, '2026-12-02 09:10:00'),
(5, 2, 'Clarify who closes corrective actions after the follow-up audit.', 'revision', 0, '2026-12-02 16:40:00'),
(2, 1, 'Approved for university-wide implementation.', 'approval', 1, '2026-09-10 14:00:00');

INSERT INTO template_requests (request_number, document_id, requester_id, purpose, needed_by, status, processed_by, processed_at, response_note, created_at) VALUES
('TR-2026-0048', 3, 4, 'Revision of the academic office records retention process.', '2026-12-08', 'released', 2, '2026-12-01 11:30:00', 'Editable copy released. Please return the completed draft for review.', '2026-11-30 13:15:00'),
('TR-2026-0049', 3, 5, 'Proposed update to the laboratory inspection workflow.', '2026-12-12', 'pending', NULL, NULL, NULL, '2026-12-02 10:05:00'),
('TR-2026-0050', 1, 4, 'Reference for orientation of new unit coordinators.', '2026-12-15', 'approved', 2, '2026-12-03 08:35:00', 'Read-only reference access approved.', '2026-12-02 15:40:00');

INSERT INTO quality_manual_sections (section_code, title, owner_office, progress, status, due_date) VALUES
('QM-01', 'Context of the Organization', 'Quality Assurance Office', 100, 'active', '2026-11-15'),
('QM-02', 'Leadership and Governance', 'Office of the President', 100, 'approved', '2026-11-20'),
('QM-03', 'Planning and Risk Management', 'Planning and Development Office', 84, 'in_review', '2026-12-09'),
('QM-04', 'Support and Resources', 'Office of Administrative Services', 72, 'in_review', '2026-12-13'),
('QM-05', 'Operations and Service Delivery', 'Office of Academic Affairs', 91, 'in_review', '2026-12-11'),
('QM-06', 'Performance Evaluation', 'Quality Assurance Office', 63, 'draft', '2026-12-18'),
('QM-07', 'Continual Improvement', 'Quality Assurance Office', 55, 'draft', '2026-12-20');

INSERT INTO qa_events (title, event_type, start_at, end_at, location, description, created_by) VALUES
('Internal Quality Audit: Academic Units', 'audit', '2026-12-07 08:30:00', '2026-12-09 17:00:00', 'Academic Building', 'Three-day internal quality audit for participating academic units.', 2),
('Quality Manual Section Review', 'review', '2026-12-11 13:30:00', '2026-12-11 16:00:00', 'QA Conference Room', 'Review of sections 3 to 5 with process owners.', 1),
('DCC Document Control Orientation', 'training', '2026-12-15 09:00:00', '2026-12-15 12:00:00', 'ICT Training Room', 'Orientation on controlled copies, template requests, and revision submission.', 2),
('Management Review Inputs Due', 'deadline', '2026-12-20 17:00:00', NULL, NULL, 'Submission deadline for all management review inputs.', 1);

INSERT INTO activity_logs (user_id, action, subject_type, subject_id, description, created_at) VALUES
(4, 'uploaded', 'document', 4, 'uploaded Accreditation Monitoring Matrix version 1.4', '2026-12-02 15:22:00'),
(2, 'commented', 'document', 5, 'requested changes to Internal Quality Audit Policy', '2026-12-02 16:40:00'),
(2, 'approved', 'template_request', 3, 'approved template request TR-2026-0050', '2026-12-03 08:35:00'),
(1, 'updated', 'quality_manual', 5, 'updated Operations and Service Delivery progress to 91%', '2026-12-03 08:50:00');

SET FOREIGN_KEY_CHECKS = 1;

