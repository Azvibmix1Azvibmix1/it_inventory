<?php

/**
 * لوحة تحكم حسب الدور والصلاحيات.
 *
 * الملف (profile) يُشتق من الصلاحيات أولاً عشان الأدوار المخصصة تشتغل،
 * واسم الدور يرجّح بس عند الحاجة (عزل مسؤولي القاعات/المعامل).
 * كل عدد هنا يمر بنفس قيود صفحته: صلاحية العرض + نطاق المواقع +
 * عزل القسم (department_scope_helper) داخل نموذج التذاكر.
 */
class DashboardController extends Controller
{
  private $uid = 0;
  private $role = 'user';
  private $section = null; // classrooms | labs | warehouses_offices | null
  private $perms = [];
  private $roomModel = null;
  private $allowedLocsCache;
  private $allowedLocsLoaded = false;
  private $directManagerCache = [];

  public function __construct()
  {
    if (function_exists('requireLogin')) {
      requireLogin();
    } elseif (!isLoggedIn()) {
      redirect(url('login'));
      return;
    }
    $this->uid = (int)($_SESSION['user_id'] ?? 0);
    $this->role = function_exists('normalizedUserRole')
      ? normalizedUserRole()
      : mb_strtolower(trim((string)($_SESSION['user_role'] ?? 'user')));
    $this->section = function_exists('departmentScopeSection')
      ? departmentScopeSection() : null;
  }

  private function can(string $key): bool
  {
    if (!array_key_exists($key, $this->perms)) {
      $this->perms[$key] = function_exists('can') ? (bool)can($key) : false;
    }
    return $this->perms[$key];
  }

  /** تحميل نموذج بأمان: أي خطأ يرجع null ولا يكسر اللوحة */
  private function loadModel(string $name)
  {
    try {
      if (!class_exists($name) && defined('APPROOT')
          && is_file(APPROOT . '/models/' . $name . '.php')) {
        require_once APPROOT . '/models/' . $name . '.php';
      }
      return class_exists($name) ? new $name() : null;
    } catch (Throwable $e) {
      error_log("[DashboardController::loadModel {$name}] " . $e->getMessage());
      return null;
    }
  }

  /** نطاق الدور الخام: mode (all|locations|own) + جذور المواقع */
  private function roleScope(): array
  {
    if ((function_exists('isSuperAdmin') && isSuperAdmin())
        || !class_exists('RolePermission')) {
      return ['mode' => 'all', 'location_ids' => []];
    }
    try {
      return (new RolePermission())->getRoleScope($this->role);
    } catch (Throwable $e) {
      // فشل قراءة النطاق: إغلاق لا فتح
      return ['mode' => 'locations', 'location_ids' => []];
    }
  }

  /**
   * نطاق مواقع القاعات والجولات (نفس منطق صفحتي القاعات والجولات):
   * null = الكل (يشمل «عهدتي فقط») | [] = لا شيء | [ids] مواقع محددة ومبانيها.
   */
  private function classroomAllowedLocs(): ?array
  {
    if ($this->allowedLocsLoaded) {
      return $this->allowedLocsCache;
    }
    $this->allowedLocsLoaded = true;
    $scope = $this->roleScope();
    if (($scope['mode'] ?? 'all') !== 'locations') {
      return $this->allowedLocsCache = null;
    }
    $allowed = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
    if ($allowed === null) {
      return $this->allowedLocsCache = null;
    }
    if ($allowed === []) {
      return $this->allowedLocsCache = [];
    }
    $extra = [];
    if ($this->roomModel && method_exists($this->roomModel, 'classroomLocationIdsForBuildingScope')) {
      try {
        $extra = $this->roomModel->classroomLocationIdsForBuildingScope($scope['location_ids'] ?? []);
      } catch (Throwable $e) {
        $extra = [];
      }
    }
    return $this->allowedLocsCache = array_values(array_unique(
      array_merge(array_map('intval', $allowed), array_map('intval', (array)$extra))
    ));
  }

  private function campusInScope(string $campus): bool
  {
    $allowed = $this->classroomAllowedLocs();
    if ($allowed === null) {
      return true;
    }
    if ($allowed === [] || !$this->roomModel) {
      return false;
    }
    try {
      return $this->roomModel->campusHasAllowedLocation($campus, $allowed);
    } catch (Throwable $e) {
      return false;
    }
  }

  /**
   * اشتقاق ملف اللوحة من الصلاحيات (واسم الدور يرجّح فقط):
   * overview | classrooms | labs | technician | store | my | generic
   */
  private function profile(): string
  {
    if ($this->section === 'classrooms') {
      return 'classrooms';
    }
    if ($this->section === 'labs') {
      return 'labs';
    }
    if ($this->section === 'warehouses_offices') {
      return 'warehouses_offices';
    }
    // إدارة عامة: عنده مستخدمون أو إعدادات (مشرف/مدير/مدقق)
    if ($this->can('users.view') || $this->can('settings.view')) {
      return 'overview';
    }
    // فني: يعالج التذاكر ويسندها — قبل فحص «يشوف كل الأقسام»
    // لأن الفني الجاهز عنده عرض معامل وقاعات وأصول وتقارير
    if ($this->can('tickets.view') && $this->can('tickets.edit') && $this->can('tickets.assign')) {
      return 'technician';
    }
    // دور مخصص واسع يشوف كل الأقسام بدون معالجة تذاكر
    if ($this->can('labs.view') && $this->can('classrooms.view')
        && $this->can('assets.view') && $this->can('tickets.view')
        && $this->can('reports.view')) {
      return 'overview';
    }
    // أمين مخزن: يدير قطع الغيار ولا يعالج تذاكر
    if ($this->can('spare_parts.view') && !$this->can('tickets.edit')
        && ($this->can('spare_parts.create') || $this->can('spare_parts.edit')
            || $this->can('spare_parts.adjust'))) {
      return 'store';
    }
    // دور مخصص لقسم واحد
    if ($this->can('classrooms.view') && !$this->can('labs.view')) {
      return 'classrooms';
    }
    if ($this->can('labs.view') && !$this->can('classrooms.view')) {
      return 'labs';
    }
    if ($this->can('warehouses_offices.view') && !$this->can('labs.view')
        && !$this->can('classrooms.view')) {
      return 'warehouses_offices';
    }
    // محاضر/دكتور: بلاغات + عرض معامل وقاعات، بدون تعديل/أصول/تقارير
    if ($this->can('tickets.view') && $this->can('tickets.create')
        && $this->can('labs.view') && $this->can('classrooms.view')
        && !$this->can('tickets.edit') && !$this->can('assets.view')
        && !$this->can('reports.view') && !$this->can('spare_parts.view')) {
      return 'lecturer';
    }
    if ($this->can('tickets.view')) {
      return 'my';
    }
    return 'generic';
  }

  // ---------- جلب البيانات (كلها مقيدة بصلاحيتها ونطاقها) ----------

  private function ticketStats(): array
  {
    $stats = [
      'all' => [], 'open' => 0, 'overdue' => 0, 'unassigned' => 0,
      'my_open' => 0, 'my_overdue' => 0, 'my_closed' => 0,
      'qr_open' => 0, 'qr_unassigned' => 0,
      'overdue_classroom' => 0, 'overdue_lab' => 0, 'overdue_wo' => 0,
      'classroom_open' => 0, 'lab_open' => 0, 'wo_open' => 0, 'high_open' => 0,
      'followup' => 0,
      'followup_days' => function_exists('followupAlertDays') ? followupAlertDays() : 3,
    ];
    if (!$this->can('tickets.view')) {
      return $stats;
    }
    $model = $this->loadModel('Ticket');
    if (!$model || !method_exists($model, 'getAll')) {
      return $stats;
    }
    try {
      // getAll يطبق نطاق المواقع + عزل القسم داخل النموذج
      $tickets = $model->getAll();
      $tickets = is_array($tickets) ? $tickets : [];
      if ($tickets !== [] && method_exists($model, 'attachPlaces')) {
        $tickets = $model->attachPlaces($tickets);
      }
    } catch (Throwable $e) {
      error_log('[DashboardController::ticketStats] ' . $e->getMessage());
      return $stats;
    }

    // «مفتوح» بالتعريف الموحّد من نموذج البلاغات: مو محلول ولا
    // مقفل بصيغهما، فيشمل المصعّد وقيد المعالجة مثل الشارة والتقرير.
    $now = time();
    foreach ($tickets as $ticket) {
      $isOpen = class_exists('Ticket')
        ? Ticket::isOpenStatus($ticket->status ?? '')
        : !in_array(mb_strtolower(trim((string)($ticket->status ?? ''))),
            ['closed', 'resolved'], true);
      $assignedTo = (int)($ticket->assigned_to ?? 0);
      $mine = $assignedTo > 0 && $assignedTo === $this->uid;
      $createdByMe = (int)($ticket->created_by ?? 0) === $this->uid
        || (int)($ticket->requested_for_user_id ?? 0) === $this->uid;
      $ticket->dash_open = $isOpen;
      $ticket->dash_mine = $mine;
      $ticket->dash_overdue = false;
      // بلاغات تحتاج متابعة: مفتوحة ما تحدثت من N يوم وتخصني
      // (نفس شروط الجرس وفلتر القائمة؛ getAll قيّد النطاق والعزل أصلاً)
      if (function_exists('ticketNeedsFollowup')
          && function_exists('ticketFollowupRelevantToMe')
          && ticketNeedsFollowup($ticket, $stats['followup_days'], $now)
          && ticketFollowupRelevantToMe($ticket)) {
        $stats['followup']++;
      }
      if (!$isOpen) {
        if ($createdByMe || $mine) {
          $stats['my_closed']++;
        }
        continue;
      }
      $created = strtotime((string)($ticket->created_at ?? ''));
      if ($created !== false) {
        $sla = function_exists('slaHoursForPriority')
          ? slaHoursForPriority((string)($ticket->priority ?? '')) : 72;
        // نفس حد فلتر «متأخرة» وشارة القائمة: تجاوز SLA، مو بلوغه
        $ticket->dash_overdue = ($now - $created) > $sla * 3600;
      }
      $stats['open']++;
      if ($ticket->dash_overdue) {
        $stats['overdue']++;
      }
      if ($assignedTo <= 0) {
        $stats['unassigned']++;
      }
      if ($mine) {
        $stats['my_open']++;
        if ($ticket->dash_overdue) {
          $stats['my_overdue']++;
        }
      }
      $priority = mb_strtolower(trim((string)($ticket->priority ?? '')));
      if (in_array($priority, ['critical', 'high', 'حرجة', 'عاجلة', 'عالية', 'عالية جداً', 'عالية جدا', 'very high'], true)) {
        $stats['high_open']++;
      }
      $source = mb_strtolower(trim((string)($ticket->source ?? '')));
      $isQr = str_starts_with($source, 'qr_') || str_contains($source, 'classroom')
        || trim((string)($ticket->reporter_email ?? '')) !== ''
        || trim((string)($ticket->reporter_phone ?? '')) !== ''
        || (int)($ticket->beneficiary_id ?? 0) > 0;
      if ($isQr) {
        $stats['qr_open']++;
        if ($assignedTo <= 0) {
          $stats['qr_unassigned']++;
        }
      }
      $sections = function_exists('departmentTicketSections')
        ? departmentTicketSections($ticket) : [];
      // بلاغ QR مستودع/مكتب مو بلاغ قاعة: القسم من الأماكن نفسها
      if (in_array('classrooms', $sections, true)) {
        $stats['classroom_open']++;
      }
      if (in_array('labs', $sections, true)) {
        $stats['lab_open']++;
      }
      if (in_array('warehouses_offices', $sections, true)) {
        $stats['wo_open']++;
      }
    }
    // الحجب بعد العدّ (كشف QR يعتمد حقول المبلّغ) وقبل أي عرض
    $this->maskReporterNames($tickets);
    $stats['all'] = $tickets;
    // عدّادات العاجلة/المتابعة من نفس استعلام القائمة المفلترة
    // وبفلاتر رابط الضغط نفسه، فالرقم يطابق نتيجة الضغط بالضبط
    // (النطاق والعزل والحالات وSLA كلها من مصدر واحد).
    if (method_exists($model, 'countSearchAll')) {
      try {
        $stats['overdue'] = $model->countSearchAll(['urgent' => 'overdue']);
        $stats['unassigned'] = $model->countSearchAll(['urgent' => 'unassigned']);
        $stats['my_overdue'] = $model->countSearchAll(
          ['urgent' => 'overdue', 'assigned_to' => $this->uid]);
        $stats['overdue_classroom'] = $model->countSearchAll(
          ['urgent' => 'overdue', 'place_type' => 'classroom']);
        $stats['overdue_lab'] = $model->countSearchAll(
          ['urgent' => 'overdue', 'place_type' => 'lab']);
        $stats['overdue_wo'] = $model->countSearchAll(
          ['urgent' => 'overdue', 'place_type' => 'warehouses_offices']);
        $stats['qr_unassigned'] = $model->countSearchAll(
          ['urgent' => 'unassigned', 'source' => 'qr']);
        if (method_exists($model, 'countFollowupTickets')) {
          $stats['followup'] = $model->countFollowupTickets([]);
        }
      } catch (Throwable $e) {
        error_log('[DashboardController::ticketStats counters] ' . $e->getMessage());
      }
    }
    return $stats;
  }

