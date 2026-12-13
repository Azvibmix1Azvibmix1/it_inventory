<?php
class DashboardController extends Controller
{
  private $assetModel;
  private $ticketModel;
  private $userModel;
  private $sparePartModel;

  public function __construct()
  {
    if (function_exists('requireLogin')) {
      requireLogin();
    } elseif (!isLoggedIn()) {
      redirect('index.php?page=login');
      return;
    }

    $this->assetModel     = $this->model('Asset');
    $this->ticketModel    = $this->model('Ticket');
    $this->userModel      = $this->model('User');
    $this->sparePartModel = $this->model('SparePart');
  }

  public function index()
  {
    $canViewAssets  = !function_exists('can') || can('assets.view');
    $canViewTickets = !function_exists('can') || can('tickets.view');
    $canViewParts   = !function_exists('can') || can('spare_parts.view');
    $canViewUsers   = !function_exists('can') || can('users.view');

    // 1. الأصول (مقيّدة بصلاحية assets.view + نطاق المواقع/العهدة)
    $all_assets   = [];
    $assets_count = 0;
    $asset_types  = [
      'Laptop'  => 0,
      'Desktop' => 0,
      'Monitor' => 0,
      'Printer' => 0,
      'Other'   => 0,
    ];

    if ($canViewAssets && $this->assetModel && method_exists($this->assetModel, 'getAllAssets')) {
      $all_assets   = $this->assetModel->getAllAssets(true);
      $all_assets   = is_array($all_assets) ? $all_assets : [];
      $assets_count = count($all_assets);

      foreach ($all_assets as $asset) {
        $t = (string)($asset->type ?? '');
        if (isset($asset_types[$t])) {
          $asset_types[$t]++;
        } else {
          $asset_types['Other']++;
        }
      }
    }

    // 2. التذاكر (مقيّدة بصلاحية tickets.view)
    $all_tickets  = [];
    $open_tickets = 0;

    if ($canViewTickets && $this->ticketModel && method_exists($this->ticketModel, 'getAll')) {
      $all_tickets = $this->ticketModel->getAll();
      $all_tickets = is_array($all_tickets) ? $all_tickets : [];

      foreach ($all_tickets as $ticket) {
        if (strcasecmp((string)($ticket->status ?? ''), 'Open') === 0) {
          $open_tickets++;
        }
      }
    }

    // 3. قطع الغيار (مقيّدة بصلاحية spare_parts.view)
    $low_stock = 0;
    if ($canViewParts && $this->sparePartModel && method_exists($this->sparePartModel, 'getAll')) {
      $all_parts = $this->sparePartModel->getAll();
      if (is_array($all_parts)) {
        foreach ($all_parts as $part) {
          if ((int)($part->quantity ?? 0) <= 5) {
            $low_stock++;
          }
        }
      }
    }

    // 4. المستخدمون (مقيّدة بصلاحية users.view)
    $users_count = 0;
    if ($canViewUsers && $this->userModel && method_exists($this->userModel, 'getUserCount')) {
      $users_count = (int)$this->userModel->getUserCount();
    }

    $data = [
      'title'            => function_exists('t') ? t('nav.dashboard') : 'لوحة التحكم',
      'assets_count'     => $assets_count,
      'tickets_count'    => $open_tickets,
      'users_count'      => $users_count,
      'low_stock'        => $low_stock,
      'asset_chart_data' => $asset_types,
      'recent_tickets'   => array_slice($all_tickets, 0, 5),
      'can_view_assets'  => $canViewAssets,
      'can_view_tickets' => $canViewTickets,
      'can_view_parts'   => $canViewParts,
      'can_view_users'   => $canViewUsers,
    ];

    $this->view('dashboard/index', $data);
  }

  public function add_announcement()
  {
    if (function_exists('requireCan')) {
      requireCan('settings.edit', 'dashboard/index');
    }
  }
}