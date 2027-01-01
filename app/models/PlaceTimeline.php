<?php

/**
 * الخط الزمني للمكان: سجل واحد داخل صفحة المعمل/القاعة
 * (والمستودع/المكتب) يجمع بلاغاته وجولاته وطلبات استخدامه
 * وتغييرات تجهيزاته مرتبة زمنياً، كل مصدر بصلاحيته وعزله:
 * - البلاغات من Ticket::getAll بنطاقها وعزل أقسامها، وبصلاحية
 *   tickets.view.
 * - الجولات بصلاحية عرض نوع المكان نفسه (بوابة صفحة المكان).
 * - طلبات الاستخدام: المحاضر طلباته فقط، وعزل القسم يحدد
 *   النوع الظاهر، ولا تظهر للمستودعات والمكاتب.
 * - التجهيزات من مجموعات المعمل/بنود المكان الحالية بتاريخ
 *   آخر تحديثها.
 * أي مصدر ناقص الجدول يُتخطى ولا يكسر الصفحة.
 */
class PlaceTimeline
{
    private $db;

    public function __construct()
    {
        $this->db = new Database();
    }

    private function can(string $key): bool
    {
        return function_exists('can') ? (bool)can($key) : false;
    }

    private function viewPerm(string $placeType): string
    {
        return match ($placeType) {
            'lab' => 'labs.view',
            'warehouse', 'office' => 'warehouses_offices.view',
            default => 'classrooms.view',
        };
    }

    /**
     * أحداث المكان الأحدث أولاً.
     * كل حدث: kind, icon, at, title, detail, url
     */
    public function events(string $placeType, int $placeId, int $limit = 50): array
    {
        $placeType = in_array($placeType, ['lab', 'classroom', 'warehouse', 'office'], true)
            ? $placeType : 'classroom';
        if ($placeId <= 0 || !$this->can($this->viewPerm($placeType))) {
            return [];
        }
        $events = array_merge(
            $this->ticketEvents($placeType, $placeId),
            $this->tourEvents($placeType, $placeId),
            $this->bookingEvents($placeType, $placeId),
            $this->equipmentEvents($placeType, $placeId)
        );
        usort($events, fn($a, $b) => strcmp((string)$b['at'], (string)$a['at']));
        return array_slice($events, 0, max(1, $limit));
    }

    private function ticketEvents(string $placeType, int $placeId): array
    {
        if (!$this->can('tickets.view')) {
            return [];
        }
        $out = [];
        try {
            if (!class_exists('Ticket') && defined('APPROOT')
                && is_file(APPROOT . '/models/Ticket.php')) {
                require_once APPROOT . '/models/Ticket.php';
            }
            if (!class_exists('Ticket')) {
                return [];
            }
            $model = new Ticket();
            // استعلام مستهدف بالمكان بنفس نطاق الصلاحيات وعزل
            // الأقسام، بدل تحميل كل البلاغات بكل فتح لصفحة المكان
            $tickets = $model->attachPlaces(
                (array)$model->getForPlace($placeType, $placeId, 50));
            foreach ($tickets as $ticket) {
                $match = false;
                foreach ((array)($ticket->places ?? []) as $place) {
                    if ((string)($place->place_type ?? '') === $placeType
                        && (int)($place->place_id ?? 0) === $placeId) {
                        $match = true;
                        break;
                    }
                }
                if (!$match) {
                    continue;
                }
                $statusKey = Ticket::displayStatusKey($ticket);
                $defs = Ticket::displayStatusDefinitions();
                $status = function_exists('t')
                    ? t($defs[$statusKey]['label_key'] ?? 'tickets_status_open')
                    : $statusKey;
                $subject = function_exists('renamedTicketSubject')
                    ? renamedTicketSubject((string)($ticket->subject ?? ''))
                    : (string)($ticket->subject ?? '');
                $out[] = [
                    'kind' => 'ticket',
                    'icon' => 'bi-ticket-perforated',
                    'at' => (string)($ticket->created_at ?? ''),
                    'title' => (function_exists('t')
                        ? t('place_timeline_ticket', ['id' => (int)$ticket->id])
                        : ('بلاغ #' . (int)$ticket->id))
                        . ($subject !== '' ? ' — ' . $subject : ''),
                    'detail' => $status,
                    'url' => function_exists('url')
                        ? url('tickets/show', ['id' => (int)$ticket->id]) : '',
                ];
                if (count($out) >= 50) {
                    break;
                }
            }
        } catch (Throwable $e) {
            error_log('[PlaceTimeline tickets] ' . $e->getMessage());
        }
        return $out;
    }

