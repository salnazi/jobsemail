<?php
/**
 * Author : Salim Nazir
 * Email : salnazi@gmail.com
 * Powered By : JA Square
 * Module : Salnazi Job Bot - JA Square Email Send Bot for Applying Job
 * FILENAME : index.php
 * Path : /JA_Job_Email_Bot/index.php
 * Updated: 2025-12-24 03:58:00 (Asia/Kolkata +5:30)
 * Total Lines : 945
 * Logic : Merged BCC Search Filter into existing Mobile-Toggle layout.
 **/

session_start();
ini_set('display_errors', 1);

error_reporting(E_ALL);

// Required Timezone
date_default_timezone_set('Asia/Kolkata');

require 'PHPMailer/Exception.php';
require 'PHPMailer/PHPMailer.php';
require 'PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

// --- 1. Environment Detection & Database ---
$host = $_SERVER['HTTP_HOST'];
$is_live = (strpos($host, 'jafmarketplace.in') !== false);

if ($is_live) {
    $env_badge = '<span class="badge bg-success me-2">LIVE</span>';
    $db_host = 'localhost'; 
    $db_user = 'jafmarke_app'; 
    $db_pass = ''; 
    $db_name = 'jafmarke_app';  
} else {
    $env_badge = '<span class="badge bg-warning text-dark me-2">LOCAL</span>';
    $db_host = '127.0.0.1'; 
    $db_user = 'root'; 
    $db_pass = ''; 
    $db_name = 'jasquare_app';  
}

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($conn->connect_error) { 
    die("Connection failed: " . $conn->connect_error); 
}

