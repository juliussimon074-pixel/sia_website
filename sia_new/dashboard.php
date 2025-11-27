<?php
require_once 'config.php';

// Redirect if not logged in
if (!isLoggedIn()) {
    header("Location: index.php");
    exit();
}

// Get user counts
$admin_count = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
$teacher_count = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'teacher'")->fetchColumn();
$student_count = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();

// Get recent activity based on user role
if ($_SESSION['user_role'] == 'student') {
    $recent_activity = getStudentAttendance($_SESSION['user_id']);
} else {
    $recent_activity = getAllAttendance();
}

// Handle user actions (Admin only)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_user'])) {
    if ($_SESSION['user_role'] == 'admin') {
        $user_id = $_POST['user_id'];
        // Prevent admin from deleting themselves
        if ($user_id != $_SESSION['user_id']) {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            if ($stmt->execute([$user_id])) {
                $_SESSION['success'] = "User deleted successfully!";
            } else {
                $_SESSION['error'] = "Failed to delete user.";
            }
        } else {
            $_SESSION['error'] = "You cannot delete your own account.";
        }
        header("Location: dashboard.php");
        exit();
    }
}

// Handle attendance actions
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['mark_attendance'])) {
    if ($_SESSION['user_role'] == 'teacher' || $_SESSION['user_role'] == 'admin') {
        $user_id = $_POST['student_id'];
        $class_name = $_POST['class_name'];
        $date = $_POST['date'];
        $status = $_POST['status'];
        $notes = $_POST['notes'];

        $stmt = $pdo->prepare("INSERT INTO attendance (user_id, class_name, date, status, notes, marked_by) VALUES (?, ?, ?, ?, ?, ?)");
        if ($stmt->execute([$user_id, $class_name, $date, $status, $notes, $_SESSION['user_id']])) {
            $_SESSION['success'] = "Attendance marked successfully!";
        } else {
            $_SESSION['error'] = "Failed to mark attendance.";
        }
        header("Location: dashboard.php");
        exit();
    }
}

// Handle messaging
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_message'])) {
    if ($_SESSION['user_role'] != 'student') {
        $receiver_id = $_POST['receiver_id'] ?: NULL;
        $subject = $_POST['subject'];
        $content = $_POST['content'];
        $is_announcement = $receiver_id ? 0 : 1;

        $stmt = $pdo->prepare("INSERT INTO messages (sender_id, receiver_id, subject, content, is_announcement) VALUES (?, ?, ?, ?, ?)");
        if ($stmt->execute([$_SESSION['user_id'], $receiver_id, $subject, $content, $is_announcement])) {
            $_SESSION['success'] = "Message sent successfully!";
        } else {
            $_SESSION['error'] = "Failed to send message.";
        }
        header("Location: dashboard.php");
        exit();
    }
}

// Handle add user (Admin only)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_user'])) {
    if ($_SESSION['user_role'] == 'admin') {
        $name = $_POST['name'];
        $username = $_POST['username'];
        $email = $_POST['email'];
        $password = $_POST['password'];
        $role = $_POST['role'];

        // Check if username or email already exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);

        if ($stmt->fetch()) {
            $_SESSION['error'] = "Username or email already exists!";
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (name, username, email, password, role) VALUES (?, ?, ?, ?, ?)");

            if ($stmt->execute([$name, $username, $email, $hashed_password, $role])) {
                $_SESSION['success'] = "User added successfully!";
            } else {
                $_SESSION['error'] = "Failed to add user.";
            }
        }
        header("Location: dashboard.php");
        exit();
    }
}

// Handle message viewing via AJAX
if (isset($_GET['action']) && $_GET['action'] == 'get_message' && isset($_GET['message_id'])) {
    $message = getMessageById($_GET['message_id']);
    if ($message) {
        markMessageAsRead($_GET['message_id']);
        echo json_encode([
            'success' => true,
            'subject' => $message['subject'],
            'sender' => $message['sender_name'],
            'date' => date('M j, Y g:i A', strtotime($message['created_at'])),
            'content' => $message['content'],
            'is_announcement' => $message['is_announcement']
        ]);
    } else {
        echo json_encode(['success' => false]);
    }
    exit();
}

