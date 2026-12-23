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
      if (in_array($priority, ['critical', 'high', 'حرجة', 'عاجلة', 'عالية'], true)) {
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
    if (!$this->can('labs.view') && !$this->can('classrooms.view')
        && !$this->can('warehouses_offices.view')) {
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
      $inScope = $this->campusInScope((string)($tour->campus ?? ''))
        || (int)($tour->supervisor_id ?? 0) === $this->uid;
      $labVisible = $this->can('labs.view') && in_array($type, ['lab', 'both'], true);
      $roomVisible = $this->can('classrooms.view')
        && in_array($type, ['classroom', 'both'], true) && $inScope;
      $placeVisible = $this->can('warehouses_offices.view')
        && $type === 'warehouses_offices' && $inScope;
      if (!$labVisible && !$roomVisible && !$placeVisible) {
        continue;
      }
      $mine = (int)($tour->supervisor_id ?? 0) === $this->uid;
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


  /**
   * حجوزات اليوم لبطاقة اللوحة: صلاحية عرض النوع + عزل القسم +
   * نطاق المواقع (أماكن مرئية بنفس منطق صفحة الحجوزات).
   * null = ما عنده عرض معامل ولا قاعات، فلا بطاقة.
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
    // الأماكن المرئية داخل النطاق، بنفس قوائم صفحتي المعامل والقاعات
    $visible = ['lab' => null, 'classroom' => null, 'office' => null]; // المستودع ما ينحجز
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
      error_log('[DashboardController::todayBookings scope] ' . $e->getMessage());
      return null;
    }
    $out = [];
    $lecturer = function_exists('isLecturer') && isLecturer();
    $uid = (int)($_SESSION['user_id'] ?? 0);
    $canViewAny = $this->can('labs.view') || $this->can('classrooms.view')
      || $this->can('warehouses_offices.view');
    foreach ((array)$rows as $booking) {
      $type = (string)($booking->place_type ?? '');
      $isMine = $uid > 0
        && ((int)($booking->created_by ?? 0) === $uid
            || (int)($booking->booked_by_user_id ?? 0) === $uid);
      // طلب مكتب قديم لصاحبه يظهر اليوم مثل قائمة الطلبات، حتى
      // لو ما عنده عرض مكاتب أو عرض أي نوع أصلاً
      if ($type === 'office' && $isMine) {
        $out[] = $booking;
        continue;
      }
      if (!$canViewAny) {
        continue;
      }
      // المحاضر يشوف حجوزاته اليوم بس
      if ($lecturer && !$isMine) {
        continue;
      }
      if ($this->section === 'classrooms' && $type !== 'classroom') {
        continue;
      }
      if ($this->section === 'labs' && $type !== 'lab') {
        continue;
      }
      if ($this->section === 'warehouses_offices' && $type !== 'office') {
        continue;
      }
      if (!isset($visible[$type][(int)($booking->place_id ?? 0)])) {
        continue;
      }
      $out[] = $booking;
    }
    if (!$canViewAny && $out === []) {
      return null;
    }
    return array_slice($out, 0, 5);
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
    $u = fn(string $page, array $params = []) => url($page, $params);
    $kpis = [];
    $alerts = [];
    $actions = [];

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
      $actions[] = $this->action('dash_action_book', 'bi-calendar-plus', $u('bookings/index', ['new' => '1']), true);
      if ($this->can('tickets.create')) {
        $actions[] = $this->action('dash_action_new_ticket', 'bi-plus-lg', $u('tickets/add'));
      }
      $actions[] = $this->action('dash_action_my_bookings', 'bi-calendar-week', $u('bookings/index', ['mine' => '1']));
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
    $kpis = array_slice($kpis, 0, 5);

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
