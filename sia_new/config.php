<?php
// Database configuration
$servername = "localhost";
$username = "root";
$password = "";
$database = "school_manage";

// Start session
session_start();

// Create database connection
try {
    $pdo = new PDO("mysql:host=$servername;dbname=$database", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// Function to check if user is logged in
function isLoggedIn()
{
    return isset($_SESSION['user_id']);
}

// Function to check user role
function checkRole($allowedRoles)
{
    if (!isLoggedIn() || !in_array($_SESSION['user_role'], $allowedRoles)) {
        header("Location: index.php");
        exit();
    }
}

// Function to get user by ID
function getUserById($id)
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Function to get all students (for teachers)
function getAllStudents()
{
    global $pdo;
    $stmt = $pdo->query("SELECT * FROM users WHERE role = 'student' ORDER BY name");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to get all teachers
function getAllTeachers()
{
    global $pdo;
    $stmt = $pdo->query("SELECT * FROM users WHERE role = 'teacher' ORDER BY name");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to get student attendance records
function getStudentAttendance($student_id)
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM attendance WHERE user_id = ? ORDER BY date DESC");
    $stmt->execute([$student_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to get all attendance records (for teachers/admin)
function getAllAttendance()
{
    global $pdo;
    $stmt = $pdo->query("SELECT a.*, u.name as student_name FROM attendance a 
                        LEFT JOIN users u ON a.user_id = u.id 
                        ORDER BY a.date DESC");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to get messages for user
function getUserMessages($user_id, $user_role)
{
    global $pdo;
    if ($user_role == 'admin') {
        $stmt = $pdo->prepare("SELECT m.*, u.name as sender_name FROM messages m 
                              LEFT JOIN users u ON m.sender_id = u.id 
                              ORDER BY m.created_at DESC");
        $stmt->execute();
    } else {
        $stmt = $pdo->prepare("SELECT m.*, u.name as sender_name FROM messages m 
                              LEFT JOIN users u ON m.sender_id = u.id 
                              WHERE m.is_announcement = 1 OR m.receiver_id = ? OR m.sender_id = ?
                              ORDER BY m.created_at DESC");
        $stmt->execute([$user_id, $user_id]);
    }
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to get all users except current user
function getUsersExceptCurrent($current_user_id)
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id != ? ORDER BY name");
    $stmt->execute([$current_user_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to get message by ID
function getMessageById($message_id)
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT m.*, u.name as sender_name FROM messages m 
                          LEFT JOIN users u ON m.sender_id = u.id 
                          WHERE m.id = ?");
    $stmt->execute([$message_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Function to mark message as read
function markMessageAsRead($message_id)
{
    global $pdo;
    $stmt = $pdo->prepare("UPDATE messages SET is_read = 1 WHERE id = ?");
    $stmt->execute([$message_id]);
}

// Function to update user profile
function updateUserProfile($user_id, $name, $username, $email, $role, $password = null)
{
    global $pdo;

    if ($password) {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET name = ?, username = ?, email = ?, role = ?, password = ? WHERE id = ?");
        return $stmt->execute([$name, $username, $email, $role, $hashed_password, $user_id]);
    } else {
        $stmt = $pdo->prepare("UPDATE users SET name = ?, username = ?, email = ?, role = ? WHERE id = ?");
        return $stmt->execute([$name, $username, $email, $role, $user_id]);
    }
}