// Handle reply message
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_reply'])) {
    $original_message_id = $_POST['original_message_id'];
    $reply_content = $_POST['reply_content'];

    // Get original message to reply to
    $original_message = getMessageById($original_message_id);
    if ($original_message) {
        $subject = "Re: " . $original_message['subject'];
        $receiver_id = $original_message['sender_id'];

        $stmt = $pdo->prepare("INSERT INTO messages (sender_id, receiver_id, subject, content, is_announcement) VALUES (?, ?, ?, ?, 0)");
        if ($stmt->execute([$_SESSION['user_id'], $receiver_id, $subject, $reply_content])) {
            $_SESSION['success'] = "Reply sent successfully!";
        } else {
            $_SESSION['error'] = "Failed to send reply.";
        }
    }
    header("Location: dashboard.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - School Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #3498db;
            --secondary: #2c3e50;
            --success: #2ecc71;
            --warning: #f39c12;
            --danger: #e74c3c;
            --light: #ecf0f1;
            --dark: #34495e;
            --admin: #9b59b6;
            --teacher: #1abc9c;
            --student: #3498db;
        }

        .logo-icon {
            font-size: 2rem;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--light);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            color: var(--secondary);
        }

        .welcome-section {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            border-radius: 8px;
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: white;
        }

        .stat-icon.admin {
            background-color: var(--admin);
        }

        .stat-icon.teacher {
            background-color: var(--teacher);
        }

        .stat-icon.student {
            background-color: var(--student);
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
            animation: fadeIn 0.5s ease;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .status-present {
            color: var(--success);
            font-weight: 600;
        }

        .status-absent {
            color: var(--danger);
            font-weight: 600;
        }

        .status-late {
            color: var(--warning);
            font-weight: 600;
        }

        .message-list {
            max-height: 400px;
            overflow-y: auto;
        }

        .message-item {
            cursor: pointer;
            transition: background-color 0.3s;
            border-left: 3px solid transparent;
        }

        .message-item:hover {
            background-color: #f8f9fa;
        }

        .message-item.active {
            background-color: rgba(52, 152, 219, 0.1);
            border-left-color: var(--primary);
        }

        .message-item.unread {
            background-color: #e3f2fd;
            font-weight: 600;
        }

        .message-content {
            max-height: 400px;
            overflow-y: auto;
        }

        .nav-tabs li {
            cursor: pointer;
        }

        .hidden {
            display: none;
        }

        .role-badge {
            font-size: 0.8em;
            padding: 0.3em 0.6em;
            border-radius: 15px;
        }

        .badge-admin {
            background-color: var(--admin);
            color: white;
        }

        .badge-teacher {
            background-color: var(--teacher);
            color: white;
        }

        .badge-student {
            background-color: var(--student);
            color: white;
        }
    </style>
</head>

<body class="bg-success">
    <header class="bg-primary text-white py-3">
        <div class="container">
            <div class="d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center">
                    <div class="logo-icon me-2">🏫</div>
                    <h1 class="h3 mb-0">School Management System</h1>
                </div>
                <div class="user-info d-flex align-items-center">
                    <div class="user-avatar me-2"><?php echo strtoupper(substr($_SESSION['user_name'], 0, 1)); ?></div>
                    <span><?php echo $_SESSION['user_name']; ?>
                        <span class="role-badge badge-<?php echo $_SESSION['user_role']; ?>">
                            <?php echo ucfirst($_SESSION['user_role']); ?>
                        </span>
                    </span>
                </div>
            </div>
        </div>
    </header>

    <section id="dashboard">
        <nav class="bg-white shadow-sm">
            <div class="container">
                <ul class="nav nav-tabs border-0">
                    <li class="nav-item"><a class="nav-link active" data-tab="dashboard-tab" href="#">Dashboard</a></li>
                    <?php if ($_SESSION['user_role'] == 'admin'): ?>
                        <li class="nav-item"><a class="nav-link" data-tab="user-module" href="#">👤 User Module</a></li>
                    <?php endif; ?>
                    <li class="nav-item"><a class="nav-link" data-tab="attendance-module" href="#">🧾 Attendance Module</a></li>
                    <li class="nav-item"><a class="nav-link" data-tab="messaging-module" href="#">💬 Messaging Module</a></li>
                    <li class="nav-item ms-auto"><a class="nav-link text-danger" href="logout.php">Logout</a></li>
                </ul>
            </div>
        </nav>

        <main class="container py-4">
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php echo $_SESSION['success']; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo $_SESSION['error']; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>

            <!-- Dashboard Tab -->
            <section id="dashboard-tab" class="tab-content active">
                <div class="welcome-section p-4 mb-4">
                    <h2>Welcome back, <?php echo $_SESSION['user_name']; ?>!</h2>
                    <p class="mb-0">Here's an overview of your school management system</p>
                </div>
                <div class="row mb-4">
                    <div class="col-md-4 mb-3">
                        <div class="stat-card card d-flex flex-row align-items-center p-3 h-100">
                            <div class="stat-icon admin me-3"><i class="fas fa-user-shield"></i></div>
                            <div class="stat-info">
                                <h3 class="mb-0"><?php echo $admin_count; ?></h3>
                                <p class="mb-0 text-muted">Administrators</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="stat-card card d-flex flex-row align-items-center p-3 h-100">
                            <div class="stat-icon teacher me-3"><i class="fas fa-chalkboard-teacher"></i></div>
                            <div class="stat-info">
                                <h3 class="mb-0"><?php echo $teacher_count; ?></h3>
                                <p class="mb-0 text-muted">Teachers</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="stat-card card d-flex flex-row align-items-center p-3 h-100">
                            <div class="stat-icon student me-3"><i class="fas fa-user-graduate"></i></div>
                            <div class="stat-info">
                                <h3 class="mb-0"><?php echo $student_count; ?></h3>
                                <p class="mb-0 text-muted">Students</p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2>Recent Activity</h2>
                </div>
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <?php if ($_SESSION['user_role'] != 'student'): ?><th>Student</th><?php endif; ?>
                                        <th>Class</th>
                                        <th>Status</th>
                                        <th>Details</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($recent_activity)): ?>
                                        <tr>
                                            <td colspan="<?php echo $_SESSION['user_role'] != 'student' ? '5' : '4'; ?>" class="text-center">No recent activity</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach (array_slice($recent_activity, 0, 5) as $activity): ?>
                                            <tr>
                                                <td><?php echo $activity['date']; ?></td>
                                                <?php if ($_SESSION['user_role'] != 'student'): ?>
                                                    <td><?php echo isset($activity['student_name']) ? $activity['student_name'] : 'Unknown'; ?></td>
                                                <?php endif; ?>
                                                <td><?php echo $activity['class_name']; ?></td>
                                                <td>
                                                    <span class="status-<?php echo $activity['status']; ?>">
                                                        <?php echo ucfirst($activity['status']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo $activity['notes'] ?: '-'; ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- User Module Tab (Admin Only) -->
            <?php if ($_SESSION['user_role'] == 'admin'): ?>
                <section id="user-module" class="tab-content">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2>User Management</h2>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">Add User</button>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>Username</th>
                                            <th>Role</th>
                                            <th>Email</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $users = $pdo->query("SELECT * FROM users ORDER BY role, name")->fetchAll(PDO::FETCH_ASSOC);
                                        foreach ($users as $user):
                                        ?>
                                            <tr>
                                                <td><?php echo $user['name']; ?></td>
                                                <td><?php echo $user['username']; ?></td>
                                                <td>
                                                    <span class="role-badge badge-<?php echo $user['role']; ?>">
                                                        <?php echo ucfirst($user['role']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo $user['email']; ?></td>
                                                <td>
                                                    <button class="btn btn-primary btn-sm me-1" onclick="editUser(<?php echo $user['id']; ?>)">Edit</button>
                                                    <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this user?')">
                                                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                            <button type="submit" name="delete_user" class="btn btn-danger btn-sm">Delete</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <button class="btn btn-danger btn-sm" disabled>Delete</button>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Add User Modal -->
                    <div class="modal fade" id="addUserModal" tabindex="-1">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Add New User</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <form method="POST">
                                    <div class="modal-body">
                                        <div class="mb-3">
                                            <label class="form-label">Full Name</label>
                                            <input type="text" class="form-control" name="name" required>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Username</label>
                                            <input type="text" class="form-control" name="username" required>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Email</label>
                                            <input type="email" class="form-control" name="email" required>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Password</label>
                                            <input type="password" class="form-control" name="password" required>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Role</label>
                                            <select class="form-select" name="role" required>
                                                <option value="admin">Admin</option>
                                                <option value="teacher">Teacher</option>
                                                <option value="student">Student</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                        <button type="submit" name="add_user" class="btn btn-primary">Add User</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Attendance Module Tab -->
            <section id="attendance-module" class="tab-content">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2>Attendance Management</h2>
                    <?php if ($_SESSION['user_role'] == 'teacher' || $_SESSION['user_role'] == 'admin'): ?>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#markAttendanceModal">Mark Attendance</button>
                    <?php endif; ?>
                </div>
                <div class="row">
                    <?php if ($_SESSION['user_role'] == 'teacher' || $_SESSION['user_role'] == 'admin'): ?>
                        <div class="col-md-6 mb-4">
                            <div class="card">
                                <div class="card-body">
                                    <h3 class="card-title">Mark Attendance</h3>
                                    <form method="POST">
                                        <div class="mb-3">
                                            <label for="student_id" class="form-label">Select Student</label>
                                            <select id="student_id" name="student_id" class="form-select" required>
                                                <?php
                                                $students = getAllStudents();
                                                foreach ($students as $student):
                                                ?>
                                                    <option value="<?php echo $student['id']; ?>"><?php echo $student['name']; ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="mb-3">
                                            <label for="class_name" class="form-label">Class</label>
                                            <input type="text" id="class_name" name="class_name" class="form-control" placeholder="e.g., Grade 10 - Mathematics" required>
                                        </div>
                                        <div class="mb-3">
                                            <label for="date" class="form-label">Date</label>
                                            <input type="date" id="date" name="date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Attendance Status</label>
                                            <div class="d-flex gap-2 mt-2">
                                                <button type="button" class="btn btn-success status-btn" data-status="present">Present</button>
                                                <button type="button" class="btn btn-danger status-btn" data-status="absent">Absent</button>
                                                <button type="button" class="btn btn-warning status-btn" data-status="late">Late</button>
                                            </div>
                                            <input type="hidden" id="status" name="status" required>
                                        </div>
                                        <div class="mb-3">
                                            <label for="notes" class="form-label">Notes (Optional)</label>
                                            <textarea id="notes" name="notes" class="form-control" rows="3" placeholder="Add any notes..."></textarea>
                                        </div>
                                        <button type="submit" name="mark_attendance" class="btn btn-primary w-100">Submit Attendance</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="<?php echo ($_SESSION['user_role'] == 'teacher' || $_SESSION['user_role'] == 'admin') ? 'col-md-6' : 'col-12'; ?>">
                        <div class="card">
                            <div class="card-body">
                                <h3 class="card-title">
                                    <?php if ($_SESSION['user_role'] == 'student'): ?>
                                        My Attendance Records
                                    <?php else: ?>
                                        All Attendance Records
                                    <?php endif; ?>
                                </h3>
                                <div class="table-responsive">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th>Date</th>
                                                <?php if ($_SESSION['user_role'] != 'student'): ?>
                                                    <th>Student</th>
                                                <?php endif; ?>
                                                <th>Class</th>
                                                <th>Status</th>
                                                <th>Notes</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            // Get attendance records based on role
                                            if ($_SESSION['user_role'] == 'student') {
                                                $attendance_records = getStudentAttendance($_SESSION['user_id']);
                                            } else {
                                                $attendance_records = getAllAttendance();
                                            }

                                            if (empty($attendance_records)):
                                            ?>
                                                <tr>
                                                    <td colspan="<?php echo $_SESSION['user_role'] != 'student' ? '5' : '4'; ?>" class="text-center">No attendance records found</td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($attendance_records as $record): ?>
                                                    <tr>
                                                        <td><?php echo $record['date']; ?></td>
                                                        <?php if ($_SESSION['user_role'] != 'student'): ?>
                                                            <td><?php echo isset($record['student_name']) ? $record['student_name'] : 'Unknown'; ?></td>
                                                        <?php endif; ?>
                                                        <td><?php echo $record['class_name']; ?></td>
                                                        <td class="status-<?php echo $record['status']; ?>"><?php echo ucfirst($record['status']); ?></td>
                                                        <td><?php echo $record['notes'] ?: '-'; ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Mark Attendance Modal -->
                <?php if ($_SESSION['user_role'] == 'teacher' || $_SESSION['user_role'] == 'admin'): ?>
                    <div class="modal fade" id="markAttendanceModal" tabindex="-1">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Mark Attendance</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <form method="POST">
                                    <div class="modal-body">
                                        <div class="mb-3">
                                            <label class="form-label">Select Student</label>
                                            <select name="student_id" class="form-select" required>
                                                <?php foreach ($students as $student): ?>
                                                    <option value="<?php echo $student['id']; ?>"><?php echo $student['name']; ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Class</label>
                                            <input type="text" name="class_name" class="form-control" placeholder="e.g., Grade 10 - Mathematics" required>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Date</label>
                                            <input type="date" name="date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Status</label>
                                            <select name="status" class="form-select" required>
                                                <option value="present">Present</option>
                                                <option value="absent">Absent</option>
                                                <option value="late">Late</option>
                                            </select>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Notes (Optional)</label>
                                            <textarea name="notes" class="form-control" rows="3" placeholder="Add any notes..."></textarea>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                        <button type="submit" name="mark_attendance" class="btn btn-primary">Mark Attendance</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Messaging Module Tab -->
            <section id="messaging-module" class="tab-content">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2>School Messaging</h2>
                    <?php if ($_SESSION['user_role'] != 'student'): ?>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newMessageModal">New Message</button>
                    <?php endif; ?>
                </div>
                <div class="row">
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-body message-list">
                                <?php
                                $messages = getUserMessages($_SESSION['user_id'], $_SESSION['user_role']);
                                foreach ($messages as $message):
                                ?>
                                    <div class="message-item p-3 border-bottom <?php echo !$message['is_read'] ? 'unread' : ''; ?>"
                                        data-message-id="<?php echo $message['id']; ?>">
                                        <div class="message-sender fw-bold"><?php echo $message['sender_name']; ?></div>
                                        <div class="message-preview text-muted"><?php echo $message['subject']; ?></div>
                                        <small class="text-muted"><?php echo date('M j, Y', strtotime($message['created_at'])); ?></small>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-body">
                                <div class="message-header mb-3">
                                    <h3 id="messageSubject">Select a message to view</h3>
                                    <p id="messageDetails" class="text-muted"></p>
                                </div>
                                <div class="message-body mb-3" id="messageBody">
                                    <p class="text-muted">Select a message from the list to view its content.</p>
                                </div>
                                <div class="message-compose hidden" id="replySection">
                                    <form method="POST" id="replyForm">
                                        <input type="hidden" name="original_message_id" id="originalMessageId">
                                        <div class="mb-3">
                                            <label class="form-label">Your Reply</label>
                                            <textarea class="form-control" name="reply_content" id="replyMessage" rows="4" placeholder="Type your reply..." required></textarea>
                                        </div>
                                        <button type="submit" name="send_reply" class="btn btn-primary">Send Reply</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- New Message Modal -->
                <?php if ($_SESSION['user_role'] != 'student'): ?>
                    <div class="modal fade" id="newMessageModal" tabindex="-1">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Compose New Message</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <form method="POST">
                                    <div class="modal-body">
                                        <div class="mb-3">
                                            <label class="form-label">To</label>
                                            <select class="form-select" name="receiver_id">
                                                <option value="">All Users (Announcement)</option>
                                                <?php
                                                $users = getUsersExceptCurrent($_SESSION['user_id']);
                                                foreach ($users as $user):
                                                ?>
                                                    <option value="<?php echo $user['id']; ?>"><?php echo $user['name']; ?> (<?php echo $user['role']; ?>)</option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Subject</label>
                                            <input type="text" class="form-control" name="subject" required>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Message</label>
                                            <textarea class="form-control" name="content" rows="5" required></textarea>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                        <button type="submit" name="send_message" class="btn btn-primary">Send Message</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </section>

    <footer class="bg-dark text-white py-3 mt-auto">
        <div class="container text-center">
            <p class="mb-0">&copy; 2025 School Management System. All rights reserved.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Tab navigation
        const tabs = document.querySelectorAll('.nav-link[data-tab]');
        tabs.forEach(tab => {
            tab.addEventListener('click', function(e) {
                e.preventDefault();

                // Update active tab
                tabs.forEach(t => t.classList.remove('active'));
                this.classList.add('active');

                // Update active content
                document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
                const tabId = this.getAttribute('data-tab');
                document.getElementById(tabId).classList.add('active');
            });
        });

        // Attendance status buttons
        const statusButtons = document.querySelectorAll('.status-btn');
        const statusInput = document.getElementById('status');

        if (statusButtons.length > 0) {
            statusButtons.forEach(button => {
                button.addEventListener('click', function() {
                    statusButtons.forEach(btn => {
                        btn.style.opacity = '0.7';
                    });
                    this.style.opacity = '1';
                    statusInput.value = this.getAttribute('data-status');
                });
            });
        }

        // Message viewing with AJAX
        const messageItems = document.querySelectorAll('.message-item');
        const messageSubject = document.getElementById('messageSubject');
        const messageDetails = document.getElementById('messageDetails');
        const messageBody = document.getElementById('messageBody');
        const replySection = document.getElementById('replySection');
        const originalMessageId = document.getElementById('originalMessageId');

        messageItems.forEach(item => {
            item.addEventListener('click', function() {
                // Mark as active
                messageItems.forEach(i => {
                    i.classList.remove('active');
                    i.classList.remove('unread');
                });
                this.classList.add('active');

                const messageId = this.getAttribute('data-message-id');

                // Fetch message content via AJAX
                fetch(`dashboard.php?action=get_message&message_id=${messageId}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            messageSubject.textContent = data.subject;
                            messageDetails.innerHTML = `<strong>From:</strong> ${data.sender} | <strong>Date:</strong> ${data.date}`;
                            messageBody.innerHTML = data.content;

                            // Set original message ID for reply
                            originalMessageId.value = messageId;

                            // Show reply section (hide for announcements sent by current user)
                            if (!data.is_announcement) {
                                replySection.classList.remove('hidden');
                            } else {
                                replySection.classList.add('hidden');
                            }
                        } else {
                            messageBody.innerHTML = '<p class="text-danger">Error loading message content.</p>';
                            replySection.classList.add('hidden');
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        messageBody.innerHTML = '<p class="text-danger">Error loading message content.</p>';
                        replySection.classList.add('hidden');
                    });
            });
        });

        // Edit user (placeholder function)
        function editUser(userId) {
            alert('Edit user with ID: ' + userId + ' - This would open an edit form in a complete implementation.');
        }

        // Auto-hide alerts after 5 seconds
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
    </script>
</body>

</html>