  /**
   * اسم المبلّغ للعرض باللوحة ومهام اليوم بنفس حجب صفحة البلاغات:
   * user_name ببلاغات الباركود هو البريد نفسه، فلا يطلع خاماً
   * لغير الطاقم — اسم المستفيد إن وجد، وإلا «المبلّغ».
   */
  private function maskReporterNames(array $tickets): void
  {
    $isLecturer = function_exists('isLecturer') && isLecturer();
    $isStaffBase = !$isLecturer
      && ((function_exists('isSuperAdmin') && isSuperAdmin())
        || (function_exists('isManager') && isManager())
        || $this->can('tickets.edit') || $this->can('tickets.assign'));
    $beneficiaryModel = null;
    $beneficiaryNames = [];
    foreach ($tickets as $ticket) {
      $isStaff = $isStaffBase
        || (!$isLecturer && $this->uid > 0
          && (int)($ticket->manager_escalated_to ?? 0) === $this->uid);
      $beneficiaryId = (int)($ticket->beneficiary_id ?? 0);
      $beneficiaryName = '';
      if ($beneficiaryId > 0) {
        if (!array_key_exists($beneficiaryId, $beneficiaryNames)) {
          $beneficiaryModel = $beneficiaryModel ?: $this->loadModel('Beneficiary');
          $name = '';
          if ($beneficiaryModel && method_exists($beneficiaryModel, 'getById')) {
            try {
              $beneficiary = $beneficiaryModel->getById($beneficiaryId);
              $name = trim((string)($beneficiary->name ?? ''));
            } catch (Throwable $e) {
              $name = '';
            }
          }
          $beneficiaryNames[$beneficiaryId] = $name;
        }
        $beneficiaryName = $beneficiaryNames[$beneficiaryId];
      }
      if ($beneficiaryName !== '') {
        $ticket->user_name = $beneficiaryName;
        continue;
      }
      $name = trim((string)($ticket->user_name ?? ''));
      $looksLikeContact = $name === ''
        || str_contains($name, '@')
        || preg_match('/^[+0-9][0-9\s\-()]{6,}$/', $name) === 1
        || ($name !== '' && in_array($name, [
          trim((string)($ticket->reporter_email ?? '')),
          trim((string)($ticket->reporter_phone ?? '')),
          trim((string)($ticket->contact_info ?? '')),
        ], true));
      if ($looksLikeContact && !($isStaff && $name !== '')) {
        $ticket->user_name = function_exists('t')
          ? t('tickets_activity_reporter') : 'المبلّغ';
      }
      if (!$isStaff) {
        $ticket->reporter_email = '';
        $ticket->reporter_phone = '';
        $ticket->contact_info = '';
        if (isset($ticket->user_email)) {
          $ticket->user_email = '';
        }
      }
    }
  }

  private function classroomStats(): ?array
  {
    if (!$this->can('classrooms.view')) {
      return null;
    }
    $this->roomModel = $this->roomModel ?: $this->loadModel('Classroom');
    if (!$this->roomModel || !method_exists($this->roomModel, 'getAll')) {
      return null;
    }
    try {
      // نفس استدعاء صفحة القاعات: الأعداد تطابق ما يشوفه بعد النقر
      $rooms = $this->roomModel->getAll('', '', $this->classroomAllowedLocs());
    } catch (Throwable $e) {
      error_log('[DashboardController::classroomStats] ' . $e->getMessage());
      return null;
    }
    $stats = ['rooms' => 0, 'ready_rooms' => 0, 'attention' => 0,
      'readiness' => 0, 'maintenance' => 0, 'missing' => 0, 'damaged' => 0];
    $working = 0;
    $items = 0;
    foreach ((array)$rooms as $room) {
      $stats['rooms']++;
      $total = class_exists('Classroom')
        ? Classroom::roomReadinessTotal($room) : (int)($room->items_total ?? 0);
      $ready = class_exists('Classroom')
        ? Classroom::roomReadiness($room) : 0;
      if ($total > 0 && $ready >= 90) {
        $stats['ready_rooms']++;
      } elseif ($total > 0) {
        // نفس تعريف فلتر «تحتاج متابعة» في صفحة القاعات
        $stats['attention']++;
      }
      $items += $total;
      $working += (int)($room->readiness_working ?? $room->working_items ?? 0);
      $stats['maintenance'] += (int)($room->maintenance_items ?? 0);
      $stats['missing'] += (int)($room->missing_items ?? 0);
      $stats['damaged'] += (int)($room->damaged_items ?? 0);
    }
    $stats['readiness'] = class_exists('Classroom')
      ? Classroom::readiness($working, $items)
      : ($items > 0 ? (int)round($working * 100 / $items) : 0);
    return $stats;
  }

  /** مستودعات ومكاتب: عدّ منفصل عن القاعات، بدون جاهزية قاعة */
  private function placeStats(): ?array
  {
    if (!$this->can('warehouses_offices.view')) {
      return null;
    }
    $this->roomModel = $this->roomModel ?: $this->loadModel('Classroom');
    if (!$this->roomModel || !method_exists($this->roomModel, 'getAll')
        || !class_exists('Classroom')) {
      return null;
    }
    try {
      $rooms = $this->roomModel->getAll('', '', $this->classroomAllowedLocs(),
        Classroom::WAREHOUSE_OFFICE_TYPES);
    } catch (Throwable $e) {
      error_log('[DashboardController::placeStats] ' . $e->getMessage());
      return null;
    }
    $stats = ['places' => 0, 'warehouses' => 0, 'offices' => 0,
      'attention' => 0, 'maintenance' => 0, 'missing' => 0, 'damaged' => 0];
    foreach ((array)$rooms as $room) {
      $stats['places']++;
      if (Classroom::normalizePlaceType((string)($room->place_type ?? '')) === 'office') {
        $stats['offices']++;
      } else {
        $stats['warehouses']++;
      }
      $bad = (int)($room->maintenance_items ?? 0)
        + (int)($room->missing_items ?? 0) + (int)($room->damaged_items ?? 0);
      $stats['maintenance'] += (int)($room->maintenance_items ?? 0);
      $stats['missing'] += (int)($room->missing_items ?? 0);
      $stats['damaged'] += (int)($room->damaged_items ?? 0);
      if ($bad > 0) {
        $stats['attention']++;
      }
    }
    return $stats;
  }

  private function labStats(): ?array
  {
    if (!$this->can('labs.view')) {
      return null;
    }
    $model = $this->loadModel('Lab');
    if (!$model || !method_exists($model, 'getAll')) {
      return null;
    }
    try {
      $labs = $model->getAll();
    } catch (Throwable $e) {
      error_log('[DashboardController::labStats] ' . $e->getMessage());
      return null;
    }
    $labs = is_array($labs) ? $labs : [];

    // صفحة المعامل بلا نطاق مواقع، لكن اللوحة تلتزم بالنطاق المحدد صراحة
    $scope = $this->roleScope();
    if (($scope['mode'] ?? 'all') === 'locations') {
      $allowed = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
      if ($allowed !== null) {
        $allowed = array_map('intval', $allowed);
        $labs = array_values(array_filter($labs, function ($lab) use ($allowed) {
          $locId = (int)($lab->location_id ?? 0);
          return $locId > 0 && in_array($locId, $allowed, true);
        }));
      }
    }

    $stats = ['labs' => count($labs), 'devices' => 0, 'monitors' => 0,
      'old_devices' => 0, 'old_share' => 0];
    $labIds = [];
    foreach ($labs as $lab) {
      $labIds[(int)$lab->id] = true;
      $stats['devices'] += (int)($lab->devices_total ?? 0);
      $stats['monitors'] += (int)($lab->monitors_total ?? 0);
    }

    // الأجهزة القديمة بنفس تصنيف «أنواع الأجهزة ومواصفاتها»
    if ($labIds !== [] && method_exists($model, 'getAllGroupsWithLab')) {
      $this->loadModel('DeviceSpec');
      if (class_exists('DeviceSpec') && method_exists('DeviceSpec', 'tierFor')) {
        try {
          foreach ((array)$model->getAllGroupsWithLab() as $group) {
            if (!isset($labIds[(int)($group->lab_id ?? 0)])) {
              continue;
            }
            if ((DeviceSpec::tierFor($group)['tier'] ?? '') === 'old') {
              $stats['old_devices'] += (int)($group->device_count ?? 0);
            }
          }
        } catch (Throwable $e) {
          error_log('[DashboardController::labStats old] ' . $e->getMessage());
        }
      }
    }
    $stats['old_share'] = $stats['devices'] > 0
      ? (int)round($stats['old_devices'] * 100 / $stats['devices']) : 0;
    return $stats;
  }

  /**
   * ملخص الجولات المرئية لهذا المستخدم (نفس رؤية صفحة الجولات + عزل القسم).
   * $onlyMine للفني: جولاته هو بس.
   */
  private function tourStats(bool $onlyMine = false): ?array
  {
    if ((function_exists('isLecturer') && isLecturer())
        || (!$this->can('labs.view') && !$this->can('classrooms.view')
        && !$this->can('warehouses_offices.view'))) {
      return null;
    }
    if (($this->can('classrooms.view') || $this->can('warehouses_offices.view')) && !$this->roomModel) {
      $this->roomModel = $this->loadModel('Classroom');
    }
    $model = $this->loadModel('InspectionTour');
    if (!$model || !method_exists($model, 'listTours')) {
      return null;
    }
    try {
      $tours = $model->listTours([], 200);
    } catch (Throwable $e) {
      error_log('[DashboardController::tourStats] ' . $e->getMessage());
      return null;
    }

    $labModel = $this->can('labs.view') ? $this->loadModel('Lab') : null;
    $stats = ['in_progress' => 0, 'my_in_progress' => 0, 'total' => 0,
      'last_date' => '', 'last_status' => '', 'last_completed' => ''];
    foreach ((array)$tours as $tour) {
      $type = (string)($tour->place_type ?? 'classroom');
      // عزل القسم: كل مسؤول يشوف جولات قسمه بس (both = قاعات+معامل)
      if ($this->section === 'classrooms' && !in_array($type, ['classroom', 'both'], true)) {
        continue;
      }
      if ($this->section === 'labs' && !in_array($type, ['lab', 'both'], true)) {
        continue;
      }
      if ($this->section === 'warehouses_offices' && $type !== 'warehouses_offices') {
        continue;
      }
      $mine = (int)($tour->supervisor_id ?? 0) === $this->uid;
      $inScope = $this->campusInScope((string)($tour->campus ?? '')) || $mine;
      // جولة المعامل بنفس نطاق مقر صفحة الجولات، لا كل المقرات
      $labInScope = $mine || ($labModel
        && method_exists($labModel, 'campusInCurrentScope')
        && $labModel->campusInCurrentScope((string)($tour->campus ?? '')));
      $labVisible = $this->can('labs.view')
        && in_array($type, ['lab', 'both'], true) && $labInScope;
      $roomVisible = $this->can('classrooms.view')
        && in_array($type, ['classroom', 'both'], true) && $inScope;
      $placeVisible = $this->can('warehouses_offices.view')
        && $type === 'warehouses_offices' && $inScope;
      if (!$labVisible && !$roomVisible && !$placeVisible) {
        continue;
      }
      if ($onlyMine && !$mine) {
        continue;
      }
      $stats['total']++;
      $date = (string)($tour->tour_date ?? '');
      if ($stats['last_date'] === '') {
        // listTours مرتبة بالأحدث أولاً
        $stats['last_date'] = $date;
        $stats['last_status'] = (string)($tour->status ?? '');
      }
      if ((string)($tour->status ?? '') === 'completed') {
        if ($stats['last_completed'] === '') {
          $stats['last_completed'] = $date;
        }
      } else {
        $stats['in_progress']++;
        if ($mine) {
          $stats['my_in_progress']++;
        }
      }
    }
    return $stats;
  }

