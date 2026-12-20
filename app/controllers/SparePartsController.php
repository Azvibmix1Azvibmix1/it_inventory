<?php
// app/controllers/SparePartsController.php

if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
  require_once APPROOT . '/models/ActionLog.php';
}

class SparePartsController extends Controller
{
  private $spareModel;
  private $locationModel;
  private $locationRowsCache = null;
  private $linkedPlacesCache = null;
  private $warehouseOfficeOptionsCache = null;
  private $buildingScopePlaceIdsCache = null;

  public function __construct()
  {
    if (function_exists('requireCan')) {
      requireCan('spare_parts.view', 'dashboard/index');
    } elseif (function_exists('requirePermission')) {
      requirePermission('spare_parts.view', 'dashboard/index');
    } elseif (function_exists('requireLogin')) {
      requireLogin();
    }

    $this->spareModel    = new SparePart();
    $this->locationModel = $this->model('Location');
  }

  /** كل عقد المواقع مرة واحدة بالطلب، لبناء المسار وفحص النوع. */
  private function allLocationRows(): array
  {
    if ($this->locationRowsCache !== null) {
      return $this->locationRowsCache;
    }
    try {
      $rows = method_exists($this->locationModel, 'getAll')
        ? ($this->locationModel->getAll() ?: []) : [];
    } catch (Throwable $e) {
      $rows = [];
    }
    $this->locationRowsCache = is_array($rows) ? $rows : [];
    return $this->locationRowsCache;
  }

  private function locationRowById(int $locId)
  {
    foreach ($this->allLocationRows() as $row) {
      if ((int)($row->id ?? 0) === $locId) {
        return $row;
      }
    }
    return null;
  }

  /**
   * الأماكن المرتبطة بعقدة موقع: [location_id => مكان].
   * لو العقدة مشتركة بالغلط، أول مكان هو صاحبها مثل مزامنة الأماكن،
   * ونوعه هو الحاسم؛ كذا عقدة قاعة ما تمر كمستودع لمجرد اسم نوعها.
   */
  private function linkedPlacesByLocation(): array
  {
    if ($this->linkedPlacesCache !== null) {
      return $this->linkedPlacesCache;
    }
    $out = [];
    try {
      if (class_exists('Classroom')) {
        $roomModel = new Classroom();
        $places = method_exists($roomModel, 'getAllPlacesForImport')
          ? ($roomModel->getAllPlacesForImport() ?: []) : [];
        foreach ((array)$places as $place) {
          $locId = (int)($place->location_id ?? 0);
          if ($locId > 0 && !isset($out[$locId])) {
            $out[$locId] = $place;
          }
        }
      }
    } catch (Throwable $e) {
      $out = [];
    }
    $this->linkedPlacesCache = $out;
    return $out;
  }

  private function localizedLocationName($row): string
  {
    if (!$row) {
      return '';
    }
    $isAr = !function_exists('currentLang') || currentLang() === 'ar';
    $name = trim((string)($isAr
      ? ($row->name_ar ?? ($row->name_en ?? ($row->name ?? '')))
      : ($row->name_en ?? ($row->name_ar ?? ($row->name ?? '')))));
    return $name;
  }

  /**
   * مسار الموقع الكامل: مقر ← مبنى ← مكان.
   * بيانات المكان المرتبط تكمل المقر/المبنى لو عقدة الموقع قديمة
   * أو أباؤها ناقصين، واسم المكان يننظف من بادئة مبناه حتى ما يتكرر.
   */
  private function locationPathParts(int $locId): array
  {
    $row = $this->locationRowById($locId);
    if (!$row) {
      return [];
    }
    $byId = [];
    foreach ($this->allLocationRows() as $loc) {
      $byId[(int)($loc->id ?? 0)] = $loc;
    }

    $ancestors = [];
    $seen = [$locId => true];
    $parentId = (int)($row->parent_id ?? 0);
    while ($parentId > 0 && isset($byId[$parentId]) && !isset($seen[$parentId])) {
      $seen[$parentId] = true;
      array_unshift($ancestors, $this->localizedLocationName($byId[$parentId]));
      $parentId = (int)($byId[$parentId]->parent_id ?? 0);
    }
    $ancestors = array_values(array_filter(array_map('trim', $ancestors), fn($v) => $v !== ''));

    $place = $this->linkedPlacesByLocation()[$locId] ?? null;
    $campus = trim((string)($place->campus ?? ''));
    $building = trim((string)($place->building ?? ''));
    $placeName = trim((string)($place->name ?? ''));
    if ($place && class_exists('Classroom')
        && method_exists('Classroom', 'normalizeIdentity')) {
      [$building, $placeName] = Classroom::normalizeIdentity($building, $placeName);
    }
    if ($placeName === '') {
      $placeName = $this->localizedLocationName($row);
      if ($building !== '' && class_exists('Location')
          && method_exists('Location', 'parseBuildingPrefix')) {
        [$parsedBuilding, $parsedName] = Location::parseBuildingPrefix($placeName);
        if ($parsedBuilding !== '' && $parsedName !== ''
            && Location::buildingKey($parsedBuilding) === Location::buildingKey($building)) {
          $placeName = $parsedName;
        }
      }
    }
    if ($placeName === '') {
      $placeName = t('parts_location_fallback', ['id' => $locId]);
    }

    // عقدة مكان بلا أباء: المقر والمبنى من سجل المكان نفسه.
    if ($ancestors === []) {
      $ancestors = array_values(array_filter([$campus, $building], fn($v) => $v !== ''));
    } elseif (count($ancestors) === 1 && $building !== ''
        && !in_array($building, $ancestors, true)) {
      // أب واحد بس (المقر غالباً) والمبنى معروف من سجل المكان.
      $ancestors[] = $building;
    }

    $parts = [];
    foreach (array_merge($ancestors, [$placeName]) as $part) {
      $part = trim((string)$part);
      if ($part !== '' && end($parts) !== $part) {
        $parts[] = $part;
      }
    }
    return $parts;
  }

  /** نوع مكان التخزين الصالح لقطعة غيار، أو '' لو مو مستودع/مكتب. */
  private function warehouseOfficeType(int $locId): string
  {
    if ($locId <= 0) {
      return '';
    }
    $place = $this->linkedPlacesByLocation()[$locId] ?? null;
    if ($place) {
      $type = mb_strtolower(trim((string)($place->place_type ?? '')));
      return in_array($type, ['warehouse', 'office'], true) ? $type : '';
    }
    $row = $this->locationRowById($locId);
    $nodeType = mb_strtolower(trim((string)($row->type ?? '')));
    if ($nodeType === 'warehouse') return 'warehouse';
    if ($nodeType === 'office') return 'office';
    return '';
  }

  private function isWarehouseOfficeLocation(?int $locId): bool
  {
    return $locId !== null && $locId > 0
      && $this->warehouseOfficeType($locId) !== '';
  }

  /**
   * كل خيارات المستودعات والمكاتب (قبل نطاق المستخدم):
   * عقد W/O + أماكن مرتبطة، بدون تكرار، مجمعة مقر/مبنى
   * واسمها الكامل مقر ← مبنى ← نوع + مكان.
   */
  private function warehouseOfficeOptions(): array
  {
    if ($this->warehouseOfficeOptionsCache !== null) {
      return $this->warehouseOfficeOptionsCache;
    }
    $options = [];
    foreach ($this->allLocationRows() as $row) {
      $locId = (int)($row->id ?? 0);
      $type = $this->warehouseOfficeType($locId);
      if ($locId <= 0 || $type === '') {
        continue;
      }
      $path = $this->locationPathParts($locId);
      $placeName = (string)(end($path) ?: t('parts_location_fallback', ['id' => $locId]));
      $typeLabel = function_exists('t') ? t('places_type_' . $type) : $type;
      $labelParts = $path;
      $labelParts[count($labelParts) - 1] = $typeLabel . ' ' . $placeName;
      $groupParts = array_slice($path, 0, -1);
      $option = clone $row;
      $option->picker_type = $type;
      $option->picker_group = $groupParts !== []
        ? implode(' — ', $groupParts) : t('parts_location_group_other');
      $option->picker_label = implode(' ← ', $labelParts);
      $option->picker_legacy = false;
      $option->picker_disabled = false;
      $options[$locId] = $option;
    }

    // مساران متطابقان تماماً (عقد مكررة) يميزهما المعرف بدل اختيار أعمى.
    $labelCounts = [];
    foreach ($options as $option) {
      $labelCounts[$option->picker_label] = ($labelCounts[$option->picker_label] ?? 0) + 1;
    }
    foreach ($options as $locId => $option) {
      if (($labelCounts[$option->picker_label] ?? 0) > 1) {
        $option->picker_label .= ' (#' . $locId . ')';
      }
    }

    $options = array_values($options);
    usort($options, function ($a, $b) {
      $cmp = strnatcasecmp((string)$a->picker_group, (string)$b->picker_group);
      if ($cmp !== 0) return $cmp;
      $cmp = strcmp((string)$a->picker_type, (string)$b->picker_type);
      return $cmp !== 0 ? $cmp
        : strnatcasecmp((string)$a->picker_label, (string)$b->picker_label);
    });
    $this->warehouseOfficeOptionsCache = $options;
    return $options;
  }

  /** خيار موقع قديم غير مستودع/مكتب، معلّم بوضوح. */
  private function legacyLocationOption(int $locId, bool $disabled = false)
  {
    $row = $this->locationRowById($locId);
    if (!$row || $this->isWarehouseOfficeLocation($locId)) {
      return null;
    }
    $path = $this->locationPathParts($locId);
    $option = clone $row;
    $option->picker_type = 'legacy';
    $option->picker_group = t('parts_location_legacy_group');
    $option->picker_label = implode(' ← ', $path)
      . ' — ' . t('parts_location_legacy_suffix');
    $option->picker_legacy = true;
    $option->picker_disabled = $disabled;
    return $option;
  }

  private function resolveLocationName(?int $locId): ?string
  {
    if (!$locId || $locId <= 0) {
      return null;
    }
    foreach ($this->warehouseOfficeOptions() as $option) {
      if ((int)$option->id === $locId) {
        return (string)$option->picker_label;
      }
    }
    $legacy = $this->legacyLocationOption($locId);
    if ($legacy) {
      return (string)$legacy->picker_label;
    }
    $path = $this->locationPathParts($locId);
    return $path !== [] ? implode(' ← ', $path) : "#{$locId}";
  }

  /**
   * خيارات منتقي موقع القطعة: مستودعات ومكاتب ضمن النطاق بس.
   * $legacyLocationId موقع القطعة الحالي القديم يبقى ظاهراً معلّماً
   * ليقدر يبقيه أو يمسحه، و$attemptedInvalidId محاولة مرفوضة تظهر
   * معطلة للتوضيح ولا يمكن اختيارها من جديد.
   */
  private function getScopedLocations(?int $legacyLocationId = null, ?int $attemptedInvalidId = null): array
  {
    $options = array_values(array_filter(
      $this->warehouseOfficeOptions(),
      fn($loc) => $this->locationInScope((int)$loc->id)
    ));

    $extraIds = [];
    if ($legacyLocationId !== null && $legacyLocationId > 0) {
      $extraIds[$legacyLocationId] = false;
    }
    if ($attemptedInvalidId !== null && $attemptedInvalidId > 0
        && !isset($extraIds[$attemptedInvalidId])) {
      $extraIds[$attemptedInvalidId] = true;
    }
    foreach ($extraIds as $locId => $disabled) {
      if (!$this->locationInScope($locId)) {
        continue;
      }
      $legacy = $this->legacyLocationOption($locId, $disabled);
      if ($legacy) {
        array_unshift($options, $legacy);
      }
    }
    return $options;
  }

