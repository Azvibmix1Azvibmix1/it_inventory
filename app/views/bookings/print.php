<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$days = $data['days'] ?? [];
$isWeekRange = !empty($data['is_week_range']);
// الأيام الفارغة لا تظهر في الطباعة: أسبوع بلا حجوزات يعرض رسالة واحدة فقط.
$nonEmptyDays = array_filter($days, fn($dayBookings) => !empty($dayBookings));
$totalBookings = array_sum(array_map('count', $nonEmptyDays));
$h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
$weekdayKeys = ['bookings_day_sun', 'bookings_day_mon', 'bookings_day_tue',
    'bookings_day_wed', 'bookings_day_thu', 'bookings_day_fri', 'bookings_day_sat'];
$dayName = fn(string $date): string =>
    t($weekdayKeys[(int)date('w', strtotime($date))]);
$typeLabel = fn($type) => t($type === 'lab'
    ? 'bookings_type_lab'
    : ($type === 'office' ? 'bookings_type_office' : 'bookings_type_classroom'));
$statusLabel = fn($booking) => t(match ((string)$booking->status) {
    'pending' => 'bookings_status_pending',
    'rejected' => 'bookings_status_rejected',
    'cancelled' => 'bookings_status_cancelled',
    default => 'bookings_status_confirmed',
});
$bookingLine = function ($booking) use ($h, $typeLabel, $statusLabel): string {
    ob_start();
    ?>
    <div class="booking-print-item<?= in_array((string)$booking->status, ['cancelled', 'rejected'], true) ? ' booking-print-item--cancelled' : '' ?>">
      <div class="booking-print-item__time" dir="ltr">
        <?= $h(substr((string)$booking->start_time, 0, 5)) ?>–<?= $h(substr((string)$booking->end_time, 0, 5)) ?>
      </div>
      <div class="booking-print-item__title"><?= $h($booking->title) ?></div>
      <div class="booking-print-item__meta">
        <bdi class="booking-place-bidi"><?= $h($typeLabel($booking->place_type)) ?></bdi>
        · <bdi class="booking-place-bidi"><?= $h($booking->place_name) ?></bdi>
        <?php if (trim((string)($booking->building ?? '')) !== ''
            && stripos((string)$booking->place_name, (string)$booking->building) === false): ?>
          · <bdi class="booking-place-bidi"><?= $h($booking->building) ?></bdi>
        <?php endif; ?>
        <?php if (trim((string)($booking->campus ?? '')) !== ''): ?>
          · <bdi class="booking-place-bidi"><?= $h($booking->campus) ?></bdi>
        <?php endif; ?>
      </div>
      <div class="booking-print-item__meta">
        <?= t('bookings_booker') ?>: <?= $h($booking->booked_by_name) ?>
        · <?= $h($statusLabel($booking)) ?>
        <?php if (!empty($booking->maintenance_tickets)): ?>
          · <?= $h(t('bookings_export_maintenance_count',
              ['count' => (int)$booking->maintenance_tickets])) ?>
        <?php endif; ?>
      </div>
      <?php if (!empty($booking->can_see_private)
          && trim((string)($booking->purpose ?? '')) !== ''): ?>
        <div class="booking-print-item__meta">
          <?= t('bookings_purpose') ?>: <?= $h($booking->purpose) ?>
        </div>
      <?php endif; ?>
      <?php if (!empty($booking->can_see_private)
          && trim((string)($booking->notes ?? '')) !== ''): ?>
        <div class="booking-print-item__meta">
          <?= t('bookings_notes') ?>: <?= $h($booking->notes) ?>
        </div>
      <?php endif; ?>
    </div>
    <?php
    return (string)ob_get_clean();
};
?>

<div class="page-wrap booking-print">
  <?php officialPrintHeader(t('bookings_print_title'), 'UJ-BKG-' . date('Ymd'), [t('bookings_print_range', ['from' => (string)($data['from'] ?? ''), 'to' => (string)($data['to'] ?? '')]), t('bookings_print_count', ['count' => (int)($data['count'] ?? 0)])]); ?>
  <div class="page-head no-print">
    <div>
      <h1 class="page-title">
        <i class="bi bi-calendar-week text-primary no-print"></i>
        <?= t('bookings_print_title') ?>
      </h1>
      <div class="page-sub">
        <?= $h(t('bookings_print_range', [
            'from' => (string)($data['from'] ?? ''),
            'to' => (string)($data['to'] ?? ''),
        ])) ?>
        · <?= $h(t('bookings_print_count', ['count' => (int)($data['count'] ?? 0)])) ?>
      </div>
      <div class="small text-muted mt-1">
        <?= t('bookings_print_filters') ?>:
        <bdi class="booking-place-bidi"><?= $h($data['filters_summary'] ?? '') ?></bdi>
      </div>
      <div class="small text-muted">
        <?= t('bookings_analytics_generated_by') ?>: <?= $h($data['generated_by'] ?? '') ?>
        · <?= t('bookings_analytics_generated_at') ?>: <?= $h($data['generated_at'] ?? '') ?>
      </div>
    </div>
    <div class="d-flex flex-wrap gap-2 no-print">
      <a class="btn btn-light border"
         href="<?= $h(url('bookings/index', $data['back_query'] ?? [])) ?>">
        <i class="bi bi-arrow-right"></i> <?= t('bookings_print_back') ?>
      </a>
      <button type="button" class="btn btn-primary" onclick="window.print()">
        <i class="bi bi-printer"></i> <?= t('bookings_print_schedule') ?>
      </button>
    </div>
  </div>

  <?php if ($totalBookings === 0): ?>
    <div class="cardx p-4 text-center text-muted"><?= t('bookings_print_empty') ?></div>
  <?php elseif ($isWeekRange): ?>
    <div class="booking-print-week" style="--print-days: <?= max(1, min(7, count($nonEmptyDays))) ?>">
      <?php foreach ($nonEmptyDays as $date => $dayBookings): ?>
        <section class="booking-print-day">
          <h2 class="booking-print-day__head">
            <?= $h($dayName((string)$date)) ?>
            <span dir="ltr"><?= $h($date) ?></span>
          </h2>
          <?php foreach ($dayBookings as $booking): ?>
            <?= $bookingLine($booking) ?>
          <?php endforeach; ?>
        </section>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <?php foreach ($nonEmptyDays as $date => $dayBookings): ?>
      <section class="booking-print-day booking-print-day--grouped">
        <h2 class="booking-print-day__head">
          <?= $h($dayName((string)$date)) ?>
          <span dir="ltr"><?= $h($date) ?></span>
          <span class="booking-print-day__count">
            <?= $h(t('bookings_print_count', ['count' => count($dayBookings)])) ?>
          </span>
        </h2>
        <div class="booking-print-grid">
          <?php foreach ($dayBookings as $booking): ?>
            <?= $bookingLine($booking) ?>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php officialPrintFooter(false, 'print_template_prepared_schedule'); ?>
<script>
window.addEventListener('load', function () { window.print(); });
</script>
<?php require APPROOT . '/views/layouts/footer.php'; ?>
