<?php
/**
 * Author : Salim Nazir
 * Email : salnazi@gmail.com
 * Powered By : JA Square
 * Module : Salnazi Job Bot - Database Initialization
 * FILENAME : db_setup.php
 * Path : /JA_Job_Email_Bot/db_setup.php
 * Updated: 2025-12-24 04:15:00 (Asia/Kolkata +5:30)
 * Total Lines : 95
 * Logic : Merges structure changes (meta_tag fix) and generates exactly 30 dummy leads.
 */

// Include index.php to reuse the existing $conn and environment logic
require_once 'index.php';

echo "<style>body { background: #0d1117; color: #c9d1d9; font-family: sans-serif; padding: 20px; }</style>";
echo "<h2>Initializing Database...</h2><hr style='border-color:#30363d;'>";

// 1. Create Templates Table
$conn->query("CREATE TABLE IF NOT EXISTS job_email_templates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    template_name VARCHAR(255) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;");

// Fix: Add meta_tag if it doesn't exist (Constraint: Ensure older tables are not changed, only expanded)
$check_meta = $conn->query("SHOW COLUMNS FROM job_email_templates LIKE 'meta_tag'");
if ($check_meta->num_rows == 0) {
    $conn->query("ALTER TABLE job_email_templates ADD COLUMN meta_tag VARCHAR(100) DEFAULT NULL AFTER body");
    echo "<p style='color:#58a6ff;'>[Fixed] Added meta_tag column to job_email_templates.</p>";
}

// 2. Create Leads Table
$conn->query("CREATE TABLE IF NOT EXISTS job_email_leads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;");

// 3. Create Logs Table
$conn->query("CREATE TABLE IF NOT EXISTS jobs_email_status_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    recipient VARCHAR(255) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    status ENUM('Success', 'Failed') NOT NULL,
    error_message TEXT DEFAULT NULL,
    sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;");

// 4. Ensure Default Template exists
$check_tpl = $conn->query("SELECT id FROM job_email_templates WHERE template_name = 'PHP Developer using AI'");
if ($check_tpl->num_rows == 0) {
    $stmt = $conn->prepare("INSERT INTO job_email_templates (template_name, subject, body, meta_tag) VALUES (?, ?, ?, ?)");
    $name = "PHP Developer using AI";
    $sub = "Application for PHP Developer - Salim Nazir";
    $body = "Dear Hiring Manager,\n\nI am writing to express my interest in the PHP Developer position. I specialize in building AI-integrated solutions and high-performance web applications.\n\nBest regards,\nSalim Nazir";
    $tag = "primary_ai";
    $stmt->bind_param("ssss", $name, $sub, $body, $tag);
    $stmt->execute();
    echo "<p style='color:#58a6ff;'>[Success] Default template 'PHP Developer using AI' created.</p>";
}

// 5. Generate 30 Dummy Records (Logic: Fills up to 30)
$count_res = $conn->query("SELECT COUNT(*) as total FROM job_email_leads");
$current_count = $count_res->fetch_assoc()['total'];

if ($current_count < 30) {
    $to_add = 30 - $current_count;
    $domains = ['hr-recruit.com', 'techjobs.io', 'global-it.net', 'startup-hiring.com'];
    
    for ($i = 0; $i < $to_add; $i++) {
        $user = "contact_" . bin2hex(random_bytes(2));
        $domain = $domains[array_rand($domains)];
        $email = $user . "@" . $domain;
        $conn->query("INSERT IGNORE INTO job_email_leads (email) VALUES ('$email')");
    }
    echo "<p style='color:#2ea043;'>[Success] Added $to_add dummy records. Total leads now: 30.</p>";
} else {
    echo "<p style='color:#8b949e;'>[Notice] Database already has $current_count leads. No dummy data added.</p>";
}

echo "<hr style='border-color:#30363d;'>";
echo "<h4 style='color:#2ea043;'>Database Setup Successfully Finalized!</h4>";
echo "<a href='index.php' style='display:inline-block; background:#21262d; color:#58a6ff; padding:10px 20px; text-decoration:none; border-radius:5px; border:1px solid #30363d;'>Back to Job Bot Console</a>";
?>