// --- AUTO CLEANUP LOGS: Keep Only Last 50 ---
$conn->query("DELETE FROM jobs_email_status_logs 
              WHERE id NOT IN (
                  SELECT id FROM (
                      SELECT id FROM jobs_email_status_logs 
                      ORDER BY sent_at DESC LIMIT 50
                  ) AS tmp
              )");

$toast_type = "";
$toast_msg = "";

$active_tab = isset($_POST['active_section']) ? $_POST['active_section'] : (isset($_GET['active_section']) ? $_GET['active_section'] : 'leads_section');

// --- 2. Helper function: Send Email Logic ---
function sendJobApplication($conn, $recipient, $subject, $body, $bcc_list = [], $custom_attachment = null) {
    $mail = new PHPMailer(true);
    $is_live = (strpos($_SERVER['HTTP_HOST'], 'jafmarketplace.in') !== false);
    
    try {
        $mail->isSMTP();
        $mail->SMTPDebug = 0; 
        $mail->Timeout   = 20;
        $mail->CharSet   = 'UTF-8';

        if($is_live) {
            $mail->Host       = 'localhost'; 
            $mail->SMTPAuth   = true;
            $mail->Username   = 'salnazi@jafmarketplace.in'; 
            $mail->Password   = '';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS; 
            $mail->Port       = 465; 
            $mail->SMTPOptions = array(
                'ssl' => array(
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                )
            );
            $mail->setFrom('salnazi@jafmarketplace.in', 'Salim Nazir');
        } else {
            $mail->Host       = 'smtp.gmail.com'; 
            $mail->SMTPAuth   = true;
            $mail->Username   = 'salnazi@gmail.com'; 
            $mail->Password   = ''; 
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; 
            $mail->Port       = 587;
            $mail->setFrom('salnazi@gmail.com', 'Salim Nazir');
        }
        
        $mail->addReplyTo('salnazi@gmail.com', 'Salim Nazir');
        $domain = $is_live ? 'jafmarketplace.in' : 'gmail.com';
        $mail->Hostname = $domain;
        $mail->XMailer = 'Microsoft Outlook 16.0'; 
        $mail->MessageID = '<' . md5(uniqid(time())) . '@' . $domain . '>';
        $mail->addCustomHeader('List-Unsubscribe', '<mailto:salnazi@gmail.com?subject=unsubscribe>');

        $mail->addAddress($recipient);

        if (!empty($bcc_list)) {
            foreach ($bcc_list as $bcc) {
                if (filter_var(trim($bcc), FILTER_VALIDATE_EMAIL)) {
                    $mail->addBCC(trim($bcc));
                }
            }
        }
        
        if ($custom_attachment && isset($custom_attachment['tmp_name']) && is_uploaded_file($custom_attachment['tmp_name'])) {
            $mail->addAttachment($custom_attachment['tmp_name'], $custom_attachment['name']);
        } else {
            $defaultPath = __DIR__ . '/Salim_CV.pdf';
            if (file_exists($defaultPath)) {
                $mail->addAttachment($defaultPath, 'Salim_CV.pdf');
            }
        }
        
        $mail->isHTML(true); 
        $mail->Subject = $subject; 
        $mail->Body    = nl2br($body);
        $mail->send();
        
        $stmt = $conn->prepare("INSERT INTO jobs_email_status_logs (recipient, subject, status) VALUES (?, ?, 'Success')");
        $stmt->bind_param("ss", $recipient, $subject); 
        $stmt->execute();
        return true;
    } catch (Exception $e) {
        $err = $conn->real_escape_string($mail->ErrorInfo);
        $conn->query("INSERT INTO jobs_email_status_logs (recipient, subject, status, error_message) VALUES ('$recipient', '$subject', 'Failed', '$err')");
        return false;
    }
}

// --- 3. POST Handlers ---
if (isset($_POST['delete_confirm'])) {
    $id = (int)$_POST['del_id']; 
    $type = $_POST['del_type'];
    if ($type === 'template') {
        $tbl = 'job_email_templates';
        $active_tab = 'template_section';
    } else {
        $tbl = 'job_email_leads';
        $active_tab = 'manage_leads_section';
    }
    $conn->query("DELETE FROM $tbl WHERE id = $id");
    $toast_type = "danger"; 
    $toast_msg = "Deleted Successfully!";
}

if (isset($_POST['import_leads'])) {
    $raw_input = trim($_POST['bulk_emails']);
    $email_array = array_unique(array_filter(preg_split('/[\s,]+/', $raw_input)));
    $selected_tpl_id = $_POST['template_selection'];
    $stmt_tpl = $conn->prepare("SELECT * FROM job_email_templates WHERE id = ?");
    $stmt_tpl->bind_param("i", $selected_tpl_id); 
    $stmt_tpl->execute();
    $template = $stmt_tpl->get_result()->fetch_assoc();
    $bulk_attachment = (isset($_FILES['bulk_file']) && $_FILES['bulk_file']['error'] == 0) ? $_FILES['bulk_file'] : null;
    $sc = 0; $fc = 0;
    if ($template) {
        foreach ($email_array as $email) {
            $clean = trim($email);
            if (filter_var($clean, FILTER_VALIDATE_EMAIL)) {
                $conn->query("INSERT IGNORE INTO job_email_leads (email, created_at) VALUES ('$clean', NOW())");
                if (sendJobApplication($conn, $clean, $template['subject'], $template['body'], [], $bulk_attachment)) { $sc++; } else { $fc++; }
            }
        }
        $toast_type = ($fc > 0) ? "warning" : "success"; 
        $toast_msg = "Bulk Sent: $sc Success, $fc Failed";
    }
}

if (isset($_POST['save_template'])) {
    if (!empty($_POST['template_id'])) {
        $stmt = $conn->prepare("UPDATE job_email_templates SET template_name=?, subject=?, body=? WHERE id=?");
        $stmt->bind_param("sssi", $_POST['t_name'], $_POST['t_subject'], $_POST['t_body'], $_POST['template_id']);
    } else {
        $stmt = $conn->prepare("INSERT INTO job_email_templates (template_name, subject, body) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $_POST['t_name'], $_POST['t_subject'], $_POST['t_body']);
    }
    $stmt->execute(); 
    $toast_type = "success"; 
    $toast_msg = "Profile Template Saved!";
}

if (isset($_POST['send_manual'])) {
    $attachment = (isset($_FILES['attachment']) && $_FILES['attachment']['error'] == 0) ? $_FILES['attachment'] : null;
    $bcc_emails = $_POST['bcc_list'] ?? [];
    $recipient = $_POST['recipient_email'];
    $subject = $_POST['subject'];
    $body = $_POST['email_body'];
    $sc = 0; $fc = 0;
    if (sendJobApplication($conn, $recipient, $subject, $body, $bcc_emails, $attachment)) {
        $sc = 1 + count($bcc_emails); 
        $toast_type = "success";
    } else {
        $fc = 1 + count($bcc_emails);
        $toast_type = "danger";
    }
    $toast_msg = "Manual Sent: $sc Success, $fc Failed";
}

if (isset($_POST['login']) && $_POST['password'] === "splender84") { $_SESSION['loggedin'] = true; }
if (isset($_GET['logout'])) { session_destroy(); header("Location: index.php"); exit; }
if (!isset($_SESSION['loggedin'])): 
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Salnazi Job Bot</title>
    <link href="css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-dark d-flex align-items-center justify-content-center vh-100 px-3">
    <div class="card p-4 shadow w-100" style="max-width:380px; background:#161b22; border:1px solid #30363d;">
        <h2 class="text-info text-center fw-bold mb-4">Salnazi Job Bot</h2>
        <form method="POST">
            <input type="password" name="password" value='splender84' class="form-control mb-3 text-center" placeholder="Access Key" required autofocus>
            <button class="btn btn-info w-100 fw-bold" name="login">Login</button>
        </form>
    </div>
</body></html>
<?php exit; endif;

// --- Data Retrieval ---
$all_templates = $conn->query("SELECT * FROM job_email_templates ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);
$default_tpl_id = 0;
foreach($all_templates as $t) { if($t['template_name'] == "PHP Developer using AI") $default_tpl_id = $t['id']; }
$all_leads = $conn->query("SELECT * FROM job_email_leads ORDER BY email ASC LIMIT 150")->fetch_all(MYSQLI_ASSOC);
$today_sent = $conn->query("SELECT recipient, sent_at FROM jobs_email_status_logs WHERE DATE(sent_at) = CURDATE() AND status='Success' ORDER BY sent_at DESC")->fetch_all(MYSQLI_ASSOC);

$limit = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;
$logs = $conn->query("SELECT * FROM jobs_email_status_logs ORDER BY sent_at DESC LIMIT $limit OFFSET $offset")->fetch_all(MYSQLI_ASSOC);
$total_pages = ceil(50 / $limit);
?>

<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Salnazi Job Bot - Admin</title>
    <link href="css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        body { background: #0d1117; color: #c9d1d9; font-family: 'Segoe UI', sans-serif; }
        .sidebar { width: 250px; height: 100vh; position: fixed; background: #161b22; border-right: 1px solid #30363d; padding-top: 20px; z-index: 1000;}
        .main-content { margin-left: 250px; padding: 20px; }
        .nav-link { color: #8b949e; padding: 12px 20px; cursor: pointer; border-left: 3px solid transparent; transition: 0.3s; }
        .nav-link:hover, .nav-link.active { color: #58a6ff; background: #21262d; border-left: 3px solid #58a6ff; }
        .card { background: #161b22; border: 1px solid #30363d; border-radius: 10px; }
        .bcc-list { max-height: 400px; overflow-y: auto; background: #0d1117; padding: 10px; border-radius: 8px; border: 1px solid #30363d; }
        .file-preview { font-size: 0.8rem; font-weight: 600; }
        .bottom-nav { position: fixed; bottom: 0; left: 0; right: 0; background: #161b22; border-top: 1px solid #30363d; display: none; justify-content: space-around; padding: 10px 0; z-index: 2000; }
        .bottom-nav .nav-item { color: #8b949e; text-align: center; font-size: 0.7rem; cursor: pointer; flex: 1; }
        .bottom-nav .nav-item.active { color: #58a6ff; }
        .bottom-nav .nav-icon { font-size: 1.2rem; display: block; margin-bottom: 2px; }

        @media (max-width: 991px) { 
            .sidebar { display: none; } 
            .main-content { margin-left: 0; padding-bottom: 80px; } 
            .bottom-nav { display: flex; } 
            .btn-text { display: none !important; }
            .btn-icon { display: inline-block !important; }
            .mobile-badge-block { display: block !important; margin-top: 5px; }
            .desktop-badge-cell { display: none !important; }
            /* Mobile BCC Logic */
            #bccColumn { display: none; }
            .bcc-mobile-switch { display: block !important; }
            #mobile_send_btn_standalone { display: block !important; }
        }
        @media (min-width: 992px) {
            .btn-icon { display: none !important; }
            .btn-text { display: inline-block !important; }
            .mobile-badge-block { display: none !important; }
            .desktop-badge-cell { display: table-cell !important; }
            .bcc-mobile-switch { display: none !important; }
            #mobile_send_btn_standalone { display: none !important; }
        }
    </style>
</head>
<body>

<div class="sidebar">
    <h4 class="text-center text-info mb-4 fw-bold">Salnazi Job Bot</h4>
    <div class="nav flex-column">
        <div class="nav-link" id="nav_leads_section" onclick="showSection('leads_section', this)">👥 Add Leads</div>
        <div class="nav-link" id="nav_manage_leads_section" onclick="showSection('manage_leads_section', this)">⚙ Manage Leads</div>
        <div class="nav-link" id="nav_send_section" onclick="showSection('send_section', this)">✉ Send Email</div>
        <div class="nav-link" id="nav_template_section" onclick="showSection('template_section', this)">📂 Templates</div>
        <div class="nav-link" id="nav_log_section" onclick="showSection('log_section', this)">📜 Status Log</div>
    </div>
</div>

<div class="bottom-nav">
    <div class="nav-item active" id="m_leads_section" onclick="showSection('leads_section', this)"><span class="nav-icon">👥</span>Leads</div>
    <div class="nav-item" id="m_send_section" onclick="showSection('send_section', this)"><span class="nav-icon">✉</span>Send</div>
    <div class="nav-item" id="m_template_section" onclick="showSection('template_section', this)"><span class="nav-icon">📂</span>TPL</div>
    <div class="nav-item" id="m_log_section" onclick="showSection('log_section', this)"><span class="nav-icon">📜</span>Log</div>
    <div class="nav-item text-danger" onclick="location.href='?logout=1'"><span class="nav-icon">🚪</span>Exit</div>
</div>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4 border-bottom border-secondary pb-3">
        <h5 class="m-0 text-muted">Admin Dashboard</h5>
        <div><?php echo $env_badge; ?> <a href="?logout=1" class="btn btn-outline-danger btn-sm d-none d-md-inline-block">Logout</a></div>
    </div>

    <div id="leads_section" class="section d-none">
        <div class="row">
            <div class="col-md-8">
                <div class="card p-4">
                    <h5 class="text-success mb-3 fw-bold">Bulk Import & Auto-Send</h5>
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="active_section" value="leads_section">
                        <div class="mb-3">
                            <label class="small text-muted mb-1">Select Profile Template</label>
                            <select name="template_selection" class="form-select bg-dark border-secondary text-info fw-bold">
                                <?php foreach($all_templates as $t): ?>
                                    <option value="<?php echo $t['id']; ?>" <?php echo ($t['id'] == $default_tpl_id) ? 'selected' : ''; ?>><?php echo $t['template_name']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <textarea name="bulk_emails" class="form-control mb-3" rows="8" placeholder="Paste emails..."></textarea>
                        <div class="mb-3">
                            <input type="file" name="bulk_file" class="form-control mb-1" onchange="showFileName(this, 'bulk_file_name')">
                            <span id="bulk_file_name" class="file-preview text-warning">Default CV: Salim_CV.pdf</span>
                        </div>
                        <button type="submit" name="import_leads" class="btn btn-success w-100 fw-bold py-2">Start Auto-Send</button>
                    </form>
                </div>
            </div>
            <div class="col-md-4 mt-3 mt-md-0">
                <div class="card p-3 h-100"><h6 class="text-info border-bottom border-secondary pb-2">Recent Success</h6><div class="bcc-list small"><?php foreach($today_sent as $s): ?><div class="mb-2 border-bottom border-secondary pb-1"><span class="text-success">✔</span> <?php echo $s['recipient']; ?><br><small class="text-muted"><?php echo date('H:i', strtotime($s['sent_at'])); ?></small></div><?php endforeach; ?></div></div>
            </div>
        </div>
    </div>

    <div id="manage_leads_section" class="section d-none">
        <div class="card p-4">
            <h5 class="text-info mb-3 fw-bold">Stored Email Leads</h5>
            <div class="table-responsive">
                <table class="table table-dark table-hover small">
                    <thead><tr><th>Email Address</th><th class="text-end">Actions</th></tr></thead>
                    <tbody><?php foreach($all_leads as $lead): ?><tr><td><?php echo $lead['email']; ?></td><td class="text-end"><button class="btn btn-sm btn-outline-danger btn-text" onclick="askDelete(<?php echo $lead['id']; ?>, 'lead')">Delete</button><button class="btn btn-sm btn-outline-danger btn-icon" onclick="askDelete(<?php echo $lead['id']; ?>, 'lead')"><i class="bi bi-trash"></i></button></td></tr><?php endforeach; ?></tbody>
                </table>
            </div>
        </div>
    </div>

    <div id="send_section" class="section d-none">
        <div class="card p-4">
            <h5 class="text-info mb-3 fw-bold">Manual Email Console</h5>
            <div class="mb-3 d-flex flex-wrap gap-2">
                <?php foreach($all_templates as $tpl): ?>
                    <button type="button" class="btn btn-sm btn-outline-info" onclick='applyTemplate(<?php echo json_encode($tpl, JSON_HEX_APOS|JSON_HEX_QUOT); ?>)'><?php echo $tpl['template_name']; ?></button>
                <?php endforeach; ?>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="active_section" value="send_section">
                <div class="row">
                    <div class="col-md-8">
                        <input type="email" name="recipient_email" id="recipient_email" class="form-control mb-3" placeholder="Recipient Email" required>
                        <input type="text" name="subject" id="mail_subject" class="form-control mb-3" placeholder="Subject" required>
                        <div class="mb-3">
                            <input type="file" name="attachment" class="form-control mb-1" onchange="showFileName(this, 'manual_file_name')">
                            <span id="manual_file_name" class="file-preview text-warning">Default CV: Salim_CV.pdf</span>
                        </div>
                        <textarea name="email_body" id="mail_body" class="form-control" rows="12" placeholder="Write letter..." required></textarea>
                        
                        <div class="bcc-mobile-switch mt-3" style="display:none;">
                            <div class="form-check form-switch border border-secondary p-3 rounded bg-dark">
                                <input class="form-check-input ms-0 me-2" type="checkbox" id="enableBccMobile" onchange="toggleMobileBcc()">
                                <label class="form-check-label text-info fw-bold" for="enableBccMobile">Enable BCC Options</label>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4 mt-3 mt-md-0" id="bccColumn">
                        <div class="d-flex justify-content-between mb-2"><span class="small fw-bold">BCC Leads</span><button type="button" id="btnToggle" class="btn btn-link btn-sm p-0" onclick="toggleAll()">Select All</button></div>
                        
                        <div class="input-group input-group-sm mb-2">
                            <span class="input-group-text bg-dark border-secondary text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" id="bccSearch" class="form-control bg-dark border-secondary text-white" placeholder="Search leads..." onkeyup="filterBcc()">
                        </div>

                        <div class="bcc-list">
                            <?php foreach($all_leads as $l): ?>
                                <div class="form-check small mb-1 bcc-item">
                                    <input type="checkbox" name="bcc_list[]" value="<?php echo $l['email']; ?>" class="form-check-input bcc-box" onchange="updatePreview()">
                                    <label class="form-check-label"><?php echo $l['email']; ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <textarea id="bcc_preview" class="form-control mt-3 small" rows="3" readonly placeholder="Selected BCC emails..."></textarea>
                        <button type="submit" name="send_manual" class="btn btn-primary w-100 mt-3 py-2 fw-bold d-none d-md-block">Send Now</button>
                    </div>

                    <div class="col-12 mt-3" id="mobile_send_btn_standalone" style="display:none;">
                        <button type="submit" name="send_manual" class="btn btn-primary w-100 py-2 fw-bold">Send Now</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div id="template_section" class="section d-none">
        <div class="card p-4">
            <div class="d-flex justify-content-between mb-3 align-items-center"><h5 class="text-info fw-bold m-0">Job Profile Templates</h5><button class="btn btn-success btn-sm fw-bold" onclick="openModal()">+ Add New</button></div>
            <div class="table-responsive">
                <table class="table table-dark table-hover">
                    <thead><tr><th>Template Title</th><th class="text-end">Actions</th></tr></thead>
                    <tbody><?php foreach($all_templates as $tpl): ?><tr><td class="text-info fw-bold"><?php echo $tpl['template_name']; ?></td><td class="text-end"><button class="btn btn-sm btn-outline-warning btn-text" onclick='openModal(<?php echo json_encode($tpl); ?>)'>Edit</button><button class="btn btn-sm btn-outline-danger btn-text ms-1" onclick="askDelete(<?php echo $tpl['id']; ?>, 'template')">Delete</button><div class="d-flex justify-content-end gap-3 d-md-none"><button class="btn btn-sm btn-outline-warning btn-icon" onclick='openModal(<?php echo json_encode($tpl); ?>)'><i class="bi bi-pencil-square"></i></button><button class="btn btn-sm btn-outline-danger btn-icon" onclick="askDelete(<?php echo $tpl['id']; ?>, 'template')"><i class="bi bi-trash"></i></button></div></td></tr><?php endforeach; ?></tbody>
                </table>
            </div>
        </div>
    </div>

    <div id="log_section" class="section d-none">
        <div class="card p-4">
            <h5 class="mb-3 fw-bold">Email Logs</h5>
            <div class="table-responsive">
                <table class="table table-dark table-striped table-hover small">
                    <thead><tr><th>Time</th><th>Recipient</th><th class="desktop-badge-cell">Status</th></tr></thead>
                    <tbody><?php foreach($logs as $log): ?><tr><td><?php echo date('M d, H:i', strtotime($log['sent_at'])); ?></td><td><strong><?php echo $log['recipient']; ?></strong><div class="mobile-badge-block"><span class="badge <?php echo $log['status']=='Success'?'bg-success':'bg-danger';?>"><?php echo $log['status'];?></span></div></td><td class="desktop-badge-cell"><span class="badge <?php echo $log['status']=='Success'?'bg-success':'bg-danger';?>"><?php echo $log['status'];?></span></td></tr><?php endforeach; ?></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="tplModal" tabindex="-1">
    <div class="modal-dialog modal-lg"><div class="modal-content bg-dark border-secondary"><form method="POST"><input type="hidden" name="active_section" value="template_section"><div class="modal-header border-secondary"><h5>Template Editor</h5></div><div class="modal-body"><input type="hidden" name="template_id" id="t_id"><input type="text" name="t_name" id="t_name" class="form-control mb-3" placeholder="Template Name" required><input type="text" name="t_subject" id="t_subject" class="form-control mb-3" placeholder="Subject" required><textarea name="t_body" id="t_body" class="form-control" rows="10" required></textarea></div><div class="modal-footer border-secondary"><button type="submit" name="save_template" class="btn btn-info px-4">Save Profile</button></div></form></div></div>
</div>
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered"><div class="modal-content bg-dark border-secondary"><form method="POST"><div class="modal-body text-center p-4"><h6 class="mb-4 text-warning">Delete this <span id="del_label"></span>?</h6><input type="hidden" name="del_id" id="del_id"><input type="hidden" name="del_type" id="del_type"><button type="submit" name="delete_confirm" class="btn btn-danger w-100 fw-bold">Confirm Delete</button></div></form></div></div>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-3" style="margin-bottom: 70px;">
    <div id="liveToast" class="toast align-items-center text-white bg-<?php echo $toast_type; ?> border-0" role="alert"><div class="d-flex"><div class="toast-body"><?php echo $toast_msg; ?></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div></div>
</div>

<script src="js/jquery-3.6.0.min.js"></script>
<script src="js/bootstrap.bundle.min.js"></script>
<script>
const currentSection = "<?php echo $active_tab; ?>";

function showSection(id, el) { 
    $(".section").addClass("d-none"); $("#" + id).removeClass("d-none"); 
    $(".nav-link, .nav-item").removeClass("active"); $("#nav_" + id + ", #m_" + id).addClass("active");
}

function showFileName(input, targetId) { 
    if (input.files[0]) $("#" + targetId).text("Attached: " + input.files[0].name).removeClass("text-warning").addClass("text-info"); 
}

function applyTemplate(data) { 
    if(data) { $("#mail_subject").val(data.subject); $("#mail_body").val(data.body); } 
}

function toggleMobileBcc() {
    if($("#enableBccMobile").is(':checked')) {
        $("#bccColumn").fadeIn();
        $("#mobile_send_btn_standalone").hide();
    } else {
        $("#bccColumn").hide();
        $("#mobile_send_btn_standalone").show();
    }
}

// BCC SEARCH LOGIC
function filterBcc() {
    let val = $("#bccSearch").val().toLowerCase();
    $(".bcc-item").each(function() {
        let email = $(this).find("label").text().toLowerCase();
        $(this).toggle(email.indexOf(val) > -1);
    });
}

function toggleAll() { 
    let tick = $("#btnToggle").text() === "Select All"; 
    // Only toggle checkboxes that are currently visible (filtered results)
    $(".bcc-box:visible").prop("checked", tick); 
    $("#btnToggle").text(tick ? "Deselect All" : "Select All"); 
    updatePreview(); 
}

function updatePreview() { 
    let sel = []; $(".bcc-box:checked").each(function(){ sel.push($(this).val()); }); 
    $("#bcc_preview").val(sel.join(", ")); 
}

function askDelete(id, type) { 
    $("#del_id").val(id); $("#del_type").val(type); $("#del_label").text(type); 
    new bootstrap.Modal(document.getElementById('deleteModal')).show(); 
}

function openModal(d = null) { 
    $("#t_id").val(d ? d.id : ''); $("#t_name").val(d ? d.template_name : ''); 
    $("#t_subject").val(d ? d.subject : ''); $("#t_body").val(d ? d.body : ''); 
    new bootstrap.Modal(document.getElementById('tplModal')).show(); 
}

$(document).ready(function() { 
    showSection(currentSection); 
    if("<?php echo $toast_msg; ?>") new bootstrap.Toast(document.getElementById('liveToast')).show(); 
});
</script>
</body>
</html>