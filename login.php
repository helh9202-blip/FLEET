<?php
 



require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/login-2fa.php';

// Returning to Login cancels any unfinished recovery attempt so a later
// Forgot Password click always starts from the recovery-method screen.
if (isset($_GET['clear_recovery'])) {
    unset($_SESSION['recovery'], $_SESSION['recovery_message'], $_SESSION['recovery_csrf']);
}

if (isset($_GET['cancel_2fa']) && !empty($_SESSION['login_2fa'])) {
    try { login_2fa_cancel(db(), $_SESSION['login_2fa']); } catch (Throwable $ex) { /* Session cleanup still proceeds. */ }
    unset($_SESSION['login_2fa'], $_SESSION['login_2fa_csrf'], $_SESSION['login_2fa_message']);
}

 
if (is_logged_in()) {
    redirect_to(BASE_URL . '/index.php');
}

if (!empty($_SESSION['login_2fa'])) {
    redirect_to(BASE_URL . '/verify-login.php');
}

$login_error = !empty($GLOBALS['session_idle_expired']) ? SESSION_IDLE_MESSAGE : ($_GET['error'] ?? null);
$login_success = $_SESSION['login_success'] ?? null;
unset($_SESSION['login_success']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login — <?= e(company_name()) ?></title>
  <meta name="description" content="Secure Enterprise Login Portal for Toursphere Fleet & Transportation Management System.">
  <link rel="icon" type="image/png" href="assets/images/toursphere-logo.png">

   
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

   
  <link href="css/lib/bootstrap.min.css" rel="stylesheet">
   
  <link href="css/lib/bootstrap-icons.min.css" rel="stylesheet">

  <link href="css/auth.css?v=<?= (int)filemtime(__DIR__.'/css/auth.css') ?>" rel="stylesheet">
</head>
<body class="login-page">

  <main class="login-wrapper">
    <section class="login-card" aria-labelledby="login-welcome-title">

       
      <div class="login-header">
        <div class="logo-container">
          <img src="<?= e(company_logo()) ?>" alt="<?= e(company_name()) ?> logo">
        </div>
        <h1 class="brand-name"><?= e(company_name()) ?></h1>
        <p class="brand-sub">Fleet & Transportation Management</p>
      </div>

       
      <div class="login-body">
        <div class="login-intro">
          <h2 id="login-welcome-title">Welcome back</h2>
          <p>Sign in to continue to your workspace.</p>
        </div>
        <?php if ($login_success): ?>
        <div class="alert alert-success" role="status"><?= e($login_success) ?></div>
        <?php endif; ?>
        <?php if ($login_error): ?>
        <div class="login-alert" role="alert">
          <i class="bi bi-exclamation-triangle-fill mt-1 text-danger"></i>
          <div><?= e($login_error) ?></div>
        </div>
        <?php endif; ?>

        <form method="post" action="actions/login.php" autocomplete="on">
           
          <div class="form-group">
            <label for="login-email" class="form-label-custom">Email address</label>
            <div class="input-wrapper">
              <span class="input-icon" aria-hidden="true"><i class="bi bi-envelope"></i></span>
              <input type="text" id="login-email" name="email" class="input-field" placeholder="Enter your email address" autocomplete="username" inputmode="email" spellcheck="false" required autofocus>
            </div>
          </div>

           
          <div class="form-group">
            <label for="login-password" class="form-label-custom">Password</label>
            <div class="input-wrapper">
              <span class="input-icon" aria-hidden="true"><i class="bi bi-lock"></i></span>
              <input type="password" id="login-password" name="password" class="input-field" placeholder="Enter your password" autocomplete="current-password" required>
              <button type="button" class="btn-toggle-eye" onclick="togglePasswordVisibility()" aria-label="Show password" aria-pressed="false" title="Show password">
                <i class="bi bi-eye" id="toggle-eye-icon"></i>
              </button>
            </div>
          </div>

           

           
          <button type="submit" class="btn-signin" id="btn-login-submit">
            <span>Sign In</span>
          </button>
        </form>

         
        <div class="login-footer">
          <span>Need access? Contact your administrator.</span>
        </div>
      </div>

    </section>
    <p class="login-copyright">&copy; <?= date('Y') ?> <?= e(company_name()) ?>. All rights reserved.</p>
  </main>

  <script>
    function togglePasswordVisibility() {
      const input = document.getElementById("login-password");
      const icon = document.getElementById("toggle-eye-icon");
      const button = document.querySelector('.btn-toggle-eye');
      if (input.type === "password") {
        input.type = "text";
        icon.classList.remove("bi-eye");
        icon.classList.add("bi-eye-slash");
        button.setAttribute('aria-label', 'Hide password');
        button.setAttribute('title', 'Hide password');
        button.setAttribute('aria-pressed', 'true');
      } else {
        input.type = "password";
        icon.classList.remove("bi-eye-slash");
        icon.classList.add("bi-eye");
        button.setAttribute('aria-label', 'Show password');
        button.setAttribute('title', 'Show password');
        button.setAttribute('aria-pressed', 'false');
      }
    }
  </script>
</body>
</html>