  /**
   * نطاق مواقع القطع مثل القائمة: كل المواقع/«عهدتي فقط» بلا تقييد،
   * ومواقع محددة تقصر على مواقعها + القطع بلا موقع (تظهر بالقائمة).
   * مستودع/مكتب داخل مبنى هو جذر النطاق يدخل حتى لو عقدته ليست
   * فرعاً مباشراً لعقدة المبنى بالشجرة القديمة.
   */
  private function locationInScope(?int $locId): bool
  {
    if (!$locId || $locId <= 0) {
      return true;
    }
    $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
    if (!is_array($allowedLocs) || $allowedLocs === []) {
      return true;
    }
    $allowed = array_map('intval', $allowedLocs);
    if (in_array($locId, $allowed, true)) {
      return true;
    }
    if ($this->buildingScopePlaceIdsCache === null) {
      $this->buildingScopePlaceIdsCache = [];
      try {
        if (class_exists('Classroom')) {
          $roomModel = new Classroom();
          if (method_exists($roomModel, 'classroomLocationIdsForBuildingScope')) {
            $this->buildingScopePlaceIdsCache = array_map(
              'intval',
              $roomModel->classroomLocationIdsForBuildingScope(
                $allowed, ['warehouse', 'office']
              ) ?: []
            );
          }
        }
      } catch (Throwable $e) {
        $this->buildingScopePlaceIdsCache = [];
      }
    }
    return in_array($locId, $this->buildingScopePlaceIdsCache, true);
  }

  /**
   * تحقق خادم لموقع قطعة جديد/منقول: فاضي أو مستودع/مكتب ضمن النطاق.
   * موقع القطعة الحالي نفسه مستثنى بالتعديل/الحركة حتى لو قديم،
   * لكن تغييره لأي موقع قديم ثاني مرفوض.
   */
  private function spareLocationAllowed(?int $locId, ?int $existingLocationId = null): bool
  {
    if (!$locId || $locId <= 0) {
      return true;
    }
    if ($existingLocationId !== null && $existingLocationId > 0
        && $locId === $existingLocationId) {
      return $this->locationInScope($locId);
    }
    return $this->isWarehouseOfficeLocation($locId)
      && $this->locationInScope($locId);
  }

  private function partInScope($part): bool
  {
    return $part && $this->locationInScope((int)($part->location_id ?? 0) ?: null);
  }

  private function denyOutOfScope(string $back = ''): void
  {
    if ($back === '') {
      $back = url('spareparts/index');
    }
    flash('part_message', t('msg_part_not_found'), 'alert alert-danger');
    redirect($back);
    exit;
  }

  /**
   * نوع القطعة مستنتج من الاسم والوصف ورقمها للقطع القديمة
   * اللي ما عندها تصنيف محفوظ للحين.
   */
  private function inferCategoryKey($part): string
  {
    $hay = mb_strtolower(trim(
      (string)($part->name ?? '') . ' ' .
      (string)($part->description ?? '') . ' ' .
      (string)($part->part_number ?? '')
    ));
    $map = [
      'memory'      => ['ram', 'ddr', 'sodimm', 'ذاكرة', 'رام'],
      'network'     => ['كرت شبكة', 'switch', 'router', 'ethernet', 'wifi', 'wi-fi', 'network', 'شبكة', 'سويتش', 'راوتر'],
      'accessories' => ['لوحة مفاتيح', 'mouse', 'keyboard', 'headset', 'webcam', 'فأرة', 'ماوس', 'كيبورد', 'سماعة', 'كاميرا'],
      'internal'    => ['كرت شاشة', 'cpu', 'processor', 'motherboard', 'gpu', 'معالج', 'لوحة أم', 'مروحة'],
      'storage'     => ['ssd', 'hdd', 'nvme', 'm.2', 'sata', 'hard disk', 'تخزين', 'هارد', 'قرص'],
      'power'       => ['psu', 'power supply', 'adapter', 'charger', 'battery', 'مزود طاقة', 'شاحن', 'بطارية', 'طاقة'],
      'screen'      => ['monitor', 'screen', 'display', 'lcd', 'شاشة'],
      'cables'      => ['cable', 'hdmi', 'كابل', 'سلك', 'وصلة'],
      'consumable'  => ['toner', 'ink', 'حبر', 'تونر', 'ورق'],
    ];
    foreach ($map as $key => $words) {
      foreach ($words as $word) {
        if ($word !== '' && mb_strpos($hay, $word) !== false) {
          return $key;
        }
      }
    }
    return 'other';
  }

  /** التصنيف المحفوظ لو صالح، وإلا المستنتج من الاسم (قطع قديمة) */
  private function resolveCategoryKey($part): string
  {
    $stored = class_exists('SparePart')
      ? SparePart::normalizeCategory($part->category ?? '') : '';
    return $stored !== '' ? $stored : $this->inferCategoryKey($part);
  }

  /** يجهز تصنيف القطعة ومواصفاتها وملخصها للعرض والبحث */
  private function enrichPartSpecs($part): void
  {
    $part->category_key = $this->resolveCategoryKey($part);
    $part->specs_array = class_exists('SparePart')
      ? SparePart::decodeSpecs($part->specs ?? null) : [];
    $part->specs_summary = class_exists('SparePart')
      ? SparePart::specSummary($part->category_key, $part->specs_array) : '';
  }

  /**
   * تصنيف ومواصفات من النموذج: اختيار المستخدم يفوز، ولو ما اختار
   * نستنتج من الاسم. المواصفات تننظف على حقول التصنيف بس.
   */
  private function categorySpecsFromPost(string $name, string $partNumber, string $description): array
  {
    $category = class_exists('SparePart')
      ? SparePart::normalizeCategory($_POST['category'] ?? '') : '';
    if ($category === '') {
      $category = $this->inferCategoryKey((object)[
        'name' => $name, 'part_number' => $partNumber, 'description' => $description,
      ]);
    }
    // حقول التصنيف الحالي المرسلة بس، مع بقاء الفاضي منها: الفاضي
    // يعني المستخدم مسح القيمة عمداً، واللي ما انرسل (تصنيف سابق)
    // يبقى محفوظ عند الدمج بالموديل بدل ما ينمسح بتغيير التصنيف.
    $specs = [];
    $rawSpecs = is_array($_POST['specs'] ?? null) ? $_POST['specs'] : [];
    $fields = class_exists('SparePart')
      ? array_keys(SparePart::SPEC_FIELDS[$category] ?? []) : [];
    foreach ($fields as $field) {
      if (array_key_exists($field, $rawSpecs)) {
        $specs[$field] = is_scalar($rawSpecs[$field])
          ? trim((string)$rawSpecs[$field]) : '';
      }
    }
    // مواصفات تصنيف سابق حفظها النموذج قبل تبديل الحقول
    $preserved = [];
    $rawPreserved = $_POST['specs_preserved'] ?? '';
    if (is_string($rawPreserved) && strlen($rawPreserved) <= 4000
        && class_exists('SparePart')) {
      $preserved = SparePart::knownSpecs($rawPreserved);
    }
    return [$category, $specs, $preserved];
  }

  /**
   * كمية من النموذج: عدد صحيح صفر أو أكثر بس (أرقام عربية تنقبل).
   * يرجع [القيمة كعدد أو null لو مو صالحة, النص الخام للعرض].
   */
  private function quantityFromPost(string $key, bool $emptyAsZero = false): array
  {
    $raw = $_POST[$key] ?? '';
    $raw = is_scalar($raw) ? trim((string)$raw) : '';
    $normalized = strtr($raw, [
      '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
      '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
    ]);
    if ($normalized === '' && $emptyAsZero) {
      return [0, $raw];
    }
    if (preg_match('/^\d{1,10}$/', $normalized) !== 1
        || (int)$normalized > 2000000000) {
      return [null, $raw];
    }
    return [(int)$normalized, $raw];
  }

