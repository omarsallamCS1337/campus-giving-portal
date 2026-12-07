CREATE DATABASE IF NOT EXISTS campus_giving_portal;
USE campus_giving_portal;

--  Users Table 
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('student', 'alumni', 'donor', 'dept_admin') DEFAULT 'donor',
    department VARCHAR(100) DEFAULT NULL, -- e.g., 'History', 'Athletics' for dept_admin
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

--  Campaigns Table 
CREATE TABLE campaigns (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    department VARCHAR(100) NOT NULL,
    description TEXT NOT NULL,
    goal_amount DECIMAL(10, 2) NOT NULL,
    deadline DATE NOT NULL,
    is_hidden TINYINT(1) DEFAULT 0, -- Allows department heads to hide drafts/internal campaigns
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
);

--  Verified Donations Table that should belong to a logged-in user)
CREATE TABLE donations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    campaign_id INT NOT NULL,
    user_id INT NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    card_last4 VARCHAR(4) NOT NULL,
    transaction_ref VARCHAR(50) NOT NULL UNIQUE,
    is_anonymous TINYINT(1) DEFAULT 0,
    message VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Events Table like Alumni, Formal, Sporting events
CREATE TABLE events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    department VARCHAR(100) NOT NULL,
    audience ENUM('all', 'alumni_only') DEFAULT 'all',
    event_date DATETIME NOT NULL,
    location VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    max_capacity INT NOT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
);

--  Event Registrations that enforces 1 RSVP per user per event + capacity checks
CREATE TABLE event_registrations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    user_id INT NOT NULL,
    registered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_rsvp (event_id, user_id),
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Sample Data for Testing (Password for all sample accounts is: Password123!)
INSERT INTO users (full_name, email, password_hash, role, department) VALUES
('Dr. Sarah Jenkins', 'history.admin@university.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'dept_admin', 'History'),
('Coach Marcus Vance', 'athletics.admin@university.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'dept_admin', 'Athletics'),
('Omar Sallam', 'omar@university.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'alumni', NULL);

INSERT INTO campaigns (title, department, description, goal_amount, deadline, created_by) VALUES
('History Archive Digitalization Fund', 'History', 'Help us preserve 19th-century campus manuscripts and provide research grants for undergrad historians.', 50000.00, '2026-12-31', 1),
('Track and Field New Equipment Drive', 'Athletics', 'Funding new hurdles, timing gates, and travel gear for the varsity Track and Field squad.', 25000.00, '2026-11-15', 2);

INSERT INTO donations (campaign_id, user_id, amount, card_last4, transaction_ref, is_anonymous, message) VALUES
(1, 3, 37500.00, '4242', 'TXN-982341A', 0, 'Proud to support the History department!'),
(2, 3, 5000.00, '4242', 'TXN-982342B', 0, 'Go Track & Field!');

INSERT INTO events (title, department, audience, event_date, location, description, max_capacity, created_by) VALUES
('Annual Alumni Heritage Gala', 'History', 'alumni_only', '2026-12-18 18:30:00', 'Grand Union Ballroom', 'Formal evening dinner and keynote lecture exclusively for university alumni and donors.', 50, 1),
('Homecoming Track & Field Invitational', 'Athletics', 'all', '2026-12-20 14:00:00', 'University Stadium', 'Cheer on our student-athletes and meet the coaching staff.', 200, 2);