  private function assetStats(): ?array
  {
    if (!$this->can('assets.view')) {
      return null;
    }
    $model = $this->loadModel('Asset');
    if (!$model || !method_exists($model, 'getAllAssets')) {
      return null;
    }
    try {
      // مقيدة بنطاق المواقع/العهدة داخل النموذج
      $assets = $model->getAllAssets(true);
    } catch (Throwable $e) {
      error_log('[DashboardController::assetStats] ' . $e->getMessage());
      return null;
    }
    $stats = ['total' => 0, 'assigned' => 0, 'mine' => 0, 'my_assets' => [],
      'types' => ['Laptop' => 0, 'Desktop' => 0, 'Monitor' => 0, 'Printer' => 0, 'Other' => 0]];
    foreach ((array)$assets as $asset) {
      $stats['total']++;
      $assignedTo = (int)($asset->assigned_to ?? 0);
      if ($assignedTo > 0) {
        $stats['assigned']++;
      }
      if ($assignedTo === $this->uid && $this->uid > 0) {
        $stats['mine']++;
        if (count($stats['my_assets']) < 5) {
          $stats['my_assets'][] = $asset;
        }
      }
      $type = (string)($asset->type ?? '');
      $stats['types'][isset($stats['types'][$type]) ? $type : 'Other']++;
    }
    return $stats;
  }

  private function partStats(): ?array
  {
    if (!$this->can('spare_parts.view')) {
      return null;
    }
    $model = $this->loadModel('SparePart');
    if (!$model || !method_exists($model, 'getAll')) {
      return null;
    }
    try {
      $parts = $model->getAll();
    } catch (Throwable $e) {
      error_log('[DashboardController::partStats] ' . $e->getMessage());
      return null;
    }
    $parts = is_array($parts) ? $parts : [];
    // نفس نطاق صفحة قطع الغيار الموحد، شاملاً مستودع/مكتب مبنى مصرح
    $allowed = class_exists('SparePart') ? SparePart::scopedLocationIds() : null;
    if (is_array($allowed) && $allowed !== []) {
      $parts = array_values(array_filter($parts, function ($part) use ($allowed) {
        $locId = (int)($part->location_id ?? 0);
        return $locId === 0 || in_array($locId, $allowed, true);
      }));
    }
    $stats = ['total' => count($parts), 'low' => 0, 'out' => 0];
    foreach ($parts as $part) {
      // التعريف الموحّد: قرب تخلص = 0 < qty <= min، وخلصت = qty <= 0
      // لحالها (ما تنحسب بالاثنين)، فيطابق الشارة وصفحة القطع
      $bucket = class_exists('SparePart')
        ? SparePart::stockBucket($part->quantity ?? 0, $part->min_quantity ?? 0)
        : (((int)($part->quantity ?? 0) <= 0) ? 'out'
          : (((int)($part->quantity ?? 0) <= (int)($part->min_quantity ?? 0)) ? 'low' : 'ok'));
      if ($bucket === 'low') {
        $stats['low']++;
      } elseif ($bucket === 'out') {
        $stats['out']++;
      }
    }
    return $stats;
  }

  private function usersCount(): int
  {
    if (!$this->can('users.view')) {
      return 0;
    }
    $model = $this->loadModel('User');
    try {
      return ($model && method_exists($model, 'getUserCount'))
        ? (int)$model->getUserCount() : 0;
    } catch (Throwable $e) {
      return 0;
    }
  }

  // ---------- بناء البطاقات والتنبيهات والإجراءات ----------

  private function kpi(string $label, $value, string $icon, string $color,
                       string $url, string $subKey = '', array $subParams = []): array
  {
    return ['label' => $label, 'value' => (string)$value, 'icon' => $icon,
      'color' => $color, 'url' => $url, 'sub' => $subKey, 'sub_params' => $subParams];
  }

  private function alert(string $level, string $icon, string $textKey,
                         array $params, string $url): array
  {
    return ['level' => $level, 'icon' => $icon, 'text' => $textKey,
      'params' => $params, 'url' => $url];
  }

  private function action(string $label, string $icon, string $url, bool $primary = false): array
  {
    return ['label' => $label, 'icon' => $icon, 'url' => $url, 'primary' => $primary];
  }


  /** الأماكن المرئية لطلبات الاستخدام: صلاحية النوع + نطاق المواقع. */
  private function visibleBookingPlaces(): ?array
  {
    $visible = ['lab' => null, 'classroom' => null, 'office' => null];
    try {
      if ($this->can('labs.view')) {
        $labModel = $this->loadModel('Lab');
        $visible['lab'] = [];
        if ($labModel) {
          $allowed = $labModel->allowedLocationIdsForCurrentUser();
          foreach ($labModel->getAll('', '', $allowed) as $lab) {
            if ($labModel->labInCurrentScope($lab)) {
              $visible['lab'][(int)$lab->id] = true;
            }
          }
        }
      }
      if ($this->can('classrooms.view') || $this->can('warehouses_offices.view')) {
        if (!$this->roomModel) {
          $this->roomModel = $this->loadModel('Classroom');
        }
        if ($this->roomModel && class_exists('Classroom')) {
          if ($this->can('classrooms.view')) {
            $visible['classroom'] = [];
            foreach ($this->roomModel->getAll('', '', $this->classroomAllowedLocs()) as $room) {
              $visible['classroom'][(int)$room->id] = true;
            }
          }
          if ($this->can('warehouses_offices.view')) {
            $visible['office'] = [];
            foreach ($this->roomModel->getAll('', '', $this->classroomAllowedLocs(), ['office']) as $room) {
              $visible['office'][(int)$room->id] = true;
            }
          }
        }
      }
    } catch (Throwable $e) {
      error_log('[DashboardController::visibleBookingPlaces] ' . $e->getMessage());
      return null;
    }
    return $visible;
  }

  private function bookingIsMine($booking): bool
  {
    return $this->uid > 0
      && ((int)($booking->created_by ?? 0) === $this->uid
          || (int)($booking->booked_by_user_id ?? 0) === $this->uid);
  }

  /** رؤية طلب الاستخدام في اللوحة ومهام اليوم، بنفس عزل صفحة الطلبات. */
  private function bookingVisibleHere($booking, array $visible): bool
  {
    if ($this->isDirectBookingApprovalManager($booking)) {
      return true;
    }
    $type = (string)($booking->place_type ?? '');
    $isMine = $this->bookingIsMine($booking);
    // طلب مكتب قديم لصاحبه يظهر مثل قائمة الطلبات، حتى لو ما
    // عنده عرض مكاتب أو عرض أي نوع أصلاً
    if ($type === 'office' && $isMine) {
      return true;
    }
    if (!$this->can('labs.view') && !$this->can('classrooms.view')
        && !$this->can('warehouses_offices.view')) {
      return false;
    }
    if (function_exists('isLecturer') && isLecturer() && !$isMine) {
      return false;
    }
    if ($this->section === 'classrooms' && $type !== 'classroom') {
      return false;
    }
    if ($this->section === 'labs' && $type !== 'lab') {
      return false;
    }
    if ($this->section === 'warehouses_offices' && $type !== 'office') {
      return false;
    }
    return isset($visible[$type][(int)($booking->place_id ?? 0)]);
  }

  /**
   * طلبات استخدام اليوم لبطاقة اللوحة: صلاحية عرض النوع + عزل
   * القسم + نطاق المواقع. null = لا بطاقة.
   */
  private function todayBookings(): ?array
  {
    $model = $this->loadModel('Booking');
    if (!$model || !method_exists($model, 'listBookings')) {
      return null;
    }
    try {
      $rows = $model->listBookings([
        'date_from' => date('Y-m-d'),
        'date_to'   => date('Y-m-d'),
        'status'    => 'confirmed',
      ], 200);
    } catch (Throwable $e) {
      error_log('[DashboardController::todayBookings] ' . $e->getMessage());
      return null;
    }
    $visible = $this->visibleBookingPlaces();
    if ($visible === null) {
      return null;
    }
    $out = [];
    foreach ((array)$rows as $booking) {
      if ($this->bookingVisibleHere($booking, $visible)) {
        $out[] = $booking;
      }
    }
    $canViewAny = $this->can('labs.view') || $this->can('classrooms.view')
      || $this->can('warehouses_offices.view');
    if (!$canViewAny && $out === []) {
      return null;
    }
    return array_slice($out, 0, 5);
  }

  private function isDirectBookingApprovalManager($booking): bool
  {
    if (!$this->can('bookings.approve') || !$booking
        || (string)($booking->status ?? '') !== 'pending'
        || (string)($booking->approval_stage ?? '') !== 'direct_manager'
        || (int)($booking->direct_manager_id ?? 0) !== $this->uid
        || (function_exists('isLecturer') && isLecturer())) {
      return false;
    }
    $subjectId = (int)($booking->booked_by_user_id ?? 0);
    if ($subjectId <= 0) $subjectId = (int)($booking->created_by ?? 0);
    if ($subjectId <= 0) return false;
    if (!array_key_exists($subjectId, $this->directManagerCache)) {
      $managerId = 0;
      try {
        $userModel = $this->loadModel('User');
        $subject = $userModel && method_exists($userModel, 'getUserById')
          ? $userModel->getUserById($subjectId) : null;
        $managerId = (int)($subject->manager_id ?? 0);
      } catch (Throwable $e) {
        $managerId = 0;
      }
      $this->directManagerCache[$subjectId] = $managerId;
    }
    return $this->directManagerCache[$subjectId] === $this->uid;
  }

  /** هل أنا مسؤول قرار لهذا الطلب المعلّق؟ نفس مرحلة صفحة الطلبات. */
  private function canApproveBookingHere($booking, array $visible): bool
  {
    if (!$booking || (string)($booking->status ?? '') !== 'pending'
        || (function_exists('isLecturer') && isLecturer())
        || !$this->can('bookings.approve')) {
      return false;
    }
    $isSuper = $this->role === 'super_admin' || $this->role === 'superadmin'
      || (function_exists('isSuperAdmin') && isSuperAdmin());
    if ((string)($booking->approval_stage ?? '') === 'direct_manager') {
      $subjectId = (int)($booking->booked_by_user_id ?? 0);
      if ($subjectId <= 0) $subjectId = (int)($booking->created_by ?? 0);
      return $isSuper
        || ($this->isDirectBookingApprovalManager($booking)
          && $subjectId !== $this->uid);
    }
    if (!$this->bookingVisibleHere($booking, $visible)) {
      return false;
    }
    $type = (string)($booking->place_type ?? '');
    $editPerm = match ($type) {
      'lab' => 'labs.edit',
      'office' => 'warehouses_offices.edit',
      'classroom' => 'classrooms.edit',
      default => '',
    };
    if ($editPerm === '' || !$this->can($editPerm)) {
      return false;
    }
    $role = $this->role === 'super_admin' ? 'superadmin' : $this->role;
    $sectionRole = match ($type) {
      'lab' => 'labs_manager',
      'office' => 'warehouses_offices_manager',
      default => 'classrooms_manager',
    };
    if (!in_array($role, ['manager', 'superadmin'], true) && $role !== $sectionRole) {
      return false;
    }
    $subjectId = (int)($booking->booked_by_user_id ?? 0);
    if ($subjectId <= 0) $subjectId = (int)($booking->created_by ?? 0);
    return $role === 'superadmin' || $subjectId !== $this->uid;
  }

