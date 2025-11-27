<?php
// setup.php - Run this once to create the database tables

$servername = "localhost";
$username = "root";
$password = "";
$database = "school_manage";

try {
    $pdo = new PDO("mysql:host=$servername;dbname=$database", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "Connected to database: $database<br>";

    // Users table
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        username VARCHAR(50) UNIQUE NOT NULL,
        email VARCHAR(100) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        role ENUM('admin', 'teacher', 'student') NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    echo "Users table created or already exists<br>";

    // Attendance table
    $pdo->exec("CREATE TABLE IF NOT EXISTS attendance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT,
        class_name VARCHAR(100) NOT NULL,
        date DATE NOT NULL,
        status ENUM('present', 'absent', 'late') NOT NULL,
        notes TEXT,
        marked_by INT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    echo "Attendance table created or already exists<br>";

    // Messages table
    $pdo->exec("CREATE TABLE IF NOT EXISTS messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sender_id INT NOT NULL,
        receiver_id INT,
        subject VARCHAR(255) NOT NULL,
        content TEXT NOT NULL,
        is_announcement BOOLEAN DEFAULT FALSE,
        is_read BOOLEAN DEFAULT FALSE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    echo "Messages table created or already exists<br>";

    // Insert sample data only if tables are empty
    $userCount = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($userCount == 0) {
        $pdo->exec("INSERT INTO users (name, username, email, password, role) VALUES
        ('Admin User', 'admin', 'admin@school.edu', '" . password_hash('password', PASSWORD_DEFAULT) . "', 'admin'),
        ('John Doe', 'teacher', 'john.doe@school.edu', '" . password_hash('password', PASSWORD_DEFAULT) . "', 'teacher'),
        ('Student One', 'student', 'student@school.edu', '" . password_hash('password', PASSWORD_DEFAULT) . "', 'student'),
        ('Jane Smith', 'janesmith', 'jane.smith@school.edu', '" . password_hash('password', PASSWORD_DEFAULT) . "', 'teacher'),
        ('Mike Johnson', 'mikej', 'mike.johnson@school.edu', '" . password_hash('password', PASSWORD_DEFAULT) . "', 'student')");
        echo "Sample users inserted<br>";
    } else {
        echo "Users table already has data ($userCount users)<br>";
    }

    $attendanceCount = $pdo->query("SELECT COUNT(*) FROM attendance")->fetchColumn();
    if ($attendanceCount == 0) {
        $pdo->exec("INSERT INTO attendance (user_id, class_name, date, status, notes, marked_by) VALUES
        (3, 'Grade 10 - Mathematics', '2023-10-15', 'present', 'Good participation', 2),
        (3, 'Grade 11 - Science', '2023-10-14', 'absent', 'Sick leave', 2),
        (5, 'Grade 10 - Mathematics', '2023-10-15', 'present', NULL, 2),
        (3, 'Grade 12 - English', '2023-10-13', 'late', 'Traffic delay', 2)");
        echo "Sample attendance inserted<br>";
    } else {
        echo "Attendance table already has data ($attendanceCount records)<br>";
    }

    $messageCount = $pdo->query("SELECT COUNT(*) FROM messages")->fetchColumn();
    if ($messageCount == 0) {
        $pdo->exec("INSERT INTO messages (sender_id, receiver_id, subject, content, is_announcement, is_read) VALUES
        (1, NULL, 'Staff Meeting Announcement', 'Dear Teachers and Staff,<br><br>This is a reminder about our monthly staff meeting scheduled for this Friday at 3:00 PM in the main conference room. Please bring your reports and suggestions.', TRUE, FALSE),
        (1, 2, 'System Maintenance', 'Dear John,<br><br>Please be informed that we have scheduled system maintenance for this Saturday from 8:00 AM to 12:00 PM. The school management system will be unavailable during this time.', FALSE, FALSE),
        (4, 2, 'Regarding Mathematics Performance', 'Dear John,<br><br>I hope this message finds you well. I wanted to discuss my son Mike\\'s performance in your mathematics class. He has been struggling with the recent algebra concepts.', FALSE, FALSE)");
        echo "Sample messages inserted<br>";
    } else {
        echo "Messages table already has data ($messageCount messages)<br>";
    }

    echo "<h3>Setup completed successfully!</h3>";
    echo "<p>You can now <a href='index.php'>go to the application</a></p>";
} catch (PDOException $e) {
    die("Setup failed: " . $e->getMessage());
}
