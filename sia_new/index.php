<?php
require_once 'config.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header("Location: dashboard.php");
    exit();
}

$login_error = "";
$register_error = "";
$register_success = "";

// Handle login
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['login'])) {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['user_username'] = $user['username'];

            header("Location: dashboard.php");
            exit();
        } else {
            $login_error = "Invalid username or password";
        }
    } catch (PDOException $e) {
        $login_error = "Database error: " . $e->getMessage();
    }
}

// Handle registration
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['register'])) {
    $name = trim($_POST['name']);
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);
    $confirm_password = trim($_POST['confirm_password']);
    $role = $_POST['role'];

    // Validation
    if (empty($name) || empty($username) || empty($email) || empty($password)) {
        $register_error = "All fields are required";
    } elseif ($password !== $confirm_password) {
        $register_error = "Passwords do not match";
    } elseif (strlen($password) < 6) {
        $register_error = "Password must be at least 6 characters long";
    } else {
        try {
            // Check if username exists
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
            $stmt->execute([$username, $email]);

            if ($stmt->fetch()) {
                $register_error = "Username or email already exists";
            } else {
                // Insert new user
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (name, username, email, password, role) VALUES (?, ?, ?, ?, ?)");

                if ($stmt->execute([$name, $username, $email, $hashed_password, $role])) {
                    // Get the newly created user
                    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
                    $stmt->execute([$username]);
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($user) {
                        // Auto-login after registration
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['user_name'] = $user['name'];
                        $_SESSION['user_role'] = $user['role'];
                        $_SESSION['user_username'] = $user['username'];

                        header("Location: dashboard.php");
                        exit();
                    } else {
                        $register_success = "Registration successful! Please login.";
                    }
                } else {
                    $register_error = "Registration failed. Please try again.";
                }
            }
        } catch (PDOException $e) {
            $register_error = "Database error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Management System - Login</title>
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

        .auth-container {
            min-height: 80vh;
        }

        .auth-form {
            max-width: 450px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        .auth-tabs {
            border-bottom: 1px solid #dee2e6;
        }

        .auth-tab {
            flex: 1;
            text-align: center;
            padding: 0.75rem;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            transition: all 0.3s ease;
        }

        .auth-tab.active {
            border-bottom: 3px solid var(--primary);
            color: var(--primary);
            font-weight: 600;
        }

        .user-type {
            text-align: center;
            padding: 1rem;
            border: 2px solid #dee2e6;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .user-type.active {
            border-color: var(--primary);
            background-color: rgba(52, 152, 219, 0.1);
        }

        .user-type.admin.active {
            border-color: var(--admin);
            background-color: rgba(155, 89, 182, 0.1);
        }

        .user-type.teacher.active {
            border-color: var(--teacher);
            background-color: rgba(26, 188, 156, 0.1);
        }

        .user-type.student.active {
            border-color: var(--student);
            background-color: rgba(52, 152, 219, 0.1);
        }

        .user-icon {
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }

        .hidden {
            display: none;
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
            </div>
        </div>
    </header>

     <section class="py-0 text-white text-center">
    <div class="container">
        <img src="image/nvsuL-removebg-preview.png" alt="Hero Logo" class="img-fluid mb-3" style="max-width: 300px;">
        <h1 class="display-5">Welcome to Our Website</h1>
    </div>
</section>

    <main id="authSection" class="py-5">
        <div class="container auth-container d-flex justify-content-center align-items-center">
            <div class="auth-form card p-4 w-100">
                <div class="auth-tabs d-flex mb-4">
                    <div class="auth-tab active" id="loginTab">Login</div>
                    <div class="auth-tab" id="registerTab">Register</div>
                </div>

                <form id="loginForm" method="POST">
                    <?php if (!empty($login_error)): ?>
                        <div class="alert alert-danger"><?php echo $login_error; ?></div>
                    <?php endif; ?>
                    <?php if (!empty($register_success)): ?>
                        <div class="alert alert-success"><?php echo $register_success; ?></div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="loginUsername" class="form-label">Username</label>
                        <input type="text" class="form-control" id="loginUsername" name="username" placeholder="Enter your username" required value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                    </div>
                    <div class="mb-3">
                        <label for="loginPassword" class="form-label">Password</label>
                        <input type="password" class="form-control" id="loginPassword" name="password" placeholder="Enter your password" required>
                    </div>
                    <button type="submit" name="login" class="btn btn-primary w-100">Login</button>
                    <div class="text-center mt-3">
                        <a href="#" id="showRegister" class="text-primary">Don't have an account? Register here</a>
                    </div>
                </form>

                <form id="registerForm" method="POST" class="hidden">
                    <?php if (!empty($register_error)): ?>
                        <div class="alert alert-danger"><?php echo $register_error; ?></div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="registerName" class="form-label">Full Name</label>
                        <input type="text" class="form-control" id="registerName" name="name" placeholder="Enter your full name" required value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>">
                    </div>
                    <div class="mb-3">
                        <label for="registerUsername" class="form-label">Username</label>
                        <input type="text" class="form-control" id="registerUsername" name="username" placeholder="Choose a username" required value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                    </div>
                    <div class="mb-3">
                        <label for="registerEmail" class="form-label">Email</label>
                        <input type="email" class="form-control" id="registerEmail" name="email" placeholder="Enter your email" required value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                    </div>
                    <div class="mb-3">
                        <label for="registerPassword" class="form-label">Password</label>
                        <input type="password" class="form-control" id="registerPassword" name="password" placeholder="Create a password (min. 6 characters)" required>
                    </div>
                    <div class="mb-3">
                        <label for="confirmPassword" class="form-label">Confirm Password</label>
                        <input type="password" class="form-control" id="confirmPassword" name="confirm_password" placeholder="Confirm your password" required>
                    </div>
                    <div class="user-type-selector d-flex gap-2 mb-3">
                        <input type="hidden" id="userRole" name="role" value="teacher">
                        <div class="user-type admin flex-fill" data-role="admin">
                            <div class="user-icon">👨‍💼</div>
                            <div>Admin</div>
                        </div>
                        <div class="user-type teacher active flex-fill" data-role="teacher">
                            <div class="user-icon">👩‍🏫</div>
                            <div>Teacher</div>
                        </div>
                        <div class="user-type student flex-fill" data-role="student">
                            <div class="user-icon">👨‍🎓</div>
                            <div>Student</div>
                        </div>
                    </div>
                    <button type="submit" name="register" class="btn btn-primary w-100">Register</button>
                    <div class="text-center mt-3">
                        <a href="#" id="showLogin" class="text-primary">Already have an account? Login here</a>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <footer class="bg-dark text-white py-3 mt-auto">
        <div class="container text-center">
            <p class="mb-0">&copy;Developed by: BSIT-3C School Management System</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const loginForm = document.getElementById('loginForm');
        const registerForm = document.getElementById('registerForm');
        const loginTab = document.getElementById('loginTab');
        const registerTab = document.getElementById('registerTab');
        const showRegister = document.getElementById('showRegister');
        const showLogin = document.getElementById('showLogin');
        const userRoleInput = document.getElementById('userRole');

        function switchAuthTab(tab) {
            if (tab === 'login') {
                loginTab.classList.add('active');
                registerTab.classList.remove('active');
                loginForm.classList.remove('hidden');
                registerForm.classList.add('hidden');
            } else {
                registerTab.classList.add('active');
                loginTab.classList.remove('active');
                registerForm.classList.remove('hidden');
                loginForm.classList.add('hidden');
            }
        }

        loginTab.addEventListener('click', () => switchAuthTab('login'));
        registerTab.addEventListener('click', () => switchAuthTab('register'));
        showRegister.addEventListener('click', (e) => {
            e.preventDefault();
            switchAuthTab('register');
        });
        showLogin.addEventListener('click', (e) => {
            e.preventDefault();
            switchAuthTab('login');
        });

        const userTypes = document.querySelectorAll('.user-type');
        userTypes.forEach(type => {
            type.addEventListener('click', function() {
                userTypes.forEach(t => t.classList.remove('active'));
                this.classList.add('active');
                userRoleInput.value = this.getAttribute('data-role');
            });
        });

        const registerPassword = document.getElementById('registerPassword');
        const confirmPassword = document.getElementById('confirmPassword');

        function validatePassword() {
            if (registerPassword.value !== confirmPassword.value) {
                confirmPassword.setCustomValidity("Passwords don't match");
            } else {
                confirmPassword.setCustomValidity('');
            }
        }
        registerPassword.addEventListener('change', validatePassword);
        confirmPassword.addEventListener('keyup', validatePassword);
    </script>
</body>

</html>