  private function buildPartsData(bool $allRows = false): array
  {
    // اجلب كل القطع
    $allParts = method_exists($this->spareModel, 'getParts')
      ? $this->spareModel->getParts()
      : (method_exists($this->spareModel, 'getAll') ? $this->spareModel->getAll() : []);

    if (!is_array($allParts)) {
      $allParts = [];
    }

    // تقييد القطع بنطاق المواقع المحدد للدور إن وجد
    $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
    if (is_array($allowedLocs) && !empty($allowedLocs)) {
      $cleanAllowed = array_map('intval', $allowedLocs);
      $allParts = array_values(array_filter($allParts, function ($p) use ($cleanAllowed) {
        $pLoc = (int)($p->location_id ?? 0);
        return $pLoc === 0 || in_array($pLoc, $cleanAllowed, true);
      }));
    }

    // إثراء كل قطعة بنوعها وآخر حركة وصرفها الشهري
    $movementStats = method_exists($this->spareModel, 'getMovementStats')
      ? $this->spareModel->getMovementStats() : [];
    foreach ($allParts as $part) {
      $pid = (int)($part->id ?? 0);
      $this->enrichPartSpecs($part);
      $part->location_label = $this->resolveLocationName((int)($part->location_id ?? 0) ?: null);
      $part->location_is_legacy = (int)($part->location_id ?? 0) > 0
        && !$this->isWarehouseOfficeLocation((int)$part->location_id);
      $part->last_movement_at = (string)($movementStats[$pid]['last_movement_at'] ?? '');
      $part->last_delta       = $movementStats[$pid]['last_delta'] ?? null;
      $part->monthly_out      = (int)($movementStats[$pid]['monthly_out'] ?? 0);
      $part->updated_ts = 0;
      foreach ([$part->updated_at ?? '', $part->last_movement_at, $part->created_at ?? ''] as $candidate) {
        $candidateTs = is_numeric($candidate) ? (int)$candidate : strtotime((string)$candidate);
        if ($candidateTs && $candidateTs > $part->updated_ts) {
          $part->updated_ts = $candidateTs;
        }
      }
      $part->compat_spec_ids = [];
    }

    // إحصائيات وتنبيهات على كل قطع النطاق، مو على نتيجة الفلتر ولا الصفحة
    $stats = ['total' => count($allParts), 'low' => 0, 'out' => 0];
    $alertParts = [];
    foreach ($allParts as $part) {
      // التعريف الموحّد: قرب تخلص = 0 < qty <= min، وخلصت لحالها
      $bucket = SparePart::stockBucket($part->quantity ?? 0, $part->min_quantity ?? 0);
      if ($bucket === 'out') {
        $stats['out']++;
        $alertParts[] = $part;
      } elseif ($bucket === 'low') {
        $stats['low']++;
        $alertParts[] = $part;
      }
    }
    usort($alertParts, function ($a, $b) {
      $qa = (int)($a->quantity ?? 0); $ma = max(1, (int)($a->min_quantity ?? 0));
      $qb = (int)($b->quantity ?? 0); $mb = max(1, (int)($b->min_quantity ?? 0));
      $sa = $qa <= 0 ? 0 : 1; $sb = $qb <= 0 ? 0 : 1;
      if ($sa !== $sb) return $sa <=> $sb;
      return ($qa / $ma) <=> ($qb / $mb);
    });
    $alertCount = count($alertParts);
    $alertParts = array_slice($alertParts, 0, 5);

    // توافق أنواع الأجهزة: أسماء الأنواع بصلاحية أنواع الأجهزة،
    // والعدّ والنتائج على قطع نطاق المستخدم بس.
    $canCompatFilter = !function_exists('can') || can('device_types.view');
    $compatOptionsById = [];
    if ($canCompatFilter && method_exists($this->spareModel, 'getCompatLinksForFilter')) {
      $partsById = [];
      foreach ($allParts as $part) {
        $partsById[(int)($part->id ?? 0)] = $part;
      }
      foreach ($this->spareModel->getCompatLinksForFilter() as $link) {
        $partId = (int)($link->part_id ?? 0);
        $specId = (int)($link->spec_id ?? 0);
        if ($specId <= 0 || !isset($partsById[$partId])) {
          continue;
        }
        $partsById[$partId]->compat_spec_ids[] = $specId;
        if (!isset($compatOptionsById[$specId])) {
          $labelParts = array_values(array_filter(array_map(
            fn($v) => trim((string)$v),
            [$link->spec_name ?? '', $link->spec_brand ?? '', $link->spec_type ?? '']
          ), fn($v) => $v !== ''));
          $compatOptionsById[$specId] = [
            'id' => $specId,
            'label' => $labelParts !== [] ? implode(' — ', array_unique($labelParts)) : ('#' . $specId),
            'count' => 0,
          ];
        }
        $compatOptionsById[$specId]['count']++;
      }
    }
    $compatOptions = array_values($compatOptionsById);
    usort($compatOptions, fn($a, $b) => strnatcasecmp((string)$a['label'], (string)$b['label']));

    // عدّادات خيارات الفلاتر على كل قطع النطاق، قبل تطبيق الفلاتر
    $categoryCounts = [];
    $locationCounts = [];
    $statusCounts = ['ok' => 0, 'low' => 0, 'out' => 0, 'attention' => 0];
    foreach ($allParts as $part) {
      $cat = (string)($part->category_key ?? 'other');
      $categoryCounts[$cat] = ($categoryCounts[$cat] ?? 0) + 1;
      $loc = (int)($part->location_id ?? 0);
      if ($loc > 0) {
        $locationCounts[$loc] = ($locationCounts[$loc] ?? 0) + 1;
      }
      $bucket = SparePart::stockBucket($part->quantity ?? 0, $part->min_quantity ?? 0);
      if (isset($statusCounts[$bucket])) {
        $statusCounts[$bucket]++;
      }
      if ($bucket !== 'ok') {
        $statusCounts['attention']++;
      }
    }

    // فلاتر GET
    $q          = trim((string)($_GET['q'] ?? ''));
    $locationId = (int)($_GET['location_id'] ?? 0);   // 0 = الكل
    $status     = trim((string)($_GET['status'] ?? '')); // '', 'ok', 'low', 'out', 'attention'
    if (!in_array($status, ['', 'ok', 'low', 'out', 'attention'], true)) {
      $status = '';
    }
    $category = class_exists('SparePart')
      ? SparePart::normalizeCategory($_GET['category'] ?? '') : '';
    $parseQtyBound = static function (string $key): ?int {
      $raw = $_GET[$key] ?? '';
      $raw = is_scalar($raw) ? trim((string)$raw) : '';
      $raw = strtr($raw, [
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
        '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
      ]);
      return preg_match('/^\d{1,10}$/', $raw) === 1 ? (int)$raw : null;
    };
    $qtyMin = $parseQtyBound('qty_min');
    $qtyMax = $parseQtyBound('qty_max');
    if ($qtyMin !== null && $qtyMax !== null && $qtyMin > $qtyMax) {
      [$qtyMin, $qtyMax] = [$qtyMax, $qtyMin];
    }
    $belowMin = (string)($_GET['below_min'] ?? '') === '1';
    $parseDateBound = static function (string $key): string {
      $raw = trim((string)($_GET[$key] ?? ''));
      $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
      return $dt && $dt->format('Y-m-d') === $raw ? $raw : '';
    };
    $updatedFrom = $parseDateBound('updated_from');
    $updatedTo = $parseDateBound('updated_to');
    if ($updatedFrom !== '' && $updatedTo !== '' && $updatedFrom > $updatedTo) {
      [$updatedFrom, $updatedTo] = [$updatedTo, $updatedFrom];
    }
    $compatSpecId = $canCompatFilter ? (int)($_GET['compat_spec_id'] ?? 0) : 0;
    if ($compatSpecId > 0 && !isset($compatOptionsById[$compatSpecId])) {
      // نوع ما له قطع بالنطاق/انحذف: يبقى ظاهراً كفلتر نشط بصفر
      // حتى يقدر المستخدم يشوفه ويمسحه، بدون كشف اسم غير مصرح.
      $compatOptions[] = ['id' => $compatSpecId, 'label' => '#' . $compatSpecId, 'count' => 0];
    }

    // فلترة
    $parts = array_values(array_filter($allParts, function ($p) use ($q, $locationId, $status, $category, $qtyMin, $qtyMax, $belowMin, $updatedFrom, $updatedTo, $compatSpecId) {
      $name = mb_strtolower((string)($p->name ?? ''));
      $pn   = mb_strtolower((string)($p->part_number ?? ''));
      $desc = mb_strtolower((string)($p->description ?? ''));
      $specText = mb_strtolower(trim(
        (string)($p->specs_summary ?? '') . ' ' .
        (string)($p->category_key ?? '') . ' ' .
        t('parts_cat_' . (string)($p->category_key ?? 'other'))
      ));
      $qty  = (int)($p->quantity ?? 0);
      $min  = (int)($p->min_quantity ?? 0);
      $loc  = (int)($p->location_id ?? 0);

      // بحث بالاسم أو PN
      if ($q !== '') {
        $qq = mb_strtolower($q);
        if (mb_strpos($name, $qq) === false && mb_strpos($pn, $qq) === false && mb_strpos($desc, $qq) === false && mb_strpos($specText, $qq) === false) {
          return false;
        }
      }

      // فلتر الموقع
      if ($locationId > 0 && $loc !== $locationId) {
        return false;
      }

      if ($category !== '' && (string)($p->category_key ?? 'other') !== $category) {
        return false;
      }
      if ($qtyMin !== null && $qty < $qtyMin) {
        return false;
      }
      if ($qtyMax !== null && $qty > $qtyMax) {
        return false;
      }
      if ($belowMin && !($min > 0 && $qty < $min)) {
        return false;
      }
      $updatedTs = (int)($p->updated_ts ?? 0);
      if ($updatedFrom !== '' && ($updatedTs <= 0 || $updatedTs < strtotime($updatedFrom . ' 00:00:00'))) {
        return false;
      }
      if ($updatedTo !== '' && ($updatedTs <= 0 || $updatedTs > strtotime($updatedTo . ' 23:59:59'))) {
        return false;
      }
      if ($compatSpecId > 0 && !in_array($compatSpecId, (array)($p->compat_spec_ids ?? []), true)) {
        return false;
      }

      // فلتر الحالة بنفس سلة التعريف الموحّد
      $bucket = SparePart::stockBucket($qty, $min);
      if ($status === 'attention') {
        if ($bucket === 'ok') return false;
      } elseif ($status === 'out') {
        if ($bucket !== 'out') return false;
      } elseif ($status === 'low') {
        if ($bucket !== 'low') return false;
      } elseif ($status === 'ok') {
        if ($bucket !== 'ok') return false;
      }

      return true;
    }));

    // إحصائيات على النتائج بعد الفلترة
    $totalParts = count($parts);
    $outOfStock = 0;
    $lowStock   = 0;

    foreach ($parts as $part) {
      $bucket = SparePart::stockBucket($part->quantity ?? 0, $part->min_quantity ?? 0);
      if ($bucket === 'out') {
        $outOfStock++;
      } elseif ($bucket === 'low') {
        $lowStock++;
      }
    }

    // منتقي الفلتر: مستودعات ومكاتب بس، ورابط قديم بموقع غيرها
    // يظهر معلّماً ومختاراً حتى يقدر المستخدم يمسح الفلتر بوعي.
    $locations = $this->getScopedLocations($locationId > 0 ? $locationId : null);
    foreach ($locations as $locOption) {
      $locOption->picker_count = (int)($locationCounts[(int)($locOption->id ?? 0)] ?? 0);
    }
    $sort      = trim((string)($_GET['sort'] ?? 'name')); // name, code, category, qty, min, location, status, updated
    $dir       = strtolower(trim((string)($_GET['dir'] ?? 'asc'))) === 'desc' ? 'desc' : 'asc';

    usort($parts, function ($a, $b) use ($sort, $dir) {
      $cmp = 0;

      if ($sort === 'code') {
        $cmp = strnatcasecmp((string)($a->part_number ?? ''), (string)($b->part_number ?? ''));
      } elseif ($sort === 'category') {
        $cmp = strcmp(
          t('parts_cat_' . (string)($a->category_key ?? 'other')),
          t('parts_cat_' . (string)($b->category_key ?? 'other'))
        );
      } elseif ($sort === 'qty') {
        $cmp = ((int)($a->quantity ?? 0)) <=> ((int)($b->quantity ?? 0));
      } elseif ($sort === 'min') {
        $cmp = ((int)($a->min_quantity ?? 0)) <=> ((int)($b->min_quantity ?? 0));
      } elseif ($sort === 'location') {
        $cmp = strcmp((string)($a->location_label ?? ''), (string)($b->location_label ?? ''));
        if ($cmp === 0) {
          $cmp = ((int)($a->location_id ?? 0)) <=> ((int)($b->location_id ?? 0));
        }
      } elseif ($sort === 'updated') {
        $cmp = ((int)($a->updated_ts ?? 0)) <=> ((int)($b->updated_ts ?? 0));
      } elseif ($sort === 'status') {
        $qa = (int)($a->quantity ?? 0);
        $ma = (int)($a->min_quantity ?? 0);
        $qb = (int)($b->quantity ?? 0);
        $mb = (int)($b->min_quantity ?? 0);
        $sa = ($qa <= 0) ? 0 : (($qa <= $ma) ? 1 : 2);
        $sb = ($qb <= 0) ? 0 : (($qb <= $mb) ? 1 : 2);
        $cmp = $sa <=> $sb;
      } else { // name
        $cmp = strcmp(mb_strtolower((string)($a->name ?? '')), mb_strtolower((string)($b->name ?? '')));
      }

      return $dir === 'desc' ? -$cmp : $cmp;
    });

    // ====== PAGINATION ======
    $perPage = $allRows ? max(1, count($parts)) : 10;
    $pageNum = $allRows ? 1 : (int)($_GET['p'] ?? 1);
    if ($pageNum < 1) {
      $pageNum = 1;
    }

    $totalRows  = count($parts);
    $totalPages = (int)ceil($totalRows / $perPage);
    if ($totalPages < 1) {
      $totalPages = 1;
    }
    if ($pageNum > $totalPages) {
      $pageNum = $totalPages;
    }

    $offset    = ($pageNum - 1) * $perPage;
    $partsPage = array_slice($parts, $offset, $perPage);
    $parts     = $partsPage;

    $pagination = [
      'page'        => $pageNum,
      'per_page'    => $perPage,
      'total_rows'  => $totalRows,
      'total_pages' => $totalPages,
    ];

    $data = [
      'parts'        => $parts,
      'total_parts'  => $totalParts,
      'out_of_stock' => $outOfStock,
      'low_stock'    => $lowStock,
      'stats'        => $stats,
      'alerts'       => $alertParts,
      'alert_count'  => $alertCount,
      'pagination'   => $pagination,
      'filters'      => [
        'q'              => $q,
        'category'       => $category,
        'location_id'    => $locationId,
        'status'         => $status,
        'qty_min'        => $qtyMin,
        'qty_max'        => $qtyMax,
        'below_min'      => $belowMin ? 1 : 0,
        'updated_from'   => $updatedFrom,
        'updated_to'     => $updatedTo,
        'compat_spec_id' => $compatSpecId,
        'sort'           => $sort,
        'dir'            => $dir,
      ],
      'filter_counts' => [
        'total'      => count($allParts),
        'categories' => $categoryCounts,
        'statuses'   => $statusCounts,
      ],
      'compat_options' => $compatOptions,
      'can_compat_filter' => $canCompatFilter,
      'locations'    => $locations,
    ];

    return $data;
  }