  /**
   * طلبات مهام اليوم: طلباتي اليوم (مؤكدة أو معلّقة) وطلبات
   * بانتظار قراري خلال 60 يوماً، والمعلّقة الماضية ضمن سنة
   * (نفس حد قائمة «بانتظار الموافقة» بصفحة الطلبات) حتى لا
   * يختفي قرار مضى يومه. لا تظهر طلبات غيري لغير مسؤول
   * القرار، والمحاضر لطلباته فقط.
   */
  private function bookingTasks(): array
  {
    $model = $this->loadModel('Booking');
    if (!$model || !method_exists($model, 'listBookings')) {
      return [];
    }
    $today = date('Y-m-d');
    try {
      $rows = $model->listBookings([
        'date_from' => $today,
        'date_to'   => date('Y-m-d', strtotime('+60 days')),
      ], 1000);
      $pastPending = $model->listBookings([
        'date_from' => date('Y-m-d', strtotime('-366 days')),
        'date_to'   => date('Y-m-d', strtotime('-1 day')),
        'status'    => 'pending',
      ], 1000);
      $seen = [];
      foreach ((array)$rows as $row) {
        $seen[(int)($row->id ?? 0)] = true;
      }
      foreach ((array)$pastPending as $row) {
        if (!isset($seen[(int)($row->id ?? 0)])) {
          $rows[] = $row;
        }
      }
    } catch (Throwable $e) {
      error_log('[DashboardController::bookingTasks] ' . $e->getMessage());
      return [];
    }
    $visible = $this->visibleBookingPlaces() ?? ['lab' => [], 'classroom' => [], 'office' => []];
    $out = [];
    foreach ((array)$rows as $booking) {
      $status = (string)($booking->status ?? '');
      if (!in_array($status, ['confirmed', 'pending'], true)) {
        continue;
      }
      $mineToday = $this->bookingIsMine($booking)
        && (string)($booking->booking_date ?? '') === $today;
      $approvable = $this->canApproveBookingHere($booking, $visible);
      if (!$mineToday && !$approvable) {
        continue;
      }
      // طلباتي اليوم تظهر حتى لو تغيّر نطاق المكان بعد الطلب،
      // مثل لقطة صاحب الطلب في صفحة الطلبات؛ غيرها بالرؤية الكاملة
      if (!$mineToday && !$this->bookingVisibleHere($booking, $visible)) {
        continue;
      }
      $booking->day_mine = $mineToday;
      $booking->day_approve = $approvable;
      $out[] = $booking;
    }
    usort($out, function ($a, $b) {
      $byApprove = (!empty($b->day_approve) ? 1 : 0) <=> (!empty($a->day_approve) ? 1 : 0);
      if ($byApprove !== 0) {
        return $byApprove;
      }
      return strcmp((string)($a->booking_date ?? '') . (string)($a->start_time ?? ''),
                    (string)($b->booking_date ?? '') . (string)($b->start_time ?? ''));
    });
    return $out;
  }

  /** نطاق مواقع الجولات بنفس حساب صفحة الجولات (قاعات + مستودعات/مكاتب). */
  private function tourAllowedLocs(): ?array
  {
    $scope = $this->roleScope();
    if (($scope['mode'] ?? 'all') !== 'locations') {
      return null;
    }
    $allowed = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
    if ($allowed === null) {
      return null;
    }
    if ($allowed === [] || !$this->roomModel) {
      return $allowed === [] ? [] : array_map('intval', $allowed);
    }
    try {
      $extra = $this->roomModel->classroomLocationIdsForBuildingScope($scope['location_ids'] ?? []);
      $extraWo = $this->roomModel->classroomLocationIdsForBuildingScope(
        $scope['location_ids'] ?? [], ['warehouse', 'office']);
    } catch (Throwable $e) {
      $extra = [];
      $extraWo = [];
    }
    return array_values(array_unique(array_merge(
      array_map('intval', $allowed),
      array_map('intval', (array)$extra),
      array_map('intval', (array)$extraWo)
    )));
  }

  /** هل مكان قاعة/مستودع/مكتب داخل نطاق الجولات؟ نفس roomInScope بصفحة الجولات. */
  private function tourRoomInScope($room, array $allowed): bool
  {
    if ($allowed === [] || !$this->roomModel) {
      return false;
    }
    $allowed = array_map('intval', $allowed);
    $locId = (int)($room->location_id ?? 0);
    if ($locId > 0 && in_array($locId, $allowed, true)) {
      return true;
    }
    try {
      if (!$this->roomModel->campusHasAllowedLocation((string)($room->campus ?? ''), $allowed)) {
        return false;
      }
      $campusLocId = $this->roomModel->campusLocationId((string)($room->campus ?? ''));
      if ($campusLocId !== null && in_array($campusLocId, $allowed, true)) {
        return true;
      }
      if ($locId > 0) {
        return false;
      }
      $scope = $this->roleScope();
      $matched = $this->roomModel->classroomLocationIdsForBuildingScope($scope['location_ids'] ?? []);
      [$roomBuilding] = Classroom::normalizeIdentity(
        (string)($room->building ?? ''), (string)($room->name ?? ''));
      return $matched === [] && $roomBuilding === '';
    } catch (Throwable $e) {
      return false;
    }
  }

  /**
   * مجاميع الجولة بمهام اليوم من البنود المرئية فقط، بنفس شرط
   * صفحة الجولات: مجاميع SQL تشمل كل البنود، فعند نقص صلاحية
   * نوع أو وجود نطاق مواقع تُعاد من المرئي (نوع + نطاق مكان).
   */
  private function recomputeTourTotals($model, $labModel, array $tours): void
  {
    if ($tours === [] || !$model || !method_exists($model, 'getItems')) {
      return;
    }
    $tourAllowed = $this->tourAllowedLocs();
    $labAllowed = $labModel && method_exists($labModel, 'allowedLocationIdsForCurrentUser')
      ? $labModel->allowedLocationIdsForCurrentUser() : null;
    if ($this->can('labs.view') && $this->can('classrooms.view')
        && $this->can('warehouses_offices.view')
        && $tourAllowed === null && $labAllowed === null) {
      return;
    }
    $canViewType = fn(string $type): bool => $this->can(match ($type) {
      'lab' => 'labs.view',
      'warehouse', 'office', 'warehouses_offices' => 'warehouses_offices.view',
      default => 'classrooms.view',
    });
    $isManagerOrSuper = (function_exists('isSuperAdmin') && isSuperAdmin())
      || in_array($this->role, ['manager', 'superadmin', 'super_admin'], true);
    $roomScopeCache = [];
    $labScopeCache = [];
    foreach ($tours as $tour) {
      $snapshotViewer = (int)($tour->supervisor_id ?? 0) === $this->uid
        || $isManagerOrSuper;
      $places = [];
      $total = 0;
      $checked = 0;
      $bad = 0;
      $badStatuses = ['needs_maintenance','missing','damaged','needs_cleaning',
        'very_dirty','weak','not_working','partially_not_working','slow',
        'some_damaged','some_missing','shortage','needs_repair','broken','torn'];
      foreach ((array)$model->getItems((int)$tour->id) as $item) {
        $itemType = (string)($item->place_type ?? '');
        if (!$canViewType($itemType)) {
          continue;
        }
        if (in_array($itemType, ['classroom', 'warehouse', 'office'], true)
            && $tourAllowed !== null) {
          $roomId = (int)($item->place_id ?? 0);
          if (!array_key_exists($roomId, $roomScopeCache)) {
            $room = $this->roomModel ? $this->roomModel->getById($roomId) : null;
            $roomScopeCache[$roomId] = $room
              ? $this->tourRoomInScope($room, $tourAllowed) : null;
          }
          $state = $roomScopeCache[$roomId];
          if (!($state === true || ($state === null && $snapshotViewer))) {
            continue;
          }
        }
        if ($itemType === 'lab' && $labAllowed !== null) {
          $labId = (int)($item->place_id ?? 0);
          if (!array_key_exists($labId, $labScopeCache)) {
            $lab = $labModel ? $labModel->getById($labId) : null;
            $labScopeCache[$labId] = $lab
              ? $labModel->labInCurrentScope($lab) : null;
          }
          $state = $labScopeCache[$labId];
          if (!($state === true || ($state === null && $snapshotViewer))) {
            continue;
          }
        }
        $total++;
        $places[$itemType . ':' . (int)($item->place_id ?? 0)] = true;
        if ((string)($item->status ?? '') !== 'pending') {
          $checked++;
        }
        if (in_array((string)($item->status ?? ''), $badStatuses, true)) {
          $bad++;
        }
      }
      $tour->items_total = $total;
      $tour->items_checked = $checked;
      $tour->items_pending = $total - $checked;
      $tour->items_bad = $bad;
      $tour->places_count = count($places);
    }
  }

  /** جولات مهام اليوم: جولاتي غير المنجزة وجولات اليوم المرئية لي. */
  private function tourTasks(): array
  {
    if ((function_exists('isLecturer') && isLecturer())
        || (!$this->can('labs.view') && !$this->can('classrooms.view')
            && !$this->can('warehouses_offices.view'))) {
      return [];
    }
    if (($this->can('classrooms.view') || $this->can('warehouses_offices.view')) && !$this->roomModel) {
      $this->roomModel = $this->loadModel('Classroom');
    }
    $model = $this->loadModel('InspectionTour');
    if (!$model || !method_exists($model, 'listTours')) {
      return [];
    }
    try {
      $tours = $model->listTours([], 200);
    } catch (Throwable $e) {
      error_log('[DashboardController::tourTasks] ' . $e->getMessage());
      return [];
    }
    $labModel = $this->can('labs.view') ? $this->loadModel('Lab') : null;
    $today = date('Y-m-d');
    $out = [];
    foreach ((array)$tours as $tour) {
      if ((string)($tour->status ?? '') === 'completed') {
        continue;
      }
      $type = (string)($tour->place_type ?? 'classroom');
      if ($this->section === 'classrooms' && !in_array($type, ['classroom', 'both'], true)) {
        continue;
      }
      if ($this->section === 'labs' && !in_array($type, ['lab', 'both'], true)) {
        continue;
      }
      if ($this->section === 'warehouses_offices' && $type !== 'warehouses_offices') {
        continue;
      }
      $mine = (int)($tour->supervisor_id ?? 0) === $this->uid;
      $inScope = $this->campusInScope((string)($tour->campus ?? '')) || $mine;
      $labInScope = $mine || ($labModel
        && method_exists($labModel, 'campusInCurrentScope')
        && $labModel->campusInCurrentScope((string)($tour->campus ?? '')));
      $visible = ($this->can('labs.view') && in_array($type, ['lab', 'both'], true) && $labInScope)
        || ($this->can('classrooms.view') && in_array($type, ['classroom', 'both'], true) && $inScope)
        || ($this->can('warehouses_offices.view') && $type === 'warehouses_offices' && $inScope);
      if (!$visible) {
        continue;
      }
      $date = (string)($tour->tour_date ?? '');
      if (!$mine && $date !== $today) {
        continue;
      }
      $tour->day_mine = $mine;
      $tour->day_today = $date === $today;
      $out[] = $tour;
    }
    $this->recomputeTourTotals($model, $labModel, $out);
    usort($out, function ($a, $b) use ($today) {
      $rank = fn($t) => (string)($t->tour_date ?? '') < $today ? 0
        : ((string)($t->tour_date ?? '') === $today ? 1 : 2);
      $byRank = $rank($a) <=> $rank($b);
      return $byRank !== 0 ? $byRank
        : strcmp((string)($a->tour_date ?? ''), (string)($b->tour_date ?? ''));
    });
    return $out;
  }

  private function priorityRank($ticket): int
  {
    $priority = mb_strtolower(trim((string)($ticket->priority ?? '')));
    return match (true) {
      in_array($priority, ['critical', 'حرجة', 'عالية جداً', 'عالية جدا', 'very high'], true) => 0,
      in_array($priority, ['high', 'عاجلة', 'عالية'], true) => 1,
      in_array($priority, ['medium', 'normal', 'متوسطة'], true) => 2,
      in_array($priority, ['low', 'منخفضة'], true) => 3,
      default => 2,
    };
  }


  private function hasDirectReports(): bool
  {
    if ($this->uid <= 0 || !$this->can('dashboard.team') || !$this->can('tickets.view')
        || (function_exists('isLecturer') && isLecturer())) {
      return false;
    }
    $userModel = $this->loadModel('User');
    try {
      return $userModel && method_exists($userModel, 'hasDirectReports')
        && $userModel->hasDirectReports($this->uid);
    } catch (Throwable $e) {
      return false;
    }
  }

