<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Clinic\Auth;
use Clinic\View;

if (Auth::user() !== null) {
    header('Location: /index.php');
    exit;
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::checkCsrf();

    $ok = Auth::attempt(
        (string) ($_POST['clinic'] ?? ''),
        (string) ($_POST['email'] ?? ''),
        (string) ($_POST['password'] ?? '')
    );

    if ($ok) {
        header('Location: /index.php');
        exit;
    }

    // One message for every failure mode: which field was wrong is not
    // information a stranger should receive.
    $error = 'Sign-in failed. Check the clinic code, email, and password.';
}

View::header('Sign in');
$e = View::e(...);
?>
<h1>Sign in</h1>

<?php if ($error !== null): ?><div class="error"><?= $e($error) ?></div><?php endif; ?>

<form class="card" method="post" action="/login.php" autocomplete="off">
  <input type="hidden" name="csrf" value="<?= $e(Auth::csrfToken()) ?>">

  <label for="clinic">Clinic code</label>
  <input id="clinic" name="clinic" required maxlength="12" placeholder="e.g. SUN">

  <label for="email">Email</label>
  <input id="email" name="email" type="email" required maxlength="190">

  <label for="password">Password</label>
  <input id="password" name="password" type="password" required>

  <button type="submit">Sign in</button>

  <p class="muted">Demo accounts (password <code>demo1234</code>):<br>
     SUN · nkomo@sunrise.example — Dr. Blessing Nkomo<br>
     HRB · patel@harborview.example — Dr. Meera Patel</p>
</form>
<?php View::footer();
