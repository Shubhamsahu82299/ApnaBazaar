<?php
// Config include (Handling Session Init & Auto Cookie Auth Failsafe)
include('includes/config.php');

// Dynamic HTTPS detection for Cookies
$is_secure_conn = isset($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] === 'on' || $_SERVER['HTTPS'] == 1) 
                  || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

// Persistent login check via cookie if session not set
if (!isset($_SESSION['login']) && isset($_COOKIE['auth_token'])) {
    $token_data = explode(':', $_COOKIE['auth_token']);
    if (count($token_data) === 2) {
        list($selector, $validator) = $token_data;
        
        $stmt = mysqli_prepare($con, "SELECT * FROM auth_tokens WHERE selector = ? AND expires >= NOW()");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 's', $selector);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $token = mysqli_fetch_assoc($result);
            mysqli_stmt_close($stmt);

            if ($token && password_verify($validator, $token['validator'])) {
                $user_id = intval($token['user_id']);
                $stmt_u = mysqli_prepare($con, "SELECT * FROM users WHERE id = ?");
                mysqli_stmt_bind_param($stmt_u, 'i', $user_id);
                mysqli_stmt_execute($stmt_u);
                $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_u));
                mysqli_stmt_close($stmt_u);

                if ($user) {
                    $_SESSION['login'] = $user['email'];
                    $_SESSION['id'] = $user['id'];
                    $_SESSION['username'] = $user['name'];

                    // Rotate Token
                    $new_selector = bin2hex(random_bytes(16));
                    $new_validator = bin2hex(random_bytes(32));
                    $new_hashed_validator = password_hash($new_validator, PASSWORD_DEFAULT);
                    $new_expires = date('Y-m-d H:i:s', strtotime('+30 days'));

                    $del_stmt = mysqli_prepare($con, "DELETE FROM auth_tokens WHERE selector = ?");
                    mysqli_stmt_bind_param($del_stmt, 's', $selector);
                    mysqli_stmt_execute($del_stmt);
                    mysqli_stmt_close($del_stmt);

                    $stmt_ins = mysqli_prepare($con, "INSERT INTO auth_tokens (user_id, selector, validator, expires) VALUES (?, ?, ?, ?)");
                    mysqli_stmt_bind_param($stmt_ins, 'isss', $user['id'], $new_selector, $new_hashed_validator, $new_expires);
                    mysqli_stmt_execute($stmt_ins);
                    mysqli_stmt_close($stmt_ins);

                    setcookie('auth_token', "$new_selector:$new_validator", [
                        'expires' => time() + (86400 * 30),
                        'path' => '/',
                        'domain' => '',
                        'secure' => $is_secure_conn,
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ]);
                }
            } else {
                setcookie('auth_token', '', time() - 3600, "/");
            }
        }
    }
}