  /**
   * جولات التابعين المباشرين للوحة فريقي: أحدث عشر جولات سوّاها
   * التابعون، ضمن صلاحية عرض النوع وعزل القسم ونطاق المقر نفسه
   * بصفحة الجولات (بدون استثناء صاحب الجولة، فهو التابع لا المدير).
   */
  private function teamTours(array $memberIds): array
  {
    if ($memberIds === []
        || (!$this->can('labs.view') && !$this->can('classrooms.view')
            && !$this->can('warehouses_offices.view'))) {
      return [];
    }
    if (($this->can('classrooms.view') || $this->can('warehouses_offices.view'))
        && !$this->roomModel) {
      $this->roomModel = $this->loadModel('Classroom');
    }
    $model = $this->loadModel('InspectionTour');
    if (!$model || !method_exists($model, 'listTours')) {
      return [];
    }
    try {
      $tours = $model->listTours(['supervisor_ids' => $memberIds], 100);
    } catch (Throwable $e) {
      return [];
    }
    $labModel = $this->can('labs.view') ? $this->loadModel('Lab') : null;
    $out = [];
    foreach ((array)$tours as $tour) {
      if (!in_array((int)($tour->supervisor_id ?? 0), $memberIds, true)) {
        continue;
      }
      $type = (string)($tour->place_type ?? 'classroom');
      if ($this->section === 'classrooms' && !in_array($type, ['classroom', 'both'], true)) {
        continue;
      }
      if ($this->section === 'labs' && !in_array($type, ['lab', 'both'], true)) {
        continue;
      }
      if ($this->section === 'warehouses_offices' && $type !== 'warehouses_offices') {
        continue;
      }
      $inScope = $this->campusInScope((string)($tour->campus ?? ''));
      $labInScope = $labModel
        && method_exists($labModel, 'campusInCurrentScope')
        && $labModel->campusInCurrentScope((string)($tour->campus ?? ''));
      $visible = ($this->can('labs.view') && in_array($type, ['lab', 'both'], true) && $labInScope)
        || ($this->can('classrooms.view') && in_array($type, ['classroom', 'both'], true) && $inScope)
        || ($this->can('warehouses_offices.view') && $type === 'warehouses_offices' && $inScope);
      if (!$visible) {
        continue;
      }
      $out[] = $tour;
      if (count($out) >= 10) {
        break;
      }
    }
    $this->recomputeTourTotals($model, $labModel, $out);
    return $out;
  }

  /**
   * لوحة فريقي: المرؤوسون المباشرون فقط، وبلاغاتهم المفتوحة
   * المسندة إليهم ضمن صلاحية البلاغات ونطاق المواقع وعزل القسم
   * (ticketStats/getAll)، مع الحمل والمتأخر والعاجل والتقييم.
   */
  public function team()
  {
    if (function_exists('requireCan')) {
      requireCan('dashboard.team', 'dashboard/index');
    }
    $members = [];
    $tickets = [];
    $totals = ['members' => 0, 'open' => 0, 'overdue' => 0,
      'urgent' => 0, 'closure_pending' => 0];
    $teamTours = [];
    try {
      if ($this->can('dashboard.team') && $this->can('tickets.view')
          && !(function_exists('isLecturer') && isLecturer())) {
        $userModel = $this->loadModel('User');
        $reports = $userModel && method_exists($userModel, 'getUsersByManager')
          ? (array)$userModel->getUsersByManager($this->uid) : [];
        $reports = array_values(array_filter($reports,
          fn($u) => (int)($u->is_active ?? 0) === 1));
        usort($reports, fn($a, $b) => strcmp(
          (string)($a->name ?? $a->username ?? ''),
          (string)($b->name ?? $b->username ?? '')));
        $memberIds = [];
        foreach ($reports as $report) {
          $id = (int)$report->id;
          $memberIds[$id] = true;
          $members[$id] = [
            'user' => $report, 'open' => 0, 'overdue' => 0,
            'urgent' => 0, 'closure_pending' => 0,
            'rating' => ['count' => 0, 'avg' => 0.0, 'low' => 0],
          ];
        }
        if ($members !== []) {
          $stats = $this->ticketStats();
          foreach ((array)($stats['all'] ?? []) as $ticket) {
            $assigneeId = (int)($ticket->assigned_to ?? 0);
            if (empty($ticket->dash_open) || !isset($memberIds[$assigneeId])) {
              continue;
            }
            $ticket->team_urgent = class_exists('Ticket')
              && Ticket::isUrgentPriority($ticket->priority ?? '');
            $ticket->team_closure_pending =
              (int)($ticket->closure_approval_manager_id ?? 0) > 0;
            $tickets[] = $ticket;
            $members[$assigneeId]['open']++;
            if (!empty($ticket->dash_overdue)) $members[$assigneeId]['overdue']++;
            if (!empty($ticket->team_urgent)) $members[$assigneeId]['urgent']++;
            if (!empty($ticket->team_closure_pending)) {
              $members[$assigneeId]['closure_pending']++;
            }
          }
          usort($tickets, function ($a, $b) {
            $byClosure = (!empty($b->team_closure_pending) ? 1 : 0)
              <=> (!empty($a->team_closure_pending) ? 1 : 0);
            if ($byClosure !== 0) return $byClosure;
            $byOverdue = (!empty($b->dash_overdue) ? 1 : 0)
              <=> (!empty($a->dash_overdue) ? 1 : 0);
            if ($byOverdue !== 0) return $byOverdue;
            $byPriority = $this->priorityRank($a) <=> $this->priorityRank($b);
            return $byPriority !== 0 ? $byPriority
              : strcmp((string)($a->created_at ?? ''), (string)($b->created_at ?? ''));
          });
          $surveyModel = $this->can('ratings.view')
            ? $this->loadModel('TicketSurvey') : null;
          if ($surveyModel && method_exists($surveyModel, 'statsForTechnicians')) {
            $ratings = $surveyModel->statsForTechnicians(array_keys($members));
            foreach ($ratings as $id => $rating) {
              if (isset($members[$id])) $members[$id]['rating'] = $rating;
            }
          }
        }
        $teamTours = $this->teamTours(array_keys($members));
        $totals['members'] = count($members);
        $totals['open'] = count($tickets);
        foreach ($members as $member) {
          $totals['overdue'] += (int)$member['overdue'];
          $totals['urgent'] += (int)$member['urgent'];
          $totals['closure_pending'] += (int)$member['closure_pending'];
        }
      }
    } catch (Throwable $e) {
      error_log('[DashboardController::team] ' . $e->getMessage());
    }
    $this->view('dashboard/team', [
      'title' => function_exists('t') ? t('team_title') : 'لوحة فريقي',
      'members' => array_values($members),
      'tickets' => $tickets,
      'tours' => $teamTours,
      'totals' => $totals,
      'can_ratings' => $this->can('ratings.view'),
    ]);
  }

  /**
   * طلبات نقل العهدة بانتظار قراري كمدير مباشر (والمشرف العام
   * يراها كلها حتى لا يعلق طلب). لو تغيّر مدير صاحب العهدة بعد
   * الطلب ينتقل الطلب للمدير الجديد ولا يظهر للقديم.
   */
  private function custodyDecisions(): array
  {
    if (function_exists('isLecturer') && isLecturer()) {
      return [];
    }
    $model = $this->loadModel('CustodyTransfer');
    if (!$model || !method_exists($model, 'pendingForManager')) {
      return [];
    }
    $isSuper = (function_exists('isSuperAdmin') && isSuperAdmin())
      || in_array($this->role, ['super_admin', 'superadmin'], true);
    try {
      $rows = $isSuper && method_exists($model, 'pendingAll')
        ? $model->pendingAll() : $model->pendingForManager($this->uid);
    } catch (Throwable $e) {
      return [];
    }
    $userModel = $this->loadModel('User');
    $out = [];
    foreach ((array)$rows as $row) {
      try {
        $holder = $userModel && method_exists($userModel, 'getUserById')
          ? $userModel->getUserById((int)$row->from_user_id) : null;
        $currentManagerId = (int)($holder->manager_id ?? 0);
        if ($currentManagerId > 0
            && $currentManagerId !== (int)$row->manager_id
            && $currentManagerId !== (int)($row->requested_by ?? 0)) {
          $manager = $userModel->getUserById($currentManagerId);
          if ($manager && (int)($manager->is_active ?? 0) === 1
              && mb_strtolower(trim((string)($manager->role ?? ''))) !== 'lecturer') {
            $model->reassignManager((int)$row->id, $currentManagerId);
            $row->manager_id = $currentManagerId;
          }
        }
      } catch (Throwable $e) {
      }
      if ($isSuper || (int)$row->manager_id === $this->uid) {
        $out[] = $row;
      }
    }
    return $out;
  }

  /** مهام اليوم: قراراتي وبلاغاتي وطلبات الاستخدام والجولات والمتابعة، بالأولوية. */
  public function myDay()
  {
    if (function_exists('requireCan')) {
      requireCan('dashboard.my_day', 'dashboard/index');
    }
    try {
      $tickets = $this->ticketStats();
      $now = time();
      $assigned = [];
      $followups = [];
      $closureApprovals = [];
      $referredTickets = [];
      foreach ($tickets['all'] as $ticket) {
        if (empty($ticket->dash_open)) {
          continue;
        }
        $ticket->day_followup = function_exists('ticketNeedsFollowup')
          && function_exists('ticketFollowupRelevantToMe')
          && (!function_exists('ticketFollowupEnabled') || ticketFollowupEnabled())
          && ticketNeedsFollowup($ticket, $tickets['followup_days'], $now)
          && ticketFollowupRelevantToMe($ticket);
        $isClosureDecision = (int)($ticket->closure_approval_manager_id ?? 0) > 0
          && $this->can('tickets.close_approve')
          && (int)($ticket->assigned_to ?? 0) !== $this->uid
          && (int)($ticket->closure_requested_by ?? 0) !== $this->uid
          && ((int)($ticket->closure_approval_manager_id ?? 0) === $this->uid
            || (function_exists('isManager') && isManager())
            || (function_exists('isSuperAdmin') && isSuperAdmin())
            || (function_exists('departmentScopeSection')
                && departmentScopeSection() !== null
                && function_exists('departmentTicketSections')
                && departmentTicketSections($ticket) === [departmentScopeSection()]));
        $isReferred = (int)($ticket->manager_escalated_to ?? 0) === $this->uid
          && !(function_exists('isLecturer') && isLecturer());
        if ($isClosureDecision) {
          $closureApprovals[] = $ticket;
        } elseif ($isReferred) {
          $referredTickets[] = $ticket;
        }
        // ما يظهر بقسم القرارات لا يتكرر ببلاغاتي ولا المتابعة
        if ($isClosureDecision || $isReferred) {
          continue;
        }
        if (!empty($ticket->dash_mine)) {
          $assigned[] = $ticket;
        } elseif ($ticket->day_followup) {
          $followups[] = $ticket;
        }
      }
      $sortTickets = function ($a, $b) {
        $byOverdue = (!empty($b->dash_overdue) ? 1 : 0) <=> (!empty($a->dash_overdue) ? 1 : 0);
        if ($byOverdue !== 0) {
          return $byOverdue;
        }
        $byPriority = $this->priorityRank($a) <=> $this->priorityRank($b);
        return $byPriority !== 0 ? $byPriority
          : strcmp((string)($a->created_at ?? ''), (string)($b->created_at ?? ''));
      };
      usort($assigned, $sortTickets);
      usort($followups, $sortTickets);
      usort($closureApprovals, $sortTickets);
      usort($referredTickets, $sortTickets);

      $bookings = $this->bookingTasks();
      // طلبات مرحلة المدير المباشر تنتقل لقسم القرارات ولا تتكرر
      $decisionBookings = [];
      $bookings = array_values(array_filter($bookings, function ($booking) use (&$decisionBookings) {
        if (!empty($booking->day_approve)
            && (string)($booking->approval_stage ?? '') === 'direct_manager') {
          $decisionBookings[] = $booking;
          return false;
        }
        return true;
      }));
      $decisions = [];
      foreach ($closureApprovals as $ticket) {
        $decisions[] = ['kind' => 'closure', 'ticket' => $ticket];
      }
      foreach ($this->custodyDecisions() as $custody) {
        $decisions[] = ['kind' => 'custody', 'custody' => $custody];
      }
      foreach ($decisionBookings as $booking) {
        $decisions[] = ['kind' => 'booking', 'booking' => $booking];
      }
      foreach ($referredTickets as $ticket) {
        $decisions[] = ['kind' => 'referred', 'ticket' => $ticket];
      }
      $tours = $this->tourTasks();
      $actions = [];
      if ($this->can('tickets.create')) {
        $actions[] = $this->action('dash_action_new_ticket', 'bi-plus-lg', url('tickets/add'), true);
      }
      if ($this->can('labs.view') || $this->can('classrooms.view')) {
        $actions[] = $this->action('dash_action_book', 'bi-calendar-plus', url('bookings/index', ['new' => '1']));
      }
      if (!(function_exists('isLecturer') && isLecturer())
          && ($this->can('labs.edit') || $this->can('classrooms.edit')
              || $this->can('warehouses_offices.edit'))) {
        $actions[] = $this->action('dash_action_start_tour', 'bi-clipboard2-check', url('inspections/index'));
      }
      if ($this->hasDirectReports()) {
        $actions[] = $this->action('nav.my_team', 'bi-people', url('dashboard/team'));
      }
      $actions[] = $this->action('nav.dashboard', 'bi-grid', url('dashboard/index'));

      $this->view('dashboard/my_day', [
        'title' => function_exists('t') ? t('nav.my_day') : 'مهام اليوم',
        'assigned' => $assigned,
        'followups' => $followups,
        'decisions' => $decisions,
        'closure_approvals' => $closureApprovals,
        'followup_days' => $tickets['followup_days'],
        'bookings' => $bookings,
        'tours' => $tours,
        'actions' => $actions,
        'can_tickets' => $this->can('tickets.view'),
        'can_bookings' => $this->can('labs.view') || $this->can('classrooms.view')
          || $bookings !== [],
        'can_tours' => !(function_exists('isLecturer') && isLecturer())
          && ($this->can('labs.view') || $this->can('classrooms.view')
              || $this->can('warehouses_offices.view')),
      ]);
    } catch (Throwable $e) {
      error_log('[DashboardController::myDay] ' . get_class($e) . ': ' . $e->getMessage());
      $this->view('dashboard/my_day', [
        'assigned' => [], 'followups' => [], 'decisions' => [], 'closure_approvals' => [], 'followup_days' => 3,
        'bookings' => [], 'tours' => [], 'actions' => [],
        'can_tickets' => false, 'can_bookings' => false, 'can_tours' => false,
      ]);
    }
  }

