<?php require APPROOT . '/views/layouts/header.php'; ?>
<?php
if (!class_exists('DeviceSpec') && defined('APPROOT') && is_file(APPROOT . '/models/DeviceSpec.php')) {
    require_once APPROOT . '/models/DeviceSpec.php';
}
?>

<?php
$lab       = $data['lab'];
$groups    = $data['groups'] ?? [];
$locations = $data['locations'] ?? [];
$specs     = $data['specs'] ?? [];
$canCreate = function_exists('can') ? can('labs.create') : false;
$canEdit   = function_exists('can') ? can('labs.edit') : false;
$canDelete = function_exists('can') ? can('labs.delete') : false;
$fields = [
    'device_type' => 'labs_f_device_type', 'cpu' => 'labs_f_cpu', 'gpu' => 'labs_f_gpu',
    'ram' => 'labs_f_ram', 'storage' => 'labs_f_storage', 'psu' => 'labs_f_psu',
    'os' => 'labs_f_os', 'network' => 'labs_f_network', 'device_count' => 'labs_f_device_count',
    'monitor_type' => 'labs_f_monitor_type', 'monitor_count' => 'labs_f_monitor_count',
    'upgrade_status' => 'labs_f_upgrade', 'windows' => 'labs_f_windows',
    'software' => 'labs_f_software', 'notes' => 'labs_notes',
];
?>

<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi bi-easel2 text-primary"></i>
        <?= htmlspecialchars((string)$lab->name, ENT_QUOTES, 'UTF-8') ?></h1>
      <div class="page-sub">
        <?= htmlspecialchars((string)$lab->campus, ENT_QUOTES, 'UTF-8') ?>
        <?php if (!empty($lab->location_name)): ?>
          · <?= htmlspecialchars((string)$lab->location_name, ENT_QUOTES, 'UTF-8') ?>
        <?php endif; ?>
        · <?= t('labs_lab_totals', ['devices' => (int)$lab->devices_total, 'monitors' => (int)$lab->monitors_total]) ?>
      </div>
      <?php
        $labTourInfo = null;
        try {
            if (!class_exists('InspectionTour') && defined('APPROOT')
                && is_file(APPROOT . '/models/InspectionTour.php')) {
                require_once APPROOT . '/models/InspectionTour.php';
            }
            if (class_exists('InspectionTour')) {
                $labTourMap = (new InspectionTour())
                    ->latestTourReadiness('lab', [(int)$lab->id]);
                $labTourInfo = $labTourMap[(int)$lab->id] ?? null;
            }
        } catch (Throwable $e) { $labTourInfo = null; }
        $labReadiness = $labTourInfo !== null
            ? (int)$labTourInfo['readiness']
            : ((int)$lab->devices_total > 0 ? 100 : 0);
      ?>
      <div class="small mt-1">
        <span class="badge <?= $labReadiness >= 90 ? 'bg-success-subtle text-success' : ($labReadiness >= 60 ? 'bg-warning-subtle text-warning-emphasis' : 'bg-danger-subtle text-danger') ?> border">
          <?= t('labs_readiness_value', ['percent' => $labReadiness]) ?>
        </span>
        <span class="text-muted">
          <?= $labTourInfo !== null
              ? t('readiness_last_tour', ['date' => (string)$labTourInfo['tour_date']])
              : t('readiness_no_tour') ?>
        </span>
      </div>
      <?php if (!empty($lab->notes)): ?>
        <div class="small text-muted mt-1"><?= nl2br(htmlspecialchars((string)$lab->notes, ENT_QUOTES, 'UTF-8')) ?></div>
      <?php endif; ?>
    </div>
    <div class="page-actions">
      <a href="<?= url('labs/index') ?>" class="btn btn-light border">
        <i class="bi bi-arrow-right"></i> <?= t('labs_back') ?>
      </a>
      <?php if (function_exists('can') && can('tickets.create')): ?>
        <a href="<?= url('tickets/add', ['lab_id' => (int)$lab->id]) ?>" class="btn btn-outline-warning">
          <i class="bi bi-ticket-perforated"></i> <?= t('tickets_lab_ticket') ?>
        </a>
      <?php endif; ?>
      <?php if ($canCreate): ?>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#groupFormModal">
          <i class="bi bi-plus-lg"></i> <?= t('labs_group_add') ?>
        </button>
      <?php endif; ?>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('labs_msg'); } ?>
