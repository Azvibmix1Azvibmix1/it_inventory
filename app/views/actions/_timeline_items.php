<?php
/**
 * عناصر الخط الزمني لسجل حركة النظام — جزئية واحدة لصفحة الإجراءات
 * وبطاقة «آخر الحركات» بلوحة التحكم.
 * المدخلات: $timelineRows (صفوف مصفّاة النطاق أصلاً من الكنترولر)،
 * $timelineCompact (بطاقة مصغرة: بلا تجميع أيام وبلا زر قبل/بعد).
 */
$timelineRows    = $timelineRows ?? [];
$timelineCompact = !empty($timelineCompact);
$h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
$lastDay = null;
?>
<?php if (empty($timelineRows)): ?>
  <div class="text-center py-4 text-muted">
    <i class="bi bi-journal-text fs-1 d-block mb-2 opacity-50"></i>
    <?= t('actions_empty') ?>
  </div>
<?php else: ?>
<div class="activity-timeline<?= $timelineCompact ? ' activity-timeline-compact' : '' ?>">
  <?php foreach ($timelineRows as $row): ?>
    <?php
      [$icon, $color, $sentence] = activitySentence($row);
      $createdAt = (string)($row->created_at ?? '');
      $ts = strtotime($createdAt);
      $dayKey = $ts !== false ? date('Y-m-d', $ts) : '';
      $hasDiff = !empty($row->before_data) && !empty($row->after_data);
    ?>
    <?php if (!$timelineCompact && $dayKey !== $lastDay): $lastDay = $dayKey; ?>
      <div class="activity-day"><?= $h(activityDayLabel($createdAt)) ?></div>
    <?php endif; ?>
    <div class="activity-item">
      <span class="activity-dot activity-dot-<?= $h($color) ?>" aria-hidden="true">
        <i class="bi <?= $h($icon) ?>"></i>
      </span>
      <div class="activity-body">
        <div class="activity-sentence"><?= $h($sentence) ?></div>
        <?php if (!$timelineCompact && (!empty($row->note) || !empty($row->location_name))): ?>
          <div class="activity-note text-muted">
            <?php if (!empty($row->location_name)): ?>
              <span><i class="bi bi-geo-alt ms-1"></i><?= $h($row->location_name) ?></span>
            <?php endif; ?>
            <?php if (!empty($row->note)): ?>
              <span><?= $h(function_exists('normalizeTicketDepartmentCodesInText') ? normalizeTicketDepartmentCodesInText((string)$row->note) : $row->note) ?></span>
            <?php endif; ?>
          </div>
        <?php endif; ?>
        <div class="activity-meta text-muted">
          <?php if ($timelineCompact && $dayKey !== date('Y-m-d')): ?>
            <span><?= $h(activityDayLabel($createdAt)) ?></span>
            <span aria-hidden="true">·</span>
          <?php endif; ?>
          <span dir="ltr"><?= $ts !== false ? date('H:i', $ts) : $h($createdAt) ?></span>
          <?php if (($row->qty_before ?? null) !== null && ($row->qty_after ?? null) !== null): ?>
            <span class="badge bg-body-tertiary text-body border" dir="ltr">
              <?= (int)$row->qty_before ?> ➔ <?= (int)$row->qty_after ?>
            </span>
          <?php endif; ?>
          <?php if (!$timelineCompact && $hasDiff): ?>
            <button type="button"
                    class="btn btn-sm btn-outline-primary btn-diff-view activity-diff-btn"
                    data-item="<?= $h(renamedDepartmentNamesInText((string)($row->item_name ?? ''))) ?>"
                    data-user="<?= $h($row->user_name ?? '') ?>"
                    data-time="<?= $h($createdAt) ?>"
                    data-before="<?= $h($row->before_data) ?>"
                    data-after="<?= $h($row->after_data) ?>">
              <i class="bi bi-arrow-left-right ms-1"></i> <?= t('actions_before_after') ?>
            </button>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
