<?php
// Includes Config (Handles session initialization & Vercel HTTPS cookie checks)
include('includes/config.php');

// Redirect if unauthenticated
if(!isset($_SESSION['login']) || empty($_SESSION['login'])){
    header('location:login.php');
    exit();
}

$msg = "";
$errorMsg = "";

// === UPDATE PROFILE LOGIC ===
if(isset($_POST['update'])){
    $name = trim($_POST['name']);
    $contactno = trim($_POST['contactno']);
    $userId = intval($_SESSION['id']);

    $stmt = mysqli_prepare($con, "UPDATE users SET name = ?, contactno = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'ssi', $name, $contactno, $userId);
    
    if(mysqli_stmt_execute($stmt)){
        $_SESSION['username'] = $name; // Immediate session sync for Header UI
        $msg = "Profile updated successfully.";
    } else {
        $errorMsg = "Something went wrong. Could not update profile.";
    }
    mysqli_stmt_close($stmt);
}

// === CHANGE PASSWORD LOGIC ===
if(isset($_POST['submit'])){
    $cpass = md5($_POST['cpass']);
    $newpass = md5($_POST['newpass']);
    $userId = intval($_SESSION['id']);
    $currentTime = date('Y-m-d H:i:s');

    $stmt = mysqli_prepare($con, "SELECT id FROM users WHERE password = ? AND id = ?");
    mysqli_stmt_bind_param($stmt, 'si', $cpass, $userId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    
    if(mysqli_num_rows($res) > 0){
        $upStmt = mysqli_prepare($con, "UPDATE users SET password = ?, updationDate = ? WHERE id = ?");
        mysqli_stmt_bind_param($upStmt, 'ssi', $newpass, $currentTime, $userId);
        mysqli_stmt_execute($upStmt);
        mysqli_stmt_close($upStmt);
        $msg = "Password changed successfully.";
    } else {
        $errorMsg = "Current password is incorrect.";
    }
    mysqli_stmt_close($stmt);
}

// Fetch current user details via Prepared Statement
$stmtUser = mysqli_prepare($con, "SELECT * FROM users WHERE id = ?");
mysqli_stmt_bind_param($stmtUser, 'i', $_SESSION['id']);
mysqli_stmt_execute($stmtUser);
$userRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtUser));
mysqli_stmt_close($stmtUser);
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>ApnaBazaar | My Account</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"/>
  <link href="assets/css/bootstrap.min.css" rel="stylesheet">

  <style>
    * {
      font-family: 'Plus Jakarta Sans', sans-serif;
    }
    body {
      background-color: #f8fafc;
      color: #0f172a;
      padding-top: 160px !important;
    }
    .account-title {
      font-size: 22px;
      font-weight: 800;
      color: #0f172a;
      letter-spacing: -0.5px;
    }
    .account-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 20px;
      padding: 24px 28px;
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02), 0 2px 4px -2px rgba(0, 0, 0, 0.02);
      margin-bottom: 24px;
    }
    .card-heading {
      font-size: 16px;
      font-weight: 700;
      color: #0f172a;
      display: flex;
      align-items: center;
      gap: 10px;
      margin-bottom: 20px;
    }
    .card-heading i {
      color: #0d9488;
    }
    .form-label {
      font-size: 13px;
      font-weight: 600;
      color: #475569;
      margin-bottom: 6px;
    }
    .form-control {
      font-size: 14px;
      border-radius: 10px;
      padding: 10px 14px;
      border: 1px solid #cbd5e1;
      font-weight: 500;
      color: #0f172a;
    }
    .form-control:focus {
      border-color: #0d9488;
      box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.15);
    }
    .form-control[readonly] {
      background-color: #f1f5f9;
      color: #64748b;
      cursor: not-allowed;
    }
    .btn-submit {
      background: linear-gradient(135deg, #0d9488 0%, #10b981 100%);
      color: #ffffff;
      font-weight: 700;
      font-size: 14px;
      padding: 10px 24px;
      border-radius: 10px;
      border: none;
      box-shadow: 0 4px 10px rgba(13, 148, 136, 0.15);
      transition: all 0.2s;
    }
    .btn-submit:hover {
      opacity: 0.95;
      transform: translateY(-1px);
      color: #ffffff;
    }
    .continue-btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      font-size: 13px;
      font-weight: 700;
      color: #475569;
      text-decoration: none;
      padding: 8px 16px;
      border-radius: 10px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
      transition: all 0.2s;
    }
    .continue-btn:hover {
      background: #f8fafc;
      color: #0d9488;
      border-color: #0d9488;
    }
    .toggle-collapse-btn {
      display: flex;
      justify-content: space-between;
      align-items: center;
      width: 100%;
      background: none;
      border: none;
      padding: 0;
      cursor: pointer;
      text-align: left;
    }
    .toggle-collapse-btn i.fa-chevron-down {
      transition: transform 0.2s ease;
      color: #94a3b8;
    }
    .toggle-collapse-btn[aria-expanded="true"] i.fa-chevron-down {
      transform: rotate(180deg);
    }
    @media (max-width: 768px) {
      body {
        padding-top: 175px !important;
      }
      .account-card {
        padding: 20px 16px;
      }
    }
  </style>