  public function index()
  {
    $this->view('spare_parts/index', $this->buildPartsData(false));
  }

  public function printList()
  {
    // كشف جماعي بنفس صفوف التصدير: صلاحية التصدير، مو العرض بس
    if (function_exists('requireCan')) {
      requireCan('reports.export', 'spareparts/index');
    } elseif (function_exists('requirePermission')) {
      requirePermission('reports.export', 'spareparts/index');
    }
    $data = $this->buildPartsData(true);
    $data['print_mode'] = true;
    $this->view('spare_parts/index', $data);
  }

  public function exportExcel()
  {
    if (function_exists('requireCan')) {
      requireCan('reports.export', 'spareparts/index');
    } elseif (function_exists('requirePermission')) {
      requirePermission('reports.export', 'spareparts/index');
    }

    // كل الصفوف المطابقة للفلاتر الحالية وضمن نطاق مواقع المستخدم
    $data  = $this->buildPartsData(true);
    $parts = $data['parts'] ?? [];

    $rows = [[
      t('parts_name'), t('parts_export_pn'), t('parts_category'),
      t('parts_export_specs'), t('parts_qty'), t('parts_min_level'),
      t('parts_location'), t('parts_status'),
    ]];
    foreach ($parts as $part) {
      $qty = (int)($part->quantity ?? 0);
      $min = (int)($part->min_quantity ?? 0);
      $status = $qty <= 0
        ? t('parts_status_out_label')
        : ($qty <= $min ? t('parts_status_low_label') : t('parts_status_ok'));
      // التصدير بالمسار الكامل، والقديم معلّم؛ عنوان العمود وترتيبه ثابتان
      // حتى يبقى الملف مفهوماً ومتوافقاً مع أي استيراد/مطابقة خارجية.
      $locName = (string)($this->resolveLocationName((int)($part->location_id ?? 0) ?: null) ?? '');
      $rows[] = [
        (string)($part->name ?? ''),
        (string)($part->part_number ?? ''),
        t('parts_cat_' . (string)($part->category_key ?? 'other')),
        (string)($part->specs_summary ?? ''),
        $qty,
        $min,
        $locName,
        $status,
      ];
    }

    $sheets = [[
      'name'   => t('parts_title'),
      'rows'   => $rows,
      'widths' => [28, 18, 16, 30, 12, 14, 28, 14],
    ]];
    $rtl  = !function_exists('currentLang') || currentLang() === 'ar';
    $xlsx = ExcelExport::build($sheets, $rtl);

    if (class_exists('ActionLog')) {
      try {
        ActionLog::record([
          'module'      => 'spare_parts',
          'action_type' => 'export',
          'item_id'     => 0,
          'item_name'   => t('parts_title'),
          'location_id' => !empty($data['filters']['location_id']) ? (int)$data['filters']['location_id'] : null,
          'note'        => t('parts_export_log', [
            'format' => $xlsx !== null ? 'XLSX' : 'CSV',
            'count'  => count($parts),
          ]),
        ]);
      } catch (Throwable $e) {
      }
    }

    ExcelExport::send($xlsx, $sheets, 'spare_parts_' . date('Y-m-d'), $rows);
  }

  public function show($id = null)
  {
    $id = (int)($id ?? ($_GET['id'] ?? 0));
    $part = $id > 0 && method_exists($this->spareModel, 'getPartById')
      ? $this->spareModel->getPartById($id) : null;
    if (!$this->partInScope($part)) {
      $this->denyOutOfScope();
    }

    $tab = trim((string)($_GET['tab'] ?? 'overview'));
    if (!in_array($tab, ['overview', 'movements', 'consumption', 'links'], true)) {
      $tab = 'overview';
    }

    $movements = [];
    try {
      $movements = method_exists($this->spareModel, 'getMovementsByPart')
        ? ($this->spareModel->getMovementsByPart($id, 200) ?: []) : [];
    } catch (Throwable $e) {
      $movements = [];
    }

    $lastInAt = '';
    $lastOutAt = '';
    foreach ($movements as $m) {
      $delta = (int)($m->delta ?? 0);
      if ($delta > 0 && $lastInAt === '') {
        $lastInAt = (string)($m->created_at ?? '');
      }
      if ($delta < 0 && $lastOutAt === '') {
        $lastOutAt = (string)($m->created_at ?? '');
      }
      if ($lastInAt !== '' && $lastOutAt !== '') {
        break;
      }
    }

    $stats = method_exists($this->spareModel, 'getMovementStats')
      ? $this->spareModel->getMovementStats() : [];
    $this->enrichPartSpecs($part);
    $part->location_name    = $this->resolveLocationName((int)($part->location_id ?? 0) ?: null);
    $part->location_is_legacy = (int)($part->location_id ?? 0) > 0
      && !$this->isWarehouseOfficeLocation((int)$part->location_id);
    $part->monthly_out      = (int)($stats[$id]['monthly_out'] ?? 0);
    $part->last_movement_at = (string)($stats[$id]['last_movement_at'] ?? '');
    $part->last_delta       = $stats[$id]['last_delta'] ?? null;

    // آخر ٦ شهور كاملة التسلسل حتى لو ما فيها حركة
    $monthlyRaw = method_exists($this->spareModel, 'getMonthlyConsumption')
      ? $this->spareModel->getMonthlyConsumption($id, 6) : [];
    $monthly = [];
    for ($i = 5; $i >= 0; $i--) {
      $ym = date('Y-m', strtotime('first day of this month -' . $i . ' months'));
      $monthly[] = [
        'ym'  => $ym,
        'in'  => (int)($monthlyRaw[$ym]['in'] ?? 0),
        'out' => (int)($monthlyRaw[$ym]['out'] ?? 0),
      ];
    }

    // الارتباطات: أنواع الأجهزة المتوافقة المؤكدة + اقتراحات للتأكيد.
    // أسماء الأنواع وأعدادها ما تطلع إلا بصلاحية أنواع الأجهزة،
    // وتفصيل الأعداد مقيد بصلاحية كل قسم وبنطاق مواقع المستخدم
    // (نفس نطاق العدّ بالموديل)، وpartial يعني العدد مو إجمالي الكل.
    // النطاق ينحسب بتبويب الارتباطات بس (باقي التبويبات ما تعرضه)
    $compatScope = ($tab === 'links' && method_exists($this->spareModel, 'compatCountScope'))
      ? $this->spareModel->compatCountScope()
      : ['can_labs' => true, 'can_classrooms' => true, 'can_places' => true, 'can_assets' => true, 'partial' => false];
    $compat = [
      'can_types'      => !function_exists('can') || can('device_types.view'),
      'can_labs'       => !empty($compatScope['can_labs']),
      'can_classrooms' => !empty($compatScope['can_classrooms']),
      'can_places'     => !empty($compatScope['can_places']),
      'can_assets'     => !empty($compatScope['can_assets']),
      'partial'        => !empty($compatScope['partial']),
      'linked'         => [],
      'suggestions'    => [],
      'options'        => [],
    ];
    if ($tab === 'links' && $compat['can_types']
        && method_exists($this->spareModel, 'getCompatForPart')) {
      try {
        $compat['linked'] = $this->spareModel->getCompatForPart($id);
        $linkedIds = array_map(fn($r) => (int)($r->spec_id ?? 0), $compat['linked']);
        $allSpecs = method_exists($this->spareModel, 'getDeviceSpecsForCompat')
          ? $this->spareModel->getDeviceSpecsForCompat() : [];
        $compat['options'] = array_values(array_filter(
          $allSpecs,
          fn($sp) => !in_array((int)($sp->spec_id ?? 0), $linkedIds, true)
        ));
        if (class_exists('SparePart') && method_exists('SparePart', 'suggestCompatSpecs')) {
          $compat['suggestions'] = SparePart::suggestCompatSpecs(
            $part, (string)($part->category_key ?? 'other'), $allSpecs, $linkedIds
          );
        }
      } catch (Throwable $e) {
        error_log('[SparePartsController::show compat] ' . $e->getMessage());
      }
    }

    $this->view('spare_parts/show', [
      'part'        => $part,
      'tab'         => $tab,
      'movements'   => $movements,
      'monthly'     => $monthly,
      'last_in_at'  => $lastInAt,
      'last_out_at' => $lastOutAt,
      'compat'      => $compat,
    ]);
  }

