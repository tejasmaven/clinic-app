<?php
require_once '../../includes/db.php';
require_once '../../includes/auth.php';
requireRole('Super Admin');
require_once '../../includes/renewals.php';
function renewal_escape($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
$today = renewal_today()->format('Y-m-d');
$methods = ['Cash', 'Bank transfer', 'UPI', 'Cheque', 'Other'];
$values = ['amount' => '', 'collected_on' => $today, 'next_due_date' => '', 'payment_method' => 'Cash', 'reference' => '', 'notes' => ''];
$_SESSION['renewal_csrf'] = $_SESSION['renewal_csrf'] ?? bin2hex(random_bytes(32));
$error = '';
$ready = true;
$current = null;
try {
    $current = current_clinic_renewal($pdo);
    if (!$pdo->query('SELECT id FROM clinic_renewal_state WHERE id = 1')->fetchColumn()) { $ready = false; }
} catch (PDOException $e) {
    $ready = false;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ready) {
    foreach ($values as $key => $default) {
        $values[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    }
    $token = is_string($_POST['request_token'] ?? null) ? $_POST['request_token'] : '';
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['renewal_csrf'], $_POST['csrf'])) {
        $error = 'Your session token is invalid. Reload the page and try again.';
    } elseif (($_POST['confirmed'] ?? '') !== '1') {
        $error = 'Confirm that payment was received offline.';
    } elseif (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        $error = 'Invalid submission. Reload the page.';
    } elseif (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $values['amount']) || (float) $values['amount'] <= 0) {
        $error = 'Enter a positive amount with at most two decimal places.';
    } elseif (!renewal_date($values['collected_on']) || $values['collected_on'] > $today) {
        $error = 'Enter a valid collection date, today or earlier.';
    } elseif (!renewal_date($values['next_due_date']) || $values['next_due_date'] <= $today) {
        $error = 'Next due date must be after today.';
    } elseif (!in_array($values['payment_method'], $methods, true) || strlen($values['reference']) > 150 || strlen($values['notes']) > 4000) {
        $error = 'Check the payment method, reference (150 characters), and notes (4000 characters).';
    } else {
        try {
            $pdo->beginTransaction();
            $state = $pdo->query('SELECT last_payment_id FROM clinic_renewal_state WHERE id = 1 FOR UPDATE')->fetch();
            $duplicate = $pdo->prepare('SELECT id FROM clinic_renewal_payments WHERE request_token = ?');
            $duplicate->execute([$token]);
            if (!$duplicate->fetchColumn()) {
                if (!$state || (string) ($state['last_payment_id'] ?? '') !== (string) ($_POST['previous_payment_id'] ?? '')) {
                    throw new RuntimeException('Another payment changed the schedule. Reload this page before recording a payment.');
                }
                $stmt = $pdo->prepare('INSERT INTO clinic_renewal_payments (amount, collected_on, next_due_date, payment_method, reference, notes, recorded_by, recorded_by_name, request_token) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$values['amount'], $values['collected_on'], $values['next_due_date'], $values['payment_method'], $values['reference'], $values['notes'], $_SESSION['user_id'], $_SESSION['name'] ?? 'Super Admin', $token]);
                $id = $pdo->lastInsertId();
                $pdo->prepare('UPDATE clinic_renewal_state SET last_payment_id = ? WHERE id = 1')->execute([$id]);
            }
            $pdo->commit();
            $_SESSION['renewal_saved'] = true;
            header('Location: ' . BASE_URL . '/views/admin/clinic_renewals.php');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log('Renewal save failed: ' . $e->getMessage());
            $error = $e instanceof PDOException ? 'Payment could not be saved. Please try again.' : $e->getMessage();
        }
    }
}
$history = $ready ? $pdo->query('SELECT * FROM clinic_renewal_payments ORDER BY id DESC LIMIT 100')->fetchAll() : [];
$saved = !empty($_SESSION['renewal_saved']);
unset($_SESSION['renewal_saved']);
$requestToken = is_string($_POST['request_token'] ?? null) && preg_match('/^[a-f0-9]{64}$/', $_POST['request_token']) ? $_POST['request_token'] : bin2hex(random_bytes(32));
include '../../includes/header.php';
?>
<div class="admin-layout">
<?php include '../../layouts/admin_sidebar.php'; ?>
<div class="admin-content">
<h1 class="h3">Clinic Renewal</h1>
<p class="text-muted">Record payments received offline for this clinic's renewal. Only Super Admin can update the schedule. Amounts are in INR.</p>
<?php if (!$ready): ?>
<div class="alert alert-danger">Setup required: import config/clinic_renewals.sql into the clinic database.</div>
<?php else: ?>
<?php if ($saved): ?><div class="alert alert-success" role="status">Payment recorded and next due date updated.</div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger" role="alert"><?= renewal_escape($error) ?></div><?php endif; ?>
<div class="app-card">
<h2 class="h5">Current renewal</h2>
<?php if ($current): ?>
<p>Next due: <strong><?= renewal_escape(format_display_date($current['next_due_date'])) ?></strong><br>Last payment: INR <?= renewal_escape(number_format((float) $current['amount'], 2)) ?> collected on <?= renewal_escape(format_display_date($current['collected_on'])) ?>.</p>
<?php else: ?><p>No payment recorded yet. The first payment sets the renewal date.</p><?php endif; ?>
<p class="text-muted mb-0">Admins see a notice on every page from seven days before renewal, including overdue notices until the next payment updates the schedule. Access remains available.</p>
</div>
<div class="app-card">
<h2 class="h5">Record offline payment</h2>
<form method="post" class="row g-3">
<input type="hidden" name="csrf" value="<?= renewal_escape($_SESSION['renewal_csrf']) ?>">
<input type="hidden" name="request_token" value="<?= renewal_escape($requestToken) ?>">
<input type="hidden" name="previous_payment_id" value="<?= renewal_escape($_POST['previous_payment_id'] ?? ($current['id'] ?? '')) ?>">
<div class="col-md-4"><label for="amount" class="form-label">Amount received (INR)</label><input id="amount" name="amount" type="number" min="0.01" max="9999999999.99" step="0.01" class="form-control" value="<?= renewal_escape($values['amount']) ?>" required></div>
<div class="col-md-4"><label for="collected_on" class="form-label">Collection date</label><input id="collected_on" name="collected_on" type="date" max="<?= $today ?>" class="form-control" value="<?= renewal_escape($values['collected_on']) ?>" required></div>
<div class="col-md-4"><label for="next_due_date" class="form-label">Next due date</label><input id="next_due_date" name="next_due_date" type="date" min="<?= renewal_today()->modify('+1 day')->format('Y-m-d') ?>" class="form-control" value="<?= renewal_escape($values['next_due_date']) ?>" required></div>
<div class="col-md-4"><label for="payment_method" class="form-label">Payment method</label><select id="payment_method" name="payment_method" class="form-select"><?php foreach ($methods as $method): ?><option <?= $values['payment_method'] === $method ? 'selected' : '' ?>><?= renewal_escape($method) ?></option><?php endforeach; ?></select></div>
<div class="col-md-8"><label for="reference" class="form-label">Receipt / transaction reference (optional)</label><input id="reference" name="reference" class="form-control" maxlength="150" value="<?= renewal_escape($values['reference']) ?>"></div>
<div class="col-12"><label for="notes" class="form-label">Notes (optional)</label><textarea id="notes" name="notes" class="form-control" maxlength="4000"><?= renewal_escape($values['notes']) ?></textarea></div>
<div class="col-12"><div class="form-check"><input id="confirmed" name="confirmed" type="checkbox" value="1" class="form-check-input" required><label for="confirmed" class="form-check-label">I received this payment offline and verified the next due date.</label></div></div>
<div class="col-12"><button class="btn btn-primary">Record Payment &amp; Update Renewal</button></div>
</form>
</div>
<div class="app-card">
<h2 class="h5">Payment history</h2>
<p class="text-muted">Latest 100 entries. Saved entries are retained for audit and cannot be edited or deleted here.</p>
<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Entry</th><th>Collected</th><th>Amount (INR)</th><th>Next due</th><th>Method / reference</th><th>Recorded by</th><th>Notes</th></tr></thead><tbody>
<?php foreach ($history as $row): ?><tr>
<td><?= renewal_escape($row['id']) ?></td><td><?= renewal_escape(format_display_date($row['collected_on'])) ?></td><td><?= renewal_escape(number_format((float) $row['amount'], 2)) ?></td><td><?= renewal_escape(format_display_date($row['next_due_date'])) ?></td><td><?= renewal_escape($row['payment_method']) ?><br><?= renewal_escape($row['reference']) ?></td><td><?= renewal_escape($row['recorded_by_name']) ?> (#<?= (int) $row['recorded_by'] ?>)<br><small><?= renewal_escape($row['created_at']) ?></small></td><td><?= renewal_escape($row['notes']) ?></td>
</tr><?php endforeach; ?>
<?php if (!$history): ?><tr><td colspan="7">No payments recorded.</td></tr><?php endif; ?>
</tbody></table></div>
</div>
<?php endif; ?>
</div></div>
<?php include '../../includes/footer.php'; ?>