// === USER REGISTRATION ===
if (isset($_POST['submit'])) {
    $name = mysqli_real_escape_string($con, $_POST['fullname']);
    $email = mysqli_real_escape_string($con, $_POST['emailid']);
    $contactno = mysqli_real_escape_string($con, $_POST['contactno']);
    $password = md5($_POST['password']);
    $remember_me = isset($_POST['remember_me']);

    $checkEmail = mysqli_query($con, "SELECT id FROM users WHERE email='$email'");
    if (mysqli_num_rows($checkEmail) > 0) {
        $_SESSION['errmsg'] = "Email ID already exists!";
    } else {
        $query = mysqli_query($con, "INSERT INTO users(name,email,contactno,password) VALUES('$name','$email','$contactno','$password')");
        if ($query) {
            $inserted_id = mysqli_insert_id($con);
            $_SESSION['login'] = $email;
            $_SESSION['username'] = $name;
            $_SESSION['id'] = $inserted_id;
            
            $uip = $_SERVER['REMOTE_ADDR'];
            $status = 1;
            mysqli_query($con, "INSERT INTO userlog(userEmail, userip, status) VALUES('$email','$uip','$status')");

            if ($remember_me) {
                $selector = bin2hex(random_bytes(16));
                $validator = bin2hex(random_bytes(32));
                $expires = date('Y-m-d H:i:s', strtotime('+30 days'));
                $hashed_validator = password_hash($validator, PASSWORD_DEFAULT);
                
                mysqli_query($con, "DELETE FROM auth_tokens WHERE user_id = " . intval($inserted_id));
                $stmt = mysqli_prepare($con, "INSERT INTO auth_tokens (user_id, selector, validator, expires) VALUES (?, ?, ?, ?)");
                mysqli_stmt_bind_param($stmt, 'isss', $inserted_id, $selector, $hashed_validator, $expires);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                
                setcookie('auth_token', "$selector:$validator", [
                    'expires' => time() + (86400 * 30),
                    'path' => '/',
                    'domain' => '',
                    'secure' => $is_secure_conn,
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
            }

            header("location:index.php");
            exit();
        } else {
            $_SESSION['errmsg'] = "Registration failed. Please try again.";
        }
    }
}

// === USER LOGIN ===
if (isset($_POST['login'])) {
    $email = mysqli_real_escape_string($con, $_POST['email']);
    $password = md5($_POST['password']);
    $remember_me = isset($_POST['remember_me']);

    $query = mysqli_query($con, "SELECT * FROM users WHERE email='$email' AND password='$password'");
    $user = mysqli_fetch_array($query);

    if ($user) {
        $_SESSION['login'] = $user['email'];
        $_SESSION['id'] = $user['id'];
        $_SESSION['username'] = $user['name'];
        
        $uip = $_SERVER['REMOTE_ADDR'];
        $status = 1;
        mysqli_query($con, "INSERT INTO userlog(userEmail, userip, status) VALUES('$email','$uip','$status')");

        if ($remember_me) {
            $selector = bin2hex(random_bytes(16));
            $validator = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', strtotime('+30 days'));
            $hashed_validator = password_hash($validator, PASSWORD_DEFAULT);
            
            $uid = intval($user['id']);
            mysqli_query($con, "DELETE FROM auth_tokens WHERE user_id = $uid");
            
            $stmt = mysqli_prepare($con, "INSERT INTO auth_tokens (user_id, selector, validator, expires) VALUES (?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, 'isss', $uid, $selector, $hashed_validator, $expires);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            
            setcookie('auth_token', "$selector:$validator", [
                'expires' => time() + (86400 * 30),
                'path' => '/',
                'domain' => '',
                'secure' => $is_secure_conn,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        }

        header("location:index.php");
        exit();
    } else {
        $_SESSION['errmsg'] = "Invalid email or password";
        $uip = $_SERVER['REMOTE_ADDR'];
        $status = 0;
        mysqli_query($con, "INSERT INTO userlog(userEmail, userip, status) VALUES('$email','$uip','$status')");
        header("location:login.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <title>ApnaBazaar | Account Authentication</title>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"/>
  <link href="assets/css/bootstrap.min.css" rel="stylesheet">
  <link rel="shortcut icon" href="assets/images/title.png">

  <style>
    * {
      font-family: 'Plus Jakarta Sans', sans-serif;
    }
    body {
      background-color: #f8fafc;
      color: #0f172a;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
    }
    .auth-card {
      max-width: 420px;
      margin: 40px auto;
      background: #ffffff;
      padding: 32px 28px;
      border-radius: 20px;
      border: 1px solid #e2e8f0;
      box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.04);
    }
    .auth-tabs {
      display: flex;
      background: #f1f5f9;
      padding: 4px;
      border-radius: 12px;
      margin-bottom: 24px;
    }
    .auth-tabs button {
      flex: 1;
      background: none;
      border: none;
      font-weight: 700;
      font-size: 14px;
      padding: 10px;
      border-radius: 10px;
      color: #64748b;
      transition: all 0.2s ease;
    }
    .auth-tabs button.active {
      background: #ffffff;
      color: #0d9488;
      box-shadow: 0 2px 6px rgba(0,0,0,0.06);
    }
    .form-control {
      font-size: 14px;
      border-radius: 10px;
      padding: 11px 14px;
      border: 1px solid #cbd5e1;
    }
    .form-control:focus {
      border-color: #0d9488;
      box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.15);
    }
    .form-label {
      font-weight: 600;
      font-size: 13px;
      color: #334155;
      margin-bottom: 6px;
    }
    .btn-auth {
      background: linear-gradient(135deg, #0d9488 0%, #10b981 100%);
      color: #ffffff;
      font-weight: 700;
      font-size: 15px;
      padding: 12px;
      border-radius: 12px;
      border: none;
      box-shadow: 0 4px 12px rgba(13, 148, 136, 0.2);
      transition: all 0.2s;
    }
    .btn-auth:hover {
      opacity: 0.95;
      transform: translateY(-1px);
    }
    .toggle-pass-btn {
      border: 1px solid #cbd5e1;
      background: #f8fafc;
      border-top-right-radius: 10px;
      border-bottom-right-radius: 10px;
      color: #64748b;
    }
  </style>
</head>
<body class="cnt-home">

<!-- Safe Header Inclusion -->
<?php 
  if (file_exists('includes/main-header.php')) {
      include('includes/main-header.php');
  } elseif (file_exists('includes/top-header.php')) {
      include('includes/top-header.php');
  }
?>

<div class="container my-auto">
  <div class="auth-card">
    <div class="auth-tabs">
      <button class="active" id="loginTab" onclick="toggleTab('login')">Login</button>
      <button id="signupTab" onclick="toggleTab('signup')">Sign Up</button>
    </div>

    <!-- Error / Info Display Alert -->
    <?php if(isset($_SESSION['errmsg']) && !empty($_SESSION['errmsg'])) { ?>
      <div class="alert alert-danger py-2 px-3 small rounded-3 mb-3">
        <i class="fas fa-exclamation-circle me-1"></i>
        <?php echo htmlentities($_SESSION['errmsg']); $_SESSION['errmsg'] = ""; ?>
      </div>
    <?php } ?>

    <!-- Login Form -->
    <form method="post" id="loginForm">
      <h5 class="mb-4 text-center fw-bold" style="color:#0f172a;">Welcome Back</h5>
      <div class="mb-3">
        <label class="form-label">Email Address</label>
        <input type="email" name="email" class="form-control" placeholder="name@example.com" required />
      </div>
      
      <div class="mb-3">
        <label class="form-label">Password</label>
        <div class="input-group">
          <input type="password" id="loginPassword" name="password" class="form-control" placeholder="••••••••" required />
          <button class="btn toggle-pass-btn" type="button" onclick="togglePassword('loginPassword', this)">
            <i class="fas fa-eye"></i>
          </button>
        </div>
      </div>

      <div class="d-flex justify-content-between align-items-center mb-4">
        <div class="form-check">
          <input type="checkbox" class="form-check-input" id="rememberMe" name="remember_me" checked>
          <label class="form-check-label small text-muted" for="rememberMe">Remember me</label>
        </div>
        <a href="forgot-password.php" class="small text-decoration-none fw-semibold" style="color:#0d9488;">Forgot password?</a>
      </div>
      
      <button type="submit" name="login" class="btn btn-auth w-100">Sign In</button>
    </form>

    <!-- Signup Form -->
    <form method="post" name="register" id="signupForm" style="display:none;" onsubmit="return validatePassword();">
      <h5 class="mb-4 text-center fw-bold" style="color:#0f172a;">Create Account</h5>
      <div class="mb-3">
        <label class="form-label">Full Name</label>
        <input type="text" name="fullname" class="form-control" placeholder="John Doe" required />
      </div>
      
      <div class="mb-3">
        <label class="form-label">Email Address</label>
        <input type="email" name="emailid" id="email" class="form-control" placeholder="name@example.com" onblur="userAvailability()" required />
        <span id="user-availability-status1" class="small mt-1 d-block"></span>
      </div>
      
      <div class="mb-3">
        <label class="form-label">Contact Number</label>
        <input type="text" name="contactno" id="contactno" class="form-control" maxlength="10" required inputmode="numeric" pattern="[0-9]*" placeholder="10-digit mobile number" />
        <span id="contactMsg" class="text-danger small mt-1" style="display:none;">10 digits required</span>
      </div>

      <div class="mb-3">
        <label class="form-label">Create Password</label>
        <div class="input-group">
          <input type="password" name="password" id="signupPass" class="form-control" placeholder="••••••••" required />
          <button class="btn toggle-pass-btn" type="button" onclick="togglePassword('signupPass', this)">
            <i class="fas fa-eye"></i>
          </button>
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label">Confirm Password</label>
        <div class="input-group">
          <input type="password" name="confirmpassword" id="confirmPass" class="form-control" placeholder="••••••••" required />
          <button class="btn toggle-pass-btn" type="button" onclick="togglePassword('confirmPass', this)">
            <i class="fas fa-eye"></i>
          </button>
        </div>
      </div>

      <div class="mb-4 form-check">
        <input type="checkbox" class="form-check-input" id="signupRememberMe" name="remember_me" checked>
        <label class="form-check-label small text-muted" for="signupRememberMe">Keep me logged in</label>
      </div>

      <button type="submit" name="submit" class="btn btn-auth w-100">Create Account</button>
    </form>
  </div>
</div>

<?php 
  if(file_exists('includes/brands-slider.php')) { include('includes/brands-slider.php'); }
  if(file_exists('includes/footer.php')) { include('includes/footer.php'); }
?>

<script src="assets/js/jquery-1.11.1.min.js"></script>
<script src="assets/js/bootstrap.min.js"></script>
<script>
function toggleTab(tab) {
  if (tab === 'login') {
    document.getElementById('loginForm').style.display = 'block';
    document.getElementById('signupForm').style.display = 'none';
    document.getElementById('loginTab').classList.add('active');
    document.getElementById('signupTab').classList.remove('active');
  } else {
    document.getElementById('loginForm').style.display = 'none';
    document.getElementById('signupForm').style.display = 'block';
    document.getElementById('loginTab').classList.remove('active');
    document.getElementById('signupTab').classList.add('active');
  }
}

function togglePassword(inputId, btn) {
  const input = document.getElementById(inputId);
  const icon = btn.querySelector('i');
  if (input.type === "password") {
    input.type = "text";
    icon.classList.remove('fa-eye');
    icon.classList.add('fa-eye-slash');
  } else {
    input.type = "password";
    icon.classList.remove('fa-eye-slash');
    icon.classList.add('fa-eye');
  }
}

function validatePassword() {
  const pass = document.getElementById('signupPass').value;
  const confirm = document.getElementById('confirmPass').value;
  if (pass !== confirm) {
    alert("Passwords do not match.");
    return false;
  }
  return true;
}

function userAvailability() {
  jQuery.ajax({
    url: "check_availability.php",
    data: 'email=' + $("#email").val(),
    type: "POST",
    success: function(data){
      $("#user-availability-status1").html(data);
    },
    error: function () {}
  });
}

const contactInput = document.getElementById('contactno');
const contactMsg = document.getElementById('contactMsg');
if(contactInput){
  contactInput.addEventListener('input', function () {
    this.value = this.value.replace(/\D/g, '');
    if (this.value.length > 10) {
      this.value = this.value.slice(0, 10);
      contactMsg.style.display = 'inline';
    } else {
      contactMsg.style.display = 'none';
    }
  });
}
</script>

</body>
</html>