  /**
   * آخر الحركات لبطاقة «سجل حركة النظام» المصغرة.
   * نفس صلاحية صفحة الإجراءات (reports.actions) ونفس نطاقها حرفياً
   * (مواقع + عزل قسم عبر activityScopeRows)؛ بلا الصلاحية لا بطاقة.
   */
  private function recentActivity(): ?array
  {
    if (!$this->can('reports.actions')
        || !function_exists('activityScopeRows')) {
      return null;
    }
    $model = $this->loadModel('ActionLog');
    if (!$model || !method_exists($model, 'getFilteredActions')) {
      return null;
    }
    $allowed = function_exists('getAllowedLocationIds')
      ? getAllowedLocationIds() : null;
    $cleanLocIds = is_array($allowed)
      ? array_values(array_unique(array_filter(
          array_map('intval', $allowed), fn($v) => $v > 0)))
      : null;
    // نفس اشتقاق دور النموذج بصفحة الإجراءات
    if (function_exists('isSuperAdmin') && isSuperAdmin()) {
      $modelRole = 'super_admin';
    } elseif ($cleanLocIds === null || !empty($cleanLocIds)) {
      $modelRole = 'manager';
    } else {
      $modelRole = 'employee';
    }
    try {
      $rows = $model->getFilteredActions(
        ['limit' => 500], $modelRole, $this->uid) ?: [];
    } catch (Throwable $e) {
      error_log('[DashboardController::recentActivity] ' . $e->getMessage());
      return null;
    }
    $rows = activityScopeRows($rows, $this->uid, $cleanLocIds);
    return array_slice($rows, 0, 6);
  }


  /** رضا المستفيدين ضمن صلاحية التقارير وعزل القسم، أو تقييم الفني نفسه. */
  private function ratingStats(string $profile): ?array
  {
    try {
      $model = $this->loadModel('TicketSurvey');
      if (!$model) return null;
      if ($profile === 'technician' && !$this->can('ratings.view')) {
        $own = $model->statsForTechnician($this->uid);
        return $own['count'] > 0 ? [
          'avg' => $own['avg'], 'count' => $own['count'],
          'satisfaction' => $own['satisfaction'], 'low' => $own['low'], 'own' => true,
        ] : null;
      }
      if (!$this->can('ratings.view')) return null;
      $stats = $model->getAllWithStats(500);
      if ((int)($stats['total_submitted'] ?? 0) <= 0) return null;
      return [
        'avg' => (float)$stats['avg_rating'],
        'count' => (int)$stats['total_submitted'],
        'satisfaction' => (int)$stats['satisfaction_rate'],
        'low' => (int)($stats['low_count'] ?? 0),
      ];
    } catch (Throwable $e) {
      error_log('[DashboardController::ratingStats] ' . $e->getMessage());
      return null;
    }
  }

  public function index()
  {
    // أي خطأ غير متوقع بجمع بيانات اللوحة (جدول/عمود ناقص بالاستضافة
    // مثلاً) يعرض لوحة فارغة برسالة، بدل صفحة مقتطعة بعد الترويسة.
    try {
      $this->indexInner();
    } catch (Throwable $e) {
      error_log('[DashboardController::index] ' . get_class($e) . ': ' . $e->getMessage()
        . ' in ' . $e->getFile() . ':' . $e->getLine());
      $this->view('dashboard/index', [
        'kpis' => [], 'actions' => [], 'alerts' => [],
        'recent_tickets' => [], 'asset_chart_data' => [], 'side' => null,
        'show_tickets_list' => false,
        'subtitle_key' => 'dash_subtitle',
      ]);
    }
  }