  public function add()
  {
    if (function_exists('requireCan')) {
      requireCan('spare_parts.create', 'spareparts/index');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      if (function_exists('verify_csrf')) {
        verify_csrf(url('spareparts/index'));
      }

      [$quantity, $quantityRaw] = $this->quantityFromPost('quantity');
      [$minQuantity, $minRaw] = $this->quantityFromPost('min_quantity', true);
      $data = [
        'name'         => trim((string)($_POST['name'] ?? '')),
        'part_number'  => trim((string)($_POST['part_number'] ?? '')),
        'quantity'     => $quantity ?? $quantityRaw,
        'min_quantity' => $minQuantity ?? $minRaw,
        'location_id'  => !empty($_POST['location_id']) ? (int)$_POST['location_id'] : null,
        'description'  => trim((string)($_POST['description'] ?? '')),
        'locations'    => [],
        'name_err'     => '',
        'location_err' => '',
        'qty_err'      => ($quantity === null || $minQuantity === null)
          ? t('parts_qty_invalid') : '',
      ];
      [$data['category'], $data['specs'], $data['preserved_specs']] = $this->categorySpecsFromPost(
        $data['name'], $data['part_number'], $data['description']
      );

      if (empty($data['name'])) {
        $data['name_err'] = t('msg_part_name_required');
      }
      if (!$this->spareLocationAllowed($data['location_id'])) {
        // برا النطاق ما نكشف وجوده؛ داخل النطاق بس مو مستودع/مكتب
        // نرجع النموذج برسالة واضحة وخيار معطّل معلّم.
        if ($data['location_id'] && !$this->locationInScope($data['location_id'])) {
          $this->denyOutOfScope();
        }
        $data['location_err'] = t('parts_location_invalid_warehouse_office');
      }
      $data['locations'] = $this->getScopedLocations(
        null,
        $data['location_err'] !== '' ? $data['location_id'] : null
      );

      if (empty($data['name_err']) && empty($data['qty_err'])
          && empty($data['location_err'])) {
        if ($this->spareModel->add($data)) {
          if (class_exists('ActionLog')) {
            $initQty   = (int)$data['quantity'];
            $itemTitle = $data['name'] . ($data['part_number'] !== '' ? ' (' . $data['part_number'] . ')' : '');
            ActionLog::record([
              'module'        => 'spare_parts',
              'action_type'   => 'create',
              'item_name'     => $itemTitle,
              'location_id'   => $data['location_id'],
              'location_name' => $this->resolveLocationName($data['location_id']),
              'qty_before'    => 0,
              'qty_change'    => $initQty,
              'qty_after'     => $initQty,
              'note'          => $data['description'] !== '' ? $data['description'] : 'انضافت قطعة غيار جديدة للمخزون',
            ]);
          }

          flash('part_message', t('msg_part_added'));
          redirect(url('SpareParts/index'));
          return;
        }
        die('صار خطأ بقاعدة البيانات');
      }

      $this->view('spare_parts/add', $data);
      return;
    }

    // GET: تعبئة من صفحة مستودع/مكتب بس؛ رابط موقع قديم ما يختار شيئاً.
    $prefillLoc = (int)($_GET['location_id'] ?? 0);
    if (!$this->spareLocationAllowed($prefillLoc > 0 ? $prefillLoc : null)) {
      $prefillLoc = 0;
    }
    $locations = $this->getScopedLocations();

    $data = [
      'name'         => '',
      'part_number'  => '',
      'quantity'     => 1,
      'min_quantity' => 5,
      'location_id'  => $prefillLoc > 0 ? $prefillLoc : '',
      'description'  => '',
      'category'     => '',
      'specs'        => [],
      'locations'    => $locations,
      'name_err'     => '',
      'location_err' => '',
    ];

    $this->view('spare_parts/add', $data);
  }

  public function edit($id = null)
  {
    if (function_exists('requireCan')) {
      requireCan('spare_parts.edit', 'spareparts/index');
    }

    $id = $id ?? ($_GET['id'] ?? null);
    $id = (int)$id;

    if ($id <= 0) {
      flash('part_message', t('msg_part_invalid_id'), 'alert alert-danger');
      redirect(url('SpareParts/index'));
      return;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      if (function_exists('verify_csrf')) {
        verify_csrf(url('spareparts/index'));
      }

      // نجيب بيانات القطعة القديمة قبل التعديل عشان نحسب فرق الكمية بدقة
      $oldPart = method_exists($this->spareModel, 'getPartById')
        ? $this->spareModel->getPartById($id)
        : null;
      if (!$this->partInScope($oldPart)) {
        $this->denyOutOfScope();
      }
      $oldQty = (int)($oldPart->quantity ?? 0);
      $oldLocationId = (int)($oldPart->location_id ?? 0) ?: null;

      [$quantity, $quantityRaw] = $this->quantityFromPost('quantity');
      [$minQuantity, $minRaw] = $this->quantityFromPost('min_quantity', true);
      $data = [
        'id'           => $id,
        'name'         => trim((string)($_POST['name'] ?? '')),
        'part_number'  => trim((string)($_POST['part_number'] ?? '')),
        'quantity'     => $quantity ?? $quantityRaw,
        'min_quantity' => $minQuantity ?? $minRaw,
        'location_id'  => !empty($_POST['location_id']) ? (int)$_POST['location_id'] : null,
        'description'  => trim((string)($_POST['description'] ?? '')),
        'locations'    => [],
        'name_err'     => '',
        'location_err' => '',
        'legacy_location' => $oldLocationId !== null
          && !$this->isWarehouseOfficeLocation($oldLocationId),
        'qty_err'      => ($quantity === null || $minQuantity === null)
          ? t('parts_qty_invalid') : '',
      ];
      [$data['category'], $data['specs'], $data['preserved_specs']] = $this->categorySpecsFromPost(
        $data['name'], $data['part_number'], $data['description']
      );

      // إبقاء موقعها الحالي القديم أو مسحه مسموح؛ أي موقع جديد
      // لازم مستودع/مكتب ضمن النطاق.
      if (!$this->spareLocationAllowed($data['location_id'], $oldLocationId)) {
        if ($data['location_id'] && !$this->locationInScope($data['location_id'])) {
          $this->denyOutOfScope();
        }
        $data['location_err'] = t('parts_location_invalid_warehouse_office');
      }
      $data['locations'] = $this->getScopedLocations(
        $oldLocationId,
        $data['location_err'] !== '' ? $data['location_id'] : null
      );
      if (empty($data['name']) || !empty($data['qty_err'])
          || !empty($data['location_err'])) {
        if (empty($data['name'])) {
          $data['name_err'] = t('msg_part_name_required');
        }
        $this->view('spare_parts/edit', $data);
        return;
      }

      if ($this->spareModel->update($data)) {
        $newQty    = (int)$data['quantity'];
        $diff      = $newQty - $oldQty;
        $createdBy = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

        // لو تغيّرت الكمية نسجلها في حركات القطعة + صفحة الإجراءات
        if ($diff !== 0 && method_exists($this->spareModel, 'addMovement')) {
          $this->spareModel->addMovement($id, $data['location_id'], $diff, 'تعدّلت الكمية من صفحة التعديل', $createdBy);
        }

        if (class_exists('ActionLog')) {
          $itemTitle = $data['name'] . ($data['part_number'] !== '' ? ' (' . $data['part_number'] . ')' : '');
          ActionLog::record([
            'module'        => 'spare_parts',
            'action_type'   => $diff > 0 ? 'restock' : ($diff < 0 ? 'dispense' : 'update'),
            'item_id'       => $id,
            'item_name'     => $itemTitle,
            'location_id'   => $data['location_id'],
            'location_name' => $this->resolveLocationName($data['location_id']),
            'qty_before'    => $diff !== 0 ? $oldQty : null,
            'qty_change'    => $diff !== 0 ? $diff : null,
            'qty_after'     => $diff !== 0 ? $newQty : null,
            'note'          => $diff !== 0 ? 'تعدّلت كمية القطعة من صفحة التعديل' : 'تعدّلت بيانات القطعة',
          ]);
        }

        flash('part_message', t('msg_part_updated'));
        redirect(url('SpareParts/index'));
        return;
      }

      die('صار خطأ بقاعدة البيانات');
    }

    // GET
    $part = method_exists($this->spareModel, 'getPartById')
      ? $this->spareModel->getPartById($id)
      : null;

    if (!$this->partInScope($part)) {
      flash('part_message', t('msg_part_not_found'), 'alert alert-danger');
      redirect(url('SpareParts/index'));
      return;
    }

    // قطعة قديمة بلا تصنيف محفوظ: نخمنه من الاسم ونعبّيه بالنموذج،
    // والحفظ يثبته. المواصفات المحفوظة تنعرض بحقول تصنيفها.
    $storedCategory = class_exists('SparePart')
      ? SparePart::normalizeCategory($part->category ?? '') : '';
    $data = [
      'id'               => $part->id,
      'name'             => $part->name,
      'part_number'      => $part->part_number,
      'quantity'         => $part->quantity,
      'min_quantity'     => $part->min_quantity,
      'location_id'      => $part->location_id,
      'description'      => $part->description,
      'category'         => $storedCategory !== '' ? $storedCategory : $this->inferCategoryKey($part),
      'category_guessed' => $storedCategory === '',
      'specs'            => class_exists('SparePart')
        ? SparePart::decodeSpecs($part->specs ?? null) : [],
      'locations'        => $this->getScopedLocations((int)($part->location_id ?? 0) ?: null),
      'legacy_location'  => (int)($part->location_id ?? 0) > 0
        && !$this->isWarehouseOfficeLocation((int)$part->location_id),
      'name_err'         => '',
      'location_err'     => '',
    ];

    $this->view('spare_parts/edit', $data);
  }

  public function delete($id = null)
  {
    if (function_exists('requireCan')) {
      requireCan('spare_parts.delete', 'spareparts/index');
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('spareparts/index'));
      return;
    }

    if (function_exists('verify_csrf')) {
      verify_csrf(url('spareparts/index'));
    }

    $returnTo = trim((string)($_POST['return_to'] ?? ''));

    $id = $id ?? ($_POST['id'] ?? ($_GET['id'] ?? null));
    $id = (int)$id;

    if ($id <= 0) {
      flash('part_message', t('msg_invalid_id'), 'alert alert-danger');
      redirect($returnTo ?: url('spareparts/index'));
      return;
    }

    $part = method_exists($this->spareModel, 'getPartById')
      ? $this->spareModel->getPartById($id)
      : null;

    if (!$this->partInScope($part)) {
      $this->denyOutOfScope($returnTo ?: url('spareparts/index'));
    }
    if ($this->spareModel->delete($id)) {
      if ($part && class_exists('ActionLog')) {
        $pLocId = !empty($part->location_id) ? (int)$part->location_id : null;
        $pQty   = (int)($part->quantity ?? 0);
        ActionLog::record([
          'module'        => 'spare_parts',
          'action_type'   => 'delete',
          'item_id'       => $id,
          'item_name'     => (string)($part->name ?? "قطعة #{$id}"),
          'location_id'   => $pLocId,
          'location_name' => $this->resolveLocationName($pLocId),
          'qty_before'    => $pQty,
          'qty_change'    => -$pQty,
          'qty_after'     => 0,
          'note'          => 'انحذفت قطعة الغيار من المخزون',
        ]);
      }

      flash('part_message', t('msg_part_deleted'));
      redirect($returnTo ?: url('spareparts/index'));
      return;
    }

