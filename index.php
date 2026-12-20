<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

$dbOk = true; $needsSetup = false;
try {
    $needsSetup = !admin_exists();
} catch (PDOException $e) {
    error_log('index: ' . $e->getMessage());
    $dbOk = false;
}
$user = $dbOk ? current_user() : null;

render_public_header('Home');
?>
<nav class="public-nav">
  <a class="brand" href="<?= e(url('')) ?>"><?= logo_svg() ?><span>Efficiency Edge</span></a>
  <div class="links">
    <a href="#home">Home</a><a href="#about">About</a><a href="#features">Features</a><a href="#roles">Roles</a><a href="#contact">Contact</a>
    <?php if ($user): ?>
      <a class="btn" href="<?= e(url('dashboard.php')) ?>">Go to Dashboard</a>
    <?php else: ?>
      <a class="btn" href="<?= e(url('login.php')) ?>">Login</a>
    <?php endif; ?>
  </div>
</nav>

<?php if (!$dbOk): ?>
  <div class="alert alert-error" style="margin:16px 6vw 0">The database is not reachable. Start MySQL in XAMPP, import <code>sql/efficiency_edge.sql</code>, and check <code>config/database.php</code>. You can run <a href="<?= e(url('db_test.php')) ?>">the connection test</a>.</div>
<?php elseif ($needsSetup): ?>
  <div class="alert alert-warning" style="margin:16px 6vw 0">No administrator exists yet. <a href="<?= e(url('setup.php')) ?>">Create the first administrator account</a>.</div>
<?php endif; ?>

<section class="hero" id="home">
  <h1>Efficiency Edge</h1>
  <p>An Employee Task Management System that helps managers assign work, employees report progress, and organizations finish projects on time.</p>
  <?php if ($user): ?>
    <a class="btn" href="<?= e(url('dashboard.php')) ?>">Open my dashboard</a>
  <?php else: ?>
    <a class="btn" href="<?= e(url('login.php')) ?>">Login to your account</a>
  <?php endif; ?>
</section>

<section class="section" id="about">
  <h2>About Efficiency Edge</h2>
  <p class="prose">Manual tracking with spreadsheets, calls and messages leads to missed deadlines and unclear responsibilities.
  Efficiency Edge keeps projects, tasks, deadlines, feedback and reports in one central, secure place, so everyone knows what to do and managers can see progress in real time.</p>
</section>

<section class="section gray" id="features">
  <h2>Features</h2>
  <div class="grid-3">
    <div class="feature"><h3>Task assignment</h3><p>Create tasks with priority, start date and deadline, and assign them to project members.</p></div>
    <div class="feature"><h3>Status tracking</h3><p>Pending, In Progress, Submitted for Review, Completed and On Hold, with overdue tasks highlighted.</p></div>
    <div class="feature"><h3>Review workflow</h3><p>Employees submit work; managers approve it or request corrections with feedback.</p></div>
    <div class="feature"><h3>Projects</h3><p>Group tasks into projects, build teams and watch progress bars update from real task data.</p></div>
    <div class="feature"><h3>Notifications</h3><p>Get alerted about new tasks, reviews, approaching deadlines and overdue work.</p></div>
    <div class="feature"><h3>Reports</h3><p>Filter by date, project and employee, and export the results to CSV.</p></div>
  </div>
</section>

<section class="section" id="roles">
  <h2>Role-based access</h2>
  <div class="grid-3">
    <div class="feature"><h3>Administrator</h3><p>Manages employees, departments and projects, and sees everything.</p></div>
    <div class="feature"><h3>Manager</h3><p>Creates and assigns tasks in their projects, reviews submissions and views reports.</p></div>
    <div class="feature"><h3>Employee</h3><p>Sees assigned tasks, updates progress and submits work for review.</p></div>
  </div>
</section>

<section class="section gray" id="contact">
  <h2>Contact</h2>
  <p class="prose">Need an account or help signing in? Please contact your organization's system administrator.</p>
</section>
<footer class="footer" style="text-align:center;padding:18px">&copy; <?= date('Y') ?> Efficiency Edge &middot; For better future</footer>
</body>
</html>