<?php
$repeatFaultGroup = null;
try {
    if (!class_exists('RepeatFault') && defined('APPROOT') && is_file(APPROOT . '/models/RepeatFault.php')) {
        require_once APPROOT . '/models/RepeatFault.php';
    }
    if (class_exists('RepeatFault')) $repeatFaultGroup = (new RepeatFault())->groupForEntity('lab', (int)$lab->id);
} catch (Throwable $e) {}
?>
<?php if ($repeatFaultGroup): ?>
  <div class="mb-3"><a class="badgex repeat-fault text-decoration-none" href="<?= url('reports/repeat_faults') ?>"><i class="bi bi-arrow-repeat"></i> <?= t('repeat_fault_count_badge', ['count' => (int)$repeatFaultGroup['ticket_count'], 'days' => (int)$repeatFaultGroup['window_days']]) ?></a></div>
<?php endif; ?>

  <div class="cardx">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr>
          <th><?= t('labs_f_device_type') ?></th>
          <th><?= t('labs_specs') ?></th>
          <th class="text-center"><?= t('labs_f_device_count') ?></th>
          <th><?= t('labs_f_monitor_type') ?></th>
          <th class="text-center"><?= t('labs_f_monitor_count') ?></th>
          <th><?= t('labs_f_upgrade') ?></th>
          <th class="text-center no-print"><?= t('labs_actions') ?></th>
        </tr></thead>
        <tbody>
          <?php if (empty($groups)): ?>
            <tr><td colspan="7" class="text-center py-5 text-muted">
              <i class="bi bi-collection fs-1 d-block mb-2 opacity-50"></i><?= t('labs_groups_empty') ?>
            </td></tr>
          <?php else: ?>
            <?php foreach ($groups as $g): ?>
              <?php
                $groupSpecParts = array_filter([
                    $g->cpu, $g->gpu, $g->ram, $g->storage, $g->psu, $g->os, $g->network, $g->windows,
                ], fn($v) => trim((string)$v) !== '');
              ?>
              <tr>
                <td class="fw-bold"><?= htmlspecialchars((string)$g->device_type, ENT_QUOTES, 'UTF-8') ?>
                  <?php if (class_exists('DeviceSpec') && method_exists('DeviceSpec', 'tierBadgeHtml')): ?>
                    <div class="mt-1 fw-normal"><?= DeviceSpec::tierBadgeHtml($g) ?></div>
                  <?php endif; ?>
                  <?php if (!empty($g->software)): ?>
                    <div class="small text-muted fw-normal"><?= htmlspecialchars((string)$g->software, ENT_QUOTES, 'UTF-8') ?></div>
                  <?php endif; ?>
                  <?php if (!empty($g->notes)): ?>
                    <div class="small text-muted fw-normal"><?= htmlspecialchars((string)$g->notes, ENT_QUOTES, 'UTF-8') ?></div>
                  <?php endif; ?>
                </td>
                <td class="small text-muted"><?= htmlspecialchars(implode(' · ', $groupSpecParts), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="text-center text-nowrap">
                  <?php if ($canEdit): ?>
                    <form method="POST" action="<?= url('labs/group_adjust') ?>" class="d-inline">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="group_id" value="<?= (int)$g->id ?>">
                      <input type="hidden" name="lab_id" value="<?= (int)$lab->id ?>">
                      <input type="hidden" name="delta" value="-1">
                      <button type="submit" class="btn btn-sm btn-light border" title="-1"><i class="bi bi-dash"></i></button>
                    </form>
                  <?php endif; ?>
                  <span class="badge bg-success-subtle text-success border fs-6"><?= (int)$g->device_count ?></span>
                  <?php if ($canEdit): ?>
                    <form method="POST" action="<?= url('labs/group_adjust') ?>" class="d-inline">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="group_id" value="<?= (int)$g->id ?>">
                      <input type="hidden" name="lab_id" value="<?= (int)$lab->id ?>">
                      <input type="hidden" name="delta" value="1">
                      <button type="submit" class="btn btn-sm btn-light border" title="+1"><i class="bi bi-plus"></i></button>
                    </form>
                  <?php endif; ?>
                </td>
                <td><?= htmlspecialchars((string)($g->monitor_type ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="text-center"><span class="badge bg-info-subtle text-info border"><?= (int)$g->monitor_count ?></span></td>
                <td><?= htmlspecialchars((string)($g->upgrade_status ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="text-center text-nowrap no-print">
                  <?php if ($canEdit): ?>
                    <button type="button" class="btn btn-sm btn-light border" title="<?= t('labs_edit') ?>"
                            data-bs-toggle="modal" data-bs-target="#groupFormModal"
                            <?php foreach (array_keys($fields) as $f): ?>
                              data-g-<?= str_replace('_', '-', $f) ?>="<?= htmlspecialchars((string)($g->$f ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                            <?php endforeach; ?>
                            data-g-spec-id="<?= (int)($g->spec_id ?? 0) ?>"
                            data-g-id="<?= (int)$g->id ?>">
                      <i class="bi bi-pencil"></i>
                    </button>
                  <?php endif; ?>
                  <?php if ($canDelete): ?>
                    <form method="POST" action="<?= url('labs/group_delete') ?>" class="d-inline"
                          onsubmit="return confirm('<?= t('labs_group_delete_confirm') ?>')">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="group_id" value="<?= (int)$g->id ?>">
                      <input type="hidden" name="lab_id" value="<?= (int)$lab->id ?>">
                      <button type="submit" class="btn btn-sm btn-light border text-danger" title="<?= t('labs_delete') ?>">
                        <i class="bi bi-trash"></i>
                      </button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php $timelinePlaceType = 'lab'; $timelinePlaceId = (int)$lab->id; ?>
  <?php require APPROOT . '/views/inc/place_timeline.php'; ?>
</div>

<?php if ($canCreate || $canEdit): ?>
<div class="modal fade" id="groupFormModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="<?= url('labs/group_save') ?>" class="modal-content">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="group_id" id="groupFormId" value="0">
      <input type="hidden" name="lab_id" value="<?= (int)$lab->id ?>">
      <div class="modal-header">
        <h5 class="modal-title" id="groupFormTitle"><?= t('labs_group_add') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= t('labs_close') ?>"></button>
      </div>
      <div class="modal-body">
        <?php if (!empty($specs)): ?>
        <div class="mb-3">
          <label class="form-label fw-bold" for="gf_spec_id"><?= t('labs_spec_catalog') ?></label>
          <select name="spec_id" id="gf_spec_id" class="form-select">
            <option value="0"><?= t('labs_spec_manual') ?></option>
            <?php foreach ($specs as $spec): ?>
              <?php
                $sp = is_object($spec) ? get_object_vars($spec) : (array)$spec;
                $spData = [
                    'name' => (string)($sp['name'] ?? ''), 'cpu' => (string)($sp['cpu'] ?? ''),
                    'gpu' => (string)($sp['gpu'] ?? ''), 'ram' => (string)($sp['ram'] ?? ''),
                    'storage' => (string)($sp['storage'] ?? ''), 'psu' => (string)($sp['psu'] ?? ''),
                    'os' => (string)($sp['os'] ?? ''), 'network' => (string)($sp['network'] ?? ''),
                ];
                $spLabel = trim(implode(' ', array_filter([
                    (string)($sp['brand'] ?? ''), (string)($sp['name'] ?? ''), (string)($sp['type'] ?? ''),
                ], fn($v) => trim($v) !== '')));
                $spSummary = implode(' · ', array_filter(
                    [$spData['cpu'], $spData['gpu'], $spData['ram'], $spData['storage']],
                    fn($v) => trim($v) !== ''
                ));
              ?>
              <option value="<?= (int)($sp['id'] ?? 0) ?>"
                      data-spec="<?= htmlspecialchars(json_encode($spData, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($spLabel !== '' ? $spLabel : ('#' . (int)($sp['id'] ?? 0)), ENT_QUOTES, 'UTF-8') ?><?= $spSummary !== '' ? ' — ' . htmlspecialchars($spSummary, ENT_QUOTES, 'UTF-8') : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="form-text"><?= t('labs_spec_hint') ?></div>
        </div>
        <?php endif; ?>
        <div class="row g-3">
          <?php foreach ($fields as $f => $key): ?>
            <div class="<?= in_array($f, ['software', 'notes'], true) ? 'col-12' : 'col-md-6' ?>">
              <label class="form-label fw-bold"><?= t($key) ?><?= $f === 'device_type' ? ' *' : '' ?></label>
              <?php if (in_array($f, ['software', 'notes'], true)): ?>
                <textarea name="<?= $f ?>" id="gf_<?= $f ?>" class="form-control" rows="2"></textarea>
              <?php elseif (in_array($f, ['device_count', 'monitor_count'], true)): ?>
                <input type="number" name="<?= $f ?>" id="gf_<?= $f ?>" class="form-control" min="0" value="0">
              <?php else: ?>
                <input type="text" name="<?= $f ?>" id="gf_<?= $f ?>" class="form-control" maxlength="190"
                       <?= $f === 'device_type' ? 'required' : '' ?>>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal"><?= t('labs_cancel') ?></button>
        <button type="submit" class="btn btn-primary"><?= t('labs_save') ?></button>
      </div>
    </form>
  </div>
</div>
<script>
document.getElementById('groupFormModal')?.addEventListener('show.bs.modal', function (e) {
  var b = e.relatedTarget;
  var isEdit = b && b.dataset.gId;
  document.getElementById('groupFormId').value = isEdit ? b.dataset.gId : 0;
  <?php foreach (array_keys($fields) as $f): ?>
  document.getElementById('gf_<?= $f ?>').value = isEdit
    ? (b.dataset['g<?= str_replace(' ', '', ucwords(str_replace('_', ' ', $f))) ?>'] || '')
    : <?= in_array($f, ['device_count', 'monitor_count'], true) ? '0' : "''" ?>;
  <?php endforeach; ?>
  var specSelect = document.getElementById('gf_spec_id');
  if (specSelect) {
    specSelect.value = isEdit ? (b.dataset.gSpecId || '0') : '0';
    if (specSelect.selectedIndex < 0) specSelect.value = '0';
  }
  // مجموعة شاشات فقط نوعها فارغ: لا يُشترط بالمتصفح عند تعديلها
  var typeInput = document.getElementById('gf_device_type');
  if (typeInput) typeInput.required = !(isEdit && !typeInput.value.trim());
  document.getElementById('groupFormTitle').textContent = isEdit ? '<?= t('labs_group_edit') ?>' : '<?= t('labs_group_add') ?>';
});
document.getElementById('gf_spec_id')?.addEventListener('change', function () {
  var opt = this.options[this.selectedIndex];
  if (!opt || !opt.dataset.spec) return; // إدخال يدوي: لا نلمس الحقول
  var sp = {};
  try { sp = JSON.parse(opt.dataset.spec); } catch (err) { return; }
  var map = { name: 'device_type', cpu: 'cpu', gpu: 'gpu', ram: 'ram',
              storage: 'storage', psu: 'psu', os: 'os', network: 'network' };
  Object.keys(map).forEach(function (k) {
    var input = document.getElementById('gf_' + map[k]);
    if (input && sp[k]) input.value = sp[k];
  });
});
</script>
<?php endif; ?>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