    flash('part_message', t('msg_part_delete_failed'), 'alert alert-danger');
    redirect($returnTo ?: url('spareparts/index'));
  }

  /**
   * تعديل سريع للكمية (توريد/صرف) + تسجيل حركة
   * POST: id, delta, location_id, return_to, note(optional)
   */
  public function adjust($id = null)
  {
    if (function_exists('requireCan')) {
      requireCan('spare_parts.adjust', 'spareparts/index');
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('spareparts/index'));
      return;
    }

    if (function_exists('verify_csrf')) {
      verify_csrf(url('spareparts/index'));
    }

    $id = $id ?? ($_POST['id'] ?? 0);
    $id = (int)$id;

    // الكمية لازم عدد صحيح موجب بصيغته: «2.5» و«abc» و«-0» تنرفض
    // بدل ما تتحول بصمت لعدد ثاني. الإشارة بس لاتجاه الحركة.
    $deltaRaw = is_scalar($_POST['delta'] ?? null)
      ? trim((string)$_POST['delta']) : '';
    $deltaRaw = strtr($deltaRaw, [
      '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
      '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
    ]);
    $delta = preg_match('/^-?\d{1,10}$/', $deltaRaw) === 1
      && abs((int)$deltaRaw) <= 2000000000
      ? (int)$deltaRaw : 0;
    $locationId = (int)($_POST['location_id'] ?? 0);
    $returnTo   = trim((string)($_POST['return_to'] ?? ''));
    $note       = trim((string)($_POST['note'] ?? ''));

    $back = function () use ($returnTo, $locationId): void {
      if ($returnTo !== '') {
        $isSafe =
          (function_exists('isInternalUrl') && isInternalUrl($returnTo)) ||
          str_starts_with($returnTo, 'index.php');
        if ($isSafe) {
          redirect($returnTo);
          return;
        }
      }
      if ($locationId > 0) {
        redirect(url('locations/edit', ['id' => $locationId]));
        return;
      }
      redirect(url('spareParts/index'));
    };

    if ($id <= 0 || $delta === 0) {
      flash('part_message', t('parts_qty_invalid'), 'alert alert-danger');
      $back();
      return;
    }

    $part = method_exists($this->spareModel, 'getPartById')
      ? $this->spareModel->getPartById($id)
      : null;

    $partLocId = (int)($part->location_id ?? 0);
    if (!$this->partInScope($part)
        || !$this->spareLocationAllowed($locationId ?: null, $partLocId ?: null)) {
      flash('part_message',
        $locationId > 0 && $this->locationInScope($locationId)
          ? t('parts_location_invalid_warehouse_office')
          : t('msg_part_not_found'),
        'alert alert-danger');
      $back();
      return;
    }

    $oldQty    = (int)($part->quantity ?? 0);

    // صرف أكبر من الرصيد ينرفض من هنا برسالة واضحة، والموديل
    // يعيد الفحص ذرياً تحت القفل لو تغير الرصيد بين القراءة والحفظ.
    if ($delta < 0 && abs($delta) > $oldQty) {
      flash('part_message', t('parts_out_exceeds', [
        'amt' => abs($delta), 'stock' => $oldQty,
      ]), 'alert alert-danger');
      $back();
      return;
    }

    // صلاحية تعديل الموقع
    if ($partLocId > 0 && function_exists('requireLocationPermission')) {
      requireLocationPermission($partLocId, 'edit', $returnTo ?: url('spareParts/index'));
    }

    $createdBy = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    $useLoc    = $partLocId > 0 ? $partLocId : ($locationId > 0 ? $locationId : null);

    // تعديل الكمية وتسجيل الحركة بمعاملة وحدة بالموديل
    $result = method_exists($this->spareModel, 'adjustQuantity')
      ? $this->spareModel->adjustQuantity($id, $delta, $useLoc, $note, $createdBy)
      : ['ok' => false, 'error' => 'db', 'before' => $oldQty, 'after' => $oldQty];

    if (!empty($result['ok'])) {
      if (class_exists('ActionLog')) {
        ActionLog::record([
          'module'        => 'spare_parts',
          'action_type'   => $delta > 0 ? 'restock' : 'dispense',
          'item_id'       => $id,
          'item_name'     => (string)($part->name ?? "قطعة #{$id}"),
          'location_id'   => $useLoc,
          'location_name' => $this->resolveLocationName($useLoc),
          'qty_before'    => (int)$result['before'],
          'qty_change'    => $delta,
          'qty_after'     => (int)$result['after'],
          'note'          => $note !== '' ? $note : ($delta > 0 ? 'توريد كمية للمخزون' : 'صرف كمية من المخزون'),
        ]);
      }

      flash('part_message', t('msg_part_qty_updated'));
    } elseif (($result['error'] ?? '') === 'insufficient') {
      flash('part_message', t('parts_out_exceeds', [
        'amt' => abs($delta), 'stock' => (int)($result['before'] ?? $oldQty),
      ]), 'alert alert-danger');
    } else {
      flash('part_message', t('msg_part_qty_update_failed'), 'alert alert-danger');
    }

    $back();
    return;
  }

  /**
   * نقل قطعة لموقع آخر + تسجيل حركة
   * POST: id, to_location_id, return_to
   */
  public function transfer()
  {
    if (function_exists('requireCan')) {
      requireCan('spare_parts.adjust', 'spareparts/index');
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('spareParts/index'));
      return;
    }

    if (function_exists('verify_csrf')) {
      verify_csrf(url('spareparts/index'));
    }

    $id           = (int)($_POST['id'] ?? 0);
    $toLocationId = (int)($_POST['to_location_id'] ?? 0);
    $returnTo     = trim((string)($_POST['return_to'] ?? ''));

    if ($id <= 0 || $toLocationId <= 0) {
      flash('part_message', t('msg_invalid_data'), 'alert alert-danger');
      redirect($returnTo ?: url('spareParts/index'));
      return;
    }

    $part = method_exists($this->spareModel, 'getPartById') ? $this->spareModel->getPartById($id) : null;
    if (!$this->partInScope($part) || !$this->spareLocationAllowed($toLocationId)) {
      flash('part_message',
        $this->locationInScope($toLocationId)
          ? t('parts_location_invalid_warehouse_office')
          : t('msg_part_not_found'),
        'alert alert-danger');
      redirect($returnTo ?: url('spareParts/index'));
      return;
    }

    $fromLocId = (int)($part->location_id ?? 0);
    if ($fromLocId > 0 && $toLocationId === $fromLocId) {
      flash('part_message', t('msg_part_choose_other_location'), 'alert alert-warning');
      redirect($returnTo ?: url('spareParts/index'));
      return;
    }

    if ($fromLocId > 0 && function_exists('requireLocationPermission')) {
      requireLocationPermission($fromLocId, 'edit', $returnTo ?: url('spareParts/index'));
    }

    $ok = method_exists($this->spareModel, 'transferLocation')
      ? $this->spareModel->transferLocation($id, $toLocationId)
      : false;

    if ($ok) {
      $createdBy = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
      $fromName  = $this->resolveLocationName($fromLocId) ?? 'مو محدد';
      $toName    = $this->resolveLocationName($toLocationId) ?? "#{$toLocationId}";
      $curQty    = (int)($part->quantity ?? 0);

      if (method_exists($this->spareModel, 'addMovement')) {
        if ($fromLocId > 0) {
          $this->spareModel->addMovement($id, $fromLocId, 0, "نقل إلى {$toName}", $createdBy);
        }
        $this->spareModel->addMovement($id, $toLocationId, 0, "نقل من {$fromName}", $createdBy);
      }

      if (class_exists('ActionLog')) {
        ActionLog::record([
          'module'        => 'spare_parts',
          'action_type'   => 'transfer',
          'item_id'       => $id,
          'item_name'     => (string)($part->name ?? "قطعة #{$id}"),
          'location_id'   => $toLocationId,
          'location_name' => $toName,
          'qty_before'    => $curQty,
          'qty_change'    => 0,
          'qty_after'     => $curQty,
          'note'          => "انتقلت القطعة من ({$fromName}) إلى ({$toName})",
        ]);
      }

      flash('part_message', t('msg_part_moved'));
    } else {
      flash('part_message', t('msg_part_move_failed'), 'alert alert-danger');
    }

    redirect($returnTo ?: url('spareParts/index'));
  }


  /** ربط قطعة بنوع جهاز متوافق (يدوي أو تأكيد اقتراح) */
  public function compatAdd()
  {
    $this->compatChange(true);
  }

  /** فك ربط قطعة عن نوع جهاز */
  public function compatRemove()
  {
    $this->compatChange(false);
  }

  private function compatChange(bool $add): void
  {
    if (function_exists('requireCan')) {
      requireCan('spare_parts.edit', 'spareparts/index');
      requireCan('device_types.view', 'spareparts/index');
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(url('spareparts/index'));
      return;
    }
    if (function_exists('verify_csrf')) {
      verify_csrf(url('spareparts/index'));
    }
    $partId = (int)($_POST['part_id'] ?? 0);
    $specId = (int)($_POST['spec_id'] ?? 0);
    $note = trim((string)($_POST['note'] ?? ''));
    $back = $partId > 0
      ? url('spareparts/show', ['id' => $partId, 'tab' => 'links'])
      : url('spareparts/index');
    $part = $partId > 0 && method_exists($this->spareModel, 'getPartById')
      ? $this->spareModel->getPartById($partId) : null;
    if (!$this->partInScope($part) || $specId <= 0) {
      $this->denyOutOfScope($back);
    }
    $ok = $add
      ? (method_exists($this->spareModel, 'addCompat')
          && $this->spareModel->addCompat(
            $partId, $specId, $note,
            isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null
          ))
      : (method_exists($this->spareModel, 'removeCompat')
          && $this->spareModel->removeCompat($partId, $specId));
    if ($ok && class_exists('ActionLog')) {
      ActionLog::record([
        'module'      => 'spare_parts',
        'action_type' => 'update',
        'item_id'     => $partId,
        'item_name'   => (string)($part->name ?? "قطعة #{$partId}"),
        'location_id' => !empty($part->location_id) ? (int)$part->location_id : null,
        'note'        => $add
          ? 'ارتبطت القطعة بنوع جهاز متوافق #' . $specId
          : 'انفك ربط القطعة عن نوع الجهاز #' . $specId,
      ]);
    }
    flash(
      'part_message',
      $ok ? t($add ? 'parts_compat_added' : 'parts_compat_removed')
          : t('parts_compat_failed'),
      $ok ? 'alert alert-success' : 'alert alert-danger'
    );
    redirect($back);
  }


  /* =========================
     جرد مخزون قطع الغيار
     العرض والسجل بصلاحية spare_parts.view (من المنشئ)،
     والبدء والعد والتطبيق بصلاحية spare_parts.adjust.
  ========================= */

  /** نطاق المواقع الحالي: null = بلا قصر (نفس سلوك قائمة القطع) */
  private function currentScopeIds(): ?array
  {
    $allowed = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
    if (!is_array($allowed) || $allowed === []) {
      return null;
    }
    return array_values(array_unique(array_map('intval', $allowed)));
  }

  /**
   * هل الجلسة ضمن نطاق مواقع المستخدم؟
   * جلسة موقع محدد تكفيها صلاحية هالموقع، وجلسة كل المواقع
   * ما يشوفها مقيّد إلا لو نطاقها المحفوظ داخل نطاقه.
   */
  private function stocktakeSessionAccessible($session): bool
  {
    if (!$session) {
      return false;
    }
    $locationFilter = (int)($session->location_id ?? 0);
    if ($locationFilter > 0) {
      return $this->locationInScope($locationFilter);
    }
    if ($locationFilter < 0) {
      return true; // قطع بلا موقع تظهر بكل النطاقات مثل القائمة
    }
    $current = $this->currentScopeIds();
    if ($current === null) {
      return true;
    }
    $rawScope = $session->scope_json ?? null;
    if ($rawScope === null || $rawScope === '') {
      return false; // انبدأت بدون قصر، فيها مواقع برا نطاقه
    }
    $sessionScope = json_decode((string)$rawScope, true);
    if (!is_array($sessionScope)) {
      return false;
    }
    foreach ($sessionScope as $locId) {
      if (!in_array((int)$locId, $current, true)) {
        return false;
      }
    }
    return true;
  }

  private function requireStocktakeAdjust(): void
  {
    if (function_exists('requireCan')) {
      requireCan('spare_parts.adjust', 'spareparts/stocktake');
    }
  }

  private function stocktakeUrl(int $sessionId = 0): string
  {
    return $sessionId > 0
      ? url('spareparts/stocktake', ['id' => $sessionId])
      : url('spareparts/stocktake');
  }

  /** نسخة الجلسة اللي شافتها الصفحة، أو null لو ما انرسلت/مو صالحة */
  private function stocktakeVersionFromPost(): ?int
  {
    $raw = $_POST['version'] ?? null;
    if (!is_scalar($raw) || preg_match('/^\d{1,10}$/', trim((string)$raw)) !== 1) {
      return null;
    }
    return (int)trim((string)$raw);
  }

  private function denyStocktake(): void
  {
    flash('part_message', t('parts_stocktake_not_found'), 'alert alert-danger');
    redirect($this->stocktakeUrl());
    exit;
  }


  /**
   * بنود العد المرسلة/المعدودة لازم تبقى ضمن نطاق المواقع الحالي،
   * حتى لو انتقلت قطعة لموقع ثاني بعد بدء الجلسة.
   */
  private function stocktakeCountsInScope(int $sessionId, ?array $onlyPartIds = null): bool
  {
    $items = method_exists($this->spareModel, 'getStocktakeItems')
      ? $this->spareModel->getStocktakeItems($sessionId) : [];
    foreach ($items as $item) {
      $partId = (int)($item->part_id ?? 0);
      if ($onlyPartIds !== null && !in_array($partId, $onlyPartIds, true)) {
        continue;
      }
      if ($onlyPartIds === null && ($item->actual_qty ?? null) === null) {
        continue; // الإنهاء يطبق المعدود بس
      }
      $snapshotLoc = (int)($item->location_id ?? 0) ?: null;
      $currentLoc = ($item->current_part_id ?? null) !== null
        ? ((int)($item->current_location_id ?? 0) ?: null) : $snapshotLoc;
      if (!$this->locationInScope($snapshotLoc) || !$this->locationInScope($currentLoc)) {
        return false;
      }
    }
    return true;
  }

  /** صفحة الجرد: بدء جلسة وسجل الجلسات، أو جلسة محددة بـ id */
  public function stocktake()
  {
    $sessionId = (int)($_GET['id'] ?? 0);
    $canAdjust = !function_exists('can') || can('spare_parts.adjust');

    if ($sessionId > 0) {
      $session = method_exists($this->spareModel, 'getStocktakeSession')
        ? $this->spareModel->getStocktakeSession($sessionId) : null;
      if (!$this->stocktakeSessionAccessible($session)) {
        $this->denyStocktake();
      }
      $items = method_exists($this->spareModel, 'getStocktakeItems')
        ? $this->spareModel->getStocktakeItems($sessionId) : [];
      // بنود برا النطاق الحالي ما تطلع أبداً (دفاع ثاني فوق فحص الجلسة)
      $items = array_values(array_filter($items, function ($i) {
        $snapshotLoc = (int)($i->location_id ?? 0) ?: null;
        $currentLoc = ($i->current_part_id ?? null) !== null
          ? ((int)($i->current_location_id ?? 0) ?: null) : $snapshotLoc;
        return $this->locationInScope($snapshotLoc) && $this->locationInScope($currentLoc);
      }));
      foreach ($items as $item) {
        $item->category_key = class_exists('SparePart')
          ? (SparePart::normalizeCategory($item->category ?? '') ?: 'other') : 'other';
        // مسار كامل بدل اسم مبنى مكرر؛ اللقطة القديمة تبقى لو انحذف الموقع
        $snapshotLabel = $this->resolveLocationName((int)($item->location_id ?? 0) ?: null);
        if ($snapshotLabel !== null) {
          $item->location_name = $snapshotLabel;
        }
        $currentLabel = $this->resolveLocationName((int)($item->current_location_id ?? 0) ?: null);
        if ($currentLabel !== null) {
          $item->current_location_name = $currentLabel;
        }
      }
      if ((int)($session->location_id ?? 0) > 0) {
        $session->filter_location_name = $this->resolveLocationName((int)$session->location_id);
      }
      $this->view('spare_parts/stocktake', [
        'session' => $session,
        'items' => $items,
        'sessions' => [],
        'locations' => $this->getScopedLocations(),
        'categories' => class_exists('SparePart') ? SparePart::CATEGORIES : [],
        'can_adjust' => $canAdjust,
      ]);
      return;
    }

    $sessions = method_exists($this->spareModel, 'getStocktakeSessions')
      ? $this->spareModel->getStocktakeSessions(100) : [];
    $sessions = array_values(array_filter(
      $sessions, fn($s) => $this->stocktakeSessionAccessible($s)
    ));
    foreach ($sessions as $row) {
      if ((int)($row->location_id ?? 0) > 0) {
        $row->filter_location_name = $this->resolveLocationName((int)$row->location_id);
      }
    }
    $this->view('spare_parts/stocktake', [
      'session' => null,
      'items' => [],
      'sessions' => $sessions,
      'locations' => $this->getScopedLocations(),
      'categories' => class_exists('SparePart') ? SparePart::CATEGORIES : [],
      'can_adjust' => $canAdjust,
    ]);
  }

  /** بدء جلسة: لقطة القطع بعد فلتر التصنيف والموقع ونطاق المواقع */
  public function stocktakeStart()
  {
    $this->requireStocktakeAdjust();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect($this->stocktakeUrl());
      return;
    }
    if (function_exists('verify_csrf')) {
      verify_csrf($this->stocktakeUrl());
    }

    $category = class_exists('SparePart')
      ? SparePart::normalizeCategory($_POST['category'] ?? '') : '';
    $locationFilter = (int)($_POST['location_id'] ?? 0); // 0 الكل، -1 بلا موقع
    if ($locationFilter > 0 && !$this->spareLocationAllowed($locationFilter)) {
      if ($this->locationInScope($locationFilter)) {
        flash('part_message', t('parts_location_invalid_warehouse_office'), 'alert alert-danger');
        redirect($this->stocktakeUrl());
        return;
      }
      $this->denyStocktake();
    }
    $note = trim((string)($_POST['note'] ?? ''));

    $parts = method_exists($this->spareModel, 'getParts')
      ? ($this->spareModel->getParts() ?: []) : [];
    $scoped = [];
    foreach ($parts as $part) {
      if (!$this->partInScope($part)) {
        continue;
      }
      $this->enrichPartSpecs($part);
      if ($category !== '' && (string)$part->category_key !== $category) {
        continue;
      }
      $partLoc = (int)($part->location_id ?? 0);
      if ($locationFilter > 0 && $partLoc !== $locationFilter) {
        continue;
      }
      if ($locationFilter < 0 && $partLoc !== 0) {
        continue;
      }
      $scoped[] = $part;
    }
    usort($scoped, fn($a, $b) =>
      strcmp((string)$a->category_key, (string)$b->category_key)
        ?: strnatcasecmp((string)($a->name ?? ''), (string)($b->name ?? '')));

    if ($scoped === []) {
      flash('part_message', t('parts_stocktake_no_parts'), 'alert alert-warning');
      redirect($this->stocktakeUrl());
      return;
    }

    $created = method_exists($this->spareModel, 'createStocktakeSession')
      ? $this->spareModel->createStocktakeSession($scoped, [
          'category_filter' => $category,
          'location_id' => $locationFilter,
          'scope_ids' => $this->currentScopeIds(),
          'note' => $note,
          'created_by' => isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
        ]) : ['ok' => false, 'error' => 'db'];
    if (empty($created['ok'])) {
      if (($created['error'] ?? '') === 'overlap') {
        flash('part_message', t('parts_stocktake_overlap', [
          'id' => (int)($created['overlap_session_id'] ?? 0),
          'count' => (int)($created['overlap_count'] ?? 0),
        ]), 'alert alert-warning');
        redirect($this->stocktakeUrl());
        return;
      }
      flash('part_message', t('parts_stocktake_failed'), 'alert alert-danger');
      redirect($this->stocktakeUrl());
      return;
    }
    $sessionId = (int)$created['session_id'];

    if (class_exists('ActionLog')) {
      ActionLog::record([
        'module' => 'spare_parts',
        'action_type' => 'create',
        'item_id' => $sessionId,
        'item_name' => 'جرد مخزون قطع الغيار #' . $sessionId,
        'location_id' => $locationFilter > 0 ? $locationFilter : null,
        'location_name' => $locationFilter > 0 ? $this->resolveLocationName($locationFilter) : null,
        'note' => 'انبدأ جرد فيه (' . count($scoped) . ') قطعة'
          . ($note !== '' ? ' — ' . $note : ''),
      ]);
    }
    flash('part_message', t('parts_stocktake_started', ['count' => count($scoped)]));
    redirect($this->stocktakeUrl($sessionId));
  }

  /**
   * كميات فعلية من النموذج: actual[part_id]، فاضي = ما انعدت.
   * يرجع [counts, errorKey] — أي قيمة مو عدد صحيح موجب أو صفر خطأ.
   */
  private function stocktakeCountsFromPost(): array
  {
    $raw = $_POST['actual'] ?? [];
    if (!is_array($raw)) {
      return [[], 'parts_stocktake_invalid_qty'];
    }
    $counts = [];
    foreach ($raw as $partId => $value) {
      $partId = (int)$partId;
      if ($partId <= 0) {
        continue;
      }
      $value = strtr(trim((string)$value), [
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
        '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
      ]);
      if ($value === '') {
        $counts[$partId] = null;
        continue;
      }
      if (!preg_match('/^\d{1,7}$/', $value)) {
        return [[], 'parts_stocktake_invalid_qty'];
      }
      $counts[$partId] = (int)$value;
    }
    return [$counts, ''];
  }

  private function stocktakeJson(array $payload, int $status = 200): void
  {
    if (ob_get_level() > 0) {
      ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
  }

  /** حفظ تقدم العد (دفعات AJAX أو نموذج كامل) بدون تعديل المخزون */
  public function stocktakeSave()
  {
    $this->requireStocktakeAdjust();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect($this->stocktakeUrl());
      return;
    }
    $sessionId = (int)($_POST['session_id'] ?? 0);
    $isAjax = (string)($_POST['ajax'] ?? '') === '1';
    if (function_exists('verify_csrf')) {
      verify_csrf($this->stocktakeUrl($sessionId));
    }
    $session = $sessionId > 0 && method_exists($this->spareModel, 'getStocktakeSession')
      ? $this->spareModel->getStocktakeSession($sessionId) : null;
    if (!$this->stocktakeSessionAccessible($session)) {
      if ($isAjax) {
        $this->stocktakeJson(['ok' => false, 'message' => t('parts_stocktake_not_found')], 404);
      }
      $this->denyStocktake();
    }

    [$counts, $errorKey] = $this->stocktakeCountsFromPost();
    $expected = isset($_POST['expected_items']) ? (int)$_POST['expected_items'] : null;
    if ($errorKey === '' && $expected !== null && $expected !== count($counts)) {
      // وصلت بنود أقل من المرسلة: الخادم قصّ الطلب (max_input_vars)
      $errorKey = 'parts_stocktake_truncated';
    }
    if ($errorKey === '' && !$this->stocktakeCountsInScope($sessionId, array_keys($counts))) {
      $errorKey = 'parts_stocktake_not_found';
    }
    if ($errorKey !== '') {
      if ($isAjax) {
        $this->stocktakeJson(['ok' => false, 'message' => t($errorKey)], 422);
      }
      flash('part_message', t($errorKey), 'alert alert-danger');
      redirect($this->stocktakeUrl($sessionId));
      return;
    }

    $result = method_exists($this->spareModel, 'saveStocktakeCounts')
      ? $this->spareModel->saveStocktakeCounts(
          $sessionId, $counts,
          isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
          $this->stocktakeVersionFromPost()
        )
      : ['ok' => false, 'error' => 'db'];
    if (empty($result['ok'])) {
      $message = t(($result['error'] ?? '') === 'closed'
        ? 'parts_stocktake_closed'
        : (($result['error'] ?? '') === 'stale'
          ? 'parts_stocktake_stale' : 'parts_stocktake_failed'));
      if ($isAjax) {
        $this->stocktakeJson(['ok' => false, 'message' => $message], 422);
      }
      flash('part_message', $message, 'alert alert-danger');
      redirect($this->stocktakeUrl($sessionId));
      return;
    }

    if ($isAjax) {
      $this->stocktakeJson([
        'ok' => true,
        'saved' => (int)($result['saved'] ?? 0),
        'summary' => $result['summary'] ?? [],
        'version' => (int)($result['version'] ?? 0),
        'message' => t('parts_stocktake_saved'),
      ]);
    }
    flash('part_message', t('parts_stocktake_saved'));
    redirect($this->stocktakeUrl($sessionId));
  }

  /** إنهاء الجرد: يحفظ أي عد مرسل مع الطلب ثم يطبق التسويات */
  public function stocktakeFinish()
  {
    $this->requireStocktakeAdjust();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect($this->stocktakeUrl());
      return;
    }
    $sessionId = (int)($_POST['session_id'] ?? 0);
    if (function_exists('verify_csrf')) {
      verify_csrf($this->stocktakeUrl($sessionId));
    }
    $session = $sessionId > 0 && method_exists($this->spareModel, 'getStocktakeSession')
      ? $this->spareModel->getStocktakeSession($sessionId) : null;
    if (!$this->stocktakeSessionAccessible($session)) {
      $this->denyStocktake();
    }
    if ((string)($session->status ?? '') !== 'open') {
      flash('part_message', t('parts_stocktake_closed'), 'alert alert-warning');
      redirect($this->stocktakeUrl($sessionId));
      return;
    }

    $version = $this->stocktakeVersionFromPost();

    // نموذج بلا جافاسكربت يرسل العد مع الإنهاء؛ مع الجافاسكربت انحفظ قبلها
    if (isset($_POST['actual'])) {
      [$counts, $errorKey] = $this->stocktakeCountsFromPost();
      $expected = isset($_POST['expected_items']) ? (int)$_POST['expected_items'] : null;
      if ($errorKey === '' && $expected !== null && $expected !== count($counts)) {
        $errorKey = 'parts_stocktake_truncated';
      }
      if ($errorKey === '' && !$this->stocktakeCountsInScope($sessionId, array_keys($counts))) {
        $errorKey = 'parts_stocktake_not_found';
      }
      if ($errorKey !== '') {
        flash('part_message', t($errorKey), 'alert alert-danger');
        redirect($this->stocktakeUrl($sessionId));
        return;
      }
      $saved = $this->spareModel->saveStocktakeCounts(
        $sessionId, $counts,
        isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
        $version
      );
      if (empty($saved['ok'])) {
        flash('part_message', t(($saved['error'] ?? '') === 'stale'
          ? 'parts_stocktake_stale' : 'parts_stocktake_failed'), 'alert alert-danger');
        redirect($this->stocktakeUrl($sessionId));
        return;
      }
      // الحفظ رفع النسخة، والإنهاء يتحقق من النسخة الجديدة
      $version = (int)($saved['version'] ?? 0);
    }

    if (!$this->stocktakeCountsInScope($sessionId)) {
      $this->denyStocktake();
    }

    $result = method_exists($this->spareModel, 'finishStocktake')
      ? $this->spareModel->finishStocktake(
          $sessionId,
          isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
          $version
        )
      : ['ok' => false, 'error' => 'db'];
    if (empty($result['ok'])) {
      if (($result['error'] ?? '') === 'negative_final') {
        $names = array_slice((array)($result['parts'] ?? []), 0, 5);
        flash('part_message', t('parts_stocktake_negative_final', [
          'parts' => implode('، ', $names),
        ]), 'alert alert-danger');
        redirect($this->stocktakeUrl($sessionId));
        return;
      }
      $message = t(($result['error'] ?? '') === 'none_counted'
        ? 'parts_stocktake_none_counted'
        : (($result['error'] ?? '') === 'closed'
          ? 'parts_stocktake_closed'
          : (($result['error'] ?? '') === 'stale'
            ? 'parts_stocktake_stale' : 'parts_stocktake_failed')));
      flash('part_message', $message, 'alert alert-danger');
      redirect($this->stocktakeUrl($sessionId));
      return;
    }

    $summary = $result['summary'] ?? [];
    if (class_exists('ActionLog')) {
      ActionLog::record([
        'module' => 'spare_parts',
        'action_type' => 'update',
        'item_id' => $sessionId,
        'item_name' => 'جرد مخزون قطع الغيار #' . $sessionId,
        'location_id' => (int)($session->location_id ?? 0) > 0 ? (int)$session->location_id : null,
        'note' => 'انتهى الجرد واتطبقت التسويات: مطابق (' . (int)($summary['matched'] ?? 0)
          . ')، ناقص (' . (int)($summary['short'] ?? 0)
          . ')، زائد (' . (int)($summary['over'] ?? 0)
          . ')، ما انعد (' . (int)($summary['uncounted'] ?? 0) . ')',
      ]);
    }
    flash('part_message', t('parts_stocktake_finished', [
      'matched' => (int)($summary['matched'] ?? 0),
      'short' => (int)($summary['short'] ?? 0),
      'over' => (int)($summary['over'] ?? 0),
    ]));
    redirect($this->stocktakeUrl($sessionId));
  }

  /** إلغاء جلسة مفتوحة بدون أي تعديل على المخزون */
  public function stocktakeCancel()
  {
    $this->requireStocktakeAdjust();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect($this->stocktakeUrl());
      return;
    }
    $sessionId = (int)($_POST['session_id'] ?? 0);
    if (function_exists('verify_csrf')) {
      verify_csrf($this->stocktakeUrl($sessionId));
    }
    $session = $sessionId > 0 && method_exists($this->spareModel, 'getStocktakeSession')
      ? $this->spareModel->getStocktakeSession($sessionId) : null;
    if (!$this->stocktakeSessionAccessible($session)) {
      $this->denyStocktake();
    }
    $ok = method_exists($this->spareModel, 'cancelStocktake')
      && $this->spareModel->cancelStocktake(
        $sessionId,
        isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
        $this->stocktakeVersionFromPost()
      );
    flash(
      'part_message',
      $ok ? t('parts_stocktake_cancelled')
        : t((string)($session->status ?? '') === 'open'
            ? 'parts_stocktake_stale' : 'parts_stocktake_closed'),
      $ok ? 'alert alert-success' : 'alert alert-warning'
    );
    redirect($this->stocktakeUrl());
  }

  /**
   * جلب سجل حركة قطعة غيار بصيغة JSON لنافذة المودال
   */
  public function movements()
  {
    if (ob_get_level() > 0) {
      ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');

    $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    if ($id <= 0) {
      echo json_encode(['ok' => false, 'message' => t('msg_part_invalid_id')], JSON_UNESCAPED_UNICODE);
      exit;
    }

    $part = method_exists($this->spareModel, 'getPartById')
      ? $this->spareModel->getPartById($id) : null;
    if (!$this->partInScope($part)) {
      http_response_code(404);
      echo json_encode(['ok' => false, 'message' => t('msg_part_not_found')], JSON_UNESCAPED_UNICODE);
      exit;
    }

    $list = [];
    if (method_exists($this->spareModel, 'getMovementsByPart')) {
      $list = $this->spareModel->getMovementsByPart($id);
    } elseif (method_exists($this->spareModel, 'getPartMovements')) {
      $list = $this->spareModel->getPartMovements($id);
    } else {
      try {
        $db = new Database();
        $db->query("SELECT m.*, u.name AS user_name, l.name_ar AS location_name
                    FROM spare_part_movements m
                    LEFT JOIN users u ON m.created_by = u.id
                    LEFT JOIN locations l ON m.location_id = l.id
                    WHERE m.spare_part_id = :pid
                    ORDER BY m.id DESC LIMIT 50");
        $db->bind(':pid', $id);
        $list = $db->resultSet() ?: [];
      } catch (Throwable $e) {
        $list = [];
      }
    }

    $rows = [];
    foreach ((array)$list as $m) {
      $dtStr = (string)($m->created_at ?? $m->time_full ?? '');
      $ts    = $dtStr !== '' ? strtotime($dtStr) : false;
      $delta = (int)($m->delta ?? $m->qty_change ?? 0);

      if (!empty($m->move)) {
        $moveLabel = (string)$m->move;
      } elseif ($delta > 0) {
        $moveLabel = t('msg_part_move_in', ['delta' => $delta]);
      } elseif ($delta < 0) {
        $moveLabel = t('msg_part_move_out', ['delta' => $delta]);
      } else {
        $moveLabel = t('msg_part_move_adjust');
      }

      $rows[] = [
        'date'     => $m->date ?? ($ts ? date('Y-m-d', $ts) : '-'),
        'time'     => $m->time ?? ($ts ? date('H:i:s', $ts) : '-'),
        'move'     => $moveLabel,
        'location' => (string)($this->resolveLocationName((int)($m->location_id ?? 0) ?: null)
          ?? $m->location ?? $m->location_name ?? $m->location_name_ar ?? '-'),
        'user'     => (string)($m->user ?? $m->user_name ?? '-'),
        'note'     => (string)($m->note ?? '-'),
      ];
    }

    echo json_encode([
      'ok'   => true,
      'rows' => $rows,
    ], JSON_UNESCAPED_UNICODE);
    exit;
  }
}