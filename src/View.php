<?php

declare(strict_types=1);

namespace Clinic;

/**
 * View helpers: escaping and the shared page frame.
 *
 * Every dynamic value that reaches HTML goes through e(). No exceptions —
 * "this value is safe" is how XSS gets in.
 */
final class View
{
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function header(string $title): void
    {
        $user = Auth::user();
        $e    = self::e(...);
        ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $e($title) ?> — Clinic SaaS</title>
<style>
  :root { --accent:#1f4e5f; --line:#dcdcd4; --muted:#6b6a64; }
  * { box-sizing: border-box; }
  body { margin:0; font:15px/1.55 system-ui,-apple-system,"Segoe UI",sans-serif; color:#151515; background:#f7f7f4; }
  header.top { background:var(--accent); color:#fff; padding:10px 18px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; }
  header.top a { color:#fff; text-decoration:none; margin-right:14px; }
  header.top .who { font-size:13px; opacity:.9; }
  main { max-width:900px; margin:0 auto; padding:22px 18px 60px; }
  h1 { font-size:22px; margin:.3em 0 .6em; }
  table { width:100%; border-collapse:collapse; background:#fff; border:1px solid var(--line); }
  th, td { text-align:left; padding:8px 10px; border-bottom:1px solid var(--line); vertical-align:top; }
  th { background:#efefe9; font-size:13px; }
  a { color:var(--accent); }
  .muted { color:var(--muted); font-size:13px; }
  .tag { display:inline-block; background:#eef3f5; border:1px solid var(--line); border-radius:10px; padding:0 8px; font-size:12.5px; margin:1px 2px; }
  .tag.primary { background:var(--accent); color:#fff; border-color:var(--accent); }
  form.card, .card { background:#fff; border:1px solid var(--line); border-radius:8px; padding:16px 18px; max-width:560px; }
  label { display:block; font-size:13.5px; font-weight:600; margin:10px 0 3px; }
  input, select, textarea { width:100%; padding:8px 9px; border:1px solid #c9c8c1; border-radius:6px; font:inherit; background:#fcfcfb; }
  textarea { min-height:70px; }
  button { margin-top:14px; background:var(--accent); color:#fff; border:0; border-radius:6px; padding:9px 18px; font:inherit; font-weight:600; cursor:pointer; }
  .error { background:#fbeaea; border:1px solid #d9a0a0; color:#7a1f1f; border-radius:6px; padding:8px 12px; margin-bottom:12px; }
  .ok { background:#e9f5ec; border:1px solid #9fcaa9; color:#1d5c2c; border-radius:6px; padding:8px 12px; margin-bottom:12px; }
  .dxrow { display:flex; gap:8px; margin-bottom:6px; }
</style>
</head>
<body>
<header class="top">
  <nav>
    <strong style="margin-right:18px">Clinic&nbsp;SaaS</strong><?php if ($user !== null): ?>
    <a href="/index.php">Dashboard</a>
    <a href="/patients.php">Patients</a>
    <a href="/visit_new.php">New visit</a><?php endif; ?>
  </nav>
  <?php if ($user !== null): ?>
  <span class="who"><?= $e($user['tenant_name']) ?> · <?= $e($user['name']) ?> · <a href="/logout.php">Sign out</a></span>
  <?php endif; ?>
</header>
<main>
<?php
    }

    public static function footer(): void
    {
        ?></main>
</body>
</html><?php
    }
}
