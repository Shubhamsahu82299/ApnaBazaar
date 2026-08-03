<?php
// =========================================================================
// 🔒 UNIFIED SESSION SECURITY ARCHITECTURE
// =========================================================================
if (session_status() === PHP_SESSION_NONE) {
    session_name("ApnaBazaar_SESS");
    
    // Dynamic fallback matrix tracking deployment protocols (Auto-detects Local HTTP vs Live HTTPS)
    $is_secure_conn = isset($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] === 'on' || $_SERVER['HTTPS'] == 1) 
                      || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

    session_set_cookie_params([
        'lifetime' => 60*60*24*30, // 30 Days
        'path' => '/',
        'domain' => '',
        'secure' => $is_secure_conn, // Dynamic: false on localhost, true on Vercel HTTPS
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

// =========================================================================
// 🌐 ENVIRONMENT VARIABLES RESOLVER ENGINE (.env & Vercel Cloud Sync)
// =========================================================================
$envFilePath = __DIR__ . '/../.env';

if (file_exists($envFilePath)) {
    $lines = file($envFilePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;

        if (strpos($line, '=') !== false) {
            list($name, $value) = explode('=', $line, 2);
            $name = trim($name);
            $value = trim($value, " \t\n\r\0\x0B\"'");
            
            if (!defined($name)) {
                define($name, $value);
            }
            $_ENV[$name] = $value;
        }
    }
}

// Vercel / Cloud Engine variables fallback inject
$cloud_vars = ['DB_SERVER', 'DB_USER', 'DB_PASS', 'DB_NAME', 'DB_PORT', 'DB_TIMEZONE', 'DB_OFFSET'];
foreach ($cloud_vars as $var) {
    if (!defined($var)) {
        $val = getenv($var) ?: ($_ENV[$var] ?? $_SERVER[$var] ?? null);
        if ($val !== null) {
            define($var, $val);
        }
    }
}

// Check karne ke liye ki constants define hue ya nahi
if (!defined('DB_SERVER')) {
    die("Error: Database configurations are missing!");
}

// =========================================================================
// ✨ CLEVER CLOUD MYSQL LIVE CONNECTION ENGINE ✨
// =========================================================================
$db_port = defined('DB_PORT') ? intval(DB_PORT) : 3306;

$con = mysqli_connect(DB_SERVER, DB_USER, DB_PASS, DB_NAME, $db_port);

if (mysqli_connect_errno()) {
    die("MySQL Connection Failed: " . mysqli_connect_error());
}

// Timezone Configuration
date_default_timezone_set(defined('DB_TIMEZONE') ? DB_TIMEZONE : 'Asia/Kolkata');
$db_offset = defined('DB_OFFSET') ? DB_OFFSET : '+05:30';
mysqli_query($con, "SET time_zone = '" . $db_offset . "'");

// =========================================================================
// 🔑 VERCEL SERVERLESS AUTO-AUTHENTICATION ENGINE (Cookie Auto-Login)
// =========================================================================
if (!isset($_SESSION['login']) && isset($_COOKIE['auth_token'])) {
    $token_parts = explode(':', $_COOKIE['auth_token']);
    if (count($token_parts) === 2) {
        list($selector, $validator) = $token_parts;
        
        $stmt = mysqli_prepare($con, "SELECT * FROM auth_tokens WHERE selector = ? AND expires >= NOW()");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 's', $selector);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $token = mysqli_fetch_assoc($res);
            mysqli_stmt_close($stmt);

            if ($token && password_verify($validator, $token['validator'])) {
                $uid = intval($token['user_id']);
                $stmt_u = mysqli_prepare($con, "SELECT * FROM users WHERE id = ?");
                if ($stmt_u) {
                    mysqli_stmt_bind_param($stmt_u, 'i', $uid);
                    mysqli_stmt_execute($stmt_u);
                    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_u));
                    mysqli_stmt_close($stmt_u);

                    if ($user) {
                        $_SESSION['login'] = $user['email'];
                        $_SESSION['id'] = $user['id'];
                        $_SESSION['username'] = $user['name'];
                    }
                }
            }
        }
    }
}

// =========================================================================
// ✨ GLOBAL IMAGE RESOLVER ENGINE ✨
// =========================================================================
if (!function_exists('getProductImage')) {
    function getProductImage($product_id, $db_image_value) {
        if (empty($db_image_value)) {
            return "https://via.placeholder.com/300?text=No+Image";
        }

        if (strpos($db_image_value, 'https://res.cloudinary.com') === 0) {
            return $db_image_value;
        }

        return "admin/productimages/" . $product_id . "/" . $db_image_value;
    }
}
?>