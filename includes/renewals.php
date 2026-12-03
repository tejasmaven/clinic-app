<?php
function renewal_today(): DateTimeImmutable {
    return new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata'));
}
function renewal_date(string $value): ?DateTimeImmutable {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Kolkata'));
    return $date && $date->format('Y-m-d') === $value ? $date : null;
}
function current_clinic_renewal(PDO $pdo): ?array {
    $row = $pdo->query('SELECT p.* FROM clinic_renewal_state s JOIN clinic_renewal_payments p ON p.id = s.last_payment_id WHERE s.id = 1')->fetch();
    return $row ?: null;
}
function renewal_notice(string $due, ?DateTimeImmutable $today = null): ?array {
    $date = renewal_date($due);
    if (!$date) { return null; }
    $days = (int) ($today ?? renewal_today())->diff($date)->format('%r%a');
    if ($days > 7) { return null; }
    $formatted = $date->format('d-M-Y');
    if ($days < 0) {
        $count = abs($days);
        $text = 'Software renewal is overdue by ' . $count . ($count === 1 ? ' day' : ' days') . ' (due ' . $formatted . ').';
    } elseif ($days === 0) {
        $text = 'Software renewal is due today (' . $formatted . ').';
    } else {
        $text = 'Software renewal is due in ' . $days . ($days === 1 ? ' day' : ' days') . ' (' . $formatted . ').';
    }
    return ['type' => $days < 0 ? 'danger' : 'warning', 'message' => $text . ' Please contact MyPhysioSaathi Team for renewal.'];
}