</head>
<body>

<!-- Header Included Safely -->
<?php 
  if (file_exists('includes/main-header.php')) {
      include('includes/main-header.php');
  } elseif (file_exists('includes/top-header.php')) {
      include('includes/top-header.php');
  }
?>

<div class="container my-4">
  <div class="d-flex justify-content-between align-items-center mb-4 px-2">
    <h1 class="account-title mb-0"><i class="fas fa-user-circle me-2 text-teal" style="color:#0d9488;"></i>My Account</h1>
    <a href="index.php" class="continue-btn"><i class="fas fa-arrow-left"></i> Continue Shopping</a>
  </div>

  <!-- Response Message Center -->
  <?php if(!empty($msg)): ?>
    <div class="alert alert-success alert-dismissible fade show rounded-3 fs-6 fw-semibold mb-4" role="alert">
      <i class="fas fa-check-circle me-2"></i><?php echo htmlentities($msg); ?>
    </div>
  <?php endif; ?>

  <?php if(!empty($errorMsg)): ?>
    <div class="alert alert-danger alert-dismissible fade show rounded-3 fs-6 fw-semibold mb-4" role="alert">
      <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlentities($errorMsg); ?>
    </div>
  <?php endif; ?>

  <div class="row g-4">
    <div class="col-lg-8">

      <!-- Profile Information Panel -->
      <div class="account-card">
        <div class="card-heading">
          <i class="fas fa-id-card"></i> Profile Details
        </div>
        
        <form method="post">
          <div class="mb-3">
            <label class="form-label">Full Name</label>
            <input type="text" name="name" value="<?php echo htmlentities($userRow['name'] ?? ''); ?>" class="form-control" required>
          </div>
          
          <div class="mb-3">
            <label class="form-label">Email Address (Primary)</label>
            <input type="email" value="<?php echo htmlentities($userRow['email'] ?? ''); ?>" class="form-control" readonly>
          </div>
          
          <div class="mb-4">
            <label class="form-label">Contact Number</label>
            <input type="text" name="contactno" value="<?php echo htmlentities($userRow['contactno'] ?? ''); ?>" class="form-control" maxlength="10" inputmode="numeric" pattern="[0-9]*" required>
          </div>

          <button type="submit" name="update" class="btn btn-submit">Save Changes</button>
        </form>
      </div>

      <!-- Change Password Collapsible Panel -->
      <div class="account-card">
        <button class="toggle-collapse-btn" type="button" data-bs-toggle="collapse" data-bs-target="#changePwdBox" aria-expanded="false" aria-controls="changePwdBox">
          <span class="card-heading mb-0"><i class="fas fa-lock"></i> Security & Password</span>
          <i class="fas fa-chevron-down"></i>
        </button>

        <div class="collapse mt-3" id="changePwdBox">
          <form method="post" name="chngpwd" onsubmit="return validatePassword();">
            <div class="mb-3">
              <label class="form-label">Current Password</label>
              <input type="password" name="cpass" class="form-control" placeholder="••••••••" required>
            </div>
            
            <div class="mb-3">
              <label class="form-label">New Password</label>
              <input type="password" name="newpass" id="newpass" class="form-control" placeholder="••••••••" required>
            </div>
            
            <div class="mb-4">
              <label class="form-label">Confirm New Password</label>
              <input type="password" name="cnfpass" id="cnfpass" class="form-control" placeholder="••••••••" required>
            </div>

            <button type="submit" name="submit" class="btn btn-submit">Update Password</button>
          </form>
        </div>
      </div>

    </div>

    <!-- Sidebar Inclusion -->
    <div class="col-lg-4">
      <?php 
        if(file_exists('includes/myaccount-sidebar.php')) { 
            include('includes/myaccount-sidebar.php'); 
        }
      ?>
    </div>
  </div>
</div>

<?php 
  if(file_exists('includes/footer.php')) { 
      include('includes/footer.php'); 
  }
?>

<script src="assets/js/jquery-1.11.1.min.js"></script>
<script src="assets/js/bootstrap.min.js"></script>
<script>
function validatePassword(){
  var newpass = document.getElementById('newpass').value;
  var cnfpass = document.getElementById('cnfpass').value;
  if(newpass !== cnfpass){
    alert("New Password and Confirm Password do not match!");
    return false;
  }
  return true;
}
</script>

</body>
</html>