  private function indexInner()
  {
    // لا مهمة مجدولة مضمونة: لوحة المتابعة فرصة محدودة لمعالجة
    // تذكيرات الحجوزات المستحقة وبريدها، دون تعطيل اللوحة عند الفشل.
    try {
      $bookingAlerts = $this->loadModel('BookingMaintenance');
      if ($bookingAlerts && method_exists($bookingAlerts, 'processDueReminders')) {
        $bookingAlerts->processDueReminders(50);
        $bookingAlerts->processDueEmails(5);
      }
    } catch (Throwable $e) {
      error_log('[DashboardController::booking reminders] ' . $e->getMessage());
    }
    $profile = $this->profile();
    $tickets = $this->ticketStats();
    $todayBookings = $this->todayBookings();
    $needRooms = in_array($profile, ['overview', 'classrooms', 'generic'], true);
    $needLabs = in_array($profile, ['overview', 'labs', 'generic'], true);
    $needAssets = in_array($profile, ['overview', 'store', 'my', 'generic', 'technician'], true);
    $needParts = in_array($profile, ['overview', 'store', 'generic'], true);
    $needTours = in_array($profile, ['overview', 'classrooms', 'labs', 'warehouses_offices', 'technician'], true);
    $needPlaces = in_array($profile, ['overview', 'warehouses_offices', 'generic'], true);

    $rooms = $needRooms ? $this->classroomStats() : null;
    $places = $needPlaces ? $this->placeStats() : null;
    $labs = $needLabs ? $this->labStats() : null;
    $assets = $needAssets ? $this->assetStats() : null;
    $parts = $needParts ? $this->partStats() : null;
    $tours = $needTours ? $this->tourStats($profile === 'technician') : null;
    $users = $profile === 'overview' ? $this->usersCount() : 0;
    $rating = $this->ratingStats($profile);
    $u = fn(string $page, array $params = []) => url($page, $params);
    $kpis = [];
    $alerts = [];
    $actions = [];
    if ($this->can('dashboard.my_day')) {
      $actions[] = $this->action('nav.my_day', 'bi-list-check', $u('dashboard/my-day'), true);
    }
    if ($this->hasDirectReports()) {
      $actions[] = $this->action('nav.my_team', 'bi-people', $u('dashboard/team'));
    }
    $ratingKpi = function () use (&$kpis, $rating, $u) {
      if ($rating !== null) {
        $kpis[] = $this->kpi('dash_kpi_satisfaction',
          number_format((float)$rating['avg'], 1) . ' / 5', 'bi-star-fill',
          $rating['low'] > 0 ? 'warning' : 'success',
          !empty($rating['own']) ? $u('tickets/index', ['assigned_to' => $this->uid]) : $u('surveys/index'),
          'dash_sub_satisfaction', [
            'percent' => $rating['satisfaction'], 'count' => $rating['count'],
          ]);
      }
    };

    // تنبيهات مشتركة (كلها بعدّادات مقيدة أصلاً، وتظهر بس إذا فيه شي)
    $overdueAlert = function (int $count, string $url) use (&$alerts) {
      if ($count > 0) {
        $alerts[] = $this->alert('danger', 'bi-alarm', 'dash_alert_overdue',
          ['count' => $count], $url);
      }
    };
    $tourAlerts = function (bool $due = true) use (&$alerts, $tours, $u) {
      if ($tours === null) {
        return;
      }
      if ($tours['in_progress'] > 0) {
        $alerts[] = $this->alert('warning', 'bi-clipboard2-check',
          'dash_alert_tours_in_progress', ['count' => $tours['in_progress']],
          $u('inspections/index', ['status' => 'in_progress']));
      } elseif ($due && ($tours['last_completed'] === ''
          || strtotime($tours['last_completed']) < strtotime('-30 days'))) {
        $alerts[] = $this->alert('warning', 'bi-clipboard2-check',
          'dash_alert_tour_due', [], $u('inspections/index'));
      }
    };

    // تنبيه المتابعة لكل ملف عنده بلاغات تخصه (مو تأخر SLA: هذا ركود بلا تحديث)
    if ($this->can('tickets.view') && $tickets['followup'] > 0
        && (!function_exists('ticketFollowupEnabled') || ticketFollowupEnabled())) {
      $alerts[] = $this->alert('warning', 'bi-hourglass-split', 'dash_alert_followup',
        ['count' => $tickets['followup'], 'days' => $tickets['followup_days']],
        $u('tickets/index', ['followup' => '1']));
    }

    if ($profile === 'overview') {
      if ($labs !== null) {
        $kpis[] = $this->kpi('dash_kpi_labs', $labs['labs'], 'bi-easel2', 'primary',
          $u('labs/index'), 'dash_sub_lab_devices', ['count' => $labs['devices']]);
      }
      if ($rooms !== null) {
        $kpis[] = $this->kpi('dash_kpi_classrooms', $rooms['rooms'], 'bi-door-open', 'success',
          $u('classrooms/index'), 'dash_sub_readiness', ['percent' => $rooms['readiness']]);
      }
      if ($places !== null) {
        $kpis[] = $this->kpi('dash_kpi_places', $places['places'], 'bi-box-seam', 'primary',
          $u('places/index'), 'dash_sub_places_counts',
          ['warehouses' => $places['warehouses'], 'offices' => $places['offices']]);
      }
      if ($assets !== null) {
        $kpis[] = $this->kpi('dash_total_assets', $assets['total'], 'bi-pc-display', 'primary',
          $u('assets/index'), 'dash_sub_in_custody', ['count' => $assets['assigned']]);
      }
      if ($this->can('tickets.view')) {
        $kpis[] = $this->kpi('dash_open_tickets', $tickets['open'], 'bi-ticket-perforated', 'danger',
          $u('tickets/index'), 'dash_sub_overdue', ['count' => $tickets['overdue']]);
      }
      $ratingKpi();
      if ($this->can('users.view')) {
        $kpis[] = $this->kpi('dash_registered_employees', $users, 'bi-people', 'success',
          $u('users/index'));
      }
      $overdueAlert($tickets['overdue'], $u('tickets/index', ['urgent' => 'overdue']));
      if ($tickets['unassigned'] > 0 && $this->can('tickets.assign')) {
        $alerts[] = $this->alert('warning', 'bi-person-exclamation', 'dash_alert_unassigned',
          ['count' => $tickets['unassigned']], $u('tickets/index', ['urgent' => 'unassigned']));
      }
      if ($rooms !== null && $rooms['attention'] > 0) {
        $alerts[] = $this->alert('warning', 'bi-door-open', 'dash_alert_rooms_attention',
          ['count' => $rooms['attention']], $u('classrooms/index', ['readiness' => 'attention']));
      }
      if ($labs !== null && $labs['old_devices'] > 0) {
        $alerts[] = $this->alert('warning', 'bi-hourglass-split', 'dash_alert_old_devices',
          ['count' => $labs['old_devices'], 'percent' => $labs['old_share']],
          $u('labs/index'));
      }
      if ($parts !== null && $parts['out'] > 0) {
        $alerts[] = $this->alert('danger', 'bi-tools', 'dash_alert_out_of_stock',
          ['count' => $parts['out']], $u('spareParts/index', ['status' => 'out']));
      }
      if ($parts !== null && $parts['low'] > 0) {
        $alerts[] = $this->alert('warning', 'bi-tools', 'dash_alert_low_stock',
          ['count' => $parts['low']], $u('spareParts/index', ['status' => 'low']));
      }
      $tourAlerts();
      if ($this->can('tickets.create')) {
        $actions[] = $this->action('dash_action_new_ticket', 'bi-plus-lg', $u('tickets/add'), true);
      }
      if ($this->can('classrooms.create')) {
        $actions[] = $this->action('classrooms_add', 'bi-door-open', $u('classrooms/index', ['add' => '1']));
      }
      if ($this->can('labs.create')) {
        $actions[] = $this->action('labs_add', 'bi-easel2', $u('labs/index', ['add' => '1']));
      }
      if ($this->can('labs.edit') || $this->can('classrooms.edit') || $this->can('warehouses_offices.edit')) {
        $actions[] = $this->action('dash_action_start_tour', 'bi-clipboard2-check', $u('inspections/index'));
      }
      if ($this->can('reports.create')) {
        $actions[] = $this->action('dash_action_official_report', 'bi-file-earmark-text', $u('reports/official_form'));
      }
      // بدائل عرض للأدوار اللي ما عندها إنشاء (مثل المدقق)
      if ($this->can('reports.view')) {
        $actions[] = $this->action('nav.reports', 'bi-bar-chart-line', $u('reports/index'));
      }
      if ($this->can('tickets.view')) {
        $actions[] = $this->action('nav.tickets', 'bi-ticket-perforated', $u('tickets/index'));
      }
      if ($this->can('labs.view')) {
        $actions[] = $this->action('dash_kpi_labs', 'bi-easel2', $u('labs/index'));
      }
      if ($this->can('classrooms.view')) {
        $actions[] = $this->action('dash_kpi_classrooms', 'bi-door-open', $u('classrooms/index'));
      }
      if ($this->can('warehouses_offices.view')) {
        $actions[] = $this->action('dash_kpi_places', 'bi-box-seam', $u('places/index'));
      }
    } elseif ($profile === 'warehouses_offices') {
      if ($places !== null) {
        $kpis[] = $this->kpi('dash_kpi_places', $places['places'], 'bi-box-seam', 'primary',
          $u('places/index'), 'dash_sub_places_counts',
          ['warehouses' => $places['warehouses'], 'offices' => $places['offices']]);
        $kpis[] = $this->kpi('dash_kpi_places_attention', $places['attention'], 'bi-tools',
          $places['attention'] > 0 ? 'danger' : 'success', $u('places/index'),
          'dash_sub_room_items', ['maintenance' => $places['maintenance'] + $places['damaged'],
            'missing' => $places['missing']]);
      }
      if ($this->can('tickets.view')) {
        $kpis[] = $this->kpi('dash_kpi_wo_tickets', $tickets['wo_open'],
          'bi-ticket-perforated', 'danger', $u('tickets/index', ['place_type' => 'warehouses_offices']),
          'dash_sub_overdue', ['count' => $tickets['overdue_wo']]);
      }
      $overdueAlert($tickets['overdue_wo'], $u('tickets/index', ['urgent' => 'overdue', 'place_type' => 'warehouses_offices']));
      if ($places !== null && $places['attention'] > 0) {
        $alerts[] = $this->alert('warning', 'bi-box-seam', 'dash_alert_places_attention',
          ['count' => $places['attention']], $u('places/index'));
      }
      $ratingKpi();
      $tourAlerts();
      if ($this->can('warehouses_offices.create')) {
        $actions[] = $this->action('places_add', 'bi-plus-lg', $u('places/index', ['add' => '1']), true);
      }
      if ($this->can('warehouses_offices.edit')) {
        $actions[] = $this->action('dash_action_start_tour', 'bi-clipboard2-check', $u('inspections/index'));
      }
      if ($this->can('tickets.view')) {
        $actions[] = $this->action('dash_action_wo_tickets', 'bi-ticket-perforated',
          $u('tickets/index', ['place_type' => 'warehouses_offices']));
      }
      if ($this->can('warehouses_offices.view')) {
        $actions[] = $this->action('places_qr_stickers', 'bi-qr-code', $u('places/qr_stickers'));
      }
      if ($this->can('reports.create')) {
        $actions[] = $this->action('dash_action_official_report', 'bi-file-earmark-text', $u('reports/official_form'));
      }
    } elseif ($profile === 'classrooms') {
      if ($rooms !== null) {
        $kpis[] = $this->kpi('dash_kpi_classrooms', $rooms['rooms'], 'bi-door-open', 'primary',
          $u('classrooms/index'), 'dash_sub_ready_rooms',
          ['ready' => $rooms['ready_rooms'], 'rooms' => $rooms['rooms']]);
        $kpis[] = $this->kpi('dash_kpi_readiness', $rooms['readiness'] . '%', 'bi-clipboard2-check',
          $rooms['readiness'] >= 90 ? 'success' : 'warning', $u('classrooms/index'));
        $kpis[] = $this->kpi('dash_kpi_rooms_attention', $rooms['attention'], 'bi-tools',
          $rooms['attention'] > 0 ? 'danger' : 'success',
          $u('classrooms/index', ['readiness' => 'attention']),
          'dash_sub_room_items', ['maintenance' => $rooms['maintenance'] + $rooms['damaged'],
            'missing' => $rooms['missing']]);
      }
      if ($this->can('tickets.view')) {
        $kpis[] = $this->kpi('dash_kpi_classroom_tickets', $tickets['classroom_open'],
          'bi-ticket-perforated', 'danger', $u('tickets/index', ['place_type' => 'classroom']),
          'dash_sub_qr_tickets', ['count' => $tickets['qr_open']]);
      }
      if ($tickets['qr_unassigned'] > 0) {
        $alerts[] = $this->alert('danger', 'bi-qr-code-scan', 'dash_alert_qr_unassigned',
          ['count' => $tickets['qr_unassigned']], $u('tickets/index', ['urgent' => 'unassigned', 'source' => 'qr']));
      }
      $overdueAlert($tickets['overdue_classroom'], $u('tickets/index', ['urgent' => 'overdue', 'place_type' => 'classroom']));
      if ($rooms !== null && $rooms['attention'] > 0) {
        $alerts[] = $this->alert('warning', 'bi-door-open', 'dash_alert_rooms_attention',
          ['count' => $rooms['attention']], $u('classrooms/index', ['readiness' => 'attention']));
      }
      $ratingKpi();
      $tourAlerts();
      if ($this->can('classrooms.create')) {
        $actions[] = $this->action('classrooms_add', 'bi-plus-lg', $u('classrooms/index', ['add' => '1']), true);
      }
      if ($this->can('classrooms.edit')) {
        $actions[] = $this->action('dash_action_start_tour', 'bi-clipboard2-check', $u('inspections/index'));
      }
      if ($this->can('tickets.view')) {
        $actions[] = $this->action('dash_action_classroom_tickets', 'bi-ticket-perforated',
          $u('tickets/index', ['place_type' => 'classroom']));
      }
      if ($this->can('classrooms.view')) {
        $actions[] = $this->action('classrooms_qr_stickers', 'bi-qr-code', $u('classrooms/qr_stickers'));
      }
      if ($this->can('reports.create')) {
        $actions[] = $this->action('dash_action_official_report', 'bi-file-earmark-text', $u('reports/official_form'));
      }
    } elseif ($profile === 'labs') {
      if ($labs !== null) {
        $kpis[] = $this->kpi('dash_kpi_labs', $labs['labs'], 'bi-easel2', 'primary',
          $u('labs/index'));
        $kpis[] = $this->kpi('dash_kpi_lab_devices', $labs['devices'], 'bi-pc-display', 'success',
          $u('labs/index'), 'dash_sub_monitors', ['count' => $labs['monitors']]);
        $kpis[] = $this->kpi('dash_kpi_old_devices', $labs['old_devices'], 'bi-hourglass-split',
          $labs['old_devices'] > 0 ? 'warning' : 'success', $u('labs/index'),
          'dash_sub_old_share', ['percent' => $labs['old_share']]);
      }
      if ($this->can('tickets.view')) {
        $kpis[] = $this->kpi('dash_kpi_lab_tickets', $tickets['lab_open'],
          'bi-ticket-perforated', 'danger', $u('tickets/index', ['place_type' => 'lab']),
          'dash_sub_overdue', ['count' => $tickets['overdue_lab']]);
      }
      $overdueAlert($tickets['overdue_lab'], $u('tickets/index', ['urgent' => 'overdue', 'place_type' => 'lab']));
      if ($labs !== null && $labs['old_devices'] > 0) {
        $alerts[] = $this->alert('warning', 'bi-hourglass-split', 'dash_alert_old_devices',
          ['count' => $labs['old_devices'], 'percent' => $labs['old_share']],
          $u('labs/index'));
      }
      $ratingKpi();
      $tourAlerts();
      if ($this->can('labs.create')) {
        $actions[] = $this->action('labs_add', 'bi-plus-lg', $u('labs/index', ['add' => '1']), true);
      }
      if ($this->can('labs.edit')) {
        $actions[] = $this->action('dash_action_start_tour', 'bi-clipboard2-check', $u('inspections/index'));
      }
      if ($this->can('tickets.view')) {
        $actions[] = $this->action('dash_action_lab_tickets', 'bi-ticket-perforated',
          $u('tickets/index', ['place_type' => 'lab']));
      }
      if ($this->can('device_types.view') && $this->can('assets.view')) {
        $actions[] = $this->action('roles_mod_device_types', 'bi-pc-display',
          $u('assets/index', ['view' => 'catalog']));
      }
      if ($this->can('reports.create')) {
        $actions[] = $this->action('dash_action_official_report', 'bi-file-earmark-text', $u('reports/official_form'));
      }
    } elseif ($profile === 'technician') {
      $kpis[] = $this->kpi('dash_kpi_my_tickets', $tickets['my_open'], 'bi-ticket-perforated',
        'primary', $u('tickets/index', ['assigned_to' => $this->uid]),
        'dash_sub_high_priority', ['count' => $tickets['high_open']]);
      $kpis[] = $this->kpi('dash_kpi_my_overdue', $tickets['my_overdue'], 'bi-alarm',
        $tickets['my_overdue'] > 0 ? 'danger' : 'success',
        $u('tickets/index', ['urgent' => 'overdue', 'assigned_to' => $this->uid]));
      $kpis[] = $this->kpi('dash_kpi_unassigned', $tickets['unassigned'], 'bi-person-exclamation',
        $tickets['unassigned'] > 0 ? 'warning' : 'success',
        $u('tickets/index', ['urgent' => 'unassigned']));
      if ($tours !== null) {
        $kpis[] = $this->kpi('dash_kpi_my_tours', $tours['my_in_progress'],
          'bi-clipboard2-check', 'primary', $u('inspections/index', ['status' => 'in_progress']));
      } elseif ($assets !== null) {
        $kpis[] = $this->kpi('dash_kpi_my_custody', $assets['mine'], 'bi-pc-display',
          'success', $u('assets/my'));
      }
      $ratingKpi();
      if ($tickets['my_overdue'] > 0) {
        $alerts[] = $this->alert('danger', 'bi-alarm', 'dash_alert_my_overdue',
          ['count' => $tickets['my_overdue']],
          $u('tickets/index', ['urgent' => 'overdue', 'assigned_to' => $this->uid]));
      }
      if ($tickets['qr_unassigned'] > 0) {
        $alerts[] = $this->alert('warning', 'bi-qr-code-scan', 'dash_alert_qr_unassigned',
          ['count' => $tickets['qr_unassigned']], $u('tickets/index', ['urgent' => 'unassigned', 'source' => 'qr']));
      }
      $tourAlerts(false);
      if ($this->can('tickets.create')) {
        $actions[] = $this->action('dash_action_new_ticket', 'bi-plus-lg', $u('tickets/add'), true);
      }
      $actions[] = $this->action('dash_action_my_tickets', 'bi-ticket-perforated',
        $u('tickets/index', ['assigned_to' => $this->uid]));
      if ($this->can('labs.edit') || $this->can('classrooms.edit')) {
        $actions[] = $this->action('dash_action_start_tour', 'bi-clipboard2-check', $u('inspections/index'));
      }
      if ($this->can('labs.view')) {
        $actions[] = $this->action('dash_kpi_labs', 'bi-easel2', $u('labs/index'));
      }
      if ($this->can('classrooms.view')) {
        $actions[] = $this->action('dash_kpi_classrooms', 'bi-door-open', $u('classrooms/index'));
      }
    } elseif ($profile === 'store') {
      if ($assets !== null) {
        $kpis[] = $this->kpi('dash_total_assets', $assets['total'], 'bi-pc-display', 'primary',
          $u('assets/index'));
        $kpis[] = $this->kpi('dash_kpi_in_custody', $assets['assigned'], 'bi-person-check',
          'success', $u('assets/index'),
          'dash_sub_not_in_custody', ['count' => max(0, $assets['total'] - $assets['assigned'])]);
      }
      if ($parts !== null) {
        $kpis[] = $this->kpi('dash_kpi_parts', $parts['total'], 'bi-tools', 'primary',
          $u('spareParts/index'));
        $kpis[] = $this->kpi('dash_kpi_low_stock', $parts['low'], 'bi-exclamation-triangle',
          $parts['low'] > 0 ? 'warning' : 'success',
          $u('spareParts/index', ['status' => 'low']),
          // النافدة منفصلة عن قرب تخلص، مو «منها»
          'dash_alert_out_of_stock', ['count' => $parts['out']]);
      }
      if ($parts !== null && $parts['out'] > 0) {
        $alerts[] = $this->alert('danger', 'bi-tools', 'dash_alert_out_of_stock',
          ['count' => $parts['out']], $u('spareParts/index', ['status' => 'out']));
      }
      if ($parts !== null && $parts['low'] > 0) {
        $alerts[] = $this->alert('warning', 'bi-tools', 'dash_alert_low_stock',
          ['count' => $parts['low']], $u('spareParts/index', ['status' => 'low']));
      }
      if ($this->can('assets.create')) {
        $actions[] = $this->action('dash_action_add_asset', 'bi-plus-lg', $u('assets/add'), true);
      }
      if ($this->can('spare_parts.create')) {
        $actions[] = $this->action('dash_action_add_part', 'bi-tools', $u('spare_parts/add'));
      }
      if ($this->can('assets.view')) {
        $actions[] = $this->action('nav.assets', 'bi-pc-display', $u('assets/index'));
        $actions[] = $this->action('dash_action_my_custody', 'bi-person-check', $u('assets/my'));
      }
      if ($this->can('spare_parts.view')) {
        $actions[] = $this->action('nav.spare_parts', 'bi-tools', $u('spareParts/index'));
      }
    } elseif ($profile === 'lecturer') {
      $kpis[] = $this->kpi('dash_kpi_my_open_tickets', $tickets['my_open'] + $this->myCreatedOpen($tickets),
        'bi-ticket-perforated', 'primary', $u('tickets/index'));
      $kpis[] = $this->kpi('dash_bookings_today', is_array($todayBookings) ? count($todayBookings) : 0,
        'bi-calendar-week', 'success', $u('bookings/index', ['mine' => '1']));
      $kpis[] = $this->kpi('dash_kpi_my_closed_tickets', $tickets['my_closed'],
        'bi-check2-circle', 'success', $u('tickets/index'));
      $overdueAlert($tickets['overdue'], $u('tickets/index', ['urgent' => 'overdue']));
      if ($this->can('labs.view') || $this->can('classrooms.view')) {
        $actions[] = $this->action('dash_action_book', 'bi-calendar-plus', $u('bookings/index', ['new' => '1']), true);
        $actions[] = $this->action('dash_action_my_bookings', 'bi-calendar-week', $u('bookings/index', ['mine' => '1']));
      }
      if ($this->can('tickets.create')) {
        $actions[] = $this->action('dash_action_new_ticket', 'bi-plus-lg', $u('tickets/add'));
      }
      $actions[] = $this->action('dash_action_my_tickets', 'bi-ticket-perforated', $u('tickets/index'));
    } elseif ($profile === 'my') {
      $kpis[] = $this->kpi('dash_kpi_my_open_tickets', $tickets['my_open'] + $this->myCreatedOpen($tickets),
        'bi-ticket-perforated', 'primary', $u('tickets/index'));
      if ($assets !== null) {
        $kpis[] = $this->kpi('dash_kpi_my_custody', $assets['mine'], 'bi-pc-display',
          'success', $u('assets/my'));
      }
      $kpis[] = $this->kpi('dash_kpi_my_closed_tickets', $tickets['my_closed'],
        'bi-check2-circle', 'success', $u('tickets/index'));
      $overdueAlert($tickets['overdue'], $u('tickets/index', ['urgent' => 'overdue']));
      if ($this->can('tickets.create')) {
        $actions[] = $this->action('dash_action_new_ticket', 'bi-plus-lg', $u('tickets/add'), true);
      }
      $actions[] = $this->action('dash_action_my_tickets', 'bi-ticket-perforated', $u('tickets/index'));
      if ($this->can('assets.view')) {
        $actions[] = $this->action('dash_action_my_custody', 'bi-pc-display', $u('assets/my'));
      }
    } else { // generic: بطاقات على قد الصلاحيات الموجودة
      if ($assets !== null) {
        $kpis[] = $this->kpi('dash_total_assets', $assets['total'], 'bi-pc-display', 'primary',
          $u('assets/index'), 'dash_sub_in_custody', ['count' => $assets['assigned']]);
      }
      if ($labs !== null) {
        $kpis[] = $this->kpi('dash_kpi_labs', $labs['labs'], 'bi-easel2', 'primary',
          $u('labs/index'), 'dash_sub_lab_devices', ['count' => $labs['devices']]);
      }
      if ($rooms !== null) {
        $kpis[] = $this->kpi('dash_kpi_classrooms', $rooms['rooms'], 'bi-door-open', 'success',
          $u('classrooms/index'), 'dash_sub_readiness', ['percent' => $rooms['readiness']]);
      }
      if ($places !== null) {
        $kpis[] = $this->kpi('dash_kpi_places', $places['places'], 'bi-box-seam', 'primary',
          $u('places/index'), 'dash_sub_places_counts',
          ['warehouses' => $places['warehouses'], 'offices' => $places['offices']]);
      }
      if ($parts !== null) {
        $kpis[] = $this->kpi('dash_kpi_low_stock', $parts['low'], 'bi-exclamation-triangle',
          $parts['low'] > 0 ? 'warning' : 'success',
          $u('spareParts/index', ['status' => 'low']),
          'dash_alert_out_of_stock', ['count' => $parts['out']]);
      }
      if ($parts !== null && $parts['out'] > 0) {
        $alerts[] = $this->alert('danger', 'bi-tools', 'dash_alert_out_of_stock',
          ['count' => $parts['out']], $u('spareParts/index', ['status' => 'out']));
      }
      if ($parts !== null && $parts['low'] > 0) {
        $alerts[] = $this->alert('warning', 'bi-tools', 'dash_alert_low_stock',
          ['count' => $parts['low']], $u('spareParts/index', ['status' => 'low']));
      }
      if ($this->can('assets.view')) {
        $actions[] = $this->action('nav.assets', 'bi-pc-display', $u('assets/index'));
        $actions[] = $this->action('dash_action_my_custody', 'bi-person-check', $u('assets/my'));
      }
      if ($this->can('labs.view')) {
        $actions[] = $this->action('dash_kpi_labs', 'bi-easel2', $u('labs/index'));
      }
      if ($this->can('classrooms.view')) {
        $actions[] = $this->action('dash_kpi_classrooms', 'bi-door-open', $u('classrooms/index'));
      }
      if ($this->can('warehouses_offices.view')) {
        $actions[] = $this->action('dash_kpi_places', 'bi-box-seam', $u('places/index'));
      }
      if ($this->can('spare_parts.view')) {
        $actions[] = $this->action('nav.spare_parts', 'bi-tools', $u('spareParts/index'));
      }
      if ($this->can('reports.view')) {
        $actions[] = $this->action('nav.reports', 'bi-bar-chart-line', $u('reports/index'));
      }
    }

    // تنبيهات: الأخطر أولاً، وحد أقصى 4 عشان ما تزحم الصفحة
    $levelRank = ['danger' => 0, 'warning' => 1, 'info' => 2];
    usort($alerts, fn($a, $b) => ($levelRank[$a['level']] ?? 9) <=> ($levelRank[$b['level']] ?? 9));
    $alerts = array_slice($alerts, 0, 4);

    // إجراءات: بدون تكرار رابط، وحد أقصى 5
    $seenUrls = [];
    $actions = array_values(array_filter($actions, function ($action) use (&$seenUrls) {
      if (isset($seenUrls[$action['url']])) {
        return false;
      }
      $seenUrls[$action['url']] = true;
      return true;
    }));
    $actions = array_slice($actions, 0, 5);
    $kpis = array_slice($kpis, 0, 6);

    // قائمة التذاكر أسفل الصفحة حسب الملف
    $listTitle = 'dash_recent_tickets';
    $listTickets = [];
    if ($this->can('tickets.view')) {
      $open = array_values(array_filter($tickets['all'], fn($t) => !empty($t->dash_open)));
      if ($profile === 'technician') {
        $listTitle = 'dash_list_my_tasks';
        $listTickets = array_values(array_filter($open, fn($t) => !empty($t->dash_mine)));
        // المتأخرة أولاً ثم الأحدث
        usort($listTickets, function ($a, $b) {
          $byOverdue = (!empty($b->dash_overdue) ? 1 : 0) <=> (!empty($a->dash_overdue) ? 1 : 0);
          return $byOverdue !== 0 ? $byOverdue
            : strcmp((string)($b->created_at ?? ''), (string)($a->created_at ?? ''));
        });
      } elseif ($profile === 'classrooms') {
        $listTitle = 'dash_list_classroom_tickets';
        $listTickets = $open;
      } elseif ($profile === 'warehouses_offices') {
        $listTitle = 'dash_list_wo_tickets';
        $listTickets = $open;
      } elseif ($profile === 'labs') {
        $listTitle = 'dash_list_lab_tickets';
        $listTickets = $open;
      } elseif ($profile === 'my' || $profile === 'lecturer') {
        $listTitle = 'dash_list_my_tickets';
        $listTickets = $tickets['all'];
      } else {
        $listTickets = $tickets['all'];
      }
      $listTickets = array_slice($listTickets, 0, 5);
    }

    // البطاقة الجانبية: رسم الأصول أو ملخص الجولات أو عهدتي
    $side = null;
    if (in_array($profile, ['overview', 'store', 'generic'], true)
        && $assets !== null && $assets['total'] > 0) {
      $side = ['type' => 'chart'];
    } elseif (in_array($profile, ['classrooms', 'labs', 'warehouses_offices', 'technician'], true)
        && $tours !== null) {
      $side = ['type' => 'tours', 'tours' => $tours];
    } elseif ($profile === 'my' && $assets !== null) {
      $side = ['type' => 'custody', 'assets' => $assets['my_assets']];
    }

    $data = [
      'title' => function_exists('t') ? t('nav.dashboard') : 'لوحة التحكم',
      'profile' => $profile,
      'subtitle_key' => 'dash_subtitle_' . $profile,
      'kpis' => $kpis,
      'actions' => $actions,
      'alerts' => $alerts,
      'list_title_key' => $listTitle,
      'recent_tickets' => $listTickets,
      'show_tickets_list' => $this->can('tickets.view'),
      'side' => $side,
      'asset_chart_data' => $assets['types'] ?? [],
      // مفاتيح قديمة للتوافق مع أي عرض آخر
      'assets_count' => $assets['total'] ?? 0,
      'tickets_count' => $tickets['open'],
      'users_count' => $users,
      'low_stock' => $parts['low'] ?? 0,
      'can_view_assets' => $this->can('assets.view'),
      'can_view_tickets' => $this->can('tickets.view'),
      'can_view_parts' => $this->can('spare_parts.view'),
      'can_view_users' => $this->can('users.view'),
      'recent_activity' => $this->recentActivity(),
      'today_bookings' => $todayBookings,
    ];

    $this->view('dashboard/index', $data);
  }

  /** بلاغاتي المفتوحة اللي أنشأتها أو طُلبت لي (للموظف المستفيد) */
  private function myCreatedOpen(array $tickets): int
  {
    $count = 0;
    foreach ($tickets['all'] as $ticket) {
      if (empty($ticket->dash_open) || !empty($ticket->dash_mine)) {
        continue;
      }
      if ((int)($ticket->created_by ?? 0) === $this->uid
          || (int)($ticket->requested_for_user_id ?? 0) === $this->uid) {
        $count++;
      }
    }
    return $count;
  }

  public function add_announcement()
  {
    if (function_exists('requireCan')) {
      requireCan('settings.edit', 'dashboard/index');
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('dashboard/index'));
      return;
    }
    if (function_exists('verify_csrf')) {
      verify_csrf(url('dashboard/index'));
    }
    redirect(url('dashboard/index'));
  }
}