    private function tourEvents(string $placeType, int $placeId): array
    {
        $out = [];
        try {
            if (!class_exists('InspectionTour') && defined('APPROOT')
                && is_file(APPROOT . '/models/InspectionTour.php')) {
                require_once APPROOT . '/models/InspectionTour.php';
            }
            // آخر 50 جولة كاملة: حدّ على البنود كان يقطع أقدم جولة
            // بالنافذة من النص فتطلع عدّاداتها ناقصة
            $this->db->query("SELECT DISTINCT t.id AS tour_id, t.tour_date
                FROM inspection_items i
                JOIN inspection_tours t ON t.id = i.tour_id
                WHERE i.place_type = :pt AND i.place_id = :pid
                ORDER BY t.tour_date DESC, t.id DESC
                LIMIT 50");
            $this->db->bind(':pt', $placeType);
            $this->db->bind(':pid', $placeId);
            $tourRows = $this->db->resultSet() ?: [];
            if ($tourRows === []) {
                return [];
            }
            $tourIds = array_map(fn($r) => (int)$r->tour_id, $tourRows);
            $placeholders = [];
            foreach ($tourIds as $i => $tid) {
                $placeholders[] = ':tid' . $i;
            }
            $this->db->query("SELECT t.id AS tour_id, t.tour_date,
                    i.item_key, i.status, i.checked_at
                FROM inspection_items i
                JOIN inspection_tours t ON t.id = i.tour_id
                WHERE i.place_type = :pt AND i.place_id = :pid
                  AND t.id IN (" . implode(',', $placeholders) . ")
                ORDER BY t.tour_date DESC, t.id DESC");
            $this->db->bind(':pt', $placeType);
            $this->db->bind(':pid', $placeId);
            foreach ($tourIds as $i => $tid) {
                $this->db->bind(':tid' . $i, $tid);
            }
            $rows = $this->db->resultSet() ?: [];
            $byTour = [];
            foreach ($rows as $row) {
                $byTour[(int)$row->tour_id][] = $row;
            }
            foreach ($byTour as $tourId => $items) {
                $checked = 0;
                $bad = [];
                $latest = '';
                foreach ($items as $item) {
                    if ((string)$item->status === 'pending') {
                        continue;
                    }
                    $checked++;
                    if (class_exists('InspectionTour')
                        && InspectionTour::isBadStatus((string)$item->status)) {
                        $bad[] = InspectionTour::itemLabel((string)$item->item_key)
                            . ': ' . InspectionTour::statusLabel(
                                (string)$item->status, (string)$item->item_key);
                    }
                    if ((string)($item->checked_at ?? '') > $latest) {
                        $latest = (string)$item->checked_at;
                    }
                }
                $first = $items[0];
                $at = $latest !== '' ? $latest
                    : ((string)$first->tour_date . ' 00:00:00');
                $detail = function_exists('t')
                    ? t('place_timeline_tour_detail', [
                        'checked' => $checked,
                        'bad' => count($bad),
                    ])
                    : ($checked . ' / ' . count($bad));
                if ($bad !== []) {
                    $detail .= ' — ' . implode('؛ ', array_slice($bad, 0, 6));
                }
                $out[] = [
                    'kind' => 'tour',
                    'icon' => 'bi-clipboard-check',
                    'at' => $at,
                    'title' => function_exists('t')
                        ? t('place_timeline_tour', ['id' => $tourId])
                        : ('جولة #' . $tourId),
                    'detail' => $detail,
                    'url' => function_exists('url')
                        ? url('inspections/show', ['id' => $tourId]) : '',
                ];
                if (count($out) >= 50) {
                    break;
                }
            }
        } catch (Throwable $e) {
            // جدول الجولات غير موجود بقاعدة قديمة: لا أحداث جولات
        }
        return $out;
    }

    private function bookingEvents(string $placeType, int $placeId): array
    {
        // طلبات الاستخدام للمعامل والقاعات فقط
        if (!in_array($placeType, ['lab', 'classroom'], true)) {
            return [];
        }
        // عزل القسم: مسؤول القاعات لا يرى طلبات المعامل والعكس
        $section = function_exists('departmentScopeSection')
            ? departmentScopeSection() : null;
        if (($section === 'classrooms' && $placeType !== 'classroom')
            || ($section === 'labs' && $placeType !== 'lab')
            || $section === 'warehouses_offices') {
            return [];
        }
        $out = [];
        try {
            $isLecturer = function_exists('isLecturer') && isLecturer();
            $sql = "SELECT id, title, booking_date, start_time, end_time,
                    status, booked_by_name, created_at
                FROM bookings
                WHERE place_type = :pt AND place_id = :pid";
            if ($isLecturer) {
                // المحاضر طلباته فقط
                $sql .= " AND (created_by = :me OR booked_by_user_id = :me2)";
            }
            // الأحدث إنشاءً: ترتيب تاريخ الاستخدام كان يزاحم الطلبات
            // المستقبلية بالسجل ويطرد الاستخدام الفعلي الأخير
            $sql .= " ORDER BY created_at DESC, id DESC LIMIT 50";
            $this->db->query($sql);
            $this->db->bind(':pt', $placeType);
            $this->db->bind(':pid', $placeId);
            if ($isLecturer) {
                $me = (int)($_SESSION['user_id'] ?? 0);
                $this->db->bind(':me', $me);
                $this->db->bind(':me2', $me);
            }
            foreach ($this->db->resultSet() ?: [] as $row) {
                $statusKey = 'bookings_status_' . (string)$row->status;
                $status = function_exists('t') ? t($statusKey) : (string)$row->status;
                if ($status === $statusKey) {
                    $status = (string)$row->status;
                }
                $detail = trim((string)$row->booking_date . ' '
                    . substr((string)$row->start_time, 0, 5) . '–'
                    . substr((string)$row->end_time, 0, 5)
                    . ' · ' . $status
                    . (!$isLecturer && trim((string)$row->booked_by_name) !== ''
                        ? ' · ' . trim((string)$row->booked_by_name) : ''));
                $out[] = [
                    'kind' => 'booking',
                    'icon' => 'bi-calendar-check',
                    // الترتيب بتاريخ إنشاء الطلب حتى لا تتصدر
                    // طلبات مستقبلية السجل؛ تاريخ الاستخدام بالتفاصيل
                    'at' => (string)($row->created_at ?? $row->booking_date),
                    'title' => (function_exists('t')
                        ? t('place_timeline_booking')
                        : 'طلب استخدام')
                        . (trim((string)$row->title) !== ''
                            ? ' — ' . trim((string)$row->title) : ''),
                    'detail' => $detail,
                    'url' => function_exists('url') ? url('bookings/index') : '',
                ];
            }
        } catch (Throwable $e) {
        }
        return $out;
    }

    private function equipmentEvents(string $placeType, int $placeId): array
    {
        if (!class_exists('InspectionTour') && defined('APPROOT')
            && is_file(APPROOT . '/models/InspectionTour.php')) {
            require_once APPROOT . '/models/InspectionTour.php';
        }
        $out = [];
        try {
            if ($placeType === 'lab') {
                $this->db->query("SELECT device_type, device_count,
                        monitor_type, monitor_count, updated_at, created_at
                    FROM lab_device_groups WHERE lab_id = :id
                    ORDER BY updated_at DESC LIMIT 25");
                $this->db->bind(':id', $placeId);
                foreach ($this->db->resultSet() ?: [] as $row) {
                    $name = trim((string)$row->device_type) !== ''
                        ? trim((string)$row->device_type)
                        : trim((string)$row->monitor_type);
                    $out[] = [
                        'kind' => 'equipment',
                        'icon' => 'bi-pc-display',
                        'at' => (string)($row->updated_at ?? $row->created_at ?? ''),
                        'title' => function_exists('t')
                            ? t('place_timeline_equipment')
                            : 'تجهيزات',
                        'detail' => trim($name
                            . ((int)$row->device_count > 0
                                ? ' · ' . (int)$row->device_count . ' '
                                    . (function_exists('t') ? t('labs_f_device_count') : '')
                                : '')
                            . ((int)$row->monitor_count > 0
                                ? ' · ' . (int)$row->monitor_count . ' '
                                    . (function_exists('t') ? t('labs_f_monitor_count') : '')
                                : '')),
                        'url' => '',
                    ];
                }
            } else {
                $this->db->query("SELECT item_type, brand_model, quantity,
                        status, updated_at, created_at
                    FROM classroom_items WHERE classroom_id = :id
                    ORDER BY updated_at DESC LIMIT 25");
                $this->db->bind(':id', $placeId);
                foreach ($this->db->resultSet() ?: [] as $row) {
                    $name = class_exists('InspectionTour')
                        ? InspectionTour::itemLabel((string)$row->item_type)
                        : (string)$row->item_type;
                    if (trim((string)($row->brand_model ?? '')) !== '') {
                        $name .= ' — ' . trim((string)$row->brand_model);
                    }
                    $status = class_exists('InspectionTour')
                        ? InspectionTour::statusLabel(
                            (string)$row->status, (string)$row->item_type)
                        : (string)$row->status;
                    $out[] = [
                        'kind' => 'equipment',
                        'icon' => 'bi-box-seam',
                        'at' => (string)($row->updated_at ?? $row->created_at ?? ''),
                        'title' => function_exists('t')
                            ? t('place_timeline_equipment')
                            : 'تجهيزات',
                        'detail' => trim($name . ' · ×' . (int)$row->quantity
                            . ' · ' . $status),
                        'url' => '',
                    ];
                }
            }
        } catch (Throwable $e) {
        }
        return $out;